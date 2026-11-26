# Modelo369
Plugin para FacturaScripts con el modelo 369 de la Hacienda española para la declaración del IVA de la Ventanilla Única (OSS/IOSS) en ventas intracomunitarias a consumidores finales de la UE.
- https://facturascripts.com/plugins/modelo369

## Estructura y API
El plugin sigue la misma estructura que el resto de modelos fiscales: `Lib/Modelo369` (cálculo), `Lib/Modelo369Api` (respuesta de la API) y `Lib/Modelo369File` (fichero de la AEAT).

`GET /api/3/modelo369` es de solo lectura: `regimen` (`oss`, `external-oss` o `ioss`), `periodo` (T1-T4 en la OSS y 01-12 en la IOSS), `codejercicio` o `idempresa` y `anio`, y `detalle`. Devuelve el resumen, las líneas por país y tipo y el resultado. Una clave API sin acceso completo necesita el permiso de lectura del recurso `modelo369`.

## Issues / Feedback
https://facturascripts.com/contacto

## Links
- [Curso de FacturaScripts](https://www.youtube.com/watch?v=rGopZA3ErzE&list=PLNxcJ5CWZ8V6nfeVu6vieKI_d8a_ObLfY)
- [Programa de contabilidad gratis para autónomos](https://facturascripts.com/software-contabilidad)
- [Programa para hacer facturas gratis](https://facturascripts.com/programa-para-hacer-facturas)
- [Programa para hacer presupuestos gratis](https://facturascripts.com/programa-de-presupuestos)