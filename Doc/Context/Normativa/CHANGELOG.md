# CHANGELOG – Documentación oficial del modelo 369 (IVA, ventanilla única OSS/IOSS)

## 2026-11-26 (primera ejecución, carpeta sin documentación oficial descargada)

### Qué se ha descargado
- **Páginas (108)** en `paginas/`, con la URL de origen en la primera línea: ficha del procedimiento G420 (modelo 369) y
  G422 (comprobación limitada), ayuda técnica del 369, ayuda de presentación del formulario (índice, un apartado por
  régimen —Unión, exterior de la Unión e importación— e ingreso adicional), «IVA y comercio electrónico» (regímenes,
  quiénes y qué operaciones afectan, registro, presentación del 369 por régimen, gestiones, guías, folletos, glosario y
  notas explicativas), novedades de normativa del IVA, capítulos 3 y 6 del manual práctico del IVA 2026 y capítulo 11 de
  la guía del censal 036.
- **Diseño y presentación por fichero** (`actual/`): `DR369e21.xlsx` (diseño de registro, actualizado el 17/09/2021;
  `Last-Modified` 20/09/2021), `Descripcion_PresentacionFichero369_v1.pdf` (instrucciones, 13/09/2021) y
  `DR_FicheroPresentacion_ejemplos.zip` (ficheros de ejemplo, 30/08/2021; **sin descomprimir**).
- **Guías y notas** (`actual/`): `Guia_ventanilla_unica.pdf` (09/12/2021), `Notas_comercio_elec.pdf` (notas explicativas
  de la Comisión alojadas en la Sede, 07/08/2023), los siete folletos de la ventanilla única (OSS, IOSS, plataformas,
  vendedores, nuevas normas, consumidores y mensajería), `Bolinform_RD_ley_7-2021.pdf` y `RD_424_2021.pdf`.
- **Formulario normalizado de registros de operaciones** (`actual/`): `Documento_tecnico_1._XSD_User_Gide.pdf`,
  `Estructura_XML.pdf`, `Documento_tecnico_2_Esquema_XSD.xsd` y `Documento_tecnico_3.xsd` (diciembre de 2021). Son del
  registro de operaciones de intermediarios y plataformas, no del fichero TXT del 369: el plugin no los usa.
- **Normativa del BOE** (`actual/normativa/`, 10 textos consolidados): Orden HAC/610/2021 (aprueba el 369) y su única
  modificación, Orden HFP/493/2022; Orden HAC/611/2021 (formulario 035) y HAC/609/2021 (censales 036 y 037); Orden
  HAP/2194/2013 y EHA/2027/2007, que cita la del 369; Real Decreto-ley 7/2021 y Real Decreto 424/2021; Ley 37/1992 del
  IVA y Reglamento del IVA (RD 1624/1992). Además `BOE-A-2021-8747.pdf` (RD 366/2021), que la Sede lista entre las
  novedades de normativa del IVA.
- Total: **29 ficheros** en el manifest, sin nombres largos. Segunda ejecución sin cambios (29 iguales, 0 errores).

### Versiones vigentes comprobadas
- Modelo 369: diseño de registro **DR369e21** (versión 1.1 de septiembre de 2021, Orden HAC/610/2021, efectos desde el
  1 de julio de 2021) y descripción de la presentación por fichero **v1**. El fichero TXT contiene una única declaración
  de un único declarante y régimen. Página de ayuda técnica actualizada el 19/11/2026 y ficha G420 el 28/09/2026.
- Orden HAC/610/2021: solo consta una modificación, la **HFP/493/2022** (pago por transferencia, desde el 1 de julio de
  2022); no toca el diseño de registro. Una vez presentada la autoliquidación no se modifica: las correcciones van en una
  posterior, dentro de los tres años.
- Presentación: por formulario (un trámite por régimen) o por fichero TXT; ambas con certificado o DNI electrónico. El
  ingreso adicional de una declaración ya presentada tiene su propio trámite.
- Manual práctico del IVA: la Sede conserva los de 2023 a 2025 y el vigente de 2026; la skill descarga el de 2026.

### ALERTA
- Ninguna: no hay diseño de registro posterior a DR369e21 ni órdenes nuevas que modifiquen la HAC/610/2021 distintas de la
  HFP/493/2022. El resumen `dr369e21.md` (escrito a mano) sigue siendo el que usa el plugin.

### Descarga manual
- Nada que descargar a mano. El portal de desarrolladores (`www.agenciatributaria.es`) **no publica documentación del
  modelo 369**: se revisó con el navegador integrado la página `Documentacion/Documentacion.html` y en la sección «IVA»
  solo constan los modelos 303, 308, 309, 322, 353, 379 (CESOP) y 390 y el SII. Su texto no se guarda en `paginas/`. Vuelve
  a mirarla en cada ejecución por si aparece un «Modelo 369».

### Decisiones de alcance
- Se excluyen las páginas de aduanas (declaración H7 de envíos de bajo valor, guía CAU, FAQ de particulares): son la
  declaración aduanera del régimen de importación, no el 369.
- No se descargan directivas ni reglamentos de la Unión Europea (EUR-Lex, Comisión Europea) por no ser dominios de la
  AEAT ni del BOE; la Sede resume su contenido en las páginas y notas explicativas guardadas.
- Se excluye el régimen antiguo de telecomunicaciones (modelo 368) y las novedades de normativa sin relación con las
  ventanillas únicas (RDL 12/2021 de fiscalidad energética y Directiva (UE) 2021/1159).
