El botón **Descargar TXT** genera el fichero de texto con el formato oficial de la AEAT para presentar el modelo 369 de forma electrónica. Se descarga como `modelo_369_<ejercicio>_<periodo>.txt` y es un texto de ancho fijo: no está pensado para editarlo a mano.

## 📄 Qué contiene

- **El declarante**: el NIF, el nombre y el país de la empresa del ejercicio elegido.
- **El año y el periodo**: el año del ejercicio y el periodo elegido, como trimestre (`1T` a `4T`) o como mes (`01` a `12`).
- **El régimen**: el elegido en la pantalla. Cada régimen usa sus propias páginas del fichero.
- **Las ventas**: el país de destino (con `EL` para Grecia), el tipo de IVA, la base imponible y la cuota de cada fila de la pantalla.

Según el régimen, el fichero se organiza así:

- **Régimen de la Unión (OSS)**: los servicios y los bienes van en páginas distintas. La página de bienes solo aparece si hay ventas de bienes.
- **Régimen Exterior de la Unión**: solo los servicios, en la página de servicios. Las ventas de bienes no se incluyen.
- **Régimen de Importación (IOSS)**: solo los bienes, en la página de importaciones. Las prestaciones de servicios no se incluyen.

Las **correcciones de periodos anteriores** (rectificativas de facturas de periodos ya declarados) van en la página de correcciones del régimen, con el país, el año y el periodo corregido y la cuota corregida, en negativo si la rectificativa baja el importe.

Cada página admite 28 filas. Si hay más, el fichero añade páginas complementarias.

Si el periodo no tiene ventas, el fichero se genera igualmente con la declaración marcada como **sin actividad**.

## ℹ️ Datos que quedan en blanco

El programa no guarda algunos datos que pide el fichero, así que los deja en blanco para que los completes o los valides en la sede electrónica de la AEAT al presentar:

- el tipo de pago, el NRC y el importe pagado;
- el tipo de IVA (reducido o estándar) de cada fila;
- el número de operador, en los regímenes Exterior e Importación;
- la identificación del intermediario, en el régimen de Importación. La casilla de actuación a través de intermediario va marcada como que no.

## ✅ Antes de subirlo

1. Pulsa **Ver datos** y comprueba que la empresa, el año, el régimen y el periodo son los que quieres presentar.
2. Pulsa **Descargar TXT**.
3. Sube el fichero en la presentación electrónica del modelo 369 de la AEAT y completa en ella los datos en blanco.

## Ver también

- [Cómo hacer el modelo 369](como-hacer-el-modelo-369.md)
- [Regímenes y periodos del modelo 369](regimenes-y-periodos-del-modelo-369.md)
