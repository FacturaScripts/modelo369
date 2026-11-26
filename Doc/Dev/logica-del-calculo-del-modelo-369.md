El cálculo del modelo 369 está en la librería `FacturaScripts\Plugins\Modelo369\Lib\Modelo369`, que comparten la pantalla, el endpoint de la API y la generación del fichero TXT. Otro plugin puede reutilizarla para obtener los mismos importes sin duplicar la consulta.

Las clases del plugin se usan siempre a través de Dinamic (`FacturaScripts\Dinamic\Lib\...`), no con el espacio de nombres del plugin.

## 1. Obtener los datos de un periodo

`Modelo369::getData(string $codejercicio, string $periodo): array` devuelve las ventas a clientes de otros países de la UE de la **empresa del ejercicio** en el periodo, agrupadas por país, tipo de IVA y tipo de operación. El periodo es `T1` a `T4` o `01` a `12`, y se aplica al año de la fecha de inicio del ejercicio.

```php
use FacturaScripts\Dinamic\Lib\Modelo369;

$rows = Modelo369::getData('2025', 'T1');
foreach ($rows as $row) {
    // $row['codpais'] código alfa-3 del país del cliente (FRA, DEU...)
    // $row['iva'] tipo de IVA (float)
    // $row['kind'] 'goods' o 'services'
    // $row['baseimponible'] y $row['cuotaiva'], redondeados a 2 decimales
}
```

Si el ejercicio no existe, devuelve un array vacío, y si el periodo no es `T1`-`T4` ni `01`-`12` lanza `InvalidArgumentException` (compruébalo antes con `isValidPeriod()`). La base y la cuota son los subtotales por tipo de IVA que calcula `Calculator::getSubtotals()` para cada factura (descuentos, suplidos fuera y redondeo por factura), pasados a euros con su `tasaconv`.

Las rectificativas de facturas de periodos anteriores no están en `getData()`: `getDeclaration(string $codejercicio, string $periodo): array` devuelve `data` (lo mismo que `getData()`) y `corrections`, con `codpais`, `kind`, `ejercicio` y `mes` de la factura original, `baseimponible` y `cuotaiva`. `groupCorrections(array $corrections, string $regime): array` las agrupa por país y periodo del régimen (`T1`-`T4` o `01`-`12`), como se declaran.

`getData()` no filtra por régimen. Para quedarte solo con lo que se declara en uno, pásalo por `filterByRegime()`:

```php
$rows = Modelo369::filterByRegime(Modelo369::getData('2025', 'T1'), 'external-oss'); // solo servicios
```

## 2. Otras utilidades

Todos son métodos estáticos de `Modelo369`:

- `getExercise(string $codejercicio): ?Ejercicio`: carga el ejercicio, o `null` si no existe.
- `getYear(string $codejercicio): int`: año de la fecha de inicio del ejercicio. El código del ejercicio no tiene por qué ser el año.
- `getPeriodDates(string $codejercicio, string $periodo): array`: fechas `from` y `to` del periodo, en formato `d-m-Y`. Lanza `InvalidArgumentException` si el periodo no es válido.
- `isValidPeriod(string $periodo): bool`: si el periodo es `T1`-`T4` o `01`-`12`.
- `filterByRegime(array $data, string $regime): array` y `getRegimeKind(string $regime): ?string`: operaciones que admite cada régimen (`services` en `external-oss`, `goods` en `ioss`, todas en `oss`).
- `getPeriodOptions(string $regime): array`: periodos de un régimen (`oss`, `external-oss` o `ioss`) con sus textos traducidos.
- `getDefaultExercise(): string` y `getDefaultPeriod(string $regime): string`: ejercicio y periodo que propone la pantalla.
- `getDeclarant(string $codejercicio): array`: `nif`, `nombre` y `codiso` de la empresa del ejercicio.
- `getCountryIso(?string $codpais): string`: código de país del fichero de la AEAT, con `EL` para Grecia.

## 3. Reutilizar la respuesta de la API

`FacturaScripts\Dinamic\Lib\Modelo369Api::build(array $params): array` valida los parámetros y devuelve el código HTTP y el cuerpo que usa el endpoint (consulta [API REST del modelo 369](api-modelo-369.md) para su estructura), sin pasar por la API:

```php
use FacturaScripts\Dinamic\Lib\Modelo369Api;

$result = Modelo369Api::build([
    'codejercicio' => '2025',
    'periodo' => 'T1',
    'regimen' => 'oss',
]);

if ($result['code'] === 200) {
    $cuota = $result['body']['resultado'];
}
```

## 4. Generar el fichero TXT

`Modelo369File::generate(string $codejercicio, string $periodo, string $regime, array $data, array $corrections = []): string` construye el contenido del fichero TXT (codificado en ISO-8859-1) a partir de las ventas y las correcciones que devuelve `getDeclaration()`:

```php
use FacturaScripts\Dinamic\Lib\Modelo369;
use FacturaScripts\Dinamic\Lib\Modelo369File;

$declaration = Modelo369::getDeclaration('2025', 'T1');
$txt = Modelo369File::generate('2025', 'T1', 'oss', $declaration['data'], $declaration['corrections']);
file_put_contents('modelo_369_2025_T1.txt', $txt);
```

Las correcciones van en la página de correcciones del régimen (T36908, T36902 o T36911), agrupadas con `groupCorrections()`. `generate()` aplica `filterByRegime()` a las filas: en `external-oss` solo escribe los servicios y en `ioss` solo los bienes. Si no queda ninguna fila, la declaración sale «sin actividad».

## Ver también

- [API REST del modelo 369](api-modelo-369.md)
- [Fichero TXT del modelo 369](../User/fichero-txt-del-modelo-369.md)
