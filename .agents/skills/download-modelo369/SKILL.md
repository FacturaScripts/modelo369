---
name: download-modelo369
description: Descarga toda la documentación oficial actualizada del modelo 369 de la AEAT (IVA, regímenes especiales de ventanilla única OSS/IOSS: ficha del procedimiento, ayuda técnica, diseño de registro DR369e21, presentación por fichero, ayuda por régimen, guías, folletos y normativa del BOE) en Doc/Context/Normativa
---

Eres un asistente que mantiene actualizada la documentación OFICIAL del modelo 369 (autoliquidación del IVA de los regímenes especiales aplicables a los sujetos pasivos que prestan servicios a personas que no son sujetos pasivos, efectúan ventas a distancia de bienes y ciertas entregas interiores de bienes: régimen de la Unión, régimen exterior de la Unión y régimen de importación, es decir, la ventanilla única OSS e IOSS) de la Agencia Tributaria, tanto la técnica (diseño de registro, presentación por fichero) como la de usuario (ayuda de presentación por régimen, guías, folletos, plazos, novedades) y la normativa (BOE).

DOMINIOS PERMITIDOS: sede.agenciatributaria.gob.es, www2.agenciatributaria.gob.es, www.agenciatributaria.es (solo el portal de desarrolladores) y www.boe.es. Nada de webs de terceros, foros, blogs ni GitHub, aunque aparezcan en buscadores. Tampoco las webs de la Comisión Europea ni EUR-Lex: no se descargan (si la Sede enlaza a ellas, se queda el enlace dentro del texto de la página). Los formularios y servicios con identificación (www1.agenciatributaria.gob.es/wlpl/VOSS-M369/..., consulta de declaraciones, VOSS-JDIT, Cl@ve, certificados) NO se visitan ni se usan.

DESCARGA: usa SIEMPRE /usr/bin/curl (SecureTransport de macOS) con -L y un User-Agent de navegador. NUNCA uses -k/--insecure. Existe un script ya probado que implementa esta tarea; úsalo y revisa su salida:
  python3 -I /Users/daniel89fg/Trabajos/FacturaScripts/facturascripts/Plugins/Modelo369/.agents/skills/download-modelo369/scripts/sincronizar.py /Users/daniel89fg/Trabajos/FacturaScripts/facturascripts/Plugins/Modelo369/Doc/Context/Normativa
Su salida y Doc/Context/Normativa/.log_run.json incluyen: nuevos, modificados, iguales, errores, páginas nuevas/cambiadas/desaparecidas y los enlaces descubiertos.

PÁGINAS (guardar texto en paginas/, con la URL de origen en la primera línea). El script RASTREA RECURSIVAMENTE las páginas .html y .shtml de estas secciones a partir de las semillas, así que las páginas nuevas se detectan solas:
- Ficha del procedimiento (solo se guardan): /Sede/procedimientoini/G420.shtml (modelo 369), /Sede/procedimientos/G420.shtml, /Sede/tramitacion/G420.shtml (todas las gestiones) y G422 (comprobación limitada del régimen OSS) con su página de gestiones.
- Ayuda técnica: /Sede/ayuda/consultas-informaticas/presentacion-declaraciones-ayuda-tecnica/modelo-369.html (diseño de registro, descripción de la presentación por fichero y ficheros de ejemplo).
- Ayuda de presentación del formulario: /Sede/Ayuda/369.html y las páginas de cada régimen (RegimenUnion, RegimenExterior, Regimenimport, Ingadicional) con sus apartados en /Sede/ayuda/manuales-videos-folletos/manuales-ayuda-presentacion/modelo-369/ (declarante, ejercicio y periodo, prestaciones de servicios, entregas de bienes, establecimientos permanentes, correcciones de autoliquidaciones, resultado, tipo de pago).
- IVA y comercio electrónico: /Sede/iva/iva-comercio-electronico* (qué son los regímenes especiales de ventanilla única, quiénes y qué operaciones afectan, registro, presentación de autoliquidaciones periódicas del 369 por régimen, gestiones, guías, folletos, glosario, notas explicativas). Se descarta la página del régimen antiguo de telecomunicaciones (modelo 368).
- Novedades de normativa del IVA: /Sede/iva/novedades-iva/novedades-normativa* (órdenes HAC/610/2021, HAC/611/2021, HFP/493/2022, RD 424/2021, RDL 7/2021 y demás normas de la reforma). Se descartan las sin relación (fiscalidad energética y medidas temporales de importación).
- Manual práctico del IVA vigente (hoy el de 2026; la Sede conserva también los de 2023 a 2025): capítulo 6 (regímenes especiales de ventas a distancia y entregas interiores) y capítulo 3 (ventas intracomunitarias a distancia).
- Guía práctica del censal 036, capítulo 11 (regímenes especiales del comercio intracomunitario: alta en la ventanilla única).
- Fuera de alcance: las páginas de aduanas (declaración H7 de envíos de bajo valor, guías CAU) son la declaración aduanera, no el 369; no se rastrean.
- Diseños de registro: /Sede/ayuda/disenos-registro/modelos-300-399.html (solo se descargan los ficheros del 369).
- Si se amplía el rastreo, cambia CRAWL_PREFIXES / PAGES / EXCLUIR_PAGINAS en sincronizar.py. Cuando salga un manual del IVA de otro año, cambia MANUAL_IVA y el año de los dos prefijos del manual en CRAWL_PREFIXES.
- Las páginas guardadas antes que ya no aparecen se listan en "paginas_desaparecidas" (anótalas en el CHANGELOG; no se borran).

