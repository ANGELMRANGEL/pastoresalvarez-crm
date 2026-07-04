import json
import re
import os

def increment_version():
    base_dir = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
    version_json_path = os.path.join(base_dir, 'app', 'version.json')
    pwa_updater_path = os.path.join(base_dir, 'app', 'scripts', 'pwa-updater.js')
    scripts_php_path = os.path.join(base_dir, 'app', 'views', 'scripts.php')
    sw_path = os.path.join(base_dir, 'service-worker.js')
    utils_path = os.path.join(base_dir, 'app', 'scripts', 'modules', 'utils.js')
    hacedores_php_path = os.path.join(base_dir, 'app', 'hacedoresactivos.php')
    encuentros_php_path = os.path.join(base_dir, 'app', 'encuentro_coordinador.php')
    toma_datos_php_path = os.path.join(base_dir, 'app', 'toma_datos_coordinador.php')

    # 1. Leer y actualizar version.json
    with open(version_json_path, 'r', encoding='utf-8') as f:
        data = json.load(f)
    
    old_version = data['version']
    parts = old_version.split('.')
    if len(parts) >= 2:
        minor = int(parts[-1]) + 1
        new_version = '.'.join(parts[:-1] + [str(minor)])
    else:
        new_version = str(float(old_version) + 0.1)
        
    data['version'] = new_version
    with open(version_json_path, 'w', encoding='utf-8') as f:
        json.dump(data, f, indent=2)

    print(f"Incrementando version: {old_version} -> {new_version}")

    # 2. Actualizar pwa-updater.js
    with open(pwa_updater_path, 'r', encoding='utf-8') as f:
        pwa_content = f.read()
    
    pwa_content = re.sub(
        r"const CURRENT_VERSION = '.*?';", 
        f"const CURRENT_VERSION = '{new_version}';", 
        pwa_content
    )
    
    with open(pwa_updater_path, 'w', encoding='utf-8') as f:
        f.write(pwa_content)
    print("Actualizado app/scripts/pwa-updater.js")

    # 3. Actualizar service-worker.js
    if os.path.exists(sw_path):
        with open(sw_path, 'r', encoding='utf-8') as f:
            sw_content = f.read()
        sw_content = re.sub(
            r"const CACHE_NAME = 'vida-cache-v.*?';",
            f"const CACHE_NAME = 'vida-cache-v{new_version}';",
            sw_content
        )
        with open(sw_path, 'w', encoding='utf-8') as f:
            f.write(sw_content)
        print("Actualizado service-worker.js")

    # 4. Actualizar utils.js
    if os.path.exists(utils_path):
        with open(utils_path, 'r', encoding='utf-8') as f:
            utils_content = f.read()
        utils_content = re.sub(
            r"const SYSTEM_VERSION = 'v.*?';",
            f"const SYSTEM_VERSION = 'v{new_version}';",
            utils_content
        )
        with open(utils_path, 'w', encoding='utf-8') as f:
            f.write(utils_content)
        print("Actualizado app/scripts/modules/utils.js")

    # 4b. Actualizar hacedoresactivos.php
    if os.path.exists(hacedores_php_path):
        with open(hacedores_php_path, 'r', encoding='utf-8') as f:
            hacedores_content = f.read()
        hacedores_content = re.sub(
            r"\?v=([0-9.]+)",
            f"?v={new_version}",
            hacedores_content
        )
        with open(hacedores_php_path, 'w', encoding='utf-8') as f:
            f.write(hacedores_content)
        print("Actualizado app/hacedoresactivos.php")

    # 4c. Actualizar encuentro_coordinador.php
    if os.path.exists(encuentros_php_path):
        with open(encuentros_php_path, 'r', encoding='utf-8') as f:
            encuentros_content = f.read()
        encuentros_content = re.sub(
            r"\?v=([0-9.]+)",
            f"?v={new_version}",
            encuentros_content
        )
        with open(encuentros_php_path, 'w', encoding='utf-8') as f:
            f.write(encuentros_content)
        print("Actualizado app/encuentro_coordinador.php")

    # 4d. Actualizar toma_datos_coordinador.php
    if os.path.exists(toma_datos_php_path):
        with open(toma_datos_php_path, 'r', encoding='utf-8') as f:
            toma_datos_content = f.read()
        toma_datos_content = re.sub(
            r"\?v=([0-9.]+)",
            f"?v={new_version}",
            toma_datos_content
        )
        with open(toma_datos_php_path, 'w', encoding='utf-8') as f:
            f.write(toma_datos_content)
        print("Actualizado app/toma_datos_coordinador.php")

    # 5. Actualizar scripts.php (Manejando codificacion de forma segura)
    try:
        with open(scripts_php_path, 'rb') as f:
            raw_content = f.read()
        
        # Intentar decodificar como utf-8, si falla usar latin-1
        try:
            php_content = raw_content.decode('utf-8')
            encoding = 'utf-8'
        except UnicodeDecodeError:
            php_content = raw_content.decode('latin-1')
            encoding = 'latin-1'

        php_content = re.sub(
            r"const v = '.*?';", 
            f"const v = '{new_version}';", 
            php_content
        )

        with open(scripts_php_path, 'wb') as f:
            f.write(php_content.encode(encoding))
        print("Actualizado app/views/scripts.php")
    except Exception as e:
        print(f"Advertencia al actualizar scripts.php: {e}")

if __name__ == '__main__':
    increment_version()
