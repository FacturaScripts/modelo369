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

use FacturaScripts\Core\DataSrc\Paises;
use FacturaScripts\Core\Plugins;
use FacturaScripts\Core\Tools;
use FacturaScripts\Core\Where;
use FacturaScripts\Dinamic\Lib\Modelo369 as Modelo369Lib;
use FacturaScripts\Dinamic\Model\Ejercicio;
use FacturaScripts\Dinamic\Model\Empresa;

/**
 * Construye la respuesta del endpoint de solo lectura GET /api/3/modelo369.
 *
 * Resuelve la empresa y el ejercicio a partir de los parámetros de la petición, ejecuta el mismo
 * cálculo que la pantalla del plugin (Lib/Modelo369) y devuelve las ventas a clientes de otros países
 * de la UE agrupadas por país, tipo de IVA y tipo de operación, sus totales y la cuota a ingresar.
 * No crea, modifica ni borra ningún registro.
 *
 * Parámetros (como texto de la query string):
 *   - codejercicio: ejercicio a declarar. Si se indica, manda sobre idempresa y anio.
 *   - idempresa: empresa (por defecto, la predeterminada).
 *   - anio: año natural del ejercicio de esa empresa (por defecto, el actual).
 *   - periodo (obligatorio): T1-T4 (o 1T-4T) en los regímenes oss y external-oss; 01-12 (o 1-12) en ioss.
 *   - regimen: oss (por defecto), external-oss o ioss. Cambia los periodos admitidos y las operaciones
 *     declaradas: el exterior solo admite servicios y el de importación solo bienes.
 *
 * @author Daniel Fernández Giménez <contacto@danielfg.es>
 */
class Modelo369Api
{
    /** Número del modelo. */
    const MODEL = '369';

    /** Periodos mensuales (régimen de importación, IOSS). */
    const MONTHS = ['01', '02', '03', '04', '05', '06', '07', '08', '09', '10', '11', '12'];

    /** Nombre del plugin, para obtener su versión. */
    const PLUGIN_NAME = 'Modelo369';

    /** Periodos trimestrales (régimen de la Unión y exterior). */
    const QUARTERS = ['T1', 'T2', 'T3', 'T4'];

    /** Regímenes admitidos. */
    const REGIMES = ['oss', 'external-oss', 'ioss'];

    /**
     * Periodos admitidos según el régimen: meses en IOSS y trimestres en el resto.
     *
     * @param string $regimen régimen ('oss', 'external-oss' o 'ioss').
     *
     * @return string[]
     */
    public static function allowedPeriods(string $regimen): array
    {
        return $regimen === 'ioss' ? self::MONTHS : self::QUARTERS;
    }

