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

use FacturaScripts\Core\Response;
use FacturaScripts\Core\Template\ApiController;
use FacturaScripts\Dinamic\Lib\Modelo369Api;

/**
 * Endpoint de solo lectura de la API con los datos del Modelo 369: GET /api/3/modelo369.
 *
 * Devuelve las ventas a consumidores finales de otros países de la UE agrupadas por país, tipo de IVA
 * y tipo de operación, con los mismos importes que la pantalla del plugin. No genera ficheros ni
 * modifica ningún registro.
 *
 * Parámetros (query string): codejercicio, idempresa, anio, periodo (T1-T4 o 01-12) y regimen
 * (oss|external-oss|ioss). Ver Lib/Modelo369Api.
 *
 * @author Daniel Fernández Giménez <contacto@danielfg.es>
 */
class ApiModelo369 extends ApiController
{
    /** Parámetros de la query string que acepta el endpoint. */
    private const PARAMS = ['codejercicio', 'idempresa', 'anio', 'periodo', 'regimen'];

    /**
     * Valida el método, lee los parámetros y devuelve los datos del modelo. La respuesta incluye siempre el
     * detalle por país, tipo de IVA y tipo de operación, así que no hay parámetro 'detalle'.
     */
    protected function runResource(): void
    {
        if ($this->request->method() !== 'GET') {
            $this->response
                ->setHttpCode(Response::HTTP_METHOD_NOT_ALLOWED)
                ->json(['status' => 'error', 'message' => 'method-not-allowed']);
            return;
        }

        $params = [];
        foreach (self::PARAMS as $key) {
            $params[$key] = $this->request->query($key);
        }

        $result = Modelo369Api::build($params);
        $this->response
            ->setHttpCode($result['code'])
            ->json($result['body']);
    }
}
