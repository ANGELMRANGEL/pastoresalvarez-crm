import re
import json
import urllib.request
import urllib.parse
import ssl
import sys
import unicodedata

API_KEY = "AIzaSyDrPDfHaSk5L5wv4ZEDZW4bH8Anx9J5b5c"
SQL_FILE_PATH = "ALMAS.sql"
OUTPUT_SQL_PATH = "insert_staging_direcciones.sql"

def parse_sql_row(row_str):
    values = []
    current = []
    in_string = False
    escape = False
    i = 0
    while i < len(row_str):
        c = row_str[i]
        if escape:
            current.append(c)
            escape = False
        elif c == '\\':
            escape = True
        elif c == "'":
            in_string = not in_string
            current.append(c)
        elif c == ',' and not in_string:
            val = "".join(current).strip()
            if val.upper() == 'NULL':
                values.append(None)
            elif val.startswith("'") and val.endswith("'"):
                s = val[1:-1]
                s = s.replace("\\'", "'").replace('\\"', '"')
                values.append(s)
            else:
                try:
                    if '.' in val:
                        values.append(float(val))
                    else:
                        values.append(int(val))
                except ValueError:
                    values.append(val)
            current = []
        else:
            current.append(c)
        i += 1
    
    if current:
        val = "".join(current).strip()
        if val.upper() == 'NULL':
            values.append(None)
        elif val.startswith("'") and val.endswith("'"):
            s = val[1:-1]
            s = s.replace("\\'", "'").replace('\\"', '"')
            values.append(s)
        else:
            values.append(val)
    return values

def normalize_text(text):
    if not text:
        return ""
    # Remover acentos/diacriticos y pasar a minusculas
    text = unicodedata.normalize('NFD', text)
    text = "".join(c for c in text if unicodedata.category(c) != 'Mn')
    return text.lower().strip()

