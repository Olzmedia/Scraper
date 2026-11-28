"""
============================================================
 TELÉFONOS  ·  cualquier país del mundo
============================================================
Usa 'phonenumbers' (la biblioteca de Google con las reglas de numeración
de todos los países, la misma base que usan Android y WhatsApp).

normalizar(t, pais)  → "+34 612 34 56 78", "+49 30 12345678", "+57 300 1234567"
pais_de(t, pais)     → "ES", "DE", "CO"… (país del número)
es_movil(t, pais)    → True si es celular (casi siempre tiene WhatsApp)
bandera(iso)         → 🇪🇸
pais_de_texto(txt)   → país por nombre de país o ciudad ("Berlín", "Lisboa"…)

Si el número trae código (+33, 0049…) se respeta siempre. Si no, se usa el
país de la zona/ciudad del lead; si tampoco se sabe, PAIS_ACTUAL (el de la
búsqueda, lo fija el motor al iniciar o el usuario en la app).
"""
import re
import unicodedata

try:
    import phonenumbers
    from phonenumbers import PhoneNumberFormat, PhoneNumberType
except ImportError:          # sin la biblioteca: reglas básicas de respaldo
    phonenumbers = None

PAIS_ACTUAL = "CO"

# ------------------------------------------------------------
#  países: nombres (es/en/idioma local) y ciudades principales
# ------------------------------------------------------------
PAISES = {
    # Europa
    "ES": ("España", "spain", "espana", "madrid", "barcelona", "sevilla", "malaga", "bilbao",
           "zaragoza", "alicante", "murcia", "palma de mallorca", "granada", "valladolid",
           "vigo", "gijon", "las palmas", "tenerife", "marbella", "ibiza", "san sebastian",
           "valencia, esp", "cordoba, esp"),
    "PT": ("Portugal", "lisboa", "lisbon", "oporto", "porto", "braga", "coimbra", "faro",
           "funchal", "aveiro"),
    "FR": ("Francia", "france", "paris", "parís", "marsella", "marseille", "lyon", "toulouse",
           "niza", "nice", "nantes", "estrasburgo", "strasbourg", "burdeos", "bordeaux", "lille",
           "montpellier"),
    "IT": ("Italia", "italy", "roma", "rome", "milan", "milán", "milano", "napoles", "napoli",
           "turin", "torino", "florencia", "firenze", "venecia", "venezia", "bolonia", "bologna",
           "genova", "palermo", "verona", "bari"),
    "DE": ("Alemania", "germany", "deutschland", "berlin", "berlín", "munich", "múnich",
           "munchen", "hamburgo", "hamburg", "frankfurt", "francfort", "colonia", "koln",
           "stuttgart", "dusseldorf", "leipzig", "dresde", "dresden", "nuremberg", "bremen"),
    "GB": ("Reino Unido", "united kingdom", "inglaterra", "england", "escocia",
           "scotland", "gales", "wales", "londres", "london", "manchester", "birmingham",
           "liverpool", "leeds", "glasgow", "edimburgo", "edinburgh", "bristol", "cardiff"),
    "IE": ("Irlanda", "ireland", "dublin", "dublín", "cork", "galway", "limerick"),
    "NL": ("Países Bajos", "paises bajos", "holanda", "netherlands", "amsterdam", "ámsterdam",
           "rotterdam", "la haya", "the hague", "utrecht", "eindhoven"),
    "BE": ("Bélgica", "belgica", "belgium", "bruselas", "brussels", "bruxelles", "amberes",
           "antwerp", "gante", "gent", "brujas", "lieja", "liege"),
    "LU": ("Luxemburgo", "luxembourg"),
    "CH": ("Suiza", "switzerland", "schweiz", "zurich", "zúrich", "ginebra", "geneve", "geneva",
           "basilea", "basel", "berna", "bern", "lausana", "lausanne", "lugano"),
    "AT": ("Austria", "viena", "vienna", "wien", "salzburgo", "salzburg", "graz", "innsbruck",
           "linz"),
    "DK": ("Dinamarca", "denmark", "copenhague", "copenhagen", "aarhus", "odense"),
    "SE": ("Suecia", "sweden", "estocolmo", "stockholm", "gotemburgo", "goteborg", "malmo"),
    "NO": ("Noruega", "norway", "oslo", "bergen", "trondheim", "stavanger"),
    "FI": ("Finlandia", "finland", "helsinki", "espoo", "tampere", "turku"),
    "IS": ("Islandia", "iceland", "reikiavik", "reykjavik"),
    "PL": ("Polonia", "poland", "polska", "varsovia", "warsaw", "warszawa", "cracovia", "krakow",
           "breslavia", "wroclaw", "gdansk", "poznan", "lodz"),
    "CZ": ("República Checa", "republica checa", "chequia", "czech", "praga", "prague", "praha",
           "brno", "ostrava"),
    "SK": ("Eslovaquia", "slovakia", "bratislava", "kosice"),
    "HU": ("Hungría", "hungria", "hungary", "budapest", "debrecen"),
    "RO": ("Rumania", "rumanía", "romania", "bucarest", "bucharest", "cluj", "timisoara", "iasi"),
    "BG": ("Bulgaria", "sofia", "sofía", "plovdiv", "varna"),
    "GR": ("Grecia", "greece", "atenas", "athens", "salonica", "tesalonica", "thessaloniki",
           "creta", "heraklion"),
    "HR": ("Croacia", "croatia", "zagreb", "split", "dubrovnik", "rijeka"),
    "SI": ("Eslovenia", "slovenia", "liubliana", "ljubljana"),
    "RS": ("Serbia", "belgrado", "belgrade", "novi sad"),
    "BA": ("Bosnia", "sarajevo"),
    "AL": ("Albania", "tirana"),
    "MK": ("Macedonia", "skopie", "skopje"),
    "ME": ("Montenegro", "podgorica"),
    "MT": ("Malta", "la valeta", "valletta"),
    "CY": ("Chipre", "cyprus", "nicosia", "limasol", "limassol"),
    "EE": ("Estonia", "tallin", "tallinn", "tartu"),
    "LV": ("Letonia", "latvia", "riga"),
    "LT": ("Lituania", "lithuania", "vilna", "vilnius", "kaunas"),
    "UA": ("Ucrania", "ukraine", "kiev", "kyiv", "kiev", "leopolis", "lviv", "odesa", "jarkov"),
    "MD": ("Moldavia", "moldova", "chisinau"),
    "BY": ("Bielorrusia", "belarus", "minsk"),
    "RU": ("Rusia", "russia", "moscu", "moscú", "moscow", "san petersburgo"),
    "TR": ("Turquía", "turquia", "turkey", "estambul", "istanbul", "ankara", "esmirna", "izmir",
           "antalya"),
    "AD": ("Andorra",), "MC": ("Mónaco", "monaco"), "SM": ("San Marino",),
    "LI": ("Liechtenstein", "vaduz"),
    # América
    "CO": ("Colombia", "bogota", "bogotá", "medellin", "medellín", "cali", "barranquilla",
           "cartagena", "bucaramanga", "ibague", "ibagué", "pereira", "manizales", "santa marta",
           "cucuta", "cúcuta", "villavicencio", "pasto", "neiva", "armenia"),
    "DO": ("República Dominicana", "republica dominicana", "dominicana", "santo domingo",
           "punta cana", "bavaro", "bávaro", "puerto plata", "samana", "samaná", "las terrenas",
           "la romana", "santiago de los caballeros", "jarabacoa", "bayahibe", "juan dolio",
           "cabarete", "sosua"),
    "PA": ("Panamá", "panama", "san miguelito", "david, ", "colon, panam", "chitre", "boquete",
           "bocas del toro", "la chorrera", "penonome"),
    "VE": ("Venezuela", "caracas", "maracaibo", "barquisimeto", "maracay", "valencia, ven",
           "valencia, carabobo", "puerto la cruz", "puerto ordaz", "ciudad guayana"),
    "MX": ("México", "mexico", "cdmx", "ciudad de mexico", "guadalajara", "monterrey", "puebla",
           "tijuana", "cancun", "cancún", "merida, mex", "queretaro", "querétaro"),
    "US": ("Estados Unidos", "united states", "eeuu", "miami", "new york", "nueva york",
           "los angeles", "houston", "orlando", "chicago", "dallas", "atlanta", "san francisco"),
    "CA": ("Canadá", "canada", "toronto", "montreal", "vancouver", "ottawa", "calgary"),
    "PR": ("Puerto Rico", "san juan, pr"),
    "CR": ("Costa Rica", "san jose, cr", "san josé, costa"),
    "GT": ("Guatemala", "ciudad de guatemala", "antigua guatemala"),
    "SV": ("El Salvador", "san salvador"), "HN": ("Honduras", "tegucigalpa", "san pedro sula"),
    "NI": ("Nicaragua", "managua"), "CU": ("Cuba", "la habana"),
    "EC": ("Ecuador", "quito", "guayaquil", "cuenca, ec"), "PE": ("Perú", "peru", "lima",
           "arequipa", "cusco", "trujillo, per"),
    "BO": ("Bolivia", "la paz, bol", "santa cruz de la sierra", "cochabamba"),
    "CL": ("Chile", "santiago de chile", "valparaiso", "viña del mar", "concepcion, chi"),
    "AR": ("Argentina", "buenos aires", "cordoba, arg", "rosario", "mendoza", "mar del plata"),
    "UY": ("Uruguay", "montevideo", "punta del este"), "PY": ("Paraguay", "asuncion",
           "asunción"),
    "BR": ("Brasil", "brazil", "sao paulo", "são paulo", "rio de janeiro", "brasilia",
           "salvador de bahia", "belo horizonte", "florianopolis"),
}
NOMBRE_PAIS = {iso: v[0] for iso, v in PAISES.items()}


