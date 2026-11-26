#!/usr/bin/env python3
"""Sincroniza la documentación oficial del modelo 369 (IVA, regímenes especiales OSS/IOSS) en la carpeta Normativa.

Uso:
  python3 -I sincronizar.py <carpeta Normativa>

Descarga, solo de dominios oficiales (Sede de la AEAT, portal de desarrolladores de la AEAT y BOE):
- las páginas de ficha del procedimiento, ayuda técnica, ayuda de presentación por régimen (Unión, exterior de la Unión
  e importación), «IVA y comercio electrónico», novedades de normativa, manual práctico del IVA y guía del censal 036
  (se guarda su texto en paginas/),
- el diseño de registro del 369, la descripción de la presentación por fichero, los ficheros de ejemplo, las guías,
  folletos y notas explicativas enlazados,
- la normativa del BOE (Orden HAC/610/2021 y sus modificaciones, órdenes y reales decretos relacionados, Ley y
  Reglamento del IVA).

Estructura de salida: actual/ (última versión), historico/AAAA-MM-DD/ (versiones sustituidas), paginas/ (texto de las
páginas), manifest.json (url, sha256, tamaño, fechas y cabeceras) y .log_run.json (resultado de la última ejecución).
La TSL y la LOTL no se descargan aquí: son comunes a los plugins fiscales y las mantiene la skill download-fiscales
del núcleo FiscalES.
"""
import hashlib, json, os, re, shutil, sys, subprocess, html
from datetime import date
from urllib.parse import urljoin, urlparse, unquote

# Nombres cortos, comunes a los plugins fiscales (../FiscalES/.agents/skills/download-fiscales/scripts/nombres.py):
# Windows no admite rutas largas, así que ningún archivo guardado pasa de 60 caracteres.
sys.path.insert(0, os.path.join(os.path.dirname(os.path.realpath(__file__)), *[".."] * 5, "FiscalES", ".agents", "skills",
                                "download-fiscales", "scripts"))
from nombres import avisar, nombre_corto  # noqa: E402

ROOT = os.path.abspath(sys.argv[1])
TODAY = date.today().isoformat()
ALLOWED = {"sede.agenciatributaria.gob.es", "www2.agenciatributaria.gob.es", "www.agenciatributaria.es", "www.boe.es"}
UA = "Mozilla/5.0 (compatible; doc-sync)"
EXT = re.compile(r"\.(pdf|zip|7z|xsd|wsdl|xls|xlsx|xml|json|doc|docx|txt)(\?|$)", re.I)

SEDE = "https://sede.agenciatributaria.gob.es"
SEDE_HOST = urlparse(SEDE).netloc
AYUDA = SEDE + "/Sede/ayuda/consultas-informaticas"
IVA = SEDE + "/Sede/iva"
MANUALES = SEDE + "/Sede/ayuda/manuales-videos-folletos/manuales-practicos"
# Manual práctico del IVA vigente: la Sede conserva también los de años anteriores (2023 a 2025) con la misma estructura.
MANUAL_IVA = MANUALES + "/manual-iva-2026"

