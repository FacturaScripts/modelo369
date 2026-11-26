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

namespace FacturaScripts\Test\Plugins;

use FacturaScripts\Core\Lib\Calculator;
use FacturaScripts\Dinamic\Lib\Modelo369;
use FacturaScripts\Dinamic\Lib\Modelo369Api;
use FacturaScripts\Dinamic\Lib\Modelo369File;
use FacturaScripts\Dinamic\Model\Almacen;
use FacturaScripts\Dinamic\Model\Cliente;
use FacturaScripts\Dinamic\Model\Contacto;
use FacturaScripts\Dinamic\Model\Ejercicio;
use FacturaScripts\Dinamic\Model\Empresa;
use FacturaScripts\Dinamic\Model\FacturaCliente;
use FacturaScripts\Dinamic\Model\PagoCliente;
use FacturaScripts\Dinamic\Model\ReciboCliente;
use FacturaScripts\Test\Traits\DefaultSettingsTrait;
use FacturaScripts\Test\Traits\LogErrorsTrait;
use PHPUnit\Framework\TestCase;

/**
 * Pruebas del endpoint de la API del Modelo 369 (Lib/Modelo369Api) y del cálculo por empresa (Lib/Modelo369).
 *
 * @author Daniel Fernández Giménez <contacto@danielfg.es>
 */
final class Modelo369ApiTest extends TestCase
{
    use DefaultSettingsTrait;
    use LogErrorsTrait;

    /**
     * Prepara la configuración por defecto y las tablas de recibos y pagos.
     */
    public static function setUpBeforeClass(): void
    {
        self::setDefaultSettings();
        self::installAccountingPlan();
        self::removeTaxRegularization();

        // creamos las tablas de recibos y pagos antes de guardar facturas: al guardarlas, el core genera los
        // recibos dentro de una transacción y no se pueden crear tablas dentro de ella
        new ReciboCliente();
        new PagoCliente();
    }

    /**
     * Comprueba los errores de empresa, ejercicio y régimen.
     */
    public function testErrors(): void
    {
        $result = Modelo369Api::build(['codejercicio' => 'ZZZZ', 'periodo' => 'T1']);
        $this->assertEquals(404, $result['code']);
        $this->assertEquals('exercise-not-found', $result['body']['message']);

        $result = Modelo369Api::build(['idempresa' => '999999', 'periodo' => 'T1']);
        $this->assertEquals(404, $result['code']);
        $this->assertEquals('company-not-found', $result['body']['message']);

        $result = Modelo369Api::build(['anio' => '1901', 'periodo' => 'T1']);
        $this->assertEquals(404, $result['code']);
        $this->assertEquals('exercise-not-found', $result['body']['message']);

        $result = Modelo369Api::build(['periodo' => 'T1', 'regimen' => 'otro']);
        $this->assertEquals(400, $result['code']);
        $this->assertEquals('invalid-parameter', $result['body']['message']);
        $this->assertEquals('regimen', $result['body']['parameter']);
    }

