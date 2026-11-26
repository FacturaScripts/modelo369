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

namespace FacturaScripts\Plugins\Modelo369\Controller;

use FacturaScripts\Core\Base\Controller;
use FacturaScripts\Core\DataSrc\Empresas;
use FacturaScripts\Core\DataSrc\Paises;
use FacturaScripts\Core\Tools;
use FacturaScripts\Dinamic\Lib\Modelo369 as Modelo369Lib;
use FacturaScripts\Dinamic\Lib\Modelo369Api;
use FacturaScripts\Dinamic\Lib\Modelo369File;
use FacturaScripts\Dinamic\Model\Empresa;

/**
 * Pantalla del Modelo 369: muestra las ventas a consumidores de otros países de la UE de la empresa
 * del ejercicio seleccionado y descarga el CSV y el TXT para la AEAT. El cálculo está en Lib/Modelo369,
 * compartido con el endpoint de la API.
 *
 * @author Esteban Sánchez Martínez <esteban@factura.city>
 */
class Modelo369 extends Controller
{
    /**
     * Código del ejercicio seleccionado: determina la empresa y el año declarados.
     *
     * @var string
     */
    public $codejercicio;

    /**
     * Empresa declarante: la del ejercicio seleccionado.
     *
     * @var Empresa|null
     */
    public $company;

    /**
     * Correcciones de periodos anteriores por rectificativas, agrupadas por país y periodo original
     * (codpais, ejercicio, periodo, baseimponible y cuotaiva).
     *
     * @var array
     */
    public $corrections = [];

    /**
     * Resultado de la declaración: cuota del periodo más las correcciones.
     *
     * @var float
     */
    public $result = 0.0;

    /**
     * Cuota total de las correcciones de periodos anteriores.
     *
     * @var float
     */
    public $totalCorrections = 0.0;

    /**
     * Filas calculadas (codpais, iva, kind, baseimponible y cuotaiva).
     *
     * @var array
     */
    public $data = [];

    /**
     * Periodo seleccionado: 'T1'-'T4' o '01'-'12'.
     *
     * @var string
     */
    public $periodo;

    /**
     * Régimen seleccionado: 'oss', 'external-oss' o 'ioss'.
     *
     * @var string
     */
    public $regime = 'oss';

    /**
     * Indica si ya se han calculado los datos (formulario enviado o descarga).
     *
     * @var bool
     */
    public $searched = false;

    /**
     * Suma de las bases imponibles de todas las filas.
     *
     * @var float
     */
    public $totalBase = 0.0;

    /**
     * Suma de las cuotas de IVA de todas las filas.
     *
     * @var float
     */
    public $totalCuota = 0.0;

    /**
     * Correcciones sin agrupar, tal y como las devuelve Modelo369::getDeclaration(), para el fichero.
     *
     * @var array
     */
    protected $rawCorrections = [];

    /**
     * Año declarado: el de la fecha de inicio del ejercicio seleccionado.
     *
     * @var int
     */
    public $year = 0;

    /**
     * Devuelve todas las empresas para el selector del formulario.
     *
     * @return array
     */
    public function getCompanies(): array
    {
        return Empresas::all();
    }

    /**
     * Periodo original de una corrección para mostrarlo: año y trimestre o mes (2025 T1, 2025 03).
     *
     * @param array $row corrección de Modelo369::groupCorrections().
     *
     * @return string
     */
    public function getCorrectionPeriod(array $row): string
    {
        return $row['ejercicio'] . ' ' . $row['periodo'];
    }

    /**
     * Nombre del país a partir de su código alfa-3.
     *
     * @param string $codpais código del país.
     *
     * @return string el nombre, o el propio código si el país no existe.
     */
    public function getCountryName(string $codpais): string
    {
        $pais = Paises::get($codpais);
        return $pais->nombre ?? $codpais;
    }

    /**
     * Texto traducido del tipo de operación.
     *
     * @param string $kind 'services' o 'goods'.
     *
     * @return string
     */
    public function getOperationType(string $kind): string
    {
        return $kind === 'services' ? Tools::trans('services') : Tools::trans('goods');
    }

