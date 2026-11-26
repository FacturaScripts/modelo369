<?php
/**
 * This file is part of Modelo369 plugin for FacturaScripts
 * Copyright (C) 2026 Carlos Garcia Gomez <carlos@facturascripts.com>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Lesser General Public License as
 * published by the Free Software Foundation, either version 3 of the
 * License, or (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Lesser General Public License for more details.
 *
 * You should have received a copy of the GNU Lesser General Public License
 * along with this program. If not, see <http://www.gnu.org/licenses/>.
 */

namespace FacturaScripts\Plugins\Modelo369\Lib;

use FacturaScripts\Core\Base\DataBase;
use FacturaScripts\Core\DataSrc\Empresas;
use FacturaScripts\Core\DataSrc\Paises;
use FacturaScripts\Core\Lib\Calculator;
use FacturaScripts\Core\Lib\ProductType;
use FacturaScripts\Core\Tools;
use FacturaScripts\Core\Where;
use FacturaScripts\Dinamic\Lib\Vies;
use FacturaScripts\Dinamic\Model\Ejercicio;
use FacturaScripts\Dinamic\Model\FacturaCliente;
use FacturaScripts\Dinamic\Model\LineaFacturaCliente;
use InvalidArgumentException;

/**
 * Cálculo de los datos del Modelo 369 (IVA de la Ventanilla Única, OSS/IOSS) y utilidades de periodos
 * y regímenes. La empresa y el año se obtienen del ejercicio: el código del ejercicio no tiene por qué
 * ser el año (puede ser 0001, AL25...) y cada empresa tiene sus propios ejercicios.
 * Lo usan la pantalla del plugin (vista, CSV y TXT) y el endpoint de la API.
 *
 * @author Esteban Sánchez Martínez <esteban@factura.city>
 */
class Modelo369
{
    /** Número de facturas que se cargan en cada consulta. */
    const CHUNK_SIZE = 500;

    /**
     * Quita las filas que no se declaran en el régimen: el régimen exterior solo admite prestaciones
     * de servicios (página T36901) y el de importación solo bienes importados (página T36910).
     * El régimen de la Unión admite las dos (páginas T36904 y T36905).
     *
     * @param array  $data   filas devueltas por getData().
     * @param string $regime régimen ('oss', 'external-oss' o 'ioss').
     *
     * @return array filas que se declaran en el régimen, en el mismo orden.
     */
    public static function filterByRegime(array $data, string $regime): array
    {
        $kind = self::getRegimeKind($regime);
        if (null === $kind) {
            return array_values($data);
        }

        $result = [];
        foreach ($data as $row) {
            if (($row['kind'] ?? 'goods') === $kind) {
                $result[] = $row;
            }
        }

        return $result;
    }

    /**
     * Convierte un código de país alfa-3 (codpais) al código de país del fichero de la AEAT: el prefijo del
     * NIF-IVA según Vies::vatPrefix() del core, que coincide con el ISO alfa-2 (codiso) salvo en Grecia
     * ("EL" en lugar de "GR"), tal y como indica el diseño de registro DR369e21.
     *
     * @param string|null $codpais código de país alfa-3
     *
     * @return string código de país de dos letras, o cadena vacía si el país no existe o no tiene código ISO
     */
    public static function getCountryIso(?string $codpais): string
    {
        if (empty($codpais)) {
            return '';
        }

        $pais = Paises::get($codpais);
        $codiso = strtoupper($pais->codiso ?? '');
        return empty($codiso) ? '' : Vies::vatPrefix($codiso);
    }

    /**
     * Devuelve las ventas a clientes de otros países de la UE de la empresa del ejercicio en el periodo,
     * agrupadas por país, tipo de IVA y tipo de operación (bienes o servicios).
     *
     * Los importes son los subtotales por tipo de IVA que calcula el core para cada factura (con sus
     * descuentos y su redondeo), pasados a euros. No filtra por régimen: para quitar las operaciones que el
     * régimen no admite, usa filterByRegime().
     *
     * @param string $codejercicio código del ejercicio (determina la empresa y el año).
     * @param string $periodo      periodo: 'T1'-'T4' o '01'-'12'.
     *
     * @return array filas con codpais, iva, kind ('goods' o 'services'), baseimponible y cuotaiva.
     *
     * @throws InvalidArgumentException si el periodo no es válido.
     */
    public static function getData(string $codejercicio, string $periodo): array
    {
        return self::getDeclaration($codejercicio, $periodo)['data'];
    }

