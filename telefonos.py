"""
============================================================
 TELÉFONOS  ·  Colombia, República Dominicana, Panamá, España, Venezuela
============================================================
normalizar(t, pais)  → "+507 6123 4567", "+34 612 345 678", "+58 414 123 4567"…
es_movil(t, pais)    → True si es celular (casi siempre tiene WhatsApp)
pais_de_texto(txt)   → "CO" | "DO" | "PA" | "ES" | "VE" | ""  (por nombre de
                       país o ciudad: "Madrid", "Santo Domingo", "Caracas"…)

Si el número trae prefijo internacional (+507, 0034…) se respeta. Si no,
se usa el país de la zona/ciudad del lead y, en último caso, el país de la
búsqueda (PAIS_ACTUAL, lo fija el motor al iniciar).
"""
import re
import unicodedata

PAIS_ACTUAL = "CO"

# código de país → (código ISO, longitudes nacionales válidas)
CODIGOS = [("507", "PA", (7, 8)), ("57", "CO", (7, 10)), ("58", "VE", (10,)),
           ("34", "ES", (9,)), ("1", "DO", (10,))]
MOVIL_VE = ("412", "414", "416", "422", "424", "426")
DO_AREAS = ("809", "829", "849")

PALABRAS_PAIS = {
    "PA": ("panama", "panamá", "san miguelito", "david, ", "colon, panam", "chitre",
           "boquete", "bocas del toro", "la chorrera", "penonome"),
    "ES": ("espana", "españa", "spain", "madrid", "barcelona", "sevilla", "malaga",
           "málaga", "bilbao", "zaragoza", "alicante", "murcia", "palma", "valencia, esp",
           "granada", "cordoba, esp", "valladolid", "vigo", "gijon"),
    "VE": ("venezuela", "caracas", "maracaibo", "barquisimeto", "maracay", "valencia, ven",
           "valencia, carabobo", "puerto la cruz", "merida, ven", "barcelona, anz",
           "ciudad guayana", "puerto ordaz", "san cristobal, tach"),
    "DO": ("republica dominicana", "república dominicana", "dominicana", "santo domingo",
           "punta cana", "bavaro", "bávaro", "puerto plata", "samana", "samaná",
           "las terrenas", "la romana", "santiago de los caballeros", "jarabacoa",
           "bayahibe", "juan dolio", "cabarete", "sosua"),
    "CO": ("colombia", "bogota", "bogotá", "medellin", "medellín", "cali", "barranquilla",
           "cartagena", "bucaramanga", "ibague", "ibagué", "pereira", "manizales",
           "santa marta", "cucuta", "cúcuta", "villavicencio", "pasto", "neiva", "armenia"),
}


def _sin_tildes(t):
    return unicodedata.normalize("NFKD", t or "").encode("ascii", "ignore").decode().lower()


def pais_de_texto(txt):
    """País más probable según los nombres que aparecen en el texto."""
    t = (txt or "").lower()
    ta = _sin_tildes(txt)
    votos = {}
    for pais, palabras in PALABRAS_PAIS.items():
        for p in palabras:
            if p in t or _sin_tildes(p) in ta:
                # el nombre del país pesa más que una ciudad
                votos[pais] = votos.get(pais, 0) + (3 if p in ("panama", "panamá", "espana",
                    "españa", "spain", "venezuela", "colombia", "republica dominicana",
                    "república dominicana", "dominicana") else 1)
    return max(votos, key=votos.get) if votos else ""


def _separar(t, pais):
    """Devuelve (iso, número nacional en dígitos) o ("", dígitos)."""
    if not t:
        return "", ""
    crudo = t.strip()
    d = re.sub(r"[^\d]", "", crudo)
    internacional = crudo.startswith("+") or d.startswith("00")
    if d.startswith("00"):
        d = d[2:]
    if internacional:
        for cc, iso, largos in CODIGOS:
            if d.startswith(cc) and len(d) - len(cc) in largos:
                return iso, d[len(cc):]
        return "", d
    # sin "+": ¿viene con el código pegado? (573001234567, 50761234567, 34612345678…)
    for cc, iso, largos in CODIGOS:
        if cc == "1":
            continue
        if d.startswith(cc) and len(d) - len(cc) in largos and len(d) >= 11:
            return iso, d[len(cc):]
    if len(d) == 11 and d.startswith("1") and d[1:4] in DO_AREAS:
        return "DO", d[1:]
    # formas nacionales inconfundibles
    if len(d) == 10 and d[:3] in DO_AREAS:
        return "DO", d
    if len(d) == 11 and d.startswith("0") and d[1:4] in MOVIL_VE + ("212",) or \
            (len(d) == 11 and d.startswith("02")):
        return "VE", d[1:]
    if len(d) == 10 and d.startswith("3"):
        return "CO", d
    # depende del país de la búsqueda
    pais = pais or PAIS_ACTUAL
    if pais == "PA" and len(d) in (7, 8):
        return "PA", d
    if pais == "ES" and len(d) == 9 and d[0] in "6789":
        return "ES", d
    if pais == "VE":
        if len(d) == 11 and d.startswith("0"):
            return "VE", d[1:]
        if len(d) == 10:
            return "VE", d
    if pais == "CO" and len(d) == 10 and d.startswith("60"):
        return "CO", d
    return "", d


def normalizar(t, pais=None):
    iso, d = _separar(t, pais)
    if iso == "CO":
        if len(d) == 10 and d.startswith("3"):
            return f"+57 {d[:3]} {d[3:]}"
        if len(d) == 10:
            return f"+57 {d[:3]} {d[3:]}"
        return f"{d[:3]} {d[3:]}" if len(d) == 7 else (t or "").strip()
    if iso == "DO":
        return f"+1 {d[:3]} {d[3:6]} {d[6:]}"
    if iso == "PA":
        return f"+507 {d[:4]} {d[4:]}" if len(d) == 8 else f"+507 {d[:3]} {d[3:]}"
    if iso == "ES":
        return f"+34 {d[:3]} {d[3:6]} {d[6:]}"
    if iso == "VE":
        return f"+58 {d[:3]} {d[3:6]} {d[6:]}"
    if len(d) == 7 and (pais or PAIS_ACTUAL) == "CO":   # fijo local colombiano
        return f"{d[:3]} {d[3:]}"
    return (t or "").strip()


def es_movil(t, pais=None):
    iso, d = _separar(t, pais)
    return ((iso == "CO" and len(d) == 10 and d.startswith("3")) or
            (iso == "DO" and d[:3] in DO_AREAS) or
            (iso == "PA" and len(d) == 8 and d.startswith("6")) or
            (iso == "ES" and len(d) == 9 and d[0] in "67") or
            (iso == "VE" and d[:3] in MOVIL_VE))


def digitos_wa(t, pais=None):
    """Número para wa.me (código de país + nacional, solo dígitos)."""
    iso, d = _separar(t, pais)
    cc = {"CO": "57", "DO": "1", "PA": "507", "ES": "34", "VE": "58"}.get(iso)
    return f"{cc}{d}" if cc else re.sub(r"[^\d]", "", t or "")
