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
    /** @var string */
    public $codejercicio;

    /**
     * Empresa declarante: la del ejercicio seleccionado.
     *
     * @var Empresa|null
     */
    public $company;

    /** @var array */
    public $data = [];

    /** @var string */
    public $periodo;

    /** @var string */
    public $regime = 'oss';

    /** @var bool */
    public $searched = false;

    /** @var float */
    public $totalBase = 0.0;

    /** @var float */
    public $totalCuota = 0.0;

    /**
     * Año declarado: el de la fecha de inicio del ejercicio seleccionado.
     *
     * @var int
     */
    public $year = 0;

    public function getCompanies(): array
    {
        return Empresas::all();
    }

    public function getCountryName(string $codpais): string
    {
        $pais = Paises::get($codpais);
        return $pais->nombre ?? $codpais;
    }

    public function getOperationType(string $kind): string
    {
        return $kind === 'services' ? Tools::trans('services') : Tools::trans('goods');
    }

    public function getPageData(): array
    {
        $data = parent::getPageData();
        $data['menu'] = 'reports';
        $data['submenu'] = 'tax-models';
        $data['title'] = 'model-369';
        $data['icon'] = 'fa-solid fa-globe';
        return $data;
    }

    public function getPeriodOptions(): array
    {
        return Modelo369Lib::getPeriodOptions($this->regime);
    }

    public function getRegimeOptions(): array
    {
        return [
            'oss' => Tools::trans('oss-regime'),
            'external-oss' => Tools::trans('external-oss-regime'),
            'ioss' => Tools::trans('ioss-regime'),
        ];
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
        if (false === in_array($this->regime, ['oss', 'external-oss', 'ioss'], true)) {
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

    protected function csvField(string $value): string
    {
        if (str_contains($value, ';') || str_contains($value, '"') || str_contains($value, "\n")) {
            return '"' . str_replace('"', '""', $value) . '"';
        }
        return $value;
    }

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

        $this->response
            ->header('Content-Type', 'text/csv; charset=UTF-8')
            ->header('Content-Disposition', 'attachment; filename="' . $fileName . '"')
            ->header('Pragma', 'no-cache')
            ->header('Expires', '0')
            ->setContent($content);
    }

    protected function downloadTxt(): void
    {
        $this->setTemplate(false);

        $this->loadData();

        $fileName = 'modelo_369_' . $this->codejercicio . '_' . $this->periodo . '.txt';

        // El fichero del modelo 369 se genera en texto plano de ancho fijo (ISO-8859-1).
        $content = Modelo369File::generate($this->codejercicio, $this->periodo, $this->regime, $this->data);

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
        $this->data = Modelo369Lib::getData((string)$this->codejercicio, (string)$this->periodo);

        $this->totalBase = 0.0;
        $this->totalCuota = 0.0;
        foreach ($this->data as $row) {
            $this->totalBase += $row['baseimponible'];
            $this->totalCuota += $row['cuotaiva'];
        }
    }
}