    /**
     * Construye la respuesta del endpoint a partir de los parámetros de la petición.
     *
     * @param array $params parámetros de la query string (valores string o null si no se indican).
     *
     * @return array ['code' => código HTTP, 'body' => cuerpo JSON de la respuesta].
     */
    public static function build(array $params): array
    {
        // régimen: oss por defecto
        $regimen = self::isEmptyParam($params['regimen'] ?? null) ? 'oss' : strtolower(trim($params['regimen']));
        if (false === in_array($regimen, self::REGIMES, true)) {
            return self::error(400, 'invalid-parameter', ['parameter' => 'regimen', 'allowed' => self::REGIMES]);
        }

        // periodo obligatorio: meses en IOSS y trimestres en el resto, como la pantalla
        $allowed = self::allowedPeriods($regimen);
        if (self::isEmptyParam($params['periodo'] ?? null)) {
            return self::error(400, 'missing-period', ['allowed' => $allowed]);
        }
        $periodo = self::normalizePeriod($params['periodo']);
        if (false === in_array($periodo, $allowed, true)) {
            return self::error(400, 'invalid-period', ['allowed' => $allowed, 'regimen' => $regimen]);
        }

        // empresa y ejercicio
        $resolved = self::resolveExercise($params['codejercicio'] ?? null, $params['idempresa'] ?? null, $params['anio'] ?? null);
        if (isset($resolved['error'])) {
            return $resolved['error'];
        }

        /** @var Ejercicio $exercise */
        $exercise = $resolved['exercise'];
        /** @var Empresa $company */
        $company = $resolved['company'];

        // mismo cálculo que la pantalla del plugin, sin las operaciones que el régimen no admite
        $declaration = Modelo369Lib::getDeclaration($exercise->codejercicio, $periodo);
        $all = $declaration['data'];
        $data = Modelo369Lib::filterByRegime($all, $regimen);

        // rectificativas de facturas de periodos anteriores: correcciones de esos periodos
        $corrections = [];
        foreach (Modelo369Lib::groupCorrections($declaration['corrections'], $regimen) as $row) {
            $corrections[] = [
                'codpais' => $row['codpais'],
                'nombre_pais' => self::countryName($row['codpais']),
                'ejercicio' => $row['ejercicio'],
                'periodo' => $row['periodo'],
                'baseimponible' => $row['baseimponible'],
                'cuotaiva' => $row['cuotaiva'],
            ];
        }
        $correctionsTotal = round(array_sum(array_column($corrections, 'cuotaiva')), 2);
        $excluded = self::excludedBase($all, $data)
            + self::excludedBase($declaration['corrections'], Modelo369Lib::filterByRegime($declaration['corrections'], $regimen));
        $dates = Modelo369Lib::getPeriodDates($exercise->codejercicio, $periodo);

        $lines = [];
        $countries = [];
        $baseTotal = 0.0;
        $cuotaTotal = 0.0;
        foreach ($data as $row) {
            $countryName = self::countryName($row['codpais']);
            $lines[] = [
                'codpais' => $row['codpais'],
                'nombre_pais' => $countryName,
                'iva' => round((float)$row['iva'], 2),
                'tipo' => ($row['kind'] ?? 'goods') === 'services' ? 'servicios' : 'bienes',
                'baseimponible' => round((float)$row['baseimponible'], 2),
                'cuotaiva' => round((float)$row['cuotaiva'], 2),
            ];

            if (false === isset($countries[$row['codpais']])) {
                $countries[$row['codpais']] = [
                    'codpais' => $row['codpais'],
                    'nombre_pais' => $countryName,
                    'baseimponible' => 0.0,
                    'cuotaiva' => 0.0,
                ];
            }
            $countries[$row['codpais']]['baseimponible'] += (float)$row['baseimponible'];
            $countries[$row['codpais']]['cuotaiva'] += (float)$row['cuotaiva'];
            $baseTotal += (float)$row['baseimponible'];
            $cuotaTotal += (float)$row['cuotaiva'];
        }

        foreach ($countries as $code => $country) {
            $countries[$code]['baseimponible'] = round($country['baseimponible'], 2);
            $countries[$code]['cuotaiva'] = round($country['cuotaiva'], 2);
        }

        return [
            'code' => 200,
            'body' => [
                'modelo' => self::MODEL,
                'plugin_version' => self::pluginVersion(),
                'empresa' => self::companyData($company),
                'ejercicio' => self::exerciseData($exercise),
                'periodo' => $periodo,
                'fechainicio' => self::isoDate($dates['from'] ?? null),
                'fechafin' => self::isoDate($dates['to'] ?? null),
                'parametros' => [
                    'regimen' => $regimen,
                ],
                'resumen' => [
                    'base_total' => round($baseTotal, 2),
                    'cuota_total' => round($cuotaTotal, 2),
                    'por_pais' => array_values($countries),
                    'cuota_correcciones' => $correctionsTotal,
                ],
                // el plugin no calcula casillas numeradas del modelo 369
                'casillas' => (object)[],
                // cuota del periodo más las correcciones de periodos anteriores
                'resultado' => round($cuotaTotal + $correctionsTotal, 2),
                'detalle' => [
                    'lineas' => $lines,
                    'correcciones' => $corrections,
                ],
                'avisos' => self::warnings($regimen, $lines, round($excluded, 2), $corrections),
            ],
        ];
    }

    /**
     * Normaliza un periodo: mayúsculas, sin espacios y con los alias admitidos (1T-4T → T1-T4, 1-12 → 01-12).
     * El modelo 369 no tiene periodo anual, así que no admite alias de año.
     *
     * @param string|null $periodo periodo tal y como llega en la petición.
     *
     * @return string periodo normalizado, o cadena vacía si no se indica.
     */
    public static function normalizePeriod(?string $periodo): string
    {
        $value = strtoupper(preg_replace('/\s+/', '', (string)$periodo));
        if (preg_match('/^([1-4])T$/', $value, $matches)) {
            return 'T' . $matches[1];
        }

        if (preg_match('/^\d{1,2}$/', $value) && (int)$value >= 1 && (int)$value <= 12) {
            return sprintf('%02d', (int)$value);
        }

        return $value;
    }