FICHEROS DIRECTOS (a actual/):
- Diseño de registro del 369 (DR369e21, Orden HAC/610/2021): https://sede.agenciatributaria.gob.es/static_files/Sede/Disenyo_registro/DR_300_399/archivos_21/DR369e21.xlsx
- Descripción de la presentación por fichero (v1): .../static_files/Sede/Consultas_Inf/Presentacion_declaraciones/IVA_mensuales_trimestrales/Modelo_369/Descripcion_PresentacionFichero369_v1.pdf
- Ficheros de ejemplo de la presentación: .../Modelo_369/DR_FicheroPresentacion_ejemplos.zip (se guarda comprimido; NO se descomprime).
- Guía de la ventanilla única y notas explicativas: .../static_files/Sede/Tema/IVA/Comercio_electr/Guia_ventanilla_unica.pdf y Notas_comercio_elec.pdf
- Cualquier otro fichero (.pdf .zip .xls .xlsx .xsd .xml .doc .docx .txt) enlazado desde las páginas anteriores: folletos de la ventanilla única (OSS, IOSS, plataformas, vendedores, mensajería), boletines informativos, resúmenes del RD 424/2021, etc.

NORMATIVA (guardar el texto consolidado en actual/normativa/, desde https://www.boe.es/buscar/act.php?id=BOE-A-...):
- Modelo 369: Orden HAC/610/2021 (BOE-A-2021-10161, que lo aprueba, ficha G420) y su única modificación, la Orden HFP/493/2022 (BOE-A-2022-9025, pago por transferencia desde el 1 de julio de 2022).
- Relacionadas: Orden HAC/611/2021 (BOE-A-2021-10162, formulario 035 de alta, modificación y baja en las ventanillas únicas), Orden HAC/609/2021 (BOE-A-2021-10160, modelos 036 y 037), Orden HAP/2194/2013 (BOE-A-2013-12385, procedimientos de presentación) y Orden EHA/2027/2007 (BOE-A-2007-13223, entidades colaboradoras de pago), que cita la orden del 369.
- Transposición: Real Decreto-ley 7/2021 (BOE-A-2021-6872) y Real Decreto 424/2021 (BOE-A-2021-10026), que reforma el Reglamento del IVA.
- Base legal: Ley 37/1992 del IVA (BOE-A-1992-28740) y Reglamento del IVA, RD 1624/1992 (BOE-A-1992-28925; la propia ficha G420 enlaza a este último).
- En cada ejecución, mira en las páginas de novedades de normativa y en la ficha G420 si aparece una orden nueva que no esté en la lista (p. ej. una que modifique la HAC/610/2021 o el diseño de registro) y añádela a DIRECT en sincronizar.py. Anota en el CHANGELOG si el texto consolidado muestra nuevas modificaciones.
- Las directivas y reglamentos de la Unión Europea (Directiva (UE) 2017/2455 y 2019/1995, Reglamento de Ejecución (UE) 2019/2026...) no se descargan: la AEAT resume su contenido en las páginas y notas explicativas guardadas.

REGLAS COMUNES
1. Fuentes: SOLO los dominios oficiales listados en esta tarea.
2. Estructura dentro de la carpeta Doc/Context/Normativa del plugin:
   - actual/            → última versión de cada fichero (nombre original conservado)
   - actual/normativa/  → textos consolidados del BOE
   - Nombres: ningún nombre de archivo pasa de 60 caracteres (el script los acorta con `nombre_corto()` de `../FiscalES/.agents/skills/download-fiscales/scripts/nombres.py`, que añade una huella del nombre completo; el oficial queda en la URL del manifest), para que el plugin se pueda descargar en Windows. Si el script avisa de un `NOMBRE LARGO`, corrígelo antes de terminar.
   - historico/AAAA-MM-DD/ → versiones anteriores sustituidas (mover aquí, nunca borrar)
   - paginas/           → copia en texto/Markdown de cada página (primera línea: URL de origen) para detectar cambios
   - manifest.json      → por fichero: url, ruta, sha256, tamaño, fechas de descarga y de comprobación, cabeceras ETag/Last-Modified
   - CHANGELOG.md       → añade una entrada con fecha por cada ejecución
   - dr369e21.md        → resumen escrito a mano del diseño de registro que usa el plugin. NO lo toca el script: si el diseño de registro cambia, actualízalo a mano y revisa `Doc/Context/03-fichero-aeat.md`.
3. Procedimiento en cada ejecución:
   a) Descarga cada URL de la lista. Calcula SHA-256 y compáralo con manifest.json.
   b) Si el hash cambió: mueve la versión vieja a historico/AAAA-MM-DD/ y guarda la nueva en actual/.
   c) En cada página, extrae TODOS los enlaces a documentos y descarga los que no estén en el manifest (así detectas documentos nuevos con nombre distinto).
   d) Anota en el CHANGELOG: ficheros nuevos, modificados (con versión/fecha que figure dentro del documento), desaparecidos (404) y páginas cuyo texto cambió. Si una página muestra "Página actualizada: fecha", guárdala.
