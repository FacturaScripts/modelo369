# Evolución

Historial corto (19 commits, 2026-06-01 a 2026-11-26).

1. **v1.0 (`a8dfef4`, 2026-06-01)**: pantalla, cálculo OSS/IOSS, tests, CI y release. Corrección del test para calcular `pvptotal` con `Calculator` (`b05e5f2`).
2. **Selector de empresas y TXT (`fae8347`, `4561c9b`, 2026-06-19)**: formulario por empresas, descarga del TXT con la clase `Modelo369Txt`, tipo de operación (bienes/servicios) en datos y CSV. Traducciones (`6387f2d`).
3. **Menú y países (2026-07 a 2026-10)**: submenú `tax-models` (`653deec`), que después pasó a `taxation-spain` (Fiscalidad España); países de la UE desde el core y Grecia como `EL` (`48ae81e`); PHP 8.5 en CI (`48901eb`).
4. **Vies del core (`1cbc0bb`, 2026-11-16)**: `min_version` 2026.72; test real de exclusión de Reino Unido (`260633f`); script `Translation/updater.php` y versión 1.1 (`13fceb8`).
5. **CI (`eb5964f`)**: los tests no se lanzan si solo cambian traducciones, documentación o configuración.
6. **Corrección y API (`a1cda73`, 2026-11-26)**: empresa y año del ejercicio, validación del periodo, endpoint de API y renombre a `Modelo369File`.
7. **Revisión de hallazgos (2026-11-26, sin commit)**: importes con `Calculator::getSubtotals()` (descuentos, suplidos, redondeo y divisa), filtro de operaciones por régimen, periodo no válido con excepción en lugar de enero, sin alias anuales ni parámetro `detalle` en la API, y lista de regímenes en un solo sitio. Después: selector de periodo que cambia con el régimen, reparto del céntimo entre bienes y servicios, y rectificativas de periodos anteriores como correcciones (T36908/T36902/T36911).

No hay partes abandonadas en el historial; `getEuCountryCodes` (lista fija de países) se eliminó en `48ae81e`.
