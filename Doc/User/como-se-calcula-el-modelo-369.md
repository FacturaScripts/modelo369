El plugin calcula el modelo 369 sumando las líneas de tus facturas de venta que cumplen unas condiciones. Entenderlas te ayuda a saber por qué una venta aparece, o no, en la declaración, y qué revisar antes de presentarla.

## ⚙️ Requisitos previos

Para que los importes salgan bien, revisa antes:

- **El país del cliente.** Cada cliente de la UE debe tener indicado su **país** en el contacto de facturación. El plugin usa ese país fiscal del cliente, no el de la dirección de envío de la factura.
- **El tipo de producto.** Los productos marcados como **Servicio** se declaran como prestaciones de servicios. Los demás, y las líneas sin producto, se declaran como entregas de bienes.
- **Las facturas de venta guardadas**, con sus líneas de IVA correctas y la fecha dentro del periodo.

## 🔎 Qué entra en el cálculo

- **Solo la empresa del ejercicio.** Si tienes varias empresas, cada ejercicio calcula únicamente las facturas de su empresa.
- **Solo el año del ejercicio.** Los periodos se aplican al año en que empieza el ejercicio elegido. El código del ejercicio no tiene por qué ser el año.
- **Solo clientes de otros países de la UE.** Quedan fuera España y los países que no son de la UE, como el Reino Unido. Grecia se declara con el código **EL** en el fichero TXT.
- **Solo líneas con IVA.** Las líneas con IVA del 0 % y los suplidos no se incluyen.
- **Los mismos importes que la factura.** La base y la cuota de cada factura son las que calcula FacturaScripts al guardarla: con los descuentos de las líneas y del pie del documento, y con su redondeo.
- **En euros.** Si una factura está en otra divisa, sus importes se pasan a euros con la tasa de conversión de la factura.
- **Solo las operaciones del régimen.** En el **Régimen Exterior de la Unión** solo se declaran servicios y en el **Régimen de Importación (IOSS)** solo bienes; si hay ventas del otro tipo, la pantalla avisa de que se han quitado.

## ↩️ Rectificativas

- **De una factura del mismo periodo**: restan en el periodo, como una venta en negativo.
- **De una factura de un periodo anterior**: no restan en el periodo actual. Son una **corrección** de la cuota declarada en el periodo de la factura original. Salen en la tabla **Correcciones de periodos anteriores**, se suman al resultado y van en la página de correcciones del fichero TXT. Solo se pueden corregir declaraciones de los tres años anteriores.
- **Sin factura original indicada** (una factura en negativo sin rectificar otra): resta en el periodo de su fecha, porque el programa no sabe qué periodo corrige.

## 🧮 Agrupación

Las líneas se agrupan por país del cliente, tipo de IVA y tipo de operación, y cada grupo suma su base imponible y su cuota. Así se ve en la pantalla:

![Fila de servicios prestados a un cliente de Alemania con IVA del 19 %, marcada en la tabla del resultado](../Assets/como-se-calcula-el-modelo-369/01-servicios-prestados-a-alemania.png)

## ⚠️ Si una venta no aparece

- Comprueba que el **país** del contacto de facturación del cliente es de la UE y no España.
- Comprueba que la línea tiene IVA, que no es un suplido y que la fecha de la factura está dentro del periodo, y que has elegido el ejercicio de la empresa que emitió la factura.
- Comprueba que el tipo de operación corresponde al régimen: los bienes no salen en el régimen exterior ni los servicios en el de importación.
- Pulsa **Ver datos** otra vez después de cambiar cualquier dato.

## Ver también

- [Cómo hacer el modelo 369](como-hacer-el-modelo-369.md)
- [Regímenes y periodos del modelo 369](regimenes-y-periodos-del-modelo-369.md)
