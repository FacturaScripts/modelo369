# Fichero TXT de la AEAT

`Lib/Modelo369File::generate($codejercicio, $periodo, $regime, $data, $corrections)` devuelve el fichero de texto plano de ancho fijo para presentar en la Sede de la AEAT, según el diseño de registro DR369e21. Se descarga con la acción `download-txt` del controlador, en ISO-8859-1.

## Cómo es hoy

Estructura: registro de apertura `<T3690...>` (ejercicio, periodo, NIF), página común `T36900`, páginas del régimen y registro de cierre. Un declarante y un régimen por fichero.

| Régimen | Páginas con datos | Correcciones de periodos anteriores | Páginas vacías |
|---|---|---|---|
| `oss` | `T36904` servicios; `T36905` bienes (solo si hay) | `T36908` | 36906 (servicios desde establecimientos en otros EM), 36907 (bienes expedidos desde otros EM), 36909 |
| `external-oss` | `T36901` servicios (los bienes se quitan) | `T36902` | 36903 |
| `ioss` | `T36910` importaciones de bienes (los servicios se quitan) | `T36911` | 36912 |

Las páginas de correcciones (763 posiciones) llevan 28 bloques de 26: país de consumo (2), ejercicio (4), tipo de periodo (`T`, o `M` en `T36911`), periodo (2) y cuota corregida (17, con `-` delante si es negativa). No llevan base ni tipo de IVA. Sin correcciones van vacías. El detalle del diseño está en [Normativa/dr369e21.md](Normativa/dr369e21.md).

- Cada página de detalle admite 28 bloques de 42 posiciones (país, tipo IVA, indicador, base, cuota); si hay más filas se generan páginas complementarias marcadas con `C`.
- Las páginas vacías tienen longitud fija (`EMPTY_PAGES`); los tests comprueban las longitudes.
- Importes: 17 posiciones, céntimos sin separador, ceros a la izquierda; los negativos con `-` delante de los dígitos. Tipo de IVA: 5 posiciones (21,00 pasa a `02100`).
- Marca de «sin actividad» cuando no hay filas.
- Declarante: NIF, nombre y país de la empresa del ejercicio (`Modelo369::getDeclarant()`). El año es el del ejercicio.

### Campos que se dejan en blanco

- Tipo de pago, NRC e importe pagado (el plugin no gestiona el pago).
- Tipo de IVA reducido o estándar (`R`/`S`) de cada bloque.
- Número de operador NEUOSS (Exterior) y NIOSS (Importación); también la identificación del intermediario, y «actúa a través de intermediario» siempre `0`.

## Por qué

El historial no explica por qué estos campos quedan en blanco; por el código, el cálculo no tiene el dato (el pago, el tipo reducido/estándar o el número de operador no se guardan en FacturaScripts). Se creó con el botón de descarga TXT en `4561c9b`.

## Al cambiarlo

- Mantén las longitudes exactas: cualquier cambio en un campo descoloca las posiciones. Ejecuta `Modelo369Test` (`testTxt*`).
- En el régimen Unión, los bienes solo aparecen en `T36905` y no se genera la página si no hay bienes.
- Pendiente de comprobar con la Sede: el historial no muestra una validación oficial del fichero.