# Páginas semilla: desde ellas se rastrean recursivamente las de CRAWL_PREFIXES.
PAGES = [
    # ficha del procedimiento 369 (declaraciones OSS) y comprobación limitada
    SEDE + "/Sede/procedimientoini/G420.shtml",
    SEDE + "/Sede/procedimientos/G420.shtml",
    SEDE + "/Sede/tramitacion/G420.shtml",
    SEDE + "/Sede/procedimientoini/G422.shtml",
    SEDE + "/Sede/procedimientos/G422.shtml",
    SEDE + "/Sede/todas-gestiones/impuestos-tasas/iva/modelo-369-comprobacion-limitada-regimen-shop/gestiones.html",
    # ayuda técnica (diseño de registro, descripción de la presentación por fichero y ejemplos)
    AYUDA + "/presentacion-declaraciones-ayuda-tecnica/modelo-369.html",
    # ayuda de presentación del formulario: índice y una página por régimen (Unión, exterior de la Unión, importación)
    SEDE + "/Sede/Ayuda/369.html",
    SEDE + "/Sede/Ayuda/369/RegimenUnion.shtml",
    SEDE + "/Sede/Ayuda/369/RegimenExterior.shtml",
    SEDE + "/Sede/Ayuda/369/Regimenimport.shtml",
    SEDE + "/Sede/Ayuda/369/Ingadicional.shtml",
    # IVA y comercio electrónico: qué son los regímenes, quién y qué afecta, registro, presentación, guías y folletos
    IVA + "/iva-comercio-electronico.html",
    # novedades de normativa del IVA (órdenes, reales decretos y directivas de la reforma del comercio electrónico)
    IVA + "/novedades-iva/novedades-normativa.html",
    IVA + "/novedades-iva/novedades-normativa/orden-hfp-493-2022.html",
    # manual práctico del IVA: regímenes especiales de ventas a distancia y ventas intracomunitarias a distancia
    MANUAL_IVA + "/capitulo-06-regimenes-especiales-iva/reg-espec-ventas-distancia-entreg-servic.html",
    MANUAL_IVA + "/capitulo-03-entregas-realizadas-empresarios-profesionales/ventas-distancia/ventas-intracomunitarias-distancia.html",
    # guía práctica del censal 036: regímenes especiales del comercio intracomunitario (alta en la ventanilla única)
    MANUALES + "/guia-practica-cumplimentacion-modelo-censal-036/capitulo-11-regimenes-especiales-comercio-intracomunitario/"
    "ventas-distancia-intracomunitarias-bienes-prestaciones-electronica.html",
    # diseños de registro: solo se descarga el del modelo 369 (ver FILTROS_ENLACES)
    SEDE + "/Sede/ayuda/disenos-registro/modelos-300-399.html",
]
# Secciones oficiales que se rastrean completas: se siguen los enlaces .html/.shtml cuya ruta empieza por uno de estos prefijos.
CRAWL_PREFIXES = (
    "/Sede/Ayuda/369",
    "/Sede/ayuda/consultas-informaticas/presentacion-declaraciones-ayuda-tecnica/modelo-369",
    "/Sede/ayuda/manuales-videos-folletos/manuales-ayuda-presentacion/modelo-369",
    "/Sede/todas-gestiones/impuestos-tasas/iva/modelo-369",
    "/Sede/iva/iva-comercio-electronico",
    "/Sede/iva/novedades-iva/novedades-normativa",
    "/Sede/ayuda/manuales-videos-folletos/manuales-practicos/manual-iva-2026/capitulo-06-regimenes-especiales-iva/reg-espec-ventas-distancia-entreg-servic",
    "/Sede/ayuda/manuales-videos-folletos/manuales-practicos/manual-iva-2026/capitulo-03-entregas-realizadas-empresarios-profesionales/ventas-distancia",
    "/Sede/ayuda/manuales-videos-folletos/manuales-practicos/guia-practica-cumplimentacion-modelo-censal-036/capitulo-11-regimenes-especiales-comercio-intracomunitario",
)
# Solo interesa el 369 y lo que lo explica: se descartan el régimen antiguo de telecomunicaciones (modelo 368) y las
# novedades de normativa sin relación con las ventanillas únicas (fiscalidad energética y medidas temporales de importación).
# Las páginas de aduanas (declaración H7 de envíos de bajo valor) no se rastrean: son la declaración aduanera, no el 369.
EXCLUIR_PAGINAS = re.compile(r"iva-telecomunicaciones-servicios-electronicos|real-decreto-ley-12_2021|directiva-ue-2021_1159")
# Ficheros enlazados que no tienen relación con el 369 (ninguno por ahora; el patrón nunca coincide).
EXCLUIR_ENLACES = re.compile(r"(?!x)x")
# Fichas de procedimientos (.shtml): se guardan y se descargan sus ficheros, pero no se rastrean sus páginas (son menús del IVA).
SOLO_GUARDAR = re.compile(r"/Sede/(procedimientos|procedimientoini|tramitacion)/")
# De algunas páginas (listas de diseños de registro de todos los modelos) solo se descargan los enlaces que cumplan el filtro.
FILTROS_ENLACES = {
    "/Sede/ayuda/disenos-registro/modelos-300-399.html": re.compile(r"(?i)(?<!\d)369(?!\d)"),
}
MAX_PAGES = 300

