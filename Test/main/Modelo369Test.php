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
use FacturaScripts\Core\Lib\ProductType;
use FacturaScripts\Dinamic\Model\Cliente;
use FacturaScripts\Dinamic\Model\Contacto;
use FacturaScripts\Dinamic\Model\FacturaCliente;
use FacturaScripts\Dinamic\Model\PagoCliente;
use FacturaScripts\Dinamic\Model\Producto;
use FacturaScripts\Dinamic\Model\ProductoImagen;
use FacturaScripts\Dinamic\Model\ReciboCliente;
use FacturaScripts\Dinamic\Model\Serie;
use FacturaScripts\Dinamic\Lib\Modelo369;
use FacturaScripts\Dinamic\Lib\Modelo369Api;
use FacturaScripts\Dinamic\Lib\Modelo369File;
use FacturaScripts\Test\Traits\DefaultSettingsTrait;
use FacturaScripts\Test\Traits\LogErrorsTrait;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * @author Esteban Sánchez Martínez <esteban@factura.city>
 */
final class Modelo369Test extends TestCase
{
    use DefaultSettingsTrait;
    use LogErrorsTrait;

    public static function setUpBeforeClass(): void
    {
        self::setDefaultSettings();
        self::installAccountingPlan();
        self::removeTaxRegularization();

        // creamos las tablas de recibos y pagos antes de guardar facturas: al guardarlas, el core genera los
        // recibos dentro de una transacción y no se pueden crear tablas dentro de ella
        new ReciboCliente();
        new PagoCliente();

        // al borrar un producto el core consulta sus imágenes dentro de una transacción
        new ProductoImagen();
    }

    public function testFilterByRegime(): void
    {
        $data = [
            ['codpais' => 'FRA', 'iva' => 20.0, 'kind' => 'services', 'baseimponible' => 100.0, 'cuotaiva' => 20.0],
            ['codpais' => 'DEU', 'iva' => 19.0, 'kind' => 'goods', 'baseimponible' => 200.0, 'cuotaiva' => 38.0],
        ];

        // la Unión admite bienes y servicios; el exterior solo servicios; importación solo bienes
        $this->assertCount(2, Modelo369::filterByRegime($data, 'oss'));
        $this->assertEquals(['FRA'], array_column(Modelo369::filterByRegime($data, 'external-oss'), 'codpais'));
        $this->assertEquals(['DEU'], array_column(Modelo369::filterByRegime($data, 'ioss'), 'codpais'));
    }

    public function testGetCountryIso(): void
    {
        $this->assertEquals('FR', Modelo369::getCountryIso('FRA'));
        $this->assertEquals('DE', Modelo369::getCountryIso('DEU'));
        $this->assertEquals('', Modelo369::getCountryIso(''));
        $this->assertEquals('', Modelo369::getCountryIso(null));
    }

    public function testGetCountryIsoUsesElForGreece(): void
    {
        // el diseño de registro de la AEAT usa "EL" para Grecia
        $this->assertEquals('EL', Modelo369::getCountryIso('GRC'));
    }

    public function testGetDataEmptyForSpanishClient(): void
    {
        $customer = new Cliente();
        $customer->cifnif = 'B' . mt_rand(1, 999999);
        $customer->nombre = 'Cliente ESP ' . mt_rand(1, 99999);
        $customer->razonsocial = 'Empresa ' . mt_rand(1, 99999);
        $this->assertTrue($customer->save());

        $invoice = new FacturaCliente();
        $invoice->setSubject($customer);
        $this->assertTrue($invoice->save());

        $linea = $invoice->getNewLine();
        $linea->descripcion = 'Servicio test';
        $linea->cantidad = 1;
        $linea->pvpunitario = 100;
        $linea->codimpuesto = 'IVA21';
        $this->assertTrue($linea->save());

        // clientes españoles no deben aparecer en el modelo 369
        $data = Modelo369::getData((string)date('Y'), 'T' . ceil(date('n') / 3));
        $found = false;
        foreach ($data as $row) {
            if ($row['codpais'] === 'ESP') {
                $found = true;
                break;
            }
        }
        $this->assertFalse($found, 'ESP no debe aparecer en el modelo 369');

        $this->assertTrue($invoice->delete());
        $this->assertTrue($customer->getDefaultAddress()->delete());
        $this->assertTrue($customer->delete());
    }