    /**
     * Resuelve el ejercicio y la empresa: por código de ejercicio o, si no se indica, por empresa y año
     * (el ejercicio de la empresa cuya fecha de inicio cae en ese año).
     *
     * @param string|null $codejercicio código del ejercicio.
     * @param string|null $idempresa    empresa; por defecto, la predeterminada.
     * @param string|null $anio         año natural; por defecto, el actual.
     *
     * @return array ['exercise' => Ejercicio, 'company' => Empresa] o ['error' => respuesta de error].
     */
    public static function resolveExercise(?string $codejercicio, ?string $idempresa, ?string $anio): array
    {
        // el código de ejercicio manda: la empresa es la del ejercicio
        if (false === self::isEmptyParam($codejercicio)) {
            $exercise = new Ejercicio();
            if (false === $exercise->load(trim($codejercicio))) {
                return ['error' => self::error(404, 'exercise-not-found', ['codejercicio' => trim($codejercicio)])];
            }

            $company = new Empresa();
            if (false === $company->load($exercise->idempresa)) {
                return ['error' => self::error(404, 'company-not-found', ['idempresa' => $exercise->idempresa])];
            }

            return ['exercise' => $exercise, 'company' => $company];
        }

        // empresa indicada o predeterminada
        $id = self::isEmptyParam($idempresa) ? (string)Tools::settings('default', 'idempresa') : trim($idempresa);
        $company = new Empresa();
        if (false === ctype_digit($id) || false === $company->load((int)$id)) {
            return ['error' => self::error(404, 'company-not-found', ['idempresa' => $id])];
        }

        // año indicado o actual
        $year = self::isEmptyParam($anio) ? date('Y') : trim($anio);
        if (1 !== preg_match('/^\d{4}$/', $year)) {
            return ['error' => self::error(400, 'invalid-year', ['anio' => $year])];
        }

        // ejercicio de la empresa cuya fecha de inicio cae en ese año
        $where = [Where::eq('idempresa', $company->idempresa)];
        foreach (Ejercicio::all($where, ['fechainicio' => 'ASC'], 0, 0) as $exercise) {
            if (date('Y', strtotime($exercise->fechainicio)) === $year) {
                return ['exercise' => $exercise, 'company' => $company];
            }
        }

        return ['error' => self::error(404, 'exercise-not-found', ['idempresa' => $company->idempresa, 'anio' => $year])];
    }

    /**
     * Devuelve el periodo de la pantalla y del fichero a partir del que llega en la petición, en cualquiera
     * de los formatos admitidos por la API (T1, 1T, 3, 03...). Si el régimen no lo admite (un mes en la OSS
     * o un trimestre en la IOSS) devuelve el indicado por defecto, para no calcular ni generar un fichero
     * con un periodo que no corresponde.
     *
     * @param string|null $periodo periodo tal y como llega en la petición.
     * @param string $regimen régimen ('oss', 'external-oss' o 'ioss').
     * @param string $default periodo por defecto del régimen.
     *
     * @return string
     */
    public static function screenPeriod(?string $periodo, string $regimen, string $default): string
    {
        $normalized = self::normalizePeriod($periodo);
        return in_array($normalized, self::allowedPeriods($regimen), true) ? $normalized : $default;
    }

    /**
     * Datos básicos de la empresa para la respuesta.
     *
     * @param Empresa $company empresa declarante.
     *
     * @return array
     */
    protected static function companyData(Empresa $company): array
    {
        return [
            'idempresa' => (int)$company->idempresa,
            'nombre' => $company->nombre,
            'cifnif' => $company->cifnif,
        ];
    }

    /**
     * Nombre del país a partir de su código.
     *
     * @param string|null $codpais código alfa-3 del país.
     *
     * @return string
     */
    protected static function countryName(?string $codpais): string
    {
        $pais = Paises::get((string)$codpais);
        return $pais->nombre ?? (string)$codpais;
    }

