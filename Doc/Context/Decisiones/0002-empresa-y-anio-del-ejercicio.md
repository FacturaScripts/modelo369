# 0002. Empresa y año salen del ejercicio

- Fecha: 2026-11-26
- Commits: `a1cda73`
- Estado: vigente

## Contexto

El cálculo sumaba las ventas de todas las empresas y usaba el código del ejercicio como año, lo que falla con códigos como `0001` o `AL25`.

## Decisión

`getData()` filtra por `idempresa` del ejercicio y `getYear()` usa el año de `fechainicio`. La pantalla muestra empresa y año. El fichero TXT usa el mismo año.

## Consecuencias

Cada empresa se declara por separado. Si el ejercicio no existe, `getData()` devuelve vacío y la pantalla avisa.