    public function testGetDataExcludesSpainAndUnitedKingdom(): void
    {
        // cliente del Reino Unido con una factura en el periodo: no es de la UE desde el 31/01/2020
        $customer = new Cliente();
        $customer->cifnif = 'GB' . mt_rand(100000000, 999999999);
        $customer->nombre = 'Cliente GB ' . mt_rand(1, 99999);
        $customer->razonsocial = 'Empresa GB ' . mt_rand(1, 99999);
        $customer->tipoidfiscal = 'VAT';
        $this->assertTrue($customer->save());

        $contact = new Contacto();
        $this->assertTrue($contact->load($customer->idcontactofact));
        $contact->codpais = 'GBR';
        $this->assertTrue($contact->save());

        $invoice = new FacturaCliente();
        $invoice->setSubject($customer);
        $this->assertTrue($invoice->save());

        $linea = $invoice->getNewLine();
        $linea->descripcion = 'Servicio digital';
        $linea->cantidad = 1;
        $linea->pvpunitario = 300;
        $linea->codimpuesto = 'IVA21';
        $this->assertTrue($linea->save());

        $lines = $invoice->getLines();
        $this->assertTrue(Calculator::calculate($invoice, $lines, true));

        $year = (string)date('Y');
        foreach (Modelo369::getData($year, 'T' . (string)ceil((int)date('n') / 3)) as $row) {
            $this->assertNotEquals('ESP', $row['codpais']);
            $this->assertNotEquals('GBR', $row['codpais']);
        }

        $this->assertTrue($invoice->delete());
        $this->assertTrue($contact->delete());
        $this->assertTrue($customer->delete());
    }

    /**
     * Fallo corregido: con bienes y servicios del mismo IVA en una factura, cada tipo se redondeaba por
     * separado y la suma podía diferir un céntimo del IVA de la factura. 0,07 € al 21 % da 0,01 € de IVA por
     * línea, pero la factura (0,14 € de base) lleva 0,03 €.
     */
    public function testGetDataGoodsAndServicesAddUpToInvoice(): void
    {
        $product = new Producto();
        $product->referencia = 'SRV369-' . mt_rand(1, 99999);
        $product->descripcion = 'Servicio 369';
        $product->tipo = ProductType::SERVICE;
        $this->assertTrue($product->save());

        $customer = new Cliente();
        $customer->cifnif = 'MT' . mt_rand(10000000, 99999999);
        $customer->nombre = 'Cliente MT ' . mt_rand(1, 99999);
        $customer->razonsocial = 'Empresa MT ' . mt_rand(1, 99999);
        $customer->tipoidfiscal = 'VAT';
        $this->assertTrue($customer->save());

        $contact = new Contacto();
        $this->assertTrue($contact->load($customer->idcontactofact));
        $contact->codpais = 'MLT';
        $this->assertTrue($contact->save());

        $invoice = new FacturaCliente();
        $invoice->setSubject($customer);
        $this->assertTrue($invoice->save());

        $goods = $invoice->getNewLine();
        $goods->descripcion = 'Bien MT';
        $goods->cantidad = 1;
        $goods->pvpunitario = 0.07;
        $goods->codimpuesto = 'IVA21';
        $this->assertTrue($goods->save());

        $service = $invoice->getNewProductLine($product->referencia);
        $service->cantidad = 1;
        $service->pvpunitario = 0.07;
        $service->codimpuesto = 'IVA21';
        $this->assertTrue($service->save());

        $lines = $invoice->getLines();
        $this->assertTrue(Calculator::calculate($invoice, $lines, true));
        $this->assertEquals(0.03, round($invoice->totaliva, 2));

        $periodo = 'T' . (string)ceil((int)date('n', strtotime($invoice->fecha)) / 3);
        $rows = array_values(array_filter(
            Modelo369::getData($invoice->codejercicio, $periodo),
            fn($row) => $row['codpais'] === 'MLT'
        ));
        $this->assertEqualsCanonicalizing(['goods', 'services'], array_column($rows, 'kind'));
        $this->assertEquals(round($invoice->neto, 2), round(array_sum(array_column($rows, 'baseimponible')), 2));
        $this->assertEquals(round($invoice->totaliva, 2), round(array_sum(array_column($rows, 'cuotaiva')), 2));

        $this->assertTrue($invoice->delete());
        $this->assertTrue($contact->delete());
        $this->assertTrue($customer->delete());
        $this->assertTrue($product->delete());
    }