    /**
     * Comprueba los periodos de cada régimen: trimestres en OSS y exterior, meses en IOSS.
     */
    public function testPeriods(): void
    {
        // periodo de la pantalla: alias de la API admitidos y el de por defecto si el régimen no lo admite
        $this->assertEquals('T1', Modelo369Api::screenPeriod('1T', 'oss', 'T4'));
        $this->assertEquals('T2', Modelo369Api::screenPeriod('t2', 'external-oss', 'T4'));
        $this->assertEquals('T4', Modelo369Api::screenPeriod('01', 'oss', 'T4'));
        $this->assertEquals('T4', Modelo369Api::screenPeriod(null, 'oss', 'T4'));
        $this->assertEquals('03', Modelo369Api::screenPeriod('3', 'ioss', '11'));
        $this->assertEquals('11', Modelo369Api::screenPeriod('T1', 'ioss', '11'));

        $result = Modelo369Api::build([]);
        $this->assertEquals(400, $result['code']);
        $this->assertEquals('missing-period', $result['body']['message']);
        $this->assertEquals(['T1', 'T2', 'T3', 'T4'], $result['body']['allowed']);

        foreach (['oss', 'external-oss'] as $regimen) {
            $result = Modelo369Api::build(['periodo' => '05', 'regimen' => $regimen]);
            $this->assertEquals(400, $result['code'], $regimen);
            $this->assertEquals('invalid-period', $result['body']['message'], $regimen);
        }

        $result = Modelo369Api::build(['periodo' => 'T2', 'regimen' => 'ioss']);
        $this->assertEquals(400, $result['code']);
        $this->assertEquals('invalid-period', $result['body']['message']);
        $this->assertCount(12, $result['body']['allowed']);

        // el 369 no tiene periodo anual: ni ANUAL ni sus alias se convierten en un periodo
        foreach (['ANUAL', 'annual', 'Y', 'A', '0A'] as $periodo) {
            $this->assertEquals(strtoupper($periodo), Modelo369Api::normalizePeriod($periodo));
            $result = Modelo369Api::build(['periodo' => $periodo]);
            $this->assertEquals(400, $result['code'], $periodo);
            $this->assertEquals('invalid-period', $result['body']['message'], $periodo);
        }

        // periodos válidos con sus alias, sobre el ejercicio de una factura de hoy
        [$customer, $contact, $invoice] = $this->createEuInvoice(100);
        $year = date('Y', strtotime($invoice->fecha));

        $result = Modelo369Api::build(['codejercicio' => $invoice->codejercicio, 'periodo' => '2t']);
        $this->assertEquals(200, $result['code']);
        $this->assertEquals('T2', $result['body']['periodo']);
        $this->assertEquals($year . '-04-01', $result['body']['fechainicio']);
        $this->assertEquals($year . '-06-30', $result['body']['fechafin']);

        $result = Modelo369Api::build(['codejercicio' => $invoice->codejercicio, 'periodo' => '2', 'regimen' => 'IOSS']);
        $this->assertEquals(200, $result['code']);
        $this->assertEquals('02', $result['body']['periodo']);
        $this->assertEquals('ioss', $result['body']['parametros']['regimen']);
        $this->assertEquals($year . '-02-01', $result['body']['fechainicio']);

        $this->deleteEuInvoice($customer, $contact, $invoice);
    }

    /**
     * Fallo corregido: el régimen exterior declaraba también los bienes. La venta de la factura de prueba
     * es un bien (no tiene producto de tipo servicio): sale en la Unión pero no en el exterior, con aviso.
     */
    public function testRegimeFiltersOperationType(): void
    {
        [$customer, $contact, $invoice] = $this->createEuInvoice(250);
        $params = ['codejercicio' => $invoice->codejercicio, 'periodo' => $this->currentQuarter()];

        $oss = Modelo369Api::build($params + ['regimen' => 'oss']);
        $this->assertEquals(200, $oss['code']);
        $this->assertContains('bienes', array_column($oss['body']['detalle']['lineas'], 'tipo'));

        $external = Modelo369Api::build($params + ['regimen' => 'external-oss']);
        $this->assertEquals(200, $external['code']);
        $this->assertNotContains('bienes', array_column($external['body']['detalle']['lineas'], 'tipo'));
        // el exterior declara lo mismo que la Unión menos los bienes
        $goods = 0.0;
        foreach ($oss['body']['detalle']['lineas'] as $line) {
            $goods += $line['tipo'] === 'bienes' ? $line['baseimponible'] : 0.0;
        }
        $this->assertEquals(round($oss['body']['resumen']['base_total'] - $goods, 2), $external['body']['resumen']['base_total']);
        $warnings = implode(' ', $external['body']['avisos']);
        $this->assertStringContainsString('son bienes y este régimen no los admite', $warnings);

        $this->deleteEuInvoice($customer, $contact, $invoice);
    }

