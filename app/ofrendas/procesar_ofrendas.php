<?php
header('Content-Type: application/json');

require_once '../../includes/db_connection.php';

$response = ['success' => false, 'message' => 'Error: Petición no válida.'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Recoger y sanear los datos del formulario
    $cedula = !empty($_POST['cedula_de_identidad']) ? trim($_POST['cedula_de_identidad']) : '';
    $nombre = !empty($_POST['nombre_y_apellido']) ? trim($_POST['nombre_y_apellido']) : '';
    $telefono = !empty($_POST['telefono']) ? trim($_POST['telefono']) : '';
    $forma_pago = !empty($_POST['forma_de_pago']) ? trim($_POST['forma_de_pago']) : '';
    $monto = !empty($_POST['monto']) ? $_POST['monto'] : '';
    $comprobante = !empty($_POST['comprobante_ultimos_6_digitos']) ? trim($_POST['comprobante_ultimos_6_digitos']) : '';
    $fecha_transaccion = !empty($_POST['fecha_de_la_transaccion']) ? trim($_POST['fecha_de_la_transaccion']) : '';
    $peticion = !empty($_POST['peticion_de_oracion']) ? trim($_POST['peticion_de_oracion']) : '';

    // Validación estricta para todos los campos (excepto petición de oración)
    if (empty($cedula) || empty($nombre) || empty($telefono) || empty($forma_pago) || empty($monto) || empty($comprobante) || empty($fecha_transaccion)) {
        $response['message'] = 'Por favor, completa los campos requeridos del formulario.';
        echo json_encode($response);
        exit;
    }

    // Validar monto de forma robusta
    function cleanAmount($val) {
        $val = trim($val);
        if (empty($val)) return 0;
        $val = preg_replace('/[^0-9.,]/', '', $val);
        if (strpos($val, ',') !== false && strpos($val, '.') !== false) {
            if (strrpos($val, ',') > strrpos($val, '.')) {
                $val = str_replace('.', '', $val);
                $val = str_replace(',', '.', $val);
            } else {
                $val = str_replace(',', '', $val);
            }
        } elseif (strpos($val, ',') !== false) {
            if (substr_count($val, ',') == 1) $val = str_replace(',', '.', $val);
            else $val = str_replace(',', '', $val);
        } elseif (strpos($val, '.') !== false) {
            if (substr_count($val, '.') > 1) $val = str_replace('.', '', $val);
        }
        return (float) $val;
    }

    $monto_float = cleanAmount($monto);
    if ($monto_float <= 0) {
        $response['message'] = 'El monto ingresado no es válido.';
        echo json_encode($response);
        exit;
    }

    // Manejo de la imagen del comprobante
    $comprobante_imagen = null;
    $is_usd = in_array($forma_pago, ['Zelle', 'Binance', 'PayPal']);

    if (isset($_FILES['comprobante_imagen']) && $_FILES['comprobante_imagen']['error'] === UPLOAD_ERR_OK) {
        $uploadDir = '../../uploads/comprobantes/';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }
        
        $fileTmpPath = $_FILES['comprobante_imagen']['tmp_name'];
        $fileName = $_FILES['comprobante_imagen']['name'];
        $fileNameCmps = explode(".", $fileName);
        $fileExtension = strtolower(end($fileNameCmps));
        
        $allowedfileExtensions = array('jpg', 'gif', 'png', 'jpeg', 'pdf', 'webp');
        if (in_array($fileExtension, $allowedfileExtensions)) {
            $newFileName = md5(time() . $fileName) . '.' . $fileExtension;
            $dest_path = $uploadDir . $newFileName;
            
            if(move_uploaded_file($fileTmpPath, $dest_path)) {
                $comprobante_imagen = $newFileName;
            }
        }
    }

    if ($is_usd && empty($comprobante_imagen)) {
        $response['message'] = 'El capture de transferencia es obligatorio para pagos en divisas.';
        echo json_encode($response);
        exit;
    }

    try {
        // --- VERIFICACIÓN DE DUPLICADOS ---
        $check_dup = $conn->prepare("SELECT id FROM OFRENDAS WHERE cedula_de_identidad = ? AND comprobante_ultimos_6_digitos = ? AND monto = ?");
        $check_dup->bind_param("ssd", $cedula, $comprobante, $monto_float);
        $check_dup->execute();
        $check_dup->store_result();
        if ($check_dup->num_rows > 0) {
            $check_dup->close();
            $response['message'] = 'Esta ofrenda ya ha sido registrada previamente.';
            echo json_encode($response);
            exit;
        }
        $check_dup->close();

        // --- VERIFICACIÓN / CREACIÓN / ACTUALIZACIÓN EN ALMAS ---
        // Verificar si la cédula ya existe en ALMAS
        $check_alma = $conn->prepare("SELECT cedula FROM ALMAS WHERE cedula = ?");
        $check_alma->bind_param("s", $cedula);
        $check_alma->execute();
        $check_alma->store_result();

        // Lógica para dividir nombre y apellido para guardar en ALMAS
            $nombre_completo = trim($nombre);
            $last_space_pos = strrpos($nombre_completo, ' ');

            if ($last_space_pos !== false) {
                // Todo lo que está antes del último espacio es el nombre
                $nombre_a = trim(substr($nombre_completo, 0, $last_space_pos));
                // Todo lo que está después del último espacio es el apellido
                $apellido_a = trim(substr($nombre_completo, $last_space_pos));
            } else {
                $nombre_a = $nombre_completo;
                $apellido_a = '';
            }

        if ($check_alma->num_rows === 0) {
            // No existe: Insertar en ALMAS
            $insert_alma = $conn->prepare("INSERT INTO ALMAS (cedula, nombre, apellido, telefono) VALUES (?, ?, ?, ?)");
            $insert_alma->bind_param("ssss", $cedula, $nombre_a, $apellido_a, $telefono);
            $insert_alma->execute();
            $alma_id = $insert_alma->insert_id;
            $insert_alma->close();

            // Insertar en ETAPA_ALCANCE automáticamente
            if ($alma_id) {
                $cedula_hacedor_def = '7271930';
                $estatus_alcance_def = 0; // Por contactar
                $fecha_ingreso_def = date('Y-m-d');

                $stmt_alcance = $conn->prepare("INSERT INTO ETAPA_ALCANCE (alma_id, fecha_ingreso_alcance, cedula_hacedor, estatus_alcance_id) VALUES (?, ?, ?, ?)");
                $stmt_alcance->bind_param("issi", $alma_id, $fecha_ingreso_def, $cedula_hacedor_def, $estatus_alcance_def);
                $stmt_alcance->execute();
                $stmt_alcance->close();
            }
        } else {
            // Existe: Actualizar nombre, apellido y teléfono con los datos del formulario
            // Esto es útil si el usuario corrige su nombre o teléfono al ofrendar.
            $update_alma = $conn->prepare("UPDATE ALMAS SET nombre = ?, apellido = ?, telefono = ? WHERE cedula = ?");
            $update_alma->bind_param("ssss", $nombre_a, $apellido_a, $telefono, $cedula);
            $update_alma->execute();
            $update_alma->close();
        }
        $check_alma->close();
        // ----------------------------------------

        // La variable $conn viene de db_connection.php
        $sql = "INSERT INTO OFRENDAS (cedula_de_identidad, nombre_y_apellido, forma_de_pago, monto, comprobante_ultimos_6_digitos, fecha_de_la_transaccion, peticion_de_oracion, marca_temporal, comprobante_imagen) VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), ?)";
        
        $stmt = $conn->prepare($sql);
        
        // s: string, d: double. Corregido el tipo para comprobante.
        $stmt->bind_param("sssdssss", $cedula, $nombre, $forma_pago, $monto_float, $comprobante, $fecha_transaccion, $peticion, $comprobante_imagen);

        if ($stmt->execute()) {
            $response['success'] = true;
            $response['message'] = 'Ofrenda registrada con éxito.';
        } else {
            $response['message'] = 'Error al registrar la ofrenda.';
        }

        $stmt->close();

    } catch (mysqli_sql_exception $e) {
        error_log("Error en procesar_ofrendas.php: " . $e->getMessage());
        $response['message'] = 'Error de base de datos. No se pudo registrar la ofrenda.';
    }

    $conn->close();

} else {
    $response['message'] = 'Método no permitido.';
}

echo json_encode($response);
?>