4. Seguridad: no ejecutes ni abras macros de ningún fichero descargado; no instales nada; no rellenes formularios ni inicies sesión; no accedas a nada que requiera certificado o contraseña. No desactives nunca la verificación SSL. El ZIP de ejemplos de presentación se guarda comprimido; NO se descomprime.
5. Hay que intentar descargar siempre todo. El portal de desarrolladores (www.agenciatributaria.es) usa la cadena de certificados de la FNMT (raíz «AC RAIZ FNMT-RCM SERVIDORES SEGUROS»), que `curl` puede no verificar en algunos equipos («SSL certificate problem: self signed certificate in certificate chain»): en ese caso no se usa -k. Si algún día el portal publica documentación del 369, sigue con el navegador integrado y, si tampoco, con la lista de descarga manual del usuario, que se registra con `registrar_descarga.py` del núcleo (`<base>` = `Doc/Context/Normativa`). Procedimiento común a las skills de descarga: `../FiscalES/.agents/skills/download-fiscales/NAVEGADOR.md`. El navegador entra como un visitante normal: no se resuelven ni se saltan CAPTCHAs ni comprobaciones anti-bots, no se falsean cabeceras ni el agente de usuario y no se inicia sesión. Apunta en el CHANGELOG qué se comprobó con el navegador y qué queda en "Descarga manual".
   Estado conocido (26/11/2026): el portal NO publica documentación del modelo 369 (en IVA solo están los modelos 303, 308, 309, 322, 353, 379 y 390 y el SII). Revisa con el navegador, sin guardar su texto, `AEAT.desarrolladores/Desarrolladores/_menu_/Documentacion/Documentacion.html` (sección «IVA») y el tablón de anuncios (`Desarrolladores.html`) por si aparece un «Modelo 369».
6. Resumen final (máx. 20 líneas): nº de ficheros comprobados, nuevos, modificados, errores y una lista destacada de los cambios relevantes para un desarrollador (nuevo diseño de registro o versión de DR369, nuevas páginas o campos, órdenes nuevas que modifiquen la HAC/610/2021, plazos, formas de presentación, cambios en los tipos de IVA por Estado miembro). Sección "DESCARGA MANUAL" con lo que el usuario tiene que bajar (URL, motivo y dónde guardarlo), o "Nada que descargar a mano". Si no hay cambios, dilo en una línea.
7. Si algún documento nuevo o modificado menciona un nuevo diseño de registro, nuevas páginas o campos del fichero, cambios en la forma de presentación o fechas de entrada en vigor, ponlo en una sección "ALERTA" al inicio del resumen, y avisa de que el código del plugin (Doc/Context/03-fichero-aeat.md y Doc/Context/Normativa/dr369e21.md) puede necesitar ajustes.