    /**
     * Devuelve los datos del declarante (titular) a partir del ejercicio seleccionado:
     * NIF, nombre/razón social y código ISO alfa-2 del país de la empresa.
     *
     * @param string $codejercicio código del ejercicio.
     *
     * @return array ['nif' => string, 'nombre' => string, 'codiso' => string]; por defecto NIF y nombre vacíos y 'ES'.
     */
    public static function getDeclarant(string $codejercicio): array
    {
        $declarant = ['nif' => '', 'nombre' => '', 'codiso' => 'ES'];

        $ejercicio = new Ejercicio();
        if (false === $ejercicio->loadFromCode($codejercicio)) {
            return $declarant;
        }

        $empresa = Empresas::get($ejercicio->idempresa);
        if (empty($empresa->idempresa)) {
            return $declarant;
        }

        $declarant['nif'] = $empresa->cifnif ?? '';
        $declarant['nombre'] = $empresa->nombre ?? '';
        $declarant['codiso'] = self::getCountryIso($empresa->codpais);

        return $declarant;
    }

    /**
     * Devuelve las ventas del periodo (data) y las correcciones de periodos anteriores (corrections).
     *
     * Una rectificativa cuya factura original es de un periodo anterior no resta en el periodo actual:
     * es una corrección de la declaración del periodo de la factura original, que el fichero declara en su
     * página de correcciones (T36908, T36902 o T36911). Las rectificativas de facturas del mismo periodo, y
     * las que no indican la factura original, restan en el periodo como cualquier otra venta.
     *
     * @param string $codejercicio código del ejercicio (determina la empresa y el año).
     * @param string $periodo      periodo: 'T1'-'T4' o '01'-'12'.
     *
     * @return array ['data' => filas de getData(), 'corrections' => filas con codpais, kind, ejercicio y mes
     *               de la factura original, baseimponible y cuotaiva].
     *
     * @throws InvalidArgumentException si el periodo no es válido.
     */
    public static function getDeclaration(string $codejercicio, string $periodo): array
    {
        $result = ['data' => [], 'corrections' => []];

        // sin ejercicio no hay empresa: no hay nada que declarar
        $exercise = self::getExercise($codejercicio);
        if (null === $exercise) {
            return $result;
        }

        // lanza una excepción si el periodo no es válido, para no declarar otro periodo en silencio
        $dates = self::getPeriodDates($codejercicio, $periodo);

        // líneas que entran en el 369, agrupadas por factura
        $selected = self::getSelectedLines((int)$exercise->idempresa, $dates);
        if (empty($selected)) {
            return $result;
        }

        $groups = [];
        $corrections = [];
        foreach (array_chunk(array_keys($selected), self::CHUNK_SIZE) as $invoiceIds) {
            $where = [Where::in('idfactura', implode(',', $invoiceIds))];
            $lines = [];
            foreach (LineaFacturaCliente::all($where, [], 0, 0) as $line) {
                $lines[$line->idfactura][] = $line;
            }

            foreach (FacturaCliente::all($where, [], 0, 0) as $invoice) {
                $invoiceSelected = $selected[$invoice->idfactura];
                $invoiceLines = $lines[$invoice->idfactura] ?? [];
                if (empty($invoiceSelected['original'])) {
                    self::addInvoice($groups, $invoice, $invoiceLines, $invoiceSelected);
                    continue;
                }

                self::addCorrection($corrections, $invoice, $invoiceLines, $invoiceSelected);
            }
        }

        // ordenamos por país, tipo de IVA (o periodo original) y tipo de operación
        ksort($groups);
        ksort($corrections);

        foreach ($groups as $group) {
            $group['baseimponible'] = round($group['baseimponible'], 2);
            $group['cuotaiva'] = round($group['cuotaiva'], 2);
            $result['data'][] = $group;
        }

        foreach ($corrections as $correction) {
            $correction['baseimponible'] = round($correction['baseimponible'], 2);
            $correction['cuotaiva'] = round($correction['cuotaiva'], 2);
            $result['corrections'][] = $correction;
        }

        return $result;
    }