    /**
     * Construye una respuesta de error en el formato de los endpoints del core.
     *
     * @param int    $code    código HTTP.
     * @param string $message clave del error.
     * @param array  $extra   datos adicionales.
     *
     * @return array
     */
    protected static function error(int $code, string $message, array $extra = []): array
    {
        return [
            'code' => $code,
            'body' => array_merge(['status' => 'error', 'message' => $message], $extra),
        ];
    }

    /**
     * Base imponible de las filas que el régimen no admite: la diferencia entre todas las filas y las declaradas.
     *
     * @param array $all  filas de getData(), sin filtrar.
     * @param array $data filas que se declaran en el régimen.
     *
     * @return float
     */
    protected static function excludedBase(array $all, array $data): float
    {
        $total = array_sum(array_column($all, 'baseimponible')) - array_sum(array_column($data, 'baseimponible'));
        return round($total, 2);
    }

    /**
     * Datos básicos del ejercicio para la respuesta, con las fechas en formato ISO.
     *
     * @param Ejercicio $exercise ejercicio declarado.
     *
     * @return array
     */
    protected static function exerciseData(Ejercicio $exercise): array
    {
        return [
            'codejercicio' => $exercise->codejercicio,
            'nombre' => $exercise->nombre,
            'fechainicio' => self::isoDate($exercise->fechainicio),
            'fechafin' => self::isoDate($exercise->fechafin),
            'estado' => $exercise->estado,
        ];
    }

    /**
     * Indica si un parámetro no se ha indicado o está vacío.
     *
     * @param mixed $value valor del parámetro.
     *
     * @return bool
     */
    protected static function isEmptyParam($value): bool
    {
        return null === $value || '' === trim((string)$value);
    }

    /**
     * Convierte una fecha del modelo (d-m-Y) a formato ISO (Y-m-d).
     *
     * @param string|null $date fecha.
     *
     * @return string|null
     */
    protected static function isoDate(?string $date): ?string
    {
        return empty($date) ? null : date('Y-m-d', strtotime($date));
    }

    /**
     * Devuelve la versión instalada del plugin.
     *
     * @return float
     */
    protected static function pluginVersion(): float
    {
        $plugin = Plugins::get(self::PLUGIN_NAME);
        if (null !== $plugin && $plugin->version > 0) {
            return (float)$plugin->version;
        }

        // respaldo: leemos el facturascripts.ini del plugin
        $ini = parse_ini_file(dirname(__DIR__) . '/facturascripts.ini');
        return (float)($ini['version'] ?? 0);
    }

    /**
     * Avisos para el usuario en español.
     *
     * @param string $regimen  régimen declarado.
     * @param array  $lines    líneas del detalle.
     * @param float  $excluded    base imponible de las operaciones que el régimen no admite y se han quitado.
     * @param array  $corrections correcciones de periodos anteriores.
     *
     * @return string[]
     */
    protected static function warnings(string $regimen, array $lines, float $excluded = 0.0, array $corrections = []): array
    {
        $names = [
            'oss' => 'de la Unión (OSS)',
            'external-oss' => 'exterior (no Unión)',
            'ioss' => 'de importación (IOSS)',
        ];

        $kinds = [
            'oss' => 'bienes y servicios',
            'external-oss' => 'solo prestaciones de servicios',
            'ioss' => 'solo bienes',
        ];

        $warnings = [
            'Régimen ' . $names[$regimen] . ' (' . $kinds[$regimen] . '): los importes son las ventas con IVA de la'
            . ' empresa a clientes de otros países de la UE en el periodo. Comprueba que corresponden a operaciones'
            . ' acogidas a ese régimen.',
        ];

        if ($excluded != 0.0) {
            $warnings[] = 'Se han quitado ventas con una base imponible de ' . number_format($excluded, 2, ',', '.')
                . ' € porque son ' . ($regimen === 'ioss' ? 'servicios' : 'bienes')
                . ' y este régimen no los admite.';
        }

        if (false === empty($corrections)) {
            $warnings[] = 'Hay rectificativas de facturas de periodos anteriores: su cuota no resta en este periodo,'
                . ' sino que se declara como corrección del periodo de la factura original (detalle.correcciones)'
                . ' y se suma al resultado. Solo se pueden corregir los tres años anteriores.';
        }

        if (empty($lines)) {
            $warnings[] = 'No hay ventas con IVA a clientes de otros países de la UE en el periodo: la declaración sería sin actividad.';
        }

        return $warnings;
    }
}
