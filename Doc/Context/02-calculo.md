# Cálculo de las ventas

`Lib/Modelo369::getData($codejercicio, $periodo)` devuelve las filas `codpais`, `iva`, `kind` (`goods` o `services`), `baseimponible` y `cuotaiva` de las ventas a clientes de otros países de la UE. `filterByRegime($data, $regime)` quita después las operaciones que el régimen no admite.

## Cómo es hoy

Dos pasos: una SQL elige las líneas que entran en el 369 (`getSelectedLines()`) y, para cada factura, el core calcula sus subtotales por tipo de IVA (`addInvoice()` con `Calculator::getSubtotals()`), que se suman por país, tipo de IVA y tipo de operación. Las rectificativas de facturas de periodos anteriores van aparte, como correcciones (`getDeclaration()`).

- **Empresa**: la del ejercicio (`f.idempresa = ejercicio.idempresa`). Sin ejercicio, devuelve vacío.
- **Año**: el de la fecha de inicio del ejercicio (`getYear()`). Si el ejercicio no existe, se interpreta el código como año.
- **Periodo**: `T1`-`T4` o `01`-`12` (`getPeriodDates()`), por la fecha de la factura. Cualquier otro valor lanza `InvalidArgumentException` (`isValidPeriod()`); la pantalla y la API lo validan antes.
- **País**: el país fiscal del cliente, `contactos.codpais` del contacto de facturación (`clientes.idcontactofact`). No se usa `facturascli.codpais`.
- **Países**: los de la UE según el core (`Paises::miembroUE`), sin España (`ESP`). Reino Unido queda fuera porque el core no lo marca como miembro.
- **Líneas**: solo `l.iva > 0` y que no sean suplidos.
- **Bienes o servicios**: según `productos.tipo` (`ProductType::SERVICE` = servicios; el resto, y las líneas sin producto, bienes). Las líneas de cada factura se separan por tipo y se calculan por separado.
- **Importes**: los `neto` y `totaliva` de cada tipo de IVA que devuelve `Calculator::getSubtotals()`: descuentos de línea y de factura (`dtopor1`, `dtopor2`), método de cálculo del IVA configurado (`taxcalculationmethod`) y mods del Calculator. Se redondean por factura y tipo de IVA, como los totales de la factura, y se pasan a euros dividiendo por `tasaconv`. Si una factura mezcla bienes y servicios con el mismo IVA, la diferencia de redondeo entre calcularlos por separado y juntos va al tipo con más base, para que sumen exactamente el IVA de la factura (`getInvoiceAmounts()`).
- **Régimen**: `getData()` no filtra; `filterByRegime()` deja solo servicios en `external-oss` y solo bienes en `ioss` (`getRegimeKind()`). La pantalla, el CSV, el TXT y la API aplican el filtro y avisan de lo quitado.

### Regímenes

| Régimen | Periodos | Operaciones | Código en el fichero | Tipo de periodo |
|---|---|---|---|---|
| `oss` (Unión) | `T1`-`T4` | bienes y servicios | `MOSS` | `T` |
| `external-oss` (Exterior) | `T1`-`T4` | solo servicios | `VOES` | `T` |
| `ioss` (Importación) | `01`-`12` | solo bienes | `IMPO` | `M` |

La lista de regímenes está una sola vez, en `Modelo369Api::REGIMES`; el controlador la usa para el selector (clave de traducción `<régimen>-regime`) y para validar.

### Código de país del fichero

`getCountryIso()` convierte el `codpais` alfa-3 en el prefijo de NIF-IVA con `Vies::vatPrefix()`: coincide con el ISO alfa-2 salvo Grecia, que es `EL` y no `GR` (DR369e21).

## Por qué

- País del cliente y no de la factura: `facturascli.codpais` hereda el país de la empresa, así que filtrar por él no detectaría ventas intracomunitarias. El país está en `contactos`, no en `clientes` (`4561c9b`, comentario en el código).
- Bienes y servicios por separado porque el modelo distingue entregas de bienes y prestaciones de servicios (`4561c9b`).
- La lista de países de la UE sale de la base de datos del core en vez de estar fija (`48ae81e`, roadmap 5392).
- Empresa y año del ejercicio (`a1cda73`): antes se sumaban las ventas de todas las empresas y el código del ejercicio se tomaba como año, lo que falla con códigos como `0001` o `AL25`.
- Importes del core en vez de una SQL propia: ver [Decisiones/0006](Decisiones/0006-importes-con-el-calculator-del-core.md).
- Filtro por régimen: ver [Decisiones/0007](Decisiones/0007-cada-regimen-declara-sus-operaciones.md).
- Periodos: ver [Decisiones/0003](Decisiones/0003-validar-el-periodo-segun-el-regimen.md).
- `min_version` 2026.72 porque `Vies::vatPrefix()` llegó al core en esa versión (`1cbc0bb`); con la 2026.71 daría error fatal.

## Al cambiarlo

- Los tests `testGetDataExcludesSpainAndUnitedKingdom`, `testGetDataWithEuClient` y `testGetDataMatchesCoreSubtotals` crean facturas reales; las tablas de recibos y pagos se crean en `setUpBeforeClass()` porque el core no permite crear tablas dentro de la transacción que guarda la factura (`260633f`).
- `testGetDataMatchesCoreSubtotals` usa un cliente de Luxemburgo para no mezclarse con las facturas de Francia de otros tests, y compara con `neto` y `totaliva` de la factura.
- Las rectificativas de facturas de periodos anteriores son correcciones: ver [Decisiones/0008](Decisiones/0008-rectificativas-como-correcciones.md). Las de facturas del mismo periodo, o sin factura original, restan en el periodo de su fecha.
- `testRefundOfPreviousPeriodIsCorrection` usa una serie propia porque el core exige que las facturas de una serie vayan en orden de fecha.
