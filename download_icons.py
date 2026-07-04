import os
import urllib.request
import ssl

# Desactivar verificación SSL para la descarga
ssl._create_default_https_context = ssl._create_unverified_context

# Configuración
BASE_URL = "https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1"
TARGET_DIR = "assets/vendor/fontawesome"
CSS_FILE = "css/all.min.css"
FONTS_DIR = "webfonts"

# Fuentes comunes de FontAwesome 6
FONT_FILES = [
    "fa-brands-400.woff2",
    "fa-regular-400.woff2",
    "fa-solid-900.woff2",
    "fa-v4compatibility.woff2"
]

def download_file(url, target_path):
    print(f"Descargando: {url} -> {target_path}")
    os.makedirs(os.path.dirname(target_path), exist_ok=True)
    try:
        urllib.request.urlretrieve(url, target_path)
    except Exception as e:
        print(f"Error descargando {url}: {e}")

def main():
    css_url = f"{BASE_URL}/{CSS_FILE}"
    css_target = os.path.join(TARGET_DIR, CSS_FILE)
    download_file(css_url, css_target)

    for font in FONT_FILES:
        font_url = f"{BASE_URL}/{FONTS_DIR}/{font}"
        font_target = os.path.join(TARGET_DIR, FONTS_DIR, font)
        download_file(font_url, font_target)

    print("\n¡Listo! Iconos descargados localmente.")

if __name__ == "__main__":
    main()
