El modelo 369 es la autoliquidación del IVA de la Ventanilla Única (OSS/IOSS), el sistema que permite declarar de una sola vez el IVA de las ventas a consumidores finales de otros países de la Unión Europea, sin darte de alta en cada país. El plugin Modelo 369 calcula esos importes a partir de tus facturas de venta y genera el fichero para presentarlo en la AEAT.

Los datos salen de la empresa y del año del **ejercicio** que elijas, agrupados por país de destino, tipo de operación (bienes o servicios) y tipo de IVA.

## ⚙️ Antes de empezar

- **Revisa los datos de tus clientes y productos.** El importe sale del país del contacto de facturación de cada cliente y del tipo de cada producto; [Cómo se calcula el modelo 369](como-se-calcula-el-modelo-369.md) explica qué se incluye y qué no.
- **Deja guardadas las facturas de venta del periodo**, con sus líneas de IVA correctas.
- Si no ves el menú del paso 3, activa el plugin Modelo369 desde **menú Administrador** → **Plugins**.

## 📋 Cómo se calcula el modelo

1. Pulsa el menú **Informes**.
2. Pasa el ratón por **Fiscalidad España**.
3. Elige **Modelo 369**.

![Menú Informes con el submenú Fiscalidad España y la opción Modelo 369 marcada](../Assets/como-hacer-el-modelo-369/01-menu-modelo-369.png)

Ahora elige qué quieres declarar:

1. Elige el **Ejercicio**. La lista agrupa los ejercicios por empresa; la empresa y el año que se declaran son los del ejercicio elegido.
2. Elige el **Régimen**: **Régimen de la Unión (OSS)**, **Régimen Exterior de la Unión** o **Régimen de Importación (IOSS)**. [Regímenes y periodos del modelo 369](regimenes-y-periodos-del-modelo-369.md) explica cuál te corresponde.
3. Elige el **Periodo**: un trimestre en los dos primeros regímenes y un mes en el de importación.
4. Pulsa **Ver datos**.

![Pantalla Modelo 369 con el ejercicio, el régimen, el periodo y el botón Ver datos marcados](../Assets/como-hacer-el-modelo-369/02-ejercicio-regimen-y-periodo.png)

Al abrir la pantalla no hay nada calculado: los importes aparecen al pulsar **Ver datos**. Cada vez que cambies el ejercicio, el régimen o el periodo, vuelve a pulsarlo.

## 📊 Qué muestra la pantalla

Debajo de los filtros aparece la empresa y el año declarados (1): **Empresa: … · Año: …**. Comprueba que son los que quieres presentar.

Después, una tabla con una fila (2) por cada combinación de **País de destino**, **Tipo de operación** (**Bienes** o **Servicios**) y **Tipo IVA**, con su **Base Imponible** y su **Cuota IVA**. La última fila, **Total** (3), suma la base y la cuota de todas las filas.

![Resultado del modelo 369 con la empresa y el año (1), una fila de ventas a Francia (2) y la fila de totales (3)](../Assets/como-hacer-el-modelo-369/03-resultado-por-pais.png)

Si en el periodo no hay ventas con IVA a clientes de otros países de la UE, la pantalla muestra el aviso **No hay datos para el período seleccionado.**

Si en el periodo hay **rectificativas de facturas de periodos anteriores**, aparece debajo la tabla **Correcciones de periodos anteriores**, con el país, el **Periodo corregido** (el de la factura original), la base y la cuota corregidas, y el **Resultado (periodo + correcciones)**. [Cómo se calcula el modelo 369](como-se-calcula-el-modelo-369.md) explica cuándo una rectificativa es una corrección.

![Tabla de correcciones de periodos anteriores con su título (1), una rectificativa que corrige el primer trimestre (2) y el resultado del periodo más las correcciones (3)](../Assets/como-hacer-el-modelo-369/06-correcciones-de-periodos-anteriores.png)

![Aviso de que no hay datos para el periodo seleccionado](../Assets/como-hacer-el-modelo-369/05-sin-datos-en-el-periodo.png)

## 📥 Descargar la declaración

Con el ejercicio, el régimen y el periodo elegidos, pulsa uno de los botones de descarga. No hace falta pulsar antes **Ver datos**: la descarga calcula los importes en ese momento.

1. **Descargar CSV**: un fichero con las mismas columnas de la tabla, la fila de totales, las correcciones de periodos anteriores si las hay y el resultado, que se abre bien en una hoja de cálculo. Sirve para revisar o archivar el detalle; no se presenta en la AEAT.
2. **Descargar TXT**: el fichero de texto con el formato oficial de la AEAT, listo para subirlo en la presentación electrónica del modelo 369. [Fichero TXT del modelo 369](fichero-txt-del-modelo-369.md) explica qué contiene.

![Botones Descargar CSV y Descargar TXT marcados](../Assets/como-hacer-el-modelo-369/04-botones-de-descarga.png)

Los ficheros se llaman `modelo_369_<ejercicio>_<periodo>.csv` y `modelo_369_<ejercicio>_<periodo>.txt`, con el código del ejercicio y el periodo elegidos.

## ℹ️ Antes de presentar

- Revisa los importes en pantalla y compáralos con tus facturas: el programa suma todas las ventas con IVA a clientes de otros países de la UE y no distingue el régimen al que está acogida cada operación.
- El fichero TXT deja en blanco algunos datos que el programa no guarda, como el tipo de pago, el NRC o el número de operador. Complétalos o valídalos en la sede electrónica de la AEAT al presentar.
- Si cambias una factura del periodo después de descargar el fichero, vuelve a descargarlo.

## Ver también

- [Regímenes y periodos del modelo 369](regimenes-y-periodos-del-modelo-369.md)
- [Cómo se calcula el modelo 369](como-se-calcula-el-modelo-369.md)
- [Fichero TXT del modelo 369](fichero-txt-del-modelo-369.md)