def heuristic_normalize(address):
    addr_clean = normalize_text(address)
    
    # 1. Base de conocimiento compleja de Sectores/Municipios/Estados
    # Formato: (Lista de palabras clave, Estado, Municipio, Sector Normalizado, Barrio/Urb Normalizado)
    sectors_db = [
        # --- GIRARDOT (MARACAY) ---
        (["lourdes"], "Aragua", "Girardot", "Lourdes", "Barrio Lourdes"),
        (["pinonal"], "Aragua", "Girardot", "Piñonal", "Barrio Piñonal"),
        (["san jacinto"], "Aragua", "Girardot", "San Jacinto", "Urbanización San Jacinto"),
        (["montana fresca"], "Aragua", "Girardot", "Montaña Fresca", "Urbanización Montaña Fresca"),
        (["el vinedo"], "Aragua", "Girardot", "El Viñedo", "Barrio El Viñedo"),
        (["la soledad"], "Aragua", "Girardot", "La Soledad", "Urbanización La Soledad"),
        (["las acacias"], "Aragua", "Girardot", "Las Acacias", "Urbanización Las Acacias"),
        (["base aragua"], "Aragua", "Girardot", "Base Aragua", "Urbanización Base Aragua"),
        (["andres eloy"], "Aragua", "Girardot", "Andrés Eloy Blanco", "Barrio Andrés Eloy Blanco"),
        (["casanova godoy"], "Aragua", "Girardot", "José Casanova Godoy", ""),
        (["san jose", "san jose"], "Aragua", "Girardot", "San José", "Barrio San José"),
        (["chaguaramos"], "Aragua", "Girardot", "Los Chaguaramos", "Los Chaguaramos"),
        (["fuerzas aereas", "fzas. aereas", "fzas. aereas"], "Aragua", "Girardot", "Av. Fuerzas Aéreas", ""),
        (["delicias"], "Aragua", "Girardot", "Las Delicias", "Las Delicias"),
        (["23 de enero"], "Aragua", "Girardot", "23 de Enero", "Barrio 23 de Enero"),
        (["la cooperativa"], "Aragua", "Girardot", "La Cooperativa", "Barrio La Cooperativa"),
        (["la barraca"], "Aragua", "Girardot", "La Barraca", "Urbanización La Barraca"),
        (["el recurso"], "Aragua", "Girardot", "El Recurso", "Barrio El Recurso"),
        (["los olivos"], "Aragua", "Girardot", "Los Olivos", "Barrio Los Olivos"),
        
        # --- MARIO BRICEÑO IRAGORRY ---
        (["caña de azucar", "cana de azucar"], "Aragua", "Mario Briceño Iragorry", "Caña de Azúcar", "Urbanización Caña de Azúcar"),
        (["el limon", "el limon"], "Aragua", "Mario Briceño Iragorry", "El Limón", "El Limón"),
        (["mata seca"], "Aragua", "Mario Briceño Iragorry", "Mata Seca", "Barrio Mata Seca"),
        (["bella vista"], "Aragua", "Mario Briceño Iragorry", "Bella Vista", "Barrio Bella Vista"),
        (["corral de piedra"], "Aragua", "Mario Briceño Iragorry", "Corral de Piedra", "Corral de Piedra"),
        (["jose felix ribas"], "Aragua", "Mario Briceño Iragorry", "José Félix Ribas", "Barrio José Félix Ribas"),
        
        # --- SANTIAGO MARIÑO ---
        (["turmero"], "Aragua", "Santiago Mariño", "Turmero", "Turmero"),
        (["saman de guere", "saman de guere"], "Aragua", "Santiago Mariño", "Samán de Güere", "Samán de Güere"),
        (["nueva villegas"], "Aragua", "Santiago Mariño", "Nueva Villegas", "Urbanización Nueva Villegas"),
        (["intercomunal"], "Aragua", "Santiago Mariño", "Av. Intercomunal", ""),
        (["san joaquin"], "Aragua", "Santiago Mariño", "San Joaquín", "San Joaquín"),
        (["valle lindo"], "Aragua", "Santiago Mariño", "Valle Lindo", "Barrio Valle Lindo"),
        
        # --- JOSÉ FÉLIX RIBAS ---
        (["la victoria"], "Aragua", "José Félix Ribas", "La Victoria", "La Victoria"),
        
        # --- SANTOS MICHELENA ---
        (["tejerias", "las tejerias"], "Aragua", "Santos Michelena", "Las Tejerías", "Las Tejerías"),
        
        # --- JOSE RAFAEL REVENGA ---
        (["el consejo"], "Aragua", "José Rafael Revenga", "El Consejo", "El Consejo"),
        
        # --- SUCRE (CAGUA) ---
        (["cagua"], "Aragua", "Sucre", "Cagua", "Cagua"),
        (["fundacagua"], "Aragua", "Sucre", "Fundacagua", "Urbanización Fundacagua"),
        
        # --- CARABOBO ---
        (["valencia"], "Carabobo", "Valencia", "Valencia", ""),
        (["naguanagua"], "Carabobo", "Naguanagua", "Naguanagua", ""),
        (["san diego"], "Carabobo", "San Diego", "San Diego", ""),
        (["guacara"], "Carabobo", "Guacara", "Guacara", ""),
        
        # --- DISTRITO CAPITAL ---
        (["caracas"], "Distrito Capital", "Libertador", "Caracas", ""),
    ]
    
    matched = None
    for keywords, est, mun, sec, burb in sectors_db:
        if any(kw in addr_clean for kw in keywords):
            matched = (est, mun, sec, burb)
            break
            
    if not matched:
        return None
        
    est, mun, sec, burb = matched
    
    # 2. Lógica compleja para extraer Avenida/Calle, Casa/Apto y Número
    av_calle = ""
    casa_apto = ""
    nro_casa_apto = ""
    
    # Intentar extraer Avenida/Calle usando regex
    av_match = re.search(r'\b(calle|avenida|av|av\.|callejon|callejón|vereda|pasaje|residencia|res\.|resd\.|resd)\b\s+([^,]+)', address, re.IGNORECASE)
    if av_match:
        av_calle = av_match.group(0).strip()
    
    # Intentar extraer Casa/Apto
    if re.search(r'\b(apto|apartamento|apt|bloque|edificio|edif)\b', addr_clean):
        casa_apto = "Apto"
    elif re.search(r'\b(casa)\b', addr_clean):
        casa_apto = "Casa"
        
    # Intentar extraer número
    nro_match = re.search(r'\b(nro|n°|num|numero|n|#|casa)\b\s*([a-zA-Z0-9\-]+)', address, re.IGNORECASE)
    if nro_match:
        nro_casa_apto = nro_match.group(2).strip()
    else:
        # Buscar un número huérfano al final o después de casa/apto
        num_orphan = re.search(r'\b\d+[\-a-zA-Z0-9]*\b$', address.strip())
        if num_orphan:
            nro_casa_apto = num_orphan.group(0).strip()
            
    return {
        "estado": est,
        "municipio": mun,
        "sector": sec if sec else address.strip(),
        "barrio_urb": burb if burb else "",
        "av_calle": av_calle,
        "casa_apto": casa_apto,
        "nro_casa_apto": nro_casa_apto
    }