    /**
     * Los importes coinciden con los subtotales del core: descuentos de factura, suplidos fuera, redondeo
     * por factura y tipo de IVA, y paso a euros con la tasa de conversión de la factura.
     */
    public function testGetDataMatchesCoreSubtotals(): void
    {
        // cliente de Luxemburgo para no mezclarse con las facturas de Francia de otros tests
        $customer = new Cliente();
        $customer->cifnif = 'LU' . mt_rand(10000000, 99999999);
        $customer->nombre = 'Cliente LU ' . mt_rand(1, 99999);
        $customer->razonsocial = 'Empresa LU ' . mt_rand(1, 99999);
        $customer->tipoidfiscal = 'VAT';
        $this->assertTrue($customer->save());

        $contact = new Contacto();
        $this->assertTrue($contact->load($customer->idcontactofact));
        $contact->codpais = 'LUX';
        $this->assertTrue($contact->save());

        $invoice = new FacturaCliente();
        $invoice->setSubject($customer);
        $invoice->dtopor1 = 10;
        $invoice->dtopor2 = 5;
        $this->assertTrue($invoice->save());

        // tres líneas con céntimos para forzar el redondeo, y un suplido que no lleva IVA
        foreach ([33.33, 33.33, 33.34] as $price) {
            $line = $invoice->getNewLine();
            $line->descripcion = 'Producto LU';
            $line->cantidad = 1;
            $line->pvpunitario = $price;
            $line->codimpuesto = 'IVA21';
            $this->assertTrue($line->save());
        }
        $suplido = $invoice->getNewLine();
        $suplido->descripcion = 'Suplido LU';
        $suplido->cantidad = 1;
        $suplido->pvpunitario = 50;
        $suplido->codimpuesto = 'IVA21';
        $suplido->suplido = true;
        $this->assertTrue($suplido->save());

        $lines = $invoice->getLines();
        $this->assertTrue(Calculator::calculate($invoice, $lines, true));

        $periodo = 'T' . (string)ceil((int)date('n', strtotime($invoice->fecha)) / 3);
        $row = $this->findRow(Modelo369::getData($invoice->codejercicio, $periodo), 'LUX');
        $this->assertNotNull($row, 'LUX debe aparecer en el modelo 369');
        $this->assertEquals('goods', $row['kind']);
        $this->assertEquals(21.0, $row['iva']);
        $this->assertEquals(round($invoice->neto, 2), $row['baseimponible'], 'base igual al neto del core, sin el suplido');
        $this->assertEquals(round($invoice->totaliva, 2), $row['cuotaiva'], 'cuota igual al IVA del core');

        // factura en otra divisa: los importes se pasan a euros con su tasa de conversión
        $neto = $invoice->neto;
        $totaliva = $invoice->totaliva;
        $invoice->tasaconv = 2;
        $this->assertTrue($invoice->save());
        $row = $this->findRow(Modelo369::getData($invoice->codejercicio, $periodo), 'LUX');
        $this->assertEquals(round($neto / 2, 2), $row['baseimponible']);
        $this->assertEquals(round($totaliva / 2, 2), $row['cuotaiva']);

        $this->assertTrue($invoice->delete());
        $this->assertTrue($contact->delete());
        $this->assertTrue($customer->delete());
    }