def _sin_tildes(t):
    return unicodedata.normalize("NFKD", t or "").encode("ascii", "ignore").decode().lower()


def bandera(iso):
    """🇪🇸 a partir de 'ES' (letras regionales Unicode)."""
    iso = (iso or "").upper()
    if len(iso) != 2 or not iso.isalpha():
        return ""
    return "".join(chr(0x1F1E6 + ord(c) - 65) for c in iso)


def pais_de_texto(txt):
    """País más probable según los nombres de país o ciudad del texto."""
    t = " " + _sin_tildes(txt) + " "
    if not t.strip():
        return ""
    votos = {}
    for iso, nombres in PAISES.items():
        for i, n in enumerate(nombres):
            nn = _sin_tildes(n)
            # palabra completa (evita "lima" dentro de "climatizado")
            if re.search(r"(?<![a-z])" + re.escape(nn) + r"(?![a-z])", t):
                votos[iso] = votos.get(iso, 0) + (3 if i <= 1 else 1)
    return max(votos, key=votos.get) if votos else ""


def _parse(t, pais):
    """phonenumbers.PhoneNumber válido o None."""
    if not phonenumbers or not t:
        return None
    crudo = str(t).strip()
    d = re.sub(r"[^\d+]", "", crudo)
    if d.startswith("00"):
        crudo = "+" + re.sub(r"[^\d]", "", crudo)[2:]
    region = (pais or PAIS_ACTUAL or "CO").upper()
    intentos = [(crudo, region)]
    if PAIS_ACTUAL and PAIS_ACTUAL.upper() != region:
        intentos.append((crudo, PAIS_ACTUAL.upper()))
    # número con el código pegado pero sin "+": 34612345678, 573001234567…
    solo = re.sub(r"[^\d]", "", crudo)
    if not crudo.startswith("+") and len(solo) >= 11:
        intentos.append(("+" + solo, None))
    # República Dominicana: 809 / 829 / 849 sin código, se reconocen siempre
    if len(solo) == 10 and solo[:3] in ("809", "829", "849"):
        intentos.append((solo, "DO"))
    for texto, reg in intentos:
        try:
            n = phonenumbers.parse(texto, reg)
        except Exception:
            continue
        if phonenumbers.is_valid_number(n):
            return n
    return None