    /**
     * Devuelve el ejercicio predeterminado: el de la empresa predeterminada que contiene la fecha de hoy
     * o, si no hay, el más reciente de esa empresa.
     *
     * @return string código del ejercicio, o el año actual si la empresa no tiene ejercicios.
     */
    public static function getDefaultExercise(): string
    {
        $where = [Where::eq('idempresa', Tools::settings('default', 'idempresa'))];
        $exercises = Ejercicio::all($where, ['fechainicio' => 'DESC'], 0, 0);
        foreach ($exercises as $exercise) {
            if ($exercise->inRange(date('d-m-Y'))) {
                return $exercise->codejercicio;
            }
        }

        return empty($exercises) ? date('Y') : $exercises[0]->codejercicio;
    }

    /**
     * Periodo predeterminado del régimen: el mes actual en IOSS y el trimestre actual en el resto.
     *
     * @param string $regime régimen ('oss', 'external-oss' o 'ioss').
     *
     * @return string
     */
    public static function getDefaultPeriod(string $regime): string
    {
        if ($regime === 'ioss') {
            return date('m');
        }

        $month = (int)date('m');
        if ($month <= 3) {
            return 'T1';
        } elseif ($month <= 6) {
            return 'T2';
        } elseif ($month <= 9) {
            return 'T3';
        }
        return 'T4';
    }

    /**
     * Carga un ejercicio por su código.
     *
     * @param string $codejercicio código del ejercicio.
     *
     * @return Ejercicio|null el ejercicio, o null si no existe.
     */
    public static function getExercise(string $codejercicio): ?Ejercicio
    {
        $exercise = new Ejercicio();
        if (empty($codejercicio) || false === $exercise->load($codejercicio)) {
            return null;
        }

        return $exercise;
    }

    /**
     * Periodo tal y como debe aparecer en la cabecera del fichero:
     * trimestral "1T".."4T" (el plugin lo guarda como "T1".."T4") y mensual "01".."12".
     *
     * @param string $periodo periodo del plugin.
     *
     * @return string
     */
    public static function getHeaderPeriod(string $periodo): string
    {
        if (strlen($periodo) === 2 && $periodo[0] === 'T') {
            return $periodo[1] . 'T';
        }

        return $periodo;
    }

    /**
     * Fechas de inicio y fin (d-m-Y) del periodo en el año del ejercicio.
     *
     * @param string $codejercicio código del ejercicio.
     * @param string $periodo      periodo: 'T1'-'T4' o '01'-'12'.
     *
     * @return array ['from' => fecha de inicio, 'to' => fecha de fin].
     *
     * @throws InvalidArgumentException si el periodo no es 'T1'-'T4' ni '01'-'12': antes se tomaba enero
     *                                  en silencio y se declaraba un periodo distinto del pedido.
     */
    public static function getPeriodDates(string $codejercicio, string $periodo): array
    {
        if (false === self::isValidPeriod($periodo)) {
            throw new InvalidArgumentException('Periodo del modelo 369 no válido: ' . $periodo);
        }

        $year = self::getYear($codejercicio);

        switch ($periodo) {
            case 'T1':
                return ['from' => '01-01-' . $year, 'to' => '31-03-' . $year];

            case 'T2':
                return ['from' => '01-04-' . $year, 'to' => '30-06-' . $year];

            case 'T3':
                return ['from' => '01-07-' . $year, 'to' => '30-09-' . $year];

            case 'T4':
                return ['from' => '01-10-' . $year, 'to' => '31-12-' . $year];

            default:
                $month = (int)$periodo;
                $isoFrom = sprintf('%04d-%02d-01', $year, $month);
                $lastDay = date('d', strtotime('last day of ' . $isoFrom));
                return [
                    'from' => sprintf('%02d-%02d-%04d', 1, $month, $year),
                    'to' => sprintf('%s-%02d-%04d', $lastDay, $month, $year),
                ];
        }
    }