    public function testGetDataWithEuClient(): void
    {
        $customer = new Cliente();
        $customer->cifnif = 'FR' . mt_rand(10000000000, 99999999999);
        $customer->nombre = 'Cliente FR ' . mt_rand(1, 99999);
        $customer->razonsocial = 'Empresa FR ' . mt_rand(1, 99999);
        $customer->tipoidfiscal = 'VAT';
        $this->assertTrue($customer->save());

        // actualizar el contacto de facturación con el país francés
        $contact = new Contacto();
        $this->assertTrue($contact->load($customer->idcontactofact));
        $contact->codpais = 'FRA';
        $this->assertTrue($contact->save());

        $invoice = new FacturaCliente();
        $invoice->setSubject($customer);
        $this->assertTrue($invoice->save());

        $linea = $invoice->getNewLine();
        $linea->descripcion = 'Servicio digital';
        $linea->cantidad = 1;
        $linea->pvpunitario = 500;
        $linea->codimpuesto = 'IVA21';
        $this->assertTrue($linea->save());

        $lines = $invoice->getLines();
        $this->assertTrue(Calculator::calculate($invoice, $lines, true));

        $year = (string)date('Y');
        $month = (int)date('n');
        $quarter = 'T' . (string)ceil($month / 3);

        $data = Modelo369::getData($year, $quarter);
        $found = false;
        foreach ($data as $row) {
            if ($row['codpais'] === 'FRA' && (float)$row['iva'] === 21.0) {
                $found = true;
                $this->assertGreaterThan(0, $row['baseimponible']);
                $this->assertGreaterThan(0, $row['cuotaiva']);
                break;
            }
        }
        $this->assertTrue($found, 'FRA con IVA21 debe aparecer en el modelo 369');

        $this->assertTrue($invoice->delete());
        $this->assertTrue($contact->delete());
        $this->assertTrue($customer->delete());
    }

    public function testGetHeaderPeriod(): void
    {
        $this->assertEquals('1T', Modelo369::getHeaderPeriod('T1'));
        $this->assertEquals('4T', Modelo369::getHeaderPeriod('T4'));
        // los periodos mensuales se mantienen igual
        $this->assertEquals('01', Modelo369::getHeaderPeriod('01'));
        $this->assertEquals('12', Modelo369::getHeaderPeriod('12'));
    }

    public function testGetPeriodDatesMonthly(): void
    {
        $dates = Modelo369::getPeriodDates('2026', '01');
        $this->assertEquals('01-01-2026', $dates['from']);
        $this->assertEquals('31-01-2026', $dates['to']);

        $dates = Modelo369::getPeriodDates('2026', '06');
        $this->assertEquals('01-06-2026', $dates['from']);
        $this->assertEquals('30-06-2026', $dates['to']);
    }

    /**
     * Fallo corregido: un periodo no válido se convertía en enero en silencio.
     */
    public function testGetPeriodDatesRejectsInvalidPeriods(): void
    {
        foreach (['T5', '13', '00', '', 'ANUAL', '1T'] as $periodo) {
            $this->assertFalse(Modelo369::isValidPeriod($periodo), $periodo);
            try {
                Modelo369::getPeriodDates('2026', $periodo);
                $this->fail('Periodo aceptado: ' . $periodo);
            } catch (InvalidArgumentException $e) {
                $this->assertStringContainsString('no válido', $e->getMessage());
            }
        }

        foreach (['T1', 'T4', '01', '12'] as $periodo) {
            $this->assertTrue(Modelo369::isValidPeriod($periodo), $periodo);
        }
    }

    public function testGetPeriodDatesT1(): void
    {
        $dates = Modelo369::getPeriodDates('2026', 'T1');
        $this->assertEquals('01-01-2026', $dates['from']);
        $this->assertEquals('31-03-2026', $dates['to']);
    }

    public function testGetPeriodDatesT2(): void
    {
        $dates = Modelo369::getPeriodDates('2026', 'T2');
        $this->assertEquals('01-04-2026', $dates['from']);
        $this->assertEquals('30-06-2026', $dates['to']);
    }

