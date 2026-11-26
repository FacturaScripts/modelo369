# 0007: Cada régimen declara sus operaciones

- Estado: vigente

## Contexto

El régimen solo cambiaba los periodos y la cabecera del fichero. En el régimen exterior, `Modelo369File` metía todas las filas en la página de servicios `T36901`, también los bienes, aunque ese régimen solo admite prestaciones de servicios. Lo mismo pasaba con los servicios en la página de importación de bienes `T36910`.

## Decisión

`Modelo369::filterByRegime()` deja solo servicios en `external-oss` y solo bienes en `ioss`; la Unión (`oss`) admite las dos. La aplican la pantalla (y con ella el CSV y el TXT), la API y, por si se llama directamente, `Modelo369File::generate()`. La pantalla avisa con `model-369-excluded-by-regime` y la API con un aviso que dice la base quitada.

## Consecuencias

- Con solo bienes en el régimen exterior, el fichero sale «sin actividad».
- `getData()` sigue devolviendo todo, para que quien lo use desde otro plugin decida.
- El plugin sigue sin saber si una venta está acogida a un régimen u otro: el usuario elige el régimen y debe comprobarlo.