    /**
     * Número de periodo (1..4 trimestral, 1..12 mensual) con dos posiciones.
     *
     * @param string $periodo periodo del plugin.
     *
     * @return string
     */
    public static function getPeriodNumber(string $periodo): string
    {
        if (strlen($periodo) === 2 && $periodo[0] === 'T') {
            return '0' . $periodo[1];
        }

        return str_pad((string)(int)$periodo, 2, '0', STR_PAD_LEFT);
    }

    /**
     * Opciones del selector de periodo: los doce meses en IOSS y los cuatro trimestres en el resto.
     *
     * @param string $regime régimen ('oss', 'external-oss' o 'ioss').
     *
     * @return array clave del periodo => texto traducido.
     */
    public static function getPeriodOptions(string $regime): array
    {
        if ($regime === 'ioss') {
            return [
                '01' => Tools::trans('january'),
                '02' => Tools::trans('february'),
                '03' => Tools::trans('march'),
                '04' => Tools::trans('april'),
                '05' => Tools::trans('may'),
                '06' => Tools::trans('june'),
                '07' => Tools::trans('july'),
                '08' => Tools::trans('august'),
                '09' => Tools::trans('september'),
                '10' => Tools::trans('october'),
                '11' => Tools::trans('november'),
                '12' => Tools::trans('december'),
            ];
        }

        return [
            'T1' => Tools::trans('first-trimester'),
            'T2' => Tools::trans('second-trimester'),
            'T3' => Tools::trans('third-trimester'),
            'T4' => Tools::trans('fourth-trimester'),
        ];
    }

    /**
     * Tipo de periodo: "M" para el régimen de importación (IOSS, mensual), "T" en el resto.
     *
     * @param string $regime régimen.
     *
     * @return string
     */
    public static function getPeriodType(string $regime): string
    {
        return $regime === 'ioss' ? 'M' : 'T';
    }

    /**
     * Código de régimen tal y como lo espera el fichero: MOSS (Unión), VOES (Exterior),
     * IMPO (Importación).
     *
     * @param string $regime régimen ('oss', 'external-oss' o 'ioss').
     *
     * @return string
     */
    public static function getRegimeCode(string $regime): string
    {
        switch ($regime) {
            case 'external-oss':
                return 'VOES';

            case 'ioss':
                return 'IMPO';

            default:
                return 'MOSS';
        }
    }

    /**
     * Tipo de operación que admite el régimen: 'services' en el exterior, 'goods' en el de importación
     * y null (las dos) en el de la Unión.
     *
     * @param string $regime régimen ('oss', 'external-oss' o 'ioss').
     *
     * @return string|null
     */
    public static function getRegimeKind(string $regime): ?string
    {
        switch ($regime) {
            case 'external-oss':
                return 'services';

            case 'ioss':
                return 'goods';

            default:
                return null;
        }
    }

    /**
     * Año natural del ejercicio: el de su fecha de inicio. El código del ejercicio no tiene por qué
     * ser el año; si el ejercicio no existe, se interpreta el código como año (compatibilidad).
     *
     * @param string $codejercicio código del ejercicio.
     *
     * @return int
     */
    public static function getYear(string $codejercicio): int
    {
        $exercise = self::getExercise($codejercicio);
        return null === $exercise ? (int)$codejercicio : (int)date('Y', strtotime($exercise->fechainicio));
    }

