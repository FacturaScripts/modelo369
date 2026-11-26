# 0001. El país del cliente decide la inclusión, no el de la factura

- Fecha: 2026-06-19
- Commits: `4561c9b`, `48ae81e`
- Estado: vigente

## Contexto

`facturascli.codpais` hereda el país de la empresa, así que no sirve para saber si la venta es intracomunitaria.

## Decisión

`Lib/Modelo369::getData()` toma el país de `contactos.codpais` (contacto de facturación del cliente) y filtra por los países de la UE del core (`Paises::miembroUE`) sin `ESP`. Reino Unido queda fuera.

## Consecuencias

Cambiar el país de un cliente cambia retroactivamente sus ventas en el modelo. La lista de países depende de los datos del core.
