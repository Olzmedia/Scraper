"""
============================================================
 DECISORES  ·  quién decide y su correo
============================================================
En la web del negocio (inicio, Nosotros, Equipo, Contacto) busca:
  · nombre y cargo de quien decide: gerente, director/a, dueño/a,
    fundador/a, CEO, propietario/a, socio/a, administrador/a…
    (texto visible y datos estructurados schema.org Person)
  · correos con nombre (laura@, lgomez@) antes que los genéricos
    (info@, contacto@, ventas@), que rara vez lee quien decide.

Solo usa lo que el propio negocio publica en su sitio.
"""
import re
import json
import html as htmlmod
import unicodedata

PAGINAS = ("/nosotros", "/quienes-somos", "/quienes_somos", "/equipo", "/nuestro-equipo",
           "/about", "/about-us", "/team", "/empresa")

GENERICOS = {"info", "informacion", "contacto", "contact", "contactenos", "ventas", "sales",
             "hola", "hello", "admin", "administracion", "soporte", "support", "servicio",
             "servicioalcliente", "atencion", "atencionalcliente", "reservas", "reservations",
             "citas", "recepcion", "comercial", "marketing", "rrhh", "talentohumano",
             "facturacion", "pqr", "pqrs", "noreply", "no-reply", "webmaster", "office",
             "oficina", "pedidos", "compras", "gerencia", "direccion", "mail", "email",
             "correo", "cliente", "clientes", "booking", "eventos", "prensa", "empleo",
             "trabajo", "cotizaciones", "domicilios", "tienda", "shop", "store", "web"}

CARGOS = (r"gerente(?:\s+general|\s+comercial|\s+de\s+\w+)?|directora?(?:\s+general|\s+"
          r"ejecutiv[oa]|\s+comercial|\s+m[eé]dic[oa])?|ceo|coo|cmo|fundador(?:a)?|"
          r"co-?fundador(?:a)?|propietari[oa]|due[nñ][oa]|socio(?:\s+fundador)?|socia|"
          r"administrador(?:a)?|presidente|presidenta|representante\s+legal|"
          r"founder|co-?founder|owner|managing\s+director|general\s+manager|manager")
NOMBRE = (r"[A-ZÁÉÍÓÚÑ][a-záéíóúñ]{2,}(?:\s+(?:de\s+(?:la\s+)?|del\s+)?"
          r"[A-ZÁÉÍÓÚÑ][a-záéíóúñ]{2,}){1,3}")
# el cargo sin importar mayúsculas; el nombre sí debe ir con mayúscula inicial
RE_NOMBRE_CARGO = re.compile(rf"({NOMBRE})\s*(?:[,\-–—|:·]\s*|\n\s*|\s+(?i:es)\s+(?i:el|la)\s+"
                             rf"(?:(?i:\w+)\s+)?)((?i:{CARGOS}))\b")
RE_CARGO_NOMBRE = re.compile(rf"\b((?i:{CARGOS}))\s*(?:[,\-–—|:·]\s*|\n\s*)({NOMBRE})")
NO_NOMBRE = {"nuestro", "nuestra", "equipo", "contacto", "somos", "inicio", "servicios",
             "politica", "terminos", "copyright", "derechos", "bienvenidos", "conoce",
             "quienes", "mision", "vision", "historia", "gerente", "director", "directora",
             "general", "ver", "mas", "leer", "click", "aqui", "home", "about", "team"}


def _norm(t):
    return unicodedata.normalize("NFKD", t or "").encode("ascii", "ignore").decode().lower()


def texto_visible(html):
    h = re.sub(r"<(script|style|noscript)[^>]*>.*?</\1>", " ", html or "", flags=re.S | re.I)
    h = re.sub(r"<br\s*/?>|</(p|div|h\d|li|span|td|section)>", "\n", h, flags=re.I)
    t = htmlmod.unescape(re.sub(r"<[^>]+>", " ", h))
    return re.sub(r"[ \t]+", " ", t)


def _nombre_valido(n):
    palabras = [_norm(w) for w in n.split() if w.lower() not in ("de", "del", "la")]
    if len(palabras) < 2 or any(w in NO_NOMBRE for w in palabras):
        return False
    return not re.search(CARGOS, n, re.I)


def buscar_decisor(html):
    """(nombre, cargo) de quien decide, o ("", "")."""
    # 1) datos estructurados
    for bloque in re.findall(r'<script[^>]+application/ld\+json[^>]*>(.*?)</script>',
                             html or "", re.S | re.I):
        try:
            data = json.loads(htmlmod.unescape(bloque.strip()))
        except Exception:
            continue
        pila = data if isinstance(data, list) else [data]
        while pila:
            o = pila.pop()
            if isinstance(o, list):
                pila.extend(o)
            elif isinstance(o, dict):
                for k in ("founder", "employee", "member", "@graph", "author"):
                    if isinstance(o.get(k), (dict, list)):
                        pila.append(o[k])
                tipo = str(o.get("@type", ""))
                if "Person" in tipo and o.get("name"):
                    cargo = str(o.get("jobTitle") or "")
                    if not cargo or re.search(CARGOS, cargo, re.I):
                        return str(o["name"]).strip(), cargo or "Fundador/a"
    # 2) texto visible
    t = texto_visible(html)
    for rx, orden in ((RE_NOMBRE_CARGO, (1, 2)), (RE_CARGO_NOMBRE, (2, 1))):
        for m in rx.finditer(t):
            nombre, cargo = m.group(orden[0]).strip(), m.group(orden[1]).strip()
            if _nombre_valido(nombre):
                cargo = cargo.upper() if cargo.lower() in ("ceo", "coo", "cmo") else \
                    cargo[:1].upper() + cargo[1:].lower()
                return nombre, cargo
    return "", ""


def es_generico(email):
    local = _norm(email.split("@")[0])
    base = re.sub(r"[\d._\-]", "", local)
    return local in GENERICOS or base in GENERICOS or any(
        local.startswith(g) and len(local) - len(g) <= 3 for g in GENERICOS)


def ordenar_emails(emails):
    """Correos con nombre primero."""
    return sorted(emails, key=lambda e: es_generico(e))


def email_de(nombre, emails):
    """Correo que corresponde al decisor (laura@, lgomez@, laura.gomez@…)."""
    partes = [_norm(p) for p in (nombre or "").split() if len(p) > 2 and
              p.lower() not in ("del", "las", "los")]
    if not partes:
        return ""
    nom, ape = partes[0], partes[1] if len(partes) > 1 else ""
    for e in emails:
        local = re.sub(r"[^a-z]", "", _norm(e.split("@")[0]))
        if nom in local or (ape and (ape in local or (nom[0] + ape) in local)):
            return e
    return ""