    /**
     * Comprueba la respuesta con una venta a un cliente francés del trimestre actual.
     */
    public function testResponseWithSale(): void
    {
        [$customer, $contact, $invoice] = $this->createEuInvoice(500);

        $result = Modelo369Api::build(['codejercicio' => $invoice->codejercicio, 'periodo' => $this->currentQuarter()]);
        $this->assertEquals(200, $result['code']);

        $body = $result['body'];
        $this->assertEquals('369', $body['modelo']);
        $this->assertArrayNotHasKey('modelo_anual', $body);
        $this->assertEquals(['regimen' => 'oss'], $body['parametros']);
        $this->assertEquals((int)$invoice->idempresa, $body['empresa']['idempresa']);
        $this->assertEquals($body['resumen']['cuota_total'], $body['resultado']);
        $this->assertNotEmpty($body['avisos']);

        $line = null;
        foreach ($body['detalle']['lineas'] as $row) {
            if ($row['codpais'] === 'FRA' && $row['iva'] === 21.0) {
                $line = $row;
            }
        }
        $this->assertNotNull($line, 'FRA con IVA 21 debe aparecer en el detalle');
        $this->assertEquals(['codpais', 'nombre_pais', 'iva', 'tipo', 'baseimponible', 'cuotaiva'], array_keys($line));
        $this->assertEquals('bienes', $line['tipo']);
        $this->assertGreaterThanOrEqual(500.0, $line['baseimponible']);

        // totales coherentes con el detalle
        $this->assertEquals(round(array_sum(array_column($body['detalle']['lineas'], 'baseimponible')), 2), $body['resumen']['base_total']);
        $this->assertEquals(round(array_sum(array_column($body['detalle']['lineas'], 'cuotaiva')), 2), $body['resumen']['cuota_total']);
        $this->assertEquals(
            $body['resumen']['base_total'],
            round(array_sum(array_column($body['resumen']['por_pais'], 'baseimponible')), 2)
        );

        $this->deleteEuInvoice($customer, $contact, $invoice);
    }

    /**
     * Fallo corregido: el 369 sumaba las facturas de todas las empresas y tomaba el código del ejercicio
     * como año. Con dos empresas con facturas en el mismo año, cada una solo ve las suyas, y el año del
     * ejercicio de la segunda empresa (con código 00AA) se obtiene de su fecha de inicio.
     */
    public function testTwoCompaniesSameYear(): void
    {
        $periodo = $this->currentQuarter();

        // factura de la empresa predeterminada
        [$customer1, $contact1, $invoice1] = $this->createEuInvoice(500);
        $before = Modelo369::getData($invoice1->codejercicio, $periodo);

        // segunda empresa con una factura en la misma fecha
        $company2 = new Empresa();
        $company2->nombre = 'Company 369 ' . mt_rand(1, 9999);
        $company2->nombrecorto = 'C369-' . mt_rand(1, 9999);
        $this->assertTrue($company2->save(), 'company-cant-save');
        $warehouse = new Almacen();
        $this->assertTrue($warehouse->loadWhereEq('idempresa', $company2->idempresa), 'warehouse-not-found');
        [$customer2, $contact2, $invoice2] = $this->createEuInvoice(700, $warehouse->codalmacen);
        $this->assertEquals($company2->idempresa, $invoice2->idempresa);
        $this->assertNotEquals($invoice1->codejercicio, $invoice2->codejercicio);

        // la primera empresa no ve la factura de la segunda
        $this->assertEquals($before, Modelo369::getData($invoice1->codejercicio, $periodo));

        // la segunda empresa solo ve su factura, y su ejercicio se interpreta con su año
        $year = (int)date('Y', strtotime($invoice2->fecha));
        $this->assertEquals($year, Modelo369::getYear($invoice2->codejercicio));
        $data2 = Modelo369::getData($invoice2->codejercicio, $periodo);
        $this->assertCount(1, $data2);
        $this->assertEquals('FRA', $data2[0]['codpais']);
        $this->assertEquals(700.0, $data2[0]['baseimponible']);

        // por la API, por empresa y año
        $result2 = Modelo369Api::build(['idempresa' => (string)$company2->idempresa, 'anio' => (string)$year, 'periodo' => $periodo]);
        $this->assertEquals(200, $result2['code']);
        $this->assertEquals($invoice2->codejercicio, $result2['body']['ejercicio']['codejercicio']);
        $this->assertEquals(700.0, $result2['body']['resumen']['base_total']);
        $this->assertEquals(147.0, $result2['body']['resultado']);

        // el TXT lleva el año del ejercicio, no su código
        $txt = Modelo369File::generate($invoice2->codejercicio, 'T1', 'oss', []);
        $this->assertStringStartsWith('<T3690' . $year . '1T0000>', $txt);

        // limpiamos
        $this->deleteEuInvoice($customer2, $contact2, $invoice2);
        $this->deleteEuInvoice($customer1, $contact1, $invoice1);
        $exercise2 = new Ejercicio();
        if ($exercise2->load($invoice2->codejercicio)) {
            $this->assertTrue($exercise2->delete(), 'exercise-cant-delete');
        }
        $this->assertTrue($company2->delete(), 'company-cant-delete');
    }