    /**
     * Agrupa las correcciones por país y periodo original en el formato de periodo del régimen: trimestres
     * ('T1'-'T4') en la Unión y el exterior, y meses ('01'-'12') en importación. Quita antes las que el
     * régimen no admite. Es lo que se declara en la página de correcciones del fichero.
     *
     * @param array  $corrections filas 'corrections' de getDeclaration().
     * @param string $regime      régimen ('oss', 'external-oss' o 'ioss').
     *
     * @return array filas con codpais, ejercicio, periodo, baseimponible y cuotaiva.
     */
    public static function groupCorrections(array $corrections, string $regime): array
    {
        $groups = [];
        foreach (self::filterByRegime($corrections, $regime) as $row) {
            $periodo = $regime === 'ioss' ? sprintf('%02d', $row['mes']) : 'T' . (int)ceil($row['mes'] / 3);
            $key = $row['codpais'] . '|' . $row['ejercicio'] . '|' . $periodo;
            if (false === isset($groups[$key])) {
                $groups[$key] = [
                    'codpais' => $row['codpais'],
                    'ejercicio' => (int)$row['ejercicio'],
                    'periodo' => $periodo,
                    'baseimponible' => 0.0,
                    'cuotaiva' => 0.0,
                ];
            }

            $groups[$key]['baseimponible'] = round($groups[$key]['baseimponible'] + $row['baseimponible'], 2);
            $groups[$key]['cuotaiva'] = round($groups[$key]['cuotaiva'] + $row['cuotaiva'], 2);
        }

        ksort($groups);
        return array_values($groups);
    }

    /**
     * Indica si el periodo es válido: 'T1'-'T4' o '01'-'12'.
     *
     * @param string $periodo periodo.
     *
     * @return bool
     */
    public static function isValidPeriod(string $periodo): bool
    {
        return in_array($periodo, ['T1', 'T2', 'T3', 'T4'], true) || 1 === preg_match('/^(0[1-9]|1[0-2])$/', $periodo);
    }

    /**
     * Suma a las correcciones los importes de una rectificativa de una factura de un periodo anterior,
     * agrupados por país, año y mes de la factura original y tipo de operación (sin tipo de IVA: la página de
     * correcciones solo declara la cuota).
     *
     * @param array          $corrections correcciones acumuladas.
     * @param FacturaCliente $invoice     factura rectificativa.
     * @param array          $lines       todas las líneas de la factura.
     * @param array          $selected    líneas que entran en el 369, país y fecha de la factura original.
     */
    protected static function addCorrection(array &$corrections, FacturaCliente $invoice, array $lines, array $selected): void
    {
        $original = strtotime($selected['original']);
        $year = (int)date('Y', $original);
        $month = (int)date('n', $original);

        foreach (self::getInvoiceAmounts($invoice, $lines, $selected['lines']) as $amount) {
            $key = $selected['codpais'] . '|' . sprintf('%04d%02d', $year, $month) . '|' . $amount['kind'];
            if (false === isset($corrections[$key])) {
                $corrections[$key] = [
                    'codpais' => $selected['codpais'],
                    'kind' => $amount['kind'],
                    'ejercicio' => $year,
                    'mes' => $month,
                    'baseimponible' => 0.0,
                    'cuotaiva' => 0.0,
                ];
            }

            $corrections[$key]['baseimponible'] += $amount['baseimponible'];
            $corrections[$key]['cuotaiva'] += $amount['cuotaiva'];
        }
    }

    /**
     * Suma a los grupos los importes de una factura, con los mismos subtotales que calcula el core
     * (Calculator::getSubtotals): descuentos de línea y de factura, suplidos fuera, método de cálculo del
     * IVA configurado y redondeo por factura y tipo de IVA. Los importes se pasan a euros con la tasa de
     * conversión de la factura.
     *
     * @param array              $groups   grupos acumulados, por clave país|IVA|tipo de operación.
     * @param FacturaCliente     $invoice  factura.
     * @param array              $lines    todas las líneas de la factura.
     * @param array              $selected líneas que entran en el 369 (idlinea => tipo de operación) y país.
     */
    protected static function addInvoice(array &$groups, FacturaCliente $invoice, array $lines, array $selected): void
    {
        foreach (self::getInvoiceAmounts($invoice, $lines, $selected['lines']) as $amount) {
            $key = $selected['codpais'] . '|' . sprintf('%08.2f', $amount['iva']) . '|' . $amount['kind'];
            if (false === isset($groups[$key])) {
                $groups[$key] = [
                    'codpais' => $selected['codpais'],
                    'iva' => $amount['iva'],
                    'kind' => $amount['kind'],
                    'baseimponible' => 0.0,
                    'cuotaiva' => 0.0,
                ];
            }

            $groups[$key]['baseimponible'] += $amount['baseimponible'];
            $groups[$key]['cuotaiva'] += $amount['cuotaiva'];
        }
    }