DIRECT = [
    # diseño de registro y presentación por fichero (se descubren también desde la ayuda técnica, pero se fijan aquí por si cambia)
    (SEDE + "/static_files/Sede/Disenyo_registro/DR_300_399/archivos_21/DR369e21.xlsx", "actual", None),
    (SEDE + "/static_files/Sede/Consultas_Inf/Presentacion_declaraciones/IVA_mensuales_trimestrales/Modelo_369/"
     "Descripcion_PresentacionFichero369_v1.pdf", "actual", None),
    (SEDE + "/static_files/Sede/Consultas_Inf/Presentacion_declaraciones/IVA_mensuales_trimestrales/Modelo_369/"
     "DR_FicheroPresentacion_ejemplos.zip", "actual", None),
    # guías y notas explicativas de la ventanilla única
    (SEDE + "/static_files/Sede/Tema/IVA/Comercio_electr/Guia_ventanilla_unica.pdf", "actual", None),
    (SEDE + "/static_files/Sede/Tema/IVA/Comercio_electr/Notas_comercio_elec.pdf", "actual", None),
    # normativa del modelo 369: orden que lo aprueba y su única modificación
    ("https://www.boe.es/buscar/act.php?id=BOE-A-2021-10161", "actual/normativa", "BOE-A-2021-10161_Orden-HAC-610-2021_mod369.html"),
    ("https://www.boe.es/buscar/act.php?id=BOE-A-2022-9025", "actual/normativa", "BOE-A-2022-9025_Orden-HFP-493-2022.html"),
    # órdenes relacionadas: formulario 035 (alta, modificación y baja en las ventanillas únicas) y censales 036 y 037
    ("https://www.boe.es/buscar/act.php?id=BOE-A-2021-10162", "actual/normativa", "BOE-A-2021-10162_Orden-HAC-611-2021_form035.html"),
    ("https://www.boe.es/buscar/act.php?id=BOE-A-2021-10160", "actual/normativa", "BOE-A-2021-10160_Orden-HAC-609-2021_censales.html"),
    # procedimientos de presentación y de pago a los que remite la orden del 369
    ("https://www.boe.es/buscar/act.php?id=BOE-A-2013-12385", "actual/normativa", "BOE-A-2013-12385_Orden-HAP-2194-2013.html"),
    ("https://www.boe.es/buscar/act.php?id=BOE-A-2007-13223", "actual/normativa", "BOE-A-2007-13223_Orden-EHA-2027-2007.html"),
    # transposición de las directivas y reforma del Reglamento del IVA para las ventanillas únicas
    ("https://www.boe.es/buscar/act.php?id=BOE-A-2021-6872", "actual/normativa", "BOE-A-2021-6872_RD-ley-7-2021.html"),
    ("https://www.boe.es/buscar/act.php?id=BOE-A-2021-10026", "actual/normativa", "BOE-A-2021-10026_RD-424-2021.html"),
    # base legal: Ley y Reglamento del IVA
    ("https://www.boe.es/buscar/act.php?id=BOE-A-1992-28740", "actual/normativa", "BOE-A-1992-28740_Ley-37-1992-IVA.html"),
    ("https://www.boe.es/buscar/act.php?id=BOE-A-1992-28925", "actual/normativa", "BOE-A-1992-28925_RD-1624-1992-Reglamento-IVA.html"),
]

mpath = os.path.join(ROOT, "manifest.json")
manifest = json.load(open(mpath)) if os.path.exists(mpath) else {}
log = {"nuevos": [], "modificados": [], "iguales": 0, "errores": [], "paginas_cambiadas": [], "paginas_nuevas": [],
       "paginas_desaparecidas": [], "enlaces": {}}


