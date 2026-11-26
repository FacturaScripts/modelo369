# Arquitectura

El plugin calcula el Modelo 369 (IVA de la Ventanilla Única, OSS/IOSS) con una sola clase de cálculo y tres salidas que comparten sus cifras: pantalla (con CSV), fichero TXT de la AEAT y endpoint de API de solo lectura.

## Cómo es hoy

| Pieza | Archivo | Qué hace |
|---|---|---|
| Cálculo | `Lib/Modelo369.php` | `getData()` con la SQL de ventas, ejercicio, año, fechas de periodo, opciones de periodo y códigos de régimen |
| API | `Lib/Modelo369Api.php` | `build()` construye la respuesta JSON; valida régimen, periodo y ejercicio; `screenPeriod()` la usa también la pantalla |
| Fichero AEAT | `Lib/Modelo369File.php` | `generate()` devuelve el TXT de ancho fijo (diseño DR369e21), codificado en ISO-8859-1 |
| Pantalla | `Controller/Modelo369.php`, `View/Modelo369/index.html.twig` | Formulario (ejercicio, régimen, periodo), tabla de resultados y descargas CSV y TXT. Menú `reports` > `taxation-spain` (Fiscalidad España) |
| Endpoint | `Controller/ApiModelo369.php`, `Init.php` | `GET /api/3/modelo369`; `Init::init()` registra la ruta y el recurso `modelo369` en `ApiRoot` |
| Tests | `Test/main/Modelo369Test.php`, `Test/main/Modelo369ApiTest.php` | Cálculo, periodos, longitud del TXT y respuesta de la API |

El plugin no tiene modelos ni tablas propias: lee `facturascli`, `lineasfacturascli`, `clientes`, `contactos`, `productos` y `ejercicios` del core. No tiene dependencias de otros plugins (`facturascripts.ini` sin `require`); necesita el core 2026.72 o superior.

Las clases de `Lib/` se importan desde `FacturaScripts\Dinamic\...` para que otros plugins puedan extenderlas.

## Por qué

- Misma estructura de tres clases (`ModeloNNN`, `ModeloNNNApi`, `ModeloNNNFile`) que el resto de plugins fiscales (111, 115, 130, 303, 347, 349), para que pantalla, fichero y API den las mismas cifras (`a1cda73`).
- `Modelo369Txt` se renombró a `Modelo369File` con el método `generate()` en `a1cda73`, para igualar los nombres con los demás plugins. Antes la generación del TXT se creó junto con la descarga (`4561c9b`).
- La API se creó para fs-mcp (consulta de solo lectura); ver [Decisión 0004](Decisiones/0004-api-de-solo-lectura.md).

## Al cambiarlo

- Un cambio en `Lib/Modelo369::getData()` afecta a pantalla, CSV, TXT y API a la vez: prueba las cuatro salidas.
- Si añades un parámetro o un régimen, revisa `Modelo369Api::REGIMES`, `getPeriodOptions()`, el `switch` de `Modelo369File::generate()` y el controlador.