def query_gemini(raw_address):
    prompt = f"""Analiza esta dirección de Venezuela desordenada y extrae los campos estructurados correspondientes en formato JSON.
Dirección: "{raw_address}"

INSTRUCCIONES IMPORTANTES DE GEOGRAFÍA:
1. La gran mayoría de estos registros pertenecen al estado Aragua (Venezuela), principalmente a ciudades como Maracay (municipio Girardot), El Limón (municipio Mario Briceño Iragorry), La Victoria (municipio José Félix Ribas), Cagua (municipio Sucre) o Turmero (municipio Santiago Mariño).
2. Si la dirección no especifica explícitamente el estado pero menciona sectores/barrios conocidos (ej. 'Lourdes', 'Caña de Azúcar', 'El Limón', 'La Victoria', 'Piñonal', 'San Jacinto', 'Montaña Fresca', 'Saman de Guere', 'El Viñedo', 'Loma Linda', 'La Mulera'), infiere y asume que el estado es 'Aragua'.
3. Los estados de Venezuela válidos para mapear son: Aragua, Carabobo, Distrito Capital, Miranda, Guárico. Si pertenece a otro estado o país, coloca "Otro País".

Los municipios válidos según cada estado son:
- Aragua: Girardot, Santiago Mariño, José Félix Ribas, San Casimiro, San Sebastián, Sucre, Urdaneta, Zamora, Libertador, José Ángel Lamas, Bolívar, Santos Michelena, Mario Briceño Iragorry, Tovar, Camatagua, José Rafael Revenga, Francisco Linares Alcántara, Ocumare de la Costa de Oro.
- Carabobo: Valencia, Puerto Cabello, Juan José Mora, Guacara, San Diego, Naguanagua, Carlos Arvelo, San Joaquín, Libertador, Diego Ibarra, Montalbán, Miranda, Bejuma, Los Guayos.
- Distrito Capital: Libertador.
- Miranda: Acevedo, Andrés Bello, Baruta, Brión, Buroz, Carrizal, Chacao, Cristóbal Rojas, El Hatillo, Guaicaipuro, Independencia, Lander, Los Salias, Páez, Paz Castillo, Pedro Gual, Plaza, Simón Bolívar, Sucre, Urdaneta, Zamora.
- Guárico: Juan Germán Roscio, Francisco de Miranda, Camaguán, Chaguaramas, El Socorro, José Félix Ribas, José Tadeo Monagas, Juan José Rondón, Julián Mellado, Leonardo Infante, Ortiz, Pedro Zaraza, San Gerónimo de Guayabal, San José de Guaribe, Santa María de Ipire.

Si el estado es "Otro País", el municipio debe ser "Otro".

Devuelve estrictamente un objeto JSON con el siguiente esquema:
{{
  "estado": "Nombre del estado exacto o 'Otro País'",
  "municipio": "Nombre del municipio exacto o 'Otro'",
  "sector": "Sector o urbanización si se menciona, sino vacío",
  "barrio_urb": "Barrio o urbanización específica si se menciona, sino vacío",
  "av_calle": "Avenida, calle o callejón si se menciona, sino vacío",
  "casa_apto": "'Casa' o 'Apto' según corresponda, o vacío",
  "nro_casa_apto": "Número de casa o apartamento si se menciona, sino vacío"
}}"""

    url = f"https://generativelanguage.googleapis.com/v1beta/models/gemini-3.5-flash:generateContent"
    payload = {
        'contents': [{
            'parts': [{'text': prompt}]
        }],
        'generationConfig': {
            'responseMimeType': 'application/json'
        }
    }
    
    headers = {
        'Content-Type': 'application/json',
        'x-goog-api-key': API_KEY
    }
    
    req = urllib.request.Request(url, data=json.dumps(payload).encode('utf-8'), headers=headers, method='POST')
    
    ctx = ssl.create_default_context()
    ctx.check_hostname = False
    ctx.verify_mode = ssl.CERT_NONE
    
    try:
        with urllib.request.urlopen(req, context=ctx) as response:
            res_data = json.loads(response.read().decode('utf-8'))
            text = res_data['candidates'][0]['content']['parts'][0]['text']
            return json.loads(text.strip())
    except Exception as e:
        print(f"Error llamando a Gemini: {e}")
        return None

import time