def fetch(url):
    """Descarga con /usr/bin/curl (SecureTransport de macOS). Devuelve código HTTP, cuerpo, cabeceras y error."""
    url = url.replace(" ", "%20")  # algunos enlaces de la Sede llevan espacios en el nombre del fichero
    hdr = os.path.join(ROOT, ".hdr.tmp"); body = os.path.join(ROOT, ".body.tmp")
    r = subprocess.run(["/usr/bin/curl", "-sS", "-L", "-m", "120", "-A", UA, "-D", hdr, "-o", body, "-w", "%{http_code}", url],
                       capture_output=True, text=True)
    code = r.stdout.strip()
    heads = {}
    if os.path.exists(hdr):
        blocks = [b for b in open(hdr, errors="ignore").read().split("\r\n\r\n") if b.strip()]
        for ln in (blocks[-1] if blocks else "").splitlines():
            if ":" in ln:
                k, v = ln.split(":", 1); heads[k.strip().lower()] = v.strip()
    data = open(body, "rb").read() if os.path.exists(body) else b""
    for f in (hdr, body):
        if os.path.exists(f): os.remove(f)
    return code, data, heads, r.stderr.strip()


def store(url, data, heads, dest_dir, fname):
    """Guarda el fichero en dest_dir; si ya existía y cambió, mueve el anterior a historico/AAAA-MM-DD/."""
    if fname.lower().endswith(".html"):
        # el BOE añade parámetros aleatorios (?rnd=NNN) a sus scripts: se eliminan para no detectar cambios falsos
        data = re.sub(rb"\?rnd=\d+", b"", data)
    sha = hashlib.sha256(data).hexdigest()
    os.makedirs(os.path.join(ROOT, dest_dir), exist_ok=True)
    rel = os.path.join(dest_dir, fname)
    old = manifest.get(url)
    if old and old["sha256"] == sha:
        old["comprobado"] = TODAY
        log["iguales"] += 1
        return "igual"
    status = "nuevo"
    if old and os.path.exists(os.path.join(ROOT, old["ruta"])):
        hd = os.path.join(ROOT, "historico", TODAY, os.path.dirname(old["ruta"]))
        os.makedirs(hd, exist_ok=True)
        shutil.move(os.path.join(ROOT, old["ruta"]), os.path.join(hd, os.path.basename(old["ruta"])))
        status = "modificado"
    open(os.path.join(ROOT, rel), "wb").write(data)
    manifest[url] = {"url": url, "ruta": rel, "sha256": sha, "tamano": len(data), "descargado": TODAY, "comprobado": TODAY,
                     "etag": heads.get("etag"), "last_modified": heads.get("last-modified")}
    log["nuevos" if status == "nuevo" else "modificados"].append(rel)
    return status


def to_text(h):
    """Convierte el HTML de una página en Markdown sencillo conservando los enlaces."""
    h = re.sub(r"(?is)<(script|style|noscript)[^>]*>.*?</\1>", "", h)
    h = re.sub(r"(?i)<br\s*/?>|</(p|div|li|tr|h\d|ul|ol|table)>", "\n", h)
    h = re.sub(r"(?is)<a\s[^>]*href=[\"']([^\"']+)[\"'][^>]*>(.*?)</a>",
               lambda m: "[%s](%s)" % (re.sub(r"<[^>]+>", "", m.group(2)).strip(), m.group(1)), h)
    h = re.sub(r"<[^>]+>", "", h)
    h = html.unescape(h)
    h = re.sub(r"[ \t\r\f\v]+", " ", h)
    h = re.sub(r"\n\s*\n+", "\n\n", h)
    return h.strip() + "\n"


def slug(url):
    """Nombre del Markdown de una página: su ruta en la sede, acortada con nombre_corto() si pasa de 60 caracteres."""
    ruta = urlparse(url).path.split("/Sede/")[-1]
    ruta = re.sub(r"\.s?html$", "", ruta)
    return nombre_corto(re.sub(r"[^A-Za-z0-9._-]+", "_", ruta) + ".md")