    /**
     * Datos de la página: menú Informes > Fiscalidad España.
     *
     * @return array
     */
    public function getPageData(): array
    {
        $data = parent::getPageData();
        $data['menu'] = 'reports';
        $data['submenu'] = 'taxation-spain';
        $data['title'] = 'model-369';
        $data['icon'] = 'fa-solid fa-book';
        return $data;
    }

    /**
     * Opciones del selector de periodo según el régimen seleccionado.
     *
     * @return array
     */
    public function getPeriodOptions(): array
    {
        return Modelo369Lib::getPeriodOptions($this->regime);
    }

    /**
     * Opciones del selector de régimen (clave => texto traducido).
     *
     * @return array
     */
    public function getRegimeOptions(): array
    {
        // la lista de regímenes es la de la API; la clave de traducción es el régimen con el sufijo -regime
        $options = [];
        foreach (Modelo369Api::REGIMES as $regime) {
            $options[$regime] = Tools::trans($regime . '-regime');
        }
        return $options;
    }

    /**
     * Lee los filtros del formulario y calcula los datos o descarga el CSV o el TXT.
     *
     * @param mixed $response
     * @param mixed $user
     * @param mixed $permissions
     */
    public function privateCore(&$response, $user, $permissions)
    {
        parent::privateCore($response, $user, $permissions);

        $this->setTemplate('Modelo369/index');

        // el ejercicio determina la empresa y el año declarados
        $this->codejercicio = $this->request->input('codejercicio', Modelo369Lib::getDefaultExercise());

        $this->regime = $this->request->input('regime', 'oss');
        if (false === in_array($this->regime, Modelo369Api::REGIMES, true)) {
            $this->regime = 'oss';
        }

        $defaultPeriod = Modelo369Lib::getDefaultPeriod($this->regime);
        // admite también los alias de la API (1T, 3...) y descarta los periodos que el régimen no admite
        $this->periodo = Modelo369Api::screenPeriod($this->request->input('periodo'), $this->regime, $defaultPeriod);

        $action = $this->request->input('action', '');
        if ($action === 'download-csv') {
            $this->downloadCsv();
            return;
        }

        if ($action === 'download-txt') {
            $this->downloadTxt();
            return;
        }

        // Solo cargamos datos cuando el formulario ha sido enviado (POST)
        if ($this->request->method() === 'POST') {
            $this->loadData();
        }
    }

    /**
     * Escapa un campo del CSV: lo entrecomilla si contiene ';', comillas o saltos de línea.
     *
     * @param string $value valor del campo.
     *
     * @return string
     */
    protected function csvField(string $value): string
    {
        if (str_contains($value, ';') || str_contains($value, '"') || str_contains($value, "\n")) {
            return '"' . str_replace('"', '""', $value) . '"';
        }
        return $value;
    }