def query_gemini_with_retry(raw_address):
    for attempt in range(4):
        # Esperar 4.2 segundos antes de cada intento para mantenerse bajo 15 RPM
        time.sleep(4.2)
        try:
            res = query_gemini(raw_address)
            if res is not None:
                return res
            print(" -> [Gemini] Retorno vacio, reintentando...")
        except Exception as e:
            err_str = str(e)
            if "429" in err_str or "limit" in err_str.lower():
                print(" -> [Gemini] Límite de velocidad alcanzado (429). Esperando 20 segundos para reintentar...")
                time.sleep(20)
            else:
                print(f" -> [Gemini] Error: {e}. Reintentando en 5 segundos...")
                time.sleep(5)
    return None

def main():
    print("Analizando ALMAS.sql...")
    pending_records = []
    
    with open(SQL_FILE_PATH, 'r', encoding='utf-8', errors='ignore') as f:
        for line in f:
            line_str = line.strip()
            if line_str.startswith('(') and (line_str.endswith('),') or line_str.endswith(');') or line_str.endswith(')')):
                clean_line = line_str.lstrip('(').rstrip(',').rstrip(';').rstrip(')')
                try:
                    row = parse_sql_row(clean_line)
                    if len(row) > 16:
                        alma_id = row[0]
                        nombre = f"{row[2]} {row[3]}"
                        estado = row[13]
                        municipio = row[14]
                        domicilio = row[15]
                        sector = row[16]
                        
                        has_no_full_address = (not estado or not str(estado).strip() or not municipio or not str(municipio).strip())
                        has_some_address_text = ((domicilio and str(domicilio).strip()) or (sector and str(sector).strip()))
                        
                        if has_no_full_address and has_some_address_text:
                            raw_address = str(domicilio).strip() if (domicilio and str(domicilio).strip()) else str(sector).strip()
                            pending_records.append({
                                'alma_id': alma_id,
                                'nombre': nombre,
                                'raw_address': raw_address
                            })
                except Exception as e:
                    pass

    total_pending = len(pending_records)
    print(f"Se encontraron {total_pending} registros pendientes de normalizar.")
    
    if total_pending == 0:
        print("No hay registros pendientes. Saliendo.")
        return

    with open(OUTPUT_SQL_PATH, 'w', encoding='utf-8') as out_f:
        out_f.write("-- Archivo de insercion staging generado por el agente de IA\n")
        out_f.write("TRUNCATE TABLE NORMALIZACION_DIRECCIONES;\n\n")

    processed = 0
    for rec in pending_records:
        alma_id = rec['alma_id']
        nombre = rec['nombre']
        raw_address = rec['raw_address']
        
        print(f"[{processed+1}/{total_pending}] ID {alma_id} ({nombre}) - Dirección: {raw_address}...")
        
        # 1. Intentar regla heurística primero
        structured = heuristic_normalize(raw_address)
        method = "Heurística"
        
        # 2. Si la heurística no puede resolver, usar Gemini
        if not structured:
            structured = query_gemini_with_retry(raw_address)
            method = "Gemini API"
            
        if structured:
            estado = structured.get('estado', '')
            municipio = structured.get('municipio', '')
            sector = structured.get('sector', '')
            barrio_urb = structured.get('barrio_urb', '')
            av_calle = structured.get('av_calle', '')
            casa_apto = structured.get('casa_apto', '')
            nro_casa_apto = structured.get('nro_casa_apto', '')
            
            def esc(val):
                if val is None: return "NULL"
                v = str(val).replace("'", "''").replace("\\", "\\\\")
                return f"'{v}'"
            
            sql_insert = (
                f"INSERT INTO NORMALIZACION_DIRECCIONES "
                f"(alma_id, domicilio_original, estado, municipio, sector, barrio_urb, av_calle, casa_apto, nro_casa_apto, estatus) "
                f"VALUES ({alma_id}, {esc(raw_address)}, {esc(estado)}, {esc(municipio)}, {esc(sector)}, {esc(barrio_urb)}, {esc(av_calle)}, {esc(casa_apto)}, {esc(nro_casa_apto)}, 'Pendiente');\n"
            )
            
            with open(OUTPUT_SQL_PATH, 'a', encoding='utf-8') as out_f:
                out_f.write(sql_insert)
                
            print(f" -> Procesado por [{method}] -> Estado: '{estado}', Municipio: '{municipio}', Sector: '{sector}'")
        else:
            print(" -> Fallo al procesar.")
            
        processed += 1

    print(f"\nProceso finalizado. Archivo de staging generado en: {OUTPUT_SQL_PATH}")

if __name__ == '__main__':
    main()