    public function testGetPeriodDatesT3(): void
    {
        $dates = Modelo369::getPeriodDates('2026', 'T3');
        $this->assertEquals('01-07-2026', $dates['from']);
        $this->assertEquals('30-09-2026', $dates['to']);
    }

    public function testGetPeriodDatesT4(): void
    {
        $dates = Modelo369::getPeriodDates('2026', 'T4');
        $this->assertEquals('01-10-2026', $dates['from']);
        $this->assertEquals('31-12-2026', $dates['to']);
    }

    public function testGetPeriodNumber(): void
    {
        $this->assertEquals('01', Modelo369::getPeriodNumber('T1'));
        $this->assertEquals('04', Modelo369::getPeriodNumber('T4'));
        $this->assertEquals('06', Modelo369::getPeriodNumber('06'));
    }

    public function testGetPeriodOptionsIoss(): void
    {
        $options = Modelo369::getPeriodOptions('ioss');
        $this->assertArrayHasKey('01', $options);
        $this->assertArrayHasKey('12', $options);
        $this->assertCount(12, $options);
    }

    public function testGetPeriodOptionsOss(): void
    {
        $options = Modelo369::getPeriodOptions('oss');
        $this->assertArrayHasKey('T1', $options);
        $this->assertArrayHasKey('T2', $options);
        $this->assertArrayHasKey('T3', $options);
        $this->assertArrayHasKey('T4', $options);
        $this->assertCount(4, $options);
    }

    public function testGetPeriodType(): void
    {
        $this->assertEquals('T', Modelo369::getPeriodType('oss'));
        $this->assertEquals('T', Modelo369::getPeriodType('external-oss'));
        $this->assertEquals('M', Modelo369::getPeriodType('ioss'));
    }

    public function testGetRegimeCode(): void
    {
        $this->assertEquals('MOSS', Modelo369::getRegimeCode('oss'));
        $this->assertEquals('VOES', Modelo369::getRegimeCode('external-oss'));
        $this->assertEquals('IMPO', Modelo369::getRegimeCode('ioss'));
    }