    /**
     * Códigos de los países de la UE según el core, sin España: las ventas nacionales no van en el 369.
     *
     * @return string[]
     */
    protected static function getEUCountries(): array
    {
        $countries = [];
        foreach (Paises::all() as $pais) {
            if ($pais->codpais !== 'ESP' && Paises::miembroUE($pais->codpais)) {
                $countries[] = $pais->codpais;
            }
        }

        return $countries;
    }

    /**
     * Importes en euros de una factura por tipo de IVA y tipo de operación.
     *
     * Base y cuota de cada tipo de IVA son las de la factura (Calculator::getSubtotals con todas sus líneas
     * del 369), pasadas a euros una sola vez. Si la factura mezcla bienes y servicios con el mismo IVA, cada
     * tipo de operación se calcula por separado y la diferencia de redondeo (normalmente un céntimo) se
     * suma al tipo con mayor importe, para que bienes más servicios den exactamente el total de la factura.
     *
     * @param FacturaCliente $invoice  factura.
     * @param array          $lines    todas las líneas de la factura.
     * @param array          $selected líneas que entran en el 369: idlinea => 'goods' o 'services'.
     *
     * @return array filas con iva, kind, baseimponible y cuotaiva (en euros, con 2 decimales).
     */
    protected static function getInvoiceAmounts(FacturaCliente $invoice, array $lines, array $selected): array
    {
        // separamos las líneas por tipo de operación: el 369 declara bienes y servicios por separado
        $all = [];
        $byKind = [];
        foreach ($lines as $line) {
            if (isset($selected[$line->idlinea])) {
                $all[] = $line;
                $byKind[$selected[$line->idlinea]][] = $line;
            }
        }
        if (empty($all)) {
            return [];
        }

        $rate = empty($invoice->tasaconv) ? 1.0 : (float)$invoice->tasaconv;

        // totales de la factura por tipo de IVA y reparto por tipo de operación
        $totals = self::sumByVat(Calculator::getSubtotals($invoice, $all), $rate);
        $parts = [];
        foreach ($byKind as $kind => $kindLines) {
            foreach (self::sumByVat(Calculator::getSubtotals($invoice, $kindLines), $rate) as $iva => $amount) {
                $parts[$iva][$kind] = $amount;
            }
        }

        $result = [];
        foreach ($totals as $iva => $total) {
            $kinds = $parts[$iva] ?? [];
            if (empty($kinds)) {
                continue;
            }

            // el tipo de operación con más base absorbe la diferencia de redondeo
            $main = array_keys($kinds)[0];
            foreach ($kinds as $kind => $amount) {
                if (abs($amount['baseimponible']) > abs($kinds[$main]['baseimponible'])) {
                    $main = $kind;
                }
            }
            foreach (['baseimponible', 'cuotaiva'] as $field) {
                $diff = round($total[$field] - array_sum(array_column($kinds, $field)), 2);
                $kinds[$main][$field] = round($kinds[$main][$field] + $diff, 2);
            }

            foreach ($kinds as $kind => $amount) {
                $result[] = ['iva' => (float)$iva, 'kind' => $kind] + $amount;
            }
        }

        return $result;
    }

