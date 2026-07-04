<?php
// /Volumes/MacMini Dock/Webs/pastoresalvarez.com/actualizar_datos.php
ini_set('display_errors', 0);
error_reporting(E_ALL);

require_once '../../includes/db_connection.php';

$token = $_GET['token'] ?? '';
$alma_id = null;
$error_validacion = '';

if ($token) {
    $data = json_decode(base64_decode($token), true);
    
    if ($data && isset($data['aid']) && isset($data['oid']) && isset($data['ts'])) {
        $alma_id = $data['aid'];
        $obrero_id = $data['oid'];
        $timestamp = $data['ts']; // En milisegundos desde JS
        
        // Validación 1: Caducidad (72 horas = 259200 segundos)
        $seconds_diff = time() - ($timestamp / 1000);
        if ($seconds_diff > 259200) {
            $error_validacion = "Este enlace ha expirado (válido por 72 horas). Por favor solicita uno nuevo.";
            $alma_id = null;
        }
        
        // Validación 2: ID de Obrero requerido (implícita al decodificar, pero aseguramos que no esté vacío)
        if (empty($obrero_id)) {
            $error_validacion = "Enlace inválido (Falta identificación del remitente).";
            $alma_id = null;
        }

    } else {
        $error_validacion = "Enlace corrupto o inválido.";
    }
} else {
    $error_validacion = "No se proporcionó un token de acceso.";
}

$mensaje = '';
$datos_actuales = [];

