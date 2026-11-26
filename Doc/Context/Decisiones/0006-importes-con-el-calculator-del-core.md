# 0006: Importes con el Calculator del core

- Estado: vigente

## Contexto

`getData()` sumaba en una SQL `pvptotal` con los descuentos de la factura y calculaba la cuota como base por tipo de IVA. No coincidía con los totales que guarda el core en tres casos:

- **Suplidos**: entraban en la base aunque el core no les aplica IVA.
- **Redondeo**: el core redondea la base y la cuota por factura y tipo de IVA; la SQL sumaba sin redondear y redondeaba al final, con diferencias de céntimos.
- **Divisa**: las facturas en otra divisa se sumaban en su divisa, no en euros.

Tampoco tenía en cuenta el método de cálculo del IVA con precio ajustado ni los mods del Calculator.

## Decisión

La SQL solo elige las líneas (país del cliente de la UE, con IVA, sin suplidos) y su tipo de operación. Para cada factura, `Calculator::getSubtotals()` calcula los subtotales de sus líneas de cada tipo de operación, y se suman `neto` y `totaliva` de cada tipo de IVA divididos por `tasaconv`. Las facturas y sus líneas se cargan en bloques de 500 (`CHUNK_SIZE`).

## Consecuencias

- Base y cuota coinciden con el `neto` y el `totaliva` de cada factura (test `testGetDataMatchesCoreSubtotals`).
- Cada factura del periodo se carga como modelo: más lento que una sola SQL, pero aceptable para un trimestre o un mes.
- Si una factura mezcla bienes y servicios con el mismo IVA, cada tipo se calcula por separado y la diferencia de redondeo con el total de la factura (normalmente un céntimo) se suma al tipo con más base. Así bienes más servicios dan exactamente la base y el IVA de la factura (test `testGetDataGoodsAndServicesAddUpToInvoice`). El paso a euros se hace una vez sobre el total de la factura.
