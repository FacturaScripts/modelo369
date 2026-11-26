# Modelo369: contexto del equipo

Esta carpeta guarda **por qué el código es como es**: las decisiones que no se ven leyendo una sola clase, para que
todo el equipo y los agentes trabajen con el mismo contexto. Lee este índice y abre solo el tema o la decisión que
necesites.

Se puede dividir en tantos archivos y subcarpetas como haga falta; este índice dice qué hay en cada uno y se actualiza
en el mismo trabajo que cambia el código.

## Temas

- [`01-arquitectura.md`](01-arquitectura.md): piezas (cálculo, API, fichero, pantalla), qué lee del core y versión mínima.
- [`02-calculo.md`](02-calculo.md): líneas que entran, importes del core, país del cliente, bienes/servicios, regímenes y periodos.
- [`03-fichero-aeat.md`](03-fichero-aeat.md): TXT DR369e21, páginas por régimen y campos que se dejan en blanco.
- [`04-api.md`](04-api.md): `GET /api/3/modelo369`, parámetros, respuesta, errores y avisos.
- [`05-evolucion.md`](05-evolucion.md): etapas del código según el historial.

## Decisiones

- [`0001-pais-fiscal-del-cliente.md`](Decisiones/0001-pais-fiscal-del-cliente.md): por qué el país del cliente y no el de la factura.
- [`0002-empresa-y-anio-del-ejercicio.md`](Decisiones/0002-empresa-y-anio-del-ejercicio.md): empresa y año salen del ejercicio.
- [`0003-validar-el-periodo-segun-el-regimen.md`](Decisiones/0003-validar-el-periodo-segun-el-regimen.md): periodos inválidos en pantalla.
- [`0004-api-de-solo-lectura.md`](Decisiones/0004-api-de-solo-lectura.md): API para fs-mcp y estructura de tres clases.
- [`0005-min-version-2026-72.md`](Decisiones/0005-min-version-2026-72.md): por qué el core 2026.72.
- [`0006-importes-con-el-calculator-del-core.md`](Decisiones/0006-importes-con-el-calculator-del-core.md): base y cuota con los subtotales del core (descuentos, suplidos, redondeo y divisa).
- [`0007-cada-regimen-declara-sus-operaciones.md`](Decisiones/0007-cada-regimen-declara-sus-operaciones.md): solo servicios en el exterior y solo bienes en importación.
- [`0008-rectificativas-como-correcciones.md`](Decisiones/0008-rectificativas-como-correcciones.md): rectificativas de periodos anteriores en la página de correcciones.

## Normativa

- [`Normativa/`](Normativa/): documentación **oficial** del modelo 369 (AEAT y BOE), descargada con la skill
  `download-modelo369` (`.agents/skills/`). Contiene `actual/` (diseño de registro DR369e21, descripción de la
  presentación por fichero y ejemplos, guía y notas explicativas de la ventanilla única, folletos, XSD del formulario
  normalizado de registros de operaciones y normativa del BOE en `actual/normativa/`), `paginas/` (texto de la ficha
  G420, la ayuda técnica, la ayuda por régimen, «IVA y comercio electrónico», las novedades de normativa y el manual
  del IVA), `historico/` (versiones sustituidas), `manifest.json` y [`CHANGELOG.md`](Normativa/CHANGELOG.md) (qué se
  bajó, versiones vigentes, alertas y lo que queda por descargar a mano). Contrasta con ella cualquier decisión sobre
  páginas, campos, regímenes o plazos; para refrescarla, ejecuta la skill.
- [`dr369e21.md`](Normativa/dr369e21.md): resumen escrito a mano del diseño de registro oficial DR369e21 (páginas,
  correcciones y formato de importes). No lo toca la skill: si el diseño cambia, se actualiza a mano.