if ($alma_id) {
    // Obtener datos actuales
    try {
        // CORRECCIÓN: Usamos 'sector' como dirección ya que la columna 'direccion' no existe en ALMAS
        $stmt = $conn->prepare("SELECT cedula, nombre, apellido, sexo, telefono, correo, fecha_nacimiento, estado, municipio, sector, barrio_urb, av_calle, casa_apto, nro_casa_apto FROM ALMAS WHERE alma_id = ?");
        $stmt->bind_param("i", $alma_id);
        $stmt->execute();
        $res = $stmt->get_result();
        $datos_actuales = $res->fetch_assoc();
    } catch (Exception $e) {
        $datos_actuales = null;
        error_log("Error en actualizar_datos.php: " . $e->getMessage());
    }

    if (!$datos_actuales) {
        $error_validacion = "No se encontró la persona asociada a este enlace.";
        $alma_id = null;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $alma_id) {
    $aid = $_POST['alma_id'];
    $cedula = $_POST['cedula'];
    $nombre = $_POST['nombre'];
    $apellido = $_POST['apellido'];
    $sexo = $_POST['sexo'];
    $telefono = $_POST['telefono'];
    $correo = $_POST['correo'];
    $fecha_nacimiento = $_POST['fecha_nacimiento'];
    
    $estado = $_POST['estado'];
    $municipio = $_POST['municipio'];
    $sector = $_POST['sector'];
    $barrio_urb = $_POST['barrio_urb'];
    $av_calle = $_POST['av_calle'];
    $casa_apto = $_POST['casa_apto'];
    $nro_casa_apto = $_POST['nro_casa_apto'];

    $stmt = $conn->prepare("INSERT INTO ACTUALIZACION_DATOS (alma_id, cedula, nombre, apellido, sexo, telefono, correo, fecha_nacimiento, estado, municipio, sector, barrio_urb, av_calle, casa_apto, nro_casa_apto) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    $stmt->bind_param("issssssssssssss", $aid, $cedula, $nombre, $apellido, $sexo, $telefono, $correo, $fecha_nacimiento, $estado, $municipio, $sector, $barrio_urb, $av_calle, $casa_apto, $nro_casa_apto);
    
    if ($stmt->execute()) {
        $mensaje = "¡Gracias! Tus datos han sido enviados para actualización.";
    } else {
        $mensaje = "Hubo un error al enviar los datos.";
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Actualizar Mis Datos</title>
    <link rel="stylesheet" href="../../assets/css/styles.css">
    <style>
        body { background: #f0f2f5; font-family: sans-serif; display: flex; justify-content: center; align-items: center; min-height: 100vh; padding: 20px; }
        .card { background: white; padding: 30px; border-radius: 15px; box-shadow: 0 4px 15px rgba(0,0,0,0.1); width: 100%; max-width: 500px; }
        h2 { color: #003764; text-align: center; margin-bottom: 20px; }
        .form-group { margin-bottom: 15px; }
        label { display: block; margin-bottom: 5px; font-weight: bold; color: #555; }
        input, textarea { width: 100%; padding: 12px; border: 1px solid #ddd; border-radius: 8px; box-sizing: border-box; }
        button { width: 100%; padding: 15px; background: #003764; color: white; border: none; border-radius: 8px; font-size: 1.1em; cursor: pointer; }
        .success { color: green; text-align: center; font-weight: bold; }
        .error-msg { color: #dc3545; text-align: center; font-weight: bold; padding: 20px; background: #fff5f5; border-radius: 8px; border: 1px solid #ffc9c9; }
    </style>
</head>
<body>
    <div class="card">
        <?php if (!empty($mensaje)): ?>
            <div class="success">
                <p><?php echo $mensaje; ?></p>
                <p>Puedes cerrar esta ventana.</p>
            </div>
        <?php elseif (!empty($error_validacion)): ?>
            <div class="error-msg">
                <p>⚠️ <?php echo $error_validacion; ?></p>
            </div>
        <?php elseif ($alma_id && $datos_actuales): ?>
            <h2>Queremos saber más de ti</h2>
            <p style="text-align:center; color:#666; margin-bottom:20px;">Por favor actualiza tu información:</p>
            <form method="POST">
                <input type="hidden" name="alma_id" value="<?php echo $alma_id; ?>">
                
                <div class="form-group">
                    <label>Cédula</label>
                    <input type="text" name="cedula" value="<?php echo htmlspecialchars($datos_actuales['cedula'] ?? ''); ?>">
                </div>
                <div class="form-group">
                    <label>Nombre</label>
                    <input type="text" name="nombre" value="<?php echo htmlspecialchars($datos_actuales['nombre']); ?>" required>
                </div>
                <div class="form-group">
                    <label>Apellido</label>
                    <input type="text" name="apellido" value="<?php echo htmlspecialchars($datos_actuales['apellido']); ?>" required>
                </div>
                <div class="form-group">
                    <label>Sexo</label>
                    <select name="sexo" style="width: 100%; padding: 12px; border: 1px solid #ddd; border-radius: 8px;">
                        <option value="Masculino" <?php echo ($datos_actuales['sexo'] == 'Masculino' || $datos_actuales['sexo'] == 'M') ? 'selected' : ''; ?>>Masculino</option>
                        <option value="Femenino" <?php echo ($datos_actuales['sexo'] == 'Femenino' || $datos_actuales['sexo'] == 'F') ? 'selected' : ''; ?>>Femenino</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Teléfono (WhatsApp)</label>
                    <input type="tel" name="telefono" value="<?php echo htmlspecialchars($datos_actuales['telefono']); ?>">
                </div>
                <div class="form-group">
                    <label>Correo Electrónico</label>
                    <input type="email" name="correo" value="<?php echo htmlspecialchars($datos_actuales['correo'] ?? ''); ?>">
                </div>
                <div class="form-group">
                    <label>Fecha de Nacimiento</label>
                    <input type="date" name="fecha_nacimiento" value="<?php echo htmlspecialchars($datos_actuales['fecha_nacimiento']); ?>">
                </div>
                
                <hr style="margin: 20px 0; border: 0; border-top: 1px solid #eee;">
                <h3 style="color: #003764; margin-bottom: 15px;">Dirección</h3>

                <div class="form-group">
                    <label>Estado</label>
                    <select name="estado" id="estado" style="width: 100%; padding: 12px; border: 1px solid #ddd; border-radius: 8px;" onchange="cargarMunicipios()">
                        <option value="">Seleccione Estado</option>
                        <!-- Se llenará con JS -->
                    </select>
                </div>
                <div class="form-group">
                    <label>Municipio</label>
                    <select name="municipio" id="municipio" style="width: 100%; padding: 12px; border: 1px solid #ddd; border-radius: 8px;">
                        <option value="">Seleccione Municipio</option>
                        <!-- Se llenará con JS -->
                    </select>
                </div>
                <div class="form-group">
                    <label>Sector <span style="font-weight:normal; color:#888; font-size:0.9em;">(Opcional)</span></label>
                    <input type="text" name="sector" value="<?php echo htmlspecialchars($datos_actuales['sector'] ?? ''); ?>">
                </div>
                <div class="form-group">
                    <label>Barrio / Urbanización</label>
                    <div style="display: flex; gap: 10px;">
                        <select name="barrio_urb_tipo" style="width: 35%; padding: 12px; border: 1px solid #ddd; border-radius: 8px;">
                            <option value="Barrio" <?php echo (stripos($datos_actuales['barrio_urb'] ?? '', 'Urb') === false) ? 'selected' : ''; ?>>Barrio</option>
                            <option value="Urbanización" <?php echo (stripos($datos_actuales['barrio_urb'] ?? '', 'Urb') !== false) ? 'selected' : ''; ?>>Urbanización</option>
                        </select>
                        <input type="text" name="barrio_urb" value="<?php echo htmlspecialchars($datos_actuales['barrio_urb'] ?? ''); ?>" placeholder="Nombre" style="width: 65%;">
                    </div>
                </div>
                <div class="form-group">
                    <label>Avenida / Calle</label>
                    <div style="display: flex; gap: 10px;">
                        <select name="av_calle_tipo" style="width: 35%; padding: 12px; border: 1px solid #ddd; border-radius: 8px;">
                            <option value="Calle">Calle</option>
                            <option value="Avenida">Avenida</option>
                            <option value="Vereda">Vereda</option>
                        </select>
                        <input type="text" name="av_calle" value="<?php echo htmlspecialchars($datos_actuales['av_calle'] ?? ''); ?>" placeholder="Nombre" style="width: 65%;">
                    </div>
                </div>
                <div class="form-group">
                    <label>Casa / Edificio</label>
                    <div style="display: flex; gap: 10px;">
                        <select name="casa_apto" style="width: 35%; padding: 12px; border: 1px solid #ddd; border-radius: 8px;">
                            <option value="Casa" <?php echo ($datos_actuales['casa_apto'] == 'Casa') ? 'selected' : ''; ?>>Casa</option>
                            <option value="Edificio" <?php echo ($datos_actuales['casa_apto'] == 'Edificio' || $datos_actuales['casa_apto'] == 'Apto') ? 'selected' : ''; ?>>Edificio</option>
                        </select>
                        <input type="text" name="nro_casa_apto" value="<?php echo htmlspecialchars($datos_actuales['nro_casa_apto'] ?? ''); ?>" placeholder="Nro Casa / Apto (Obligatorio)" style="width: 65%;" required>
                    </div>
                </div>

                <button type="submit">Enviar Actualización</button>
            </form>
        <?php endif; ?>
    </div>

    <script>
        const estadosVenezuela = {
            "Aragua": ["Girardot", "Santiago Mariño", "José Félix Ribas", "San Casimiro", "San Sebastián", "Sucre", "Urdaneta", "Zamora", "Libertador", "José Ángel Lamas", "Bolívar", "Santos Michelena", "Mario Briceño Iragorry", "Tovar", "Camatagua", "José Rafael Revenga", "Francisco Linares Alcántara", "Ocumare de la Costa de Oro"],
            "Carabobo": ["Valencia", "Puerto Cabello", "Juan José Mora", "Guacara", "San Diego", "Naguanagua", "Carlos Arvelo", "San Joaquín", "Libertador", "Diego Ibarra", "Montalbán", "Miranda", "Bejuma", "Los Guayos"],
            "Distrito Capital": ["Libertador"],
            "Miranda": ["Acevedo", "Andrés Bello", "Baruta", "Brión", "Buroz", "Carrizal", "Chacao", "Cristóbal Rojas", "El Hatillo", "Guaicaipuro", "Independencia", "Lander", "Los Salias", "Páez", "Paz Castillo", "Pedro Gual", "Plaza", "Simón Bolívar", "Sucre", "Urdaneta", "Zamora"],
            "Guárico": ["Juan Germán Roscio", "Francisco de Miranda", "Camaguán", "Chaguaramas", "El Socorro", "José Félix Ribas", "José Tadeo Monagas", "Juan José Rondón", "Julián Mellado", "Leonardo Infante", "Ortiz", "Pedro Zaraza", "San Gerónimo de Guayabal", "San José de Guaribe", "Santa María de Ipire"]
        };

        const estadoSelect = document.getElementById('estado');
        const municipioSelect = document.getElementById('municipio');
        const estadoActual = "<?php echo $datos_actuales['estado'] ?? 'Aragua'; ?>";
        const municipioActual = "<?php echo $datos_actuales['municipio'] ?? ''; ?>";

        // Llenar Estados
        for (let estado in estadosVenezuela) {
            let option = document.createElement('option');
            option.value = estado;
            option.text = estado;
            if (estado === estadoActual) option.selected = true;
            estadoSelect.appendChild(option);
        }
        // Opción para otros estados no listados
        let optionOtro = document.createElement('option');
        optionOtro.value = "Otro";
        optionOtro.text = "Otro";
        estadoSelect.appendChild(optionOtro);

        function cargarMunicipios() {
            const estado = estadoSelect.value;
            municipioSelect.innerHTML = '<option value="">Seleccione Municipio</option>';
            
            if (estadosVenezuela[estado]) {
                estadosVenezuela[estado].forEach(muni => {
                    let option = document.createElement('option');
                    option.value = muni;
                    option.text = muni;
                    if (muni === municipioActual) option.selected = true;
                    municipioSelect.appendChild(option);
                });
            } else {
                 // Si es "Otro" o no está en la lista, permitir entrada libre o genérica (aquí simplificado)
                 let option = document.createElement('option');
                 option.value = "Otro";
                 option.text = "Otro / No Listado";
                 municipioSelect.appendChild(option);
            }
        }

        // Cargar municipios al inicio
        cargarMunicipios();
    </script>
</body>
</html>