    /**
     * Líneas de las facturas de venta de la empresa en el periodo que entran en el 369: las de clientes
     * cuyo país fiscal es otro de la UE, con IVA y que no son suplidos.
     *
     * El país fiscal del cliente (donde está establecido) determina la inclusión en el 369, no la dirección
     * de envío de la factura (f.codpais hereda el país de la empresa). El país del cliente está en contactos
     * (idcontactofact), no en la tabla clientes. Cada línea es un servicio o un bien según el tipo del
     * producto asociado (Producto.tipo = 'Servicio' -> servicios; resto, incluido sin producto -> bienes),
     * porque el modelo 369 separa prestaciones de servicios y entregas de bienes.
     *
     * @param int   $idempresa empresa declarante.
     * @param array $dates     fechas del periodo (from y to).
     *
     * @return array idfactura => ['codpais' => país, 'original' => fecha (Y-m-d) de la factura original si es
     *               una rectificativa de un periodo anterior o null, 'lines' => [idlinea => 'goods'|'services']].
     */
    protected static function getSelectedLines(int $idempresa, array $dates): array
    {
        $countries = self::getEUCountries();
        if (empty($countries)) {
            return [];
        }

        $db = new DataBase();
        $countriesIn = implode(', ', array_map([$db, 'var2str'], $countries));
        $kindCase = "CASE WHEN p.tipo = " . $db->var2str(ProductType::SERVICE) . " THEN 'services' ELSE 'goods' END";

        // fecha de la factura original de las rectificativas: si es anterior al periodo, es una corrección
        $sql = 'SELECT l.idlinea, l.idfactura, ct.codpais, ' . $kindCase . ' as kind, fo.fecha as fechaoriginal'
            . ' FROM facturascli f'
            . ' INNER JOIN lineasfacturascli l ON l.idfactura = f.idfactura'
            . ' INNER JOIN clientes c ON c.codcliente = f.codcliente'
            . ' INNER JOIN contactos ct ON ct.idcontacto = c.idcontactofact'
            . ' LEFT JOIN productos p ON p.idproducto = l.idproducto'
            . ' LEFT JOIN facturascli fo ON fo.idfactura = f.idfacturarect'
            . ' WHERE f.idempresa = ' . $db->var2str($idempresa)
            . ' AND f.fecha >= ' . $db->var2str($dates['from'])
            . ' AND f.fecha <= ' . $db->var2str($dates['to'])
            . ' AND ct.codpais IN (' . $countriesIn . ')'
            . ' AND l.iva > 0'
            . ' AND (l.suplido IS NULL OR l.suplido = ' . $db->var2str(false) . ')'
            . ' ORDER BY l.idfactura ASC, l.idlinea ASC;';

        $selected = [];
        foreach ($db->select($sql) as $row) {
            $idfactura = (int)$row['idfactura'];
            $selected[$idfactura]['codpais'] = $row['codpais'];
            $isPrevious = false === empty($row['fechaoriginal'])
                && strtotime($row['fechaoriginal']) < strtotime($dates['from']);
            $selected[$idfactura]['original'] = $isPrevious ? date('Y-m-d', strtotime($row['fechaoriginal'])) : null;
            $selected[$idfactura]['lines'][(int)$row['idlinea']] = $row['kind'];
        }

        return $selected;
    }

    /**
     * Suma los subtotales de IVA de una factura por tipo de IVA (juntando los grupos con distinto recargo)
     * y los pasa a euros con la tasa de conversión.
     *
     * @param array $subtotals resultado de Calculator::getSubtotals().
     * @param float $rate      tasa de conversión de la factura.
     *
     * @return array tipo de IVA (texto con 2 decimales) => ['baseimponible' => ..., 'cuotaiva' => ...].
     */
    protected static function sumByVat(array $subtotals, float $rate): array
    {
        $sums = [];
        foreach ($subtotals['iva'] as $tax) {
            if ((float)$tax['iva'] <= 0) {
                continue;
            }

            $iva = sprintf('%.2f', (float)$tax['iva']);
            $sums[$iva]['baseimponible'] = ($sums[$iva]['baseimponible'] ?? 0.0) + (float)$tax['neto'];
            $sums[$iva]['cuotaiva'] = ($sums[$iva]['cuotaiva'] ?? 0.0) + (float)$tax['totaliva'];
        }

        foreach ($sums as $iva => $sum) {
            $sums[$iva]['baseimponible'] = round($sum['baseimponible'] / $rate, 2);
            $sums[$iva]['cuotaiva'] = round($sum['cuotaiva'] / $rate, 2);
        }

        return $sums;
    }
}