    /**
     * Una rectificativa de una factura de un periodo anterior no resta en el periodo actual: es una
     * corrección de la cuota del periodo de la factura original, en la página T36908 del fichero.
     */
    public function testRefundOfPreviousPeriodIsCorrection(): void
    {
        // serie propia: las facturas de una serie deben ir en orden de fecha
        $serie = new Serie();
        $serie->codserie = 'Q' . mt_rand(100, 999);
        $serie->descripcion = 'Serie 369';
        $this->assertTrue($serie->save());

        $customer = new Cliente();
        $customer->cifnif = 'SI' . mt_rand(10000000, 99999999);
        $customer->nombre = 'Cliente SI ' . mt_rand(1, 99999);
        $customer->razonsocial = 'Empresa SI ' . mt_rand(1, 99999);
        $customer->tipoidfiscal = 'VAT';
        $this->assertTrue($customer->save());

        $contact = new Contacto();
        $this->assertTrue($contact->load($customer->idcontactofact));
        $contact->codpais = 'SVN';
        $this->assertTrue($contact->save());

        // factura original: último día del trimestre anterior
        $quarter = (int)ceil((int)date('n') / 3);
        $quarterStart = sprintf('%04d-%02d-01', (int)date('Y'), ($quarter - 1) * 3 + 1);
        $originalDate = strtotime($quarterStart . ' -1 day');
        $original = $this->createInvoice($customer, $serie->codserie, date('d-m-Y', $originalDate), 100);

        // rectificativa de hoy
        $refund = $this->createInvoice($customer, $serie->codserie, date('d-m-Y'), -100, $original);

        $declaration = Modelo369::getDeclaration($refund->codejercicio, 'T' . $quarter);
        $this->assertNull($this->findRow($declaration['data'], 'SVN'), 'la rectificativa no resta en el periodo');

        $correction = $this->findRow($declaration['corrections'], 'SVN');
        $this->assertNotNull($correction, 'la rectificativa es una corrección');
        $this->assertEquals((int)date('Y', $originalDate), $correction['ejercicio']);
        $this->assertEquals((int)date('n', $originalDate), $correction['mes']);
        $this->assertEquals(round($refund->neto, 2), $correction['baseimponible']);
        $this->assertEquals(round($refund->totaliva, 2), $correction['cuotaiva']);

        // agrupada por el trimestre de la factura original
        $originalQuarter = 'T' . (int)ceil((int)date('n', $originalDate) / 3);
        $grouped = Modelo369::groupCorrections([$correction], 'oss');
        $this->assertEquals($originalQuarter, $grouped[0]['periodo']);

        // página de correcciones: país, ejercicio, tipo de periodo, periodo y cuota negativa con signo
        $txt = Modelo369File::generate($refund->codejercicio, 'T' . $quarter, 'oss', [], [$correction]);
        $this->assertEquals(11819, strlen($txt));
        $expected = '<T36908> SI' . date('Y', $originalDate) . 'T' . Modelo369::getPeriodNumber($originalQuarter)
            . '-' . str_pad((string)(int)round(abs($refund->totaliva) * 100), 16, '0', STR_PAD_LEFT);
        $this->assertStringContainsString($expected, $txt);

        // la API devuelve la corrección y la suma al resultado
        $api = Modelo369Api::build(['codejercicio' => $refund->codejercicio, 'periodo' => 'T' . $quarter]);
        $this->assertEquals(200, $api['code']);
        $apiCorrection = $this->findRow($api['body']['detalle']['correcciones'], 'SVN');
        $this->assertNotNull($apiCorrection);
        $this->assertEquals($originalQuarter, $apiCorrection['periodo']);
        $this->assertEquals(
            round($api['body']['resumen']['cuota_total'] + $api['body']['resumen']['cuota_correcciones'], 2),
            $api['body']['resultado']
        );
        $this->assertStringContainsString('rectificativas', implode(' ', $api['body']['avisos']));

        $this->assertTrue($refund->delete());
        $this->assertTrue($original->delete());
        $this->assertTrue($contact->delete());
        $this->assertTrue($customer->delete());
        $this->assertTrue($serie->delete());
    }

    public function testTxtExternalOssEmptyHasFixedLength(): void
    {
        // Exterior sin datos: cabecera (346) + T36900 (110) + T36901 (1422)
        // + T36902 (763) + T36903 (2947)
        $txt = Modelo369File::generate('2026', 'T1', 'external-oss', []);
        $this->assertEquals(5588, strlen($txt));
        $this->assertStringContainsString('<T36901>', $txt);
        $this->assertStringContainsString('</T36903>', $txt);
    }

    /**
     * Fallo corregido: en el régimen exterior los bienes acababan en la página de servicios T36901.
     */
    public function testTxtExternalOssExcludesGoods(): void
    {
        $data = [
            ['codpais' => 'FRA', 'iva' => 20.0, 'kind' => 'services', 'baseimponible' => 100.0, 'cuotaiva' => 20.0],
            ['codpais' => 'DEU', 'iva' => 19.0, 'kind' => 'goods', 'baseimponible' => 200.0, 'cuotaiva' => 38.0],
        ];

        $txt = Modelo369File::generate('2026', 'T1', 'external-oss', $data);
        $this->assertEquals(5588, strlen($txt));
        $this->assertStringContainsString('FR02000', $txt);
        $this->assertStringNotContainsString('DE01900', $txt);

        // solo bienes en el exterior: la declaración es sin actividad, igual que sin datos
        $goodsOnly = Modelo369File::generate('2026', 'T1', 'external-oss', [$data[1]]);
        $this->assertEquals(Modelo369File::generate('2026', 'T1', 'external-oss', []), $goodsOnly);
    }

    public function testTxtIossEmptyHasFixedLength(): void
    {
        // Importación sin datos: cabecera (346) + T36900 (110) + T36910 (1454)
        // + T36911 (763) + T36912 (2947)
        $txt = Modelo369File::generate('2026', '06', 'ioss', []);
        $this->assertEquals(5620, strlen($txt));
        $this->assertStringContainsString('<T36910>', $txt);
        $this->assertStringContainsString('</T36912>', $txt);
    }