    /**
     * Calcula los datos y responde con el CSV (UTF-8 con BOM, separado por ';') con una fila de totales.
     */
    protected function downloadCsv(): void
    {
        $this->setTemplate(false);

        $this->loadData();

        $fileName = 'modelo_369_' . $this->codejercicio . '_' . $this->periodo . '.csv';

        // BOM UTF-8 para compatibilidad con Excel en español
        $content = "\xEF\xBB\xBF";
        $content .= implode(';', [
            Tools::trans('destination-country'),
            Tools::trans('operation-type'),
            Tools::trans('vat-rate') . ' (%)',
            Tools::trans('tax-base'),
            Tools::trans('vat-amount'),
        ]) . "\r\n";

        foreach ($this->data as $row) {
            $content .= implode(';', [
                $this->csvField($this->getCountryName($row['codpais'])),
                $this->csvField($this->getOperationType($row['kind'] ?? 'goods')),
                $this->csvField(Tools::number($row['iva'])),
                $this->csvField(Tools::number($row['baseimponible'])),
                $this->csvField(Tools::number($row['cuotaiva'])),
            ]) . "\r\n";
        }

        $content .= implode(';', [
            $this->csvField(Tools::trans('total')),
            '',
            '',
            $this->csvField(Tools::number($this->totalBase)),
            $this->csvField(Tools::number($this->totalCuota)),
        ]) . "\r\n";

        // correcciones de periodos anteriores, con el periodo original en la columna del tipo de operación
        if (false === empty($this->corrections)) {
            $content .= "\r\n" . $this->csvField(Tools::trans('model-369-corrections')) . "\r\n";
            foreach ($this->corrections as $row) {
                $content .= implode(';', [
                    $this->csvField($this->getCountryName($row['codpais'])),
                    $this->csvField($this->getCorrectionPeriod($row)),
                    '',
                    $this->csvField(Tools::number($row['baseimponible'])),
                    $this->csvField(Tools::number($row['cuotaiva'])),
                ]) . "\r\n";
            }
        }

        $content .= implode(';', [
            $this->csvField(Tools::trans('model-369-result')),
            '',
            '',
            '',
            $this->csvField(Tools::number($this->result)),
        ]) . "\r\n";

        $this->response
            ->header('Content-Type', 'text/csv; charset=UTF-8')
            ->header('Content-Disposition', 'attachment; filename="' . $fileName . '"')
            ->header('Pragma', 'no-cache')
            ->header('Expires', '0')
            ->setContent($content);
    }

    /**
     * Calcula los datos y responde con el fichero TXT de la AEAT generado por Modelo369File.
     */
    protected function downloadTxt(): void
    {
        $this->setTemplate(false);

        $this->loadData();

        $fileName = 'modelo_369_' . $this->codejercicio . '_' . $this->periodo . '.txt';

        // El fichero del modelo 369 se genera en texto plano de ancho fijo (ISO-8859-1).
        $content = Modelo369File::generate($this->codejercicio, $this->periodo, $this->regime, $this->data, $this->rawCorrections);

        $this->response
            ->header('Content-Type', 'text/plain; charset=ISO-8859-1')
            ->header('Content-Disposition', 'attachment; filename="' . $fileName . '"')
            ->header('Pragma', 'no-cache')
            ->header('Expires', '0')
            ->setContent($content);
    }

    /**
     * Calcula las ventas de la empresa del ejercicio en el periodo y sus totales.
     */
    protected function loadData(): void
    {
        $this->searched = true;

        $exercise = Modelo369Lib::getExercise((string)$this->codejercicio);
        if (null === $exercise) {
            Tools::log()->warning('accounting-exercise-not-found');
        }
        $this->company = null === $exercise ? null : Empresas::get($exercise->idempresa);
        $this->year = Modelo369Lib::getYear((string)$this->codejercicio);
        // quitamos las operaciones que el régimen no admite (bienes en el exterior, servicios en importación)
        $declaration = Modelo369Lib::getDeclaration((string)$this->codejercicio, (string)$this->periodo);
        $all = $declaration['data'];
        $this->data = Modelo369Lib::filterByRegime($all, $this->regime);
        $this->rawCorrections = $declaration['corrections'];
        $this->corrections = Modelo369Lib::groupCorrections($this->rawCorrections, $this->regime);
        $kept = count(Modelo369Lib::filterByRegime($this->rawCorrections, $this->regime));
        if (count($all) !== count($this->data) || count($this->rawCorrections) !== $kept) {
            Tools::log()->warning('model-369-excluded-by-regime', [
                '%kind%' => mb_strtolower(Tools::trans($this->regime === 'ioss' ? 'services' : 'goods')),
            ]);
        }

        $this->totalBase = 0.0;
        $this->totalCuota = 0.0;
        foreach ($this->data as $row) {
            $this->totalBase += $row['baseimponible'];
            $this->totalCuota += $row['cuotaiva'];
        }

        $this->totalCorrections = round(array_sum(array_column($this->corrections, 'cuotaiva')), 2);
        $this->result = round($this->totalCuota + $this->totalCorrections, 2);
    }
}
