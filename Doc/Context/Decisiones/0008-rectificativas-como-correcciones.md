# 0008: Rectificativas de periodos anteriores como correcciones

- Estado: vigente

## Contexto

Las rectificativas restaban en el periodo de su fecha, junto con las ventas. En la Ventanilla Única, una modificación de una venta ya declarada no se resta en el periodo actual: se declara en la página de correcciones de declaraciones de periodos anteriores (máximo tres años), indicando el Estado miembro de consumo, el año y el periodo corregidos y la cuota corregida. El diseño DR369e21 tiene esa página en cada régimen: `T36908` (Unión), `T36902` (exterior) y `T36911` (importación).

## Decisión

- `getSelectedLines()` trae la fecha de la factura original (`facturascli.idfacturarect`). Si es anterior al inicio del periodo, la rectificativa es una corrección.
- `getDeclaration()` devuelve `data` (ventas del periodo) y `corrections` (por país, año y mes de la factura original y tipo de operación). `getData()` solo devuelve `data`, así que su contrato no cambia.
- `groupCorrections()` las filtra por régimen y las agrupa por país y periodo del régimen (trimestre o mes).
- `Modelo369File` escribe la página de correcciones con la cuota corregida, con signo menos si es negativa; sin correcciones, la deja vacía como antes.
- La pantalla las muestra en una tabla aparte con el resultado (periodo + correcciones) y las añade al CSV; la API las devuelve en `detalle.correcciones`, suma `resumen.cuota_correcciones` a `resultado` y avisa.

## Consecuencias

- Las rectificativas de facturas del mismo periodo siguen restando en él, que es lo correcto.
- Una factura en negativo sin factura original (`idfacturarect` vacío) sigue restando en el periodo de su fecha: no se sabe qué periodo corrige.
- No se comprueba el límite de tres años ni si el periodo original se declaró en este régimen; la API lo recuerda en un aviso.
- `resultado` de la API ya no es siempre igual a `resumen.cuota_total`: incluye las correcciones.
