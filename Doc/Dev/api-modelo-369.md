El plugin Modelo369 publica un endpoint de solo lectura en la API REST del programa: `GET /api/3/modelo369`. Devuelve las mismas ventas a clientes de otros países de la UE que muestra la pantalla **Modelo 369**, agrupadas por país, tipo de IVA y tipo de operación, con sus totales. No genera ficheros ni modifica ningún registro.

El endpoint lo implementa `FacturaScripts\Plugins\Modelo369\Controller\ApiModelo369`, que registra su ruta en `Init::init()` con `Kernel::addRoute('/api/3/modelo369', 'ApiModelo369', -1)` y la añade al listado de recursos de la API con `ApiRoot::addCustomResource('modelo369')`. La respuesta la construye `FacturaScripts\Plugins\Modelo369\Lib\Modelo369Api::build()`.

## 1. Requisitos

- La API tiene que estar activada (opción **Activar API** del panel de control) y hay que disponer de una clave API.
- Una clave API con **Acceso completo** puede usar el endpoint. Si la clave no tiene acceso completo, necesita en sus permisos el recurso `modelo369` con el permiso de lectura (GET).
- Se envía la clave en la cabecera `Token` o `X-Auth-Token`.

## 2. Parámetros

Todos van en la query string y son opcionales salvo `periodo`.

| Parámetro | Qué es |
|---|---|
| `periodo` | **Obligatorio.** `T1` a `T4` en los regímenes `oss` y `external-oss`; `01` a `12` en `ioss`. También se admiten los alias `1T` a `4T` y `1` a `12`. |
| `regimen` | `oss` (por defecto), `external-oss` o `ioss`. Cambia los periodos admitidos y las operaciones: `external-oss` solo devuelve servicios e `ioss` solo bienes. |
| `codejercicio` | Código del ejercicio a declarar. Si se indica, manda sobre `idempresa` y `anio`, y la empresa es la del ejercicio. |
| `idempresa` | Empresa. Por defecto, la empresa predeterminada. |
| `anio` | Año natural, con cuatro cifras. Por defecto, el año actual. Se busca el ejercicio de la empresa cuya fecha de inicio cae en ese año. |

## 3. Ejemplos

Primer trimestre de un ejercicio concreto:

```bash
curl -s "https://tu-dominio/api/3/modelo369?codejercicio=2025&periodo=T1" \
  -H "Token: TU_CLAVE_API"
```

Segundo trimestre del régimen exterior, por empresa y año:

```bash
curl -s "https://tu-dominio/api/3/modelo369?idempresa=1&anio=2025&periodo=T2&regimen=external-oss" \
  -H "Token: TU_CLAVE_API"
```

Mes de junio del régimen de importación (los alias `6` y `06` son equivalentes):

```bash
curl -s "https://tu-dominio/api/3/modelo369?codejercicio=2025&periodo=06&regimen=ioss" \
  -H "Token: TU_CLAVE_API"
```

## 4. Respuesta

Respuesta de `periodo=T1` del régimen `oss` con una venta de bienes a Francia (con valores de ejemplo):

```json
{
    "modelo": "369",
    "plugin_version": 1.1,
    "empresa": {
        "idempresa": 1,
        "nombre": "Empresa Ejemplo SL",
        "cifnif": "B00000000"
    },
    "ejercicio": {
        "codejercicio": "2025",
        "nombre": "Ejercicio 2025",
        "fechainicio": "2025-01-01",
        "fechafin": "2025-12-31",
        "estado": "ABIERTO"
    },
    "periodo": "T1",
    "fechainicio": "2025-01-01",
    "fechafin": "2025-03-31",
    "parametros": {
        "regimen": "oss"
    },
    "resumen": {
        "base_total": 400,
        "cuota_total": 80,
        "por_pais": [
            {
                "codpais": "FRA",
                "nombre_pais": "Francia",
                "baseimponible": 400,
                "cuotaiva": 80
            }
        ],
        "cuota_correcciones": 0
    },
    "casillas": {},
    "resultado": 80,
    "detalle": {
        "lineas": [
            {
                "codpais": "FRA",
                "nombre_pais": "Francia",
                "iva": 20,
                "tipo": "bienes",
                "baseimponible": 400,
                "cuotaiva": 80
            }
        ],
        "correcciones": []
    },
    "avisos": [
        "Régimen de la Unión (OSS) (bienes y servicios): los importes son las ventas con IVA de la empresa a clientes de otros países de la UE en el periodo. Comprueba que corresponden a operaciones acogidas a ese régimen."
    ]
}
```

- `periodo` es el periodo normalizado (`T1` a `T4` o `01` a `12`) y `fechainicio` y `fechafin`, sus fechas en formato `Y-m-d` dentro del año del ejercicio.
- `resumen` suma todas las líneas: `base_total` y `cuota_total`, y `por_pais`, con un elemento por país.
- `detalle.lineas` tiene una línea por país, tipo de IVA y tipo de operación. `codpais` es el código alfa-3 del país, `iva` el tipo de IVA en porcentaje y `tipo` es `bienes` o `servicios`.
- `resultado` es la cuota a ingresar: `resumen.cuota_total` más `resumen.cuota_correcciones`.
- `detalle.correcciones` lista las rectificativas de facturas de periodos anteriores, agrupadas por país y periodo corregido: `codpais`, `nombre_pais`, `ejercicio`, `periodo` (`T1`-`T4` o `01`-`12`, según el régimen), `baseimponible` y `cuotaiva` (negativas si bajan el importe). No restan en `resumen`: se suman a `resultado` en `resumen.cuota_correcciones`, y van con un aviso.
- `casillas` va siempre como un objeto vacío: el plugin no calcula casillas numeradas del modelo 369.
- `avisos` incluye siempre un texto sobre el régimen elegido y las operaciones que admite; si se han quitado ventas que el régimen no admite, un aviso con su base imponible (por ejemplo, `Se han quitado ventas con una base imponible de 400,00 € porque son bienes y este régimen no los admite.`), y si no hay ventas, el aviso `No hay ventas con IVA a clientes de otros países de la UE en el periodo: la declaración sería sin actividad.`

## 5. Errores

Los errores del endpoint tienen la forma `{"status": "error", "message": "...", ...}`:

| Código HTTP | `message` | Cuándo |
|---|---|---|
| 400 | `invalid-parameter` | `regimen` no es `oss`, `external-oss` ni `ioss`. Incluye `parameter` y `allowed`. |
| 400 | `missing-period` | Falta `periodo`. Incluye `allowed` con los periodos del régimen. |
| 400 | `invalid-period` | El periodo no corresponde al régimen (por ejemplo, `05` en `oss` o `T2` en `ioss`). Incluye `allowed` y `regimen`. |
| 400 | `invalid-year` | `anio` no tiene cuatro cifras. Incluye `anio`. |
| 404 | `exercise-not-found` | El ejercicio indicado no existe, o la empresa no tiene un ejercicio que empiece en ese año. |
| 404 | `company-not-found` | La empresa indicada no existe. |
| 405 | `method-not-allowed` | La petición no es `GET`. |

Los errores de autenticación y de permisos (clave no válida, recurso sin permiso, API desactivada) los resuelve el núcleo de la API antes de llegar al endpoint.

## Ver también

- [Lógica del cálculo del modelo 369](logica-del-calculo-del-modelo-369.md)
- [Cómo hacer el modelo 369](../User/como-hacer-el-modelo-369.md)