    /**
     * Crea un cliente francés y una factura de hoy con una línea con IVA del 21 %.
     *
     * @param float  $amount     precio unitario de la línea.
     * @param string $codalmacen almacén (y por tanto empresa) de la factura; vacío para el predeterminado.
     *
     * @return array [Cliente, Contacto, FacturaCliente]
     */
    private function createEuInvoice(float $amount, string $codalmacen = ''): array
    {
        $customer = new Cliente();
        $customer->cifnif = 'FR' . mt_rand(10000000000, 99999999999);
        $customer->nombre = 'Cliente 369 ' . mt_rand(1, 99999);
        $customer->razonsocial = 'SARL 369 ' . mt_rand(1, 99999);
        $customer->tipoidfiscal = 'VAT';
        $this->assertTrue($customer->save(), 'cant-create-customer');

        $contact = new Contacto();
        $this->assertTrue($contact->load($customer->idcontactofact), 'cant-load-contact');
        $contact->codpais = 'FRA';
        $this->assertTrue($contact->save(), 'cant-save-contact');

        $invoice = new FacturaCliente();
        $invoice->setSubject($customer);
        if ($codalmacen) {
            $invoice->codalmacen = $codalmacen;
            $this->assertTrue($invoice->setDate(date('d-m-Y'), $invoice->hora), 'cant-set-date');
        }
        $this->assertTrue($invoice->save(), 'cant-create-invoice');

        $line = $invoice->getNewLine();
        $line->descripcion = 'Test 369';
        $line->cantidad = 1;
        $line->pvpunitario = $amount;
        $line->codimpuesto = 'IVA21';
        $this->assertTrue($line->save(), 'cant-create-line');

        $lines = $invoice->getLines();
        $this->assertTrue(Calculator::calculate($invoice, $lines, true), 'cant-calculate-invoice');

        return [$customer, $contact, $invoice];
    }

    /**
     * Devuelve el trimestre actual en formato T1-T4.
     *
     * @return string
     */
    private function currentQuarter(): string
    {
        return 'T' . (int)ceil((int)date('n') / 3);
    }

    /**
     * Elimina la factura, el contacto y el cliente creados por createEuInvoice().
     *
     * @param Cliente        $customer cliente.
     * @param Contacto       $contact  contacto de facturación.
     * @param FacturaCliente $invoice  factura.
     */
    private function deleteEuInvoice(Cliente $customer, Contacto $contact, FacturaCliente $invoice): void
    {
        $this->assertTrue($invoice->delete(), 'cant-delete-invoice');
        $this->assertTrue($contact->delete(), 'cant-delete-contact');
        $this->assertTrue($customer->delete(), 'cant-delete-customer');
    }

    protected function tearDown(): void
    {
        $this->logErrors();
    }
}