def normalizar(t, pais=None):
    """Formato internacional; si no es un número válido, se deja como vino."""
    n = _parse(t, pais)
    if n is None:
        return _respaldo_normalizar(t, pais)
    return phonenumbers.format_number(n, PhoneNumberFormat.INTERNATIONAL).replace("-", " ")


def pais_de(t, pais=None):
    n = _parse(t, pais)
    if n is None:
        return ""
    # números compartidos (Reino Unido/Guernsey, EE.UU./Canadá…): gana el país
    # de la búsqueda si el número también es válido allí
    for reg in (pais, PAIS_ACTUAL):
        if reg and phonenumbers.is_valid_number_for_region(n, reg.upper()):
            return reg.upper()
    return phonenumbers.region_code_for_number(n) or ""


def es_movil(t, pais=None):
    n = _parse(t, pais)
    if n is None:
        return _respaldo_movil(t, pais)
    tipo = phonenumbers.number_type(n)
    return tipo in (PhoneNumberType.MOBILE, PhoneNumberType.FIXED_LINE_OR_MOBILE)


def digitos_wa(t, pais=None):
    """Número para wa.me (código de país + nacional, solo dígitos)."""
    n = _parse(t, pais)
    if n is None:
        return re.sub(r"[^\d]", "", t or "")
    return phonenumbers.format_number(n, PhoneNumberFormat.E164).lstrip("+")


def buscar_en_texto(texto, pais=None, maximo=5, con_posicion=False):
    """Teléfonos válidos que aparecen en un texto libre, ya normalizados.
    Con con_posicion=True devuelve (número, posición donde empieza)."""
    if not phonenumbers or not texto:
        return []
    salida, vistos = [], set()
    region = (pais or PAIS_ACTUAL or "CO").upper()
    try:
        for m in phonenumbers.PhoneNumberMatcher(texto, region):
            f = phonenumbers.format_number(m.number, PhoneNumberFormat.INTERNATIONAL).replace("-", " ")
            if f in vistos:
                continue
            vistos.add(f)
            salida.append((f, m.start) if con_posicion else f)
            if len(salida) >= maximo:
                break
    except Exception:
        pass
    return salida


# ------------------------------------------------------------
#  respaldo si 'phonenumbers' no está instalado (solo 5 países)
# ------------------------------------------------------------
def _respaldo_normalizar(t, pais):
    if phonenumbers:      # la biblioteca dijo que no es válido: no lo inventamos
        return (t or "").strip()
    d = re.sub(r"[^\d]", "", t or "")
    if len(d) == 10 and d.startswith("3"):
        return f"+57 {d[:3]} {d[3:]}"
    if len(d) == 10 and d[:3] in ("809", "829", "849"):
        return f"+1 {d[:3]} {d[3:6]} {d[6:]}"
    return (t or "").strip()


def _respaldo_movil(t, pais):
    if phonenumbers:
        return False
    d = re.sub(r"[^\d]", "", t or "")
    return (len(d) == 10 and d.startswith("3")) or d[-10:-7] in ("809", "829", "849")
