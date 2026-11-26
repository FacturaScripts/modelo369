# 0003. Validar el periodo según el régimen

- Fecha: 2026-11-26
- Commits: `a1cda73`
- Estado: vigente

## Contexto

La pantalla aceptaba periodos mal escritos y `getPeriodDates()` declaraba enero en silencio.

## Decisión

El controlador usa `Modelo369Api::screenPeriod()`: normaliza alias (`1T`, `3`) y, si el régimen no admite el periodo, aplica el periodo por defecto del régimen (mes actual en IOSS, trimestre actual en el resto).

## Consecuencias

`getPeriodDates()` ya no toma enero para un periodo fuera de rango: lanza `InvalidArgumentException` (`isValidPeriod()`), así que quien llame a `getData()` sin validar recibe un error en vez de los datos de otro periodo. `Modelo369Api::normalizePeriod()` no admite alias de periodo anual (`ANUAL`, `Y`...), que venían de otros modelos: el 369 no tiene declaración anual.
