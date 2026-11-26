# 0004. API de solo lectura y tres clases por modelo

- Fecha: 2026-11-26
- Commits: `a1cda73`
- Estado: vigente

## Contexto

fs-mcp necesita consultar el modelo, y los plugins fiscales (111, 115, 130, 303, 347, 349, 369) se unificaron en la misma estructura.

## Decisión

`GET /api/3/modelo369` delega en `Modelo369Api::build()`, que usa el mismo cálculo que la pantalla. `Modelo369Txt` pasó a `Modelo369File` con `generate()`. No hay casillas numeradas: `casillas` va vacío y `resultado` es la cuota total.

## Consecuencias

No crea ni modifica registros. Cambiar el cálculo obliga a revisar pantalla, fichero y API.