    public function testTxtOssEmptyHasFixedLength(): void
    {
        // OSS sin datos: cabecera (328+18) + T36900 (110) + T36904 (1423)
        // + T36906 (1687) + T36907 (1687) + T36908 (763) + T36909 (5803)
        $txt = Modelo369File::generate('2026', 'T1', 'oss', []);
        $this->assertEquals(11819, strlen($txt));
        $this->assertStringStartsWith('<T3690', $txt);
        $this->assertStringEndsWith('0000>', $txt);
        $this->assertStringContainsString('<T36900>', $txt);
        $this->assertStringContainsString('</T36900>', $txt);
        $this->assertStringContainsString('<T36904>', $txt);
        $this->assertStringContainsString('</T36904>', $txt);
        // periodo de cabecera convertido a "1T"
        $this->assertStringContainsString('<T369020261T0000>', $txt);
    }

    public function testTxtOssWithGoodsAndServices(): void
    {
        $data = [
            ['codpais' => 'FRA', 'iva' => 21.0, 'kind' => 'services', 'baseimponible' => 2800.20, 'cuotaiva' => 588.04],
            ['codpais' => 'DEU', 'iva' => 19.0, 'kind' => 'goods', 'baseimponible' => 1000.00, 'cuotaiva' => 190.00],
        ];

        $txt = Modelo369File::generate('2026', 'T1', 'oss', $data);

        // se añade la página T36905 (entregas de bienes), longitud total +1211
        $this->assertEquals(13030, strlen($txt));
        $this->assertStringContainsString('<T36905>', $txt);
        $this->assertStringContainsString('MOSS', $txt);

        // base imponible 2.800,20 € -> 17 posiciones sin separador
        $this->assertStringContainsString('00000000000280020', $txt);
        // tipo de IVA 21,00 % -> 5 posiciones
        $this->assertStringContainsString('02100', $txt);
        // códigos de país en formato ISO alfa-2
        $this->assertStringContainsString('FR', $txt);
        $this->assertStringContainsString('DE', $txt);
    }

    /**
     * Crea una factura de una línea al 21 % con la fecha y la serie indicadas y, si se indica, como
     * rectificativa de otra.
     *
     * @param Cliente             $customer cliente.
     * @param string              $codserie serie.
     * @param string              $date     fecha (d-m-Y).
     * @param float               $amount   importe de la línea (negativo en una rectificativa).
     * @param FacturaCliente|null $original factura rectificada.
     *
     * @return FacturaCliente
     */
    private function createInvoice(Cliente $customer, string $codserie, string $date, float $amount, ?FacturaCliente $original = null): FacturaCliente
    {
        $invoice = new FacturaCliente();
        $invoice->setSubject($customer);
        $invoice->codserie = $codserie;
        $this->assertTrue($invoice->setDate($date, $invoice->hora));
        if (null !== $original) {
            $invoice->codigorect = $original->codigo;
            $invoice->idfacturarect = $original->idfactura;
        }
        $this->assertTrue($invoice->save(), 'cant-save-invoice-' . $date);

        $line = $invoice->getNewLine();
        $line->descripcion = 'Producto SI';
        $line->cantidad = $amount < 0 ? -1 : 1;
        $line->pvpunitario = abs($amount);
        $line->codimpuesto = 'IVA21';
        $this->assertTrue($line->save());

        $lines = $invoice->getLines();
        $this->assertTrue(Calculator::calculate($invoice, $lines, true));

        return $invoice;
    }

    /**
     * Busca la fila de un país en los datos del modelo.
     *
     * @param array  $data    filas de Modelo369::getData().
     * @param string $codpais código del país.
     *
     * @return array|null
     */
    private function findRow(array $data, string $codpais): ?array
    {
        foreach ($data as $row) {
            if ($row['codpais'] === $codpais) {
                return $row;
            }
        }

        return null;
    }

    protected function tearDown(): void
    {
        $this->logErrors();
    }
}
