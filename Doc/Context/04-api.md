# API de solo lectura

`GET /api/3/modelo369` devuelve las ventas del modelo con las mismas cifras que la pantalla. Se creó para fs-mcp.

## Cómo es hoy

- `Init.php` registra la ruta (`Kernel::addRoute`) y el recurso con `ApiRoot::addCustomResource('modelo369')`.
- `Controller/ApiModelo369.php` hereda de `ApiController`: el acceso y los permisos por recurso los gestiona el core con las claves de API (`ApiKey`). Solo admite `GET`; otro método devuelve 405.
- `Lib/Modelo369Api::build()` hace el trabajo.

### Parámetros (query string)

| Parámetro | Efecto |
|---|---|
| `codejercicio` | Ejercicio a declarar; si se indica, manda sobre `idempresa` y `anio` |
| `idempresa` | Empresa; por defecto la predeterminada |
| `anio` | Año natural del ejercicio de esa empresa; por defecto el actual |
| `periodo` | Obligatorio: `T1`-`T4` (o `1T`-`4T`) en `oss` y `external-oss`; `01`-`12` (o `1`-`12`) en `ioss` |
| `regimen` | `oss` (por defecto), `external-oss` o `ioss` |

### Respuesta

`modelo`, `plugin_version`, `empresa`, `ejercicio`, `periodo`, `fechainicio`, `fechafin`, `parametros`, `resumen` (`base_total`, `cuota_total`, `por_pais`, `cuota_correcciones`), `casillas` (objeto vacío: el 369 no tiene casillas numeradas), `resultado` (cuota del periodo más correcciones), `detalle.lineas`, `detalle.correcciones` y `avisos`.

Errores: 400 (`invalid-parameter`, `missing-period`, `invalid-period`, `invalid-year`), 404 (`exercise-not-found`, `company-not-found`), 405.

Los avisos (en español) recuerdan qué operaciones admite el régimen, la base de las ventas quitadas por no admitirlas (bienes en el exterior, servicios en importación) y que sin ventas la declaración sería sin actividad.

No hay parámetro `detalle`: el detalle por líneas se devuelve siempre. Se quitó de `ApiModelo369::PARAMS` porque se leía y no se usaba.

## Por qué

Ver [Decisión 0004](Decisiones/0004-api-de-solo-lectura.md). La verificación hecha con otras sesiones comprobó que pantalla, fichero y endpoint dan las mismas cifras (empresa 5 y ejercicio MF25 en la instalación de pruebas).

## Al cambiarlo

- Un cambio de cifras se hace en `Lib/Modelo369`, no en la API.
- `Modelo369Api::resolveExercise()` busca el ejercicio de la empresa cuya fecha de inicio cae en el año; `Modelo369ApiTest::testTwoCompaniesSameYear` cubre el caso de dos empresas.