links = {}
# 1) páginas: rastreo recursivo dentro de CRAWL_PREFIXES a partir de las semillas
queue, visited, saved = list(PAGES), set(), set()
while queue and len(visited) < MAX_PAGES:
    url = queue.pop(0)
    if url in visited: continue
    visited.add(url)
    code, data, heads, err = fetch(url)
    if code != "200" or not data:
        log["errores"].append((url, code, err)); continue
    h = data.decode("utf-8", errors="ignore")
    txt = "<!-- Fuente: %s -->\n\n" % url + to_text(h)
    fname = slug(url)
    saved.add(fname)
    pth = os.path.join(ROOT, "paginas", fname)
    os.makedirs(os.path.dirname(pth), exist_ok=True)
    prev = open(pth).read() if os.path.exists(pth) else None
    if prev is None: log["paginas_nuevas"].append(fname)
    elif prev != txt: log["paginas_cambiadas"].append(fname)
    open(pth, "w").write(txt)
    m = re.search(r"(?i)p[aá]gina actualizada[^\n]{0,80}", txt)
    if m: log.setdefault("actualizada", {})[fname] = re.sub(r"\s+", " ", m.group(0)).strip()
    seguir = not SOLO_GUARDAR.search(urlparse(url).path)
    filtro = FILTROS_ENLACES.get(urlparse(url).path)
    for href in re.findall(r"href=[\"']([^\"'#]+)[\"']", h):
        full = urljoin(url, html.unescape(href))
        pu = urlparse(full)
        if seguir and pu.netloc == SEDE_HOST and pu.path.endswith((".html", ".shtml")) and pu.path.startswith(CRAWL_PREFIXES) \
                and not EXCLUIR_PAGINAS.search(pu.path):
            clean = SEDE + pu.path
            if clean not in visited and clean not in queue: queue.append(clean)
        elif pu.netloc in ALLOWED and EXT.search(pu.path):
            if (filtro is None or filtro.search(os.path.basename(pu.path))) and not EXCLUIR_ENLACES.search(os.path.basename(pu.path)):
                links.setdefault(full, url)
if queue:
    log["errores"].append(("rastreo", "", "se alcanzó MAX_PAGES=%d; quedan %d páginas sin revisar" % (MAX_PAGES, len(queue))))
# páginas guardadas en ejecuciones anteriores que ya no se encuentran (borradas o sin enlace)
if os.path.isdir(os.path.join(ROOT, "paginas")):
    for f in sorted(os.listdir(os.path.join(ROOT, "paginas"))):
        if f.endswith(".md") and f not in saved:
            log["paginas_desaparecidas"].append(f)

# 2) ficheros directos
direct_urls = set()
for item in DIRECT:
    url, d = item[0], item[1]
    fname = nombre_corto(item[2] if len(item) > 2 and item[2] else unquote(os.path.basename(urlparse(url).path)))
    direct_urls.add(url)
    code, data, heads, err = fetch(url)
    if code != "200" or not data:
        log["errores"].append((url, code, err)); continue
    if fname.lower().endswith((".xsd", ".wsdl", ".xml")) and not data.lstrip(b"\xef\xbb\xbf \r\n\t").startswith(b"<?xml"):
        log["errores"].append((url, code, "no empieza por <?xml (posible HTML de mantenimiento); no guardado")); continue
    store(url, data, heads, d, fname)


# 3) enlaces extraídos de las páginas que no estén ya en la lista de ficheros directos
def norm(u): return u.split("?")[0].lower()


known = {norm(u) for u in direct_urls}
for full, origen in sorted(links.items()):
    if norm(full) in known: continue
    fname = nombre_corto(unquote(os.path.basename(urlparse(full).path)).replace(" ", "_"))
    code, data, heads, err = fetch(full)
    if code != "200" or not data:
        log["errores"].append((full, code, err)); continue
    store(full, data, heads, "actual", fname)
    log["enlaces"][full] = origen

json.dump(manifest, open(mpath, "w"), indent=1, ensure_ascii=False)
log["nombres_largos"] = [rel for rel, _ in avisar(ROOT)]
json.dump(log, open(os.path.join(ROOT, ".log_run.json"), "w"), indent=1, ensure_ascii=False)
print(json.dumps({k: (v if k not in ("enlaces", "actualizada") else len(v)) for k, v in log.items()}, indent=1, ensure_ascii=False))
