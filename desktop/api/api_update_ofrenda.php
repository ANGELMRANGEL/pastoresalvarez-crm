<?php
require_once '../../includes/auth_check.php';
require_once '../../includes/db_connection.php';

// Seguridad: Solo Pastor o Admin
if ($_SESSION['role'] !== 'Pastor' && $_SESSION['role'] !== 'Admin') {
    echo json_encode(['success' => false, 'message' => 'No autorizado']);
    exit;
}

// ---------------------------------------------------------------
// Soporte para multipart/form-data (manualRegistration con archivo)
// ---------------------------------------------------------------
// 1. Obtener datos tanto de POST como de JSON raw
$data = $_POST;
$raw = file_get_contents('php://input');
if (!empty($raw)) {
    $decoded = json_decode($raw, true);
    if (is_array($decoded)) {
        $data = array_merge($data, $decoded);
    }
}
$action = $data['action'] ?? '';

if ($action === 'consolidate_revisited' && isset($data['ids'])) {
    $ids = $data['ids'];
    if (empty($ids)) {
        echo json_encode(['success' => true]);
        exit;
    }
    $ids_string = implode(',', array_map('intval', $ids));
    if ($conn->query("UPDATE OFRENDAS SET pendiente = 0 WHERE id IN ($ids_string)")) {
        echo json_encode(['success' => true]);
        exit;
    }

} elseif ($action === 'revert_to_pending' && isset($data['id'])) {
    // Revertir un registro consolidado a pendiente
    $id = (int)$data['id'];
    $stmt = $conn->prepare("UPDATE OFRENDAS SET pendiente = 1 WHERE id = ?");
    $stmt->bind_param("i", $id);
    if ($stmt->execute()) {
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Error al revertir']);
    }
    exit;

} elseif ($action === 'revert_bulk_to_pending' && isset($data['ids'])) {
    // Revertir varios registros consolidados a pendiente
    $ids = $data['ids'];
    if (empty($ids)) {
        echo json_encode(['success' => true]);
        exit;
    }
    $ids_string = implode(',', array_map('intval', $ids));
    if ($conn->query("UPDATE OFRENDAS SET pendiente = 1 WHERE id IN ($ids_string)")) {
        echo json_encode(['success' => true]);
        exit;
    }
    echo json_encode(['success' => false, 'message' => 'Error al revertir en bloque']);
    exit;

} elseif ($action === 'update_monto' && isset($data['id'], $data['monto'])) {
    // Corregir la cantidad de una ofrenda
    $id = (int)$data['id'];
    $monto = (float)$data['monto'];
    $stmt = $conn->prepare("UPDATE OFRENDAS SET monto = ? WHERE id = ?");
    $stmt->bind_param("di", $monto, $id);
    if ($stmt->execute()) {
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Error al actualizar monto']);
    }
    exit;

} elseif ($action === 'delete' && isset($data['id'])) {
    // Eliminar ofrenda erróneamente registrada
    $id = (int)$data['id'];

    // Obtener nombre de archivo para borrar físicamente si existe
    $stmt = $conn->prepare("SELECT comprobante_imagen FROM OFRENDAS WHERE id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $res = $stmt->get_result();
    if ($row = $res->fetch_assoc()) {
        if (!empty($row['comprobante_imagen'])) {
            $filePath = '../uploads/comprobantes/' . $row['comprobante_imagen'];
            if (file_exists($filePath)) {
                @unlink($filePath);
            }
        }
    }

    $del = $conn->prepare("DELETE FROM OFRENDAS WHERE id = ?");
    $del->bind_param("i", $id);
    if ($del->execute()) {
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Error al eliminar']);
    }
    exit;

} elseif ($action === 'registrar_manual') {
    // Registro manual del pastor – soporta multipart/form-data (con archivo)
    $cedula   = isset($_POST['cedula'])    ? trim($_POST['cedula'])    : ($data['cedula']    ?? '');
    $nombre   = isset($_POST['nombre'])    ? trim($_POST['nombre'])    : ($data['nombre']    ?? '');
    $metodo   = isset($_POST['metodo'])    ? trim($_POST['metodo'])    : ($data['metodo']    ?? '');
    $ref      = isset($_POST['referencia'])? trim($_POST['referencia']): ($data['referencia']?? '');
    $monto    = isset($_POST['monto'])     ? $_POST['monto']           : ($data['monto']     ?? 0);
    $fecha    = isset($_POST['fecha'])     ? trim($_POST['fecha'])     : ($data['fecha']     ?? date('Y-m-d'));
    $peticion = isset($_POST['peticion'])  ? trim($_POST['peticion'])  : ($data['peticion']  ?? '');

    if (empty($cedula) || empty($nombre) || empty($metodo) || empty($monto) || empty($fecha)) {
        echo json_encode(['success' => false, 'message' => 'Campos obligatorios incompletos.']);
        exit;
    }

    $monto_float = filter_var($monto, FILTER_VALIDATE_FLOAT);
    if ($monto_float === false) {
        echo json_encode(['success' => false, 'message' => 'Monto inválido.']);
        exit;
    }

    // --- Manejo de imagen del comprobante ---
    $comprobante_imagen = null;
    $is_usd = in_array($metodo, ['Zelle', 'Binance', 'PayPal', 'Efectivo USD']);

    if (isset($_FILES['comprobante_imagen']) && $_FILES['comprobante_imagen']['error'] === UPLOAD_ERR_OK) {
        $uploadDir = '../uploads/comprobantes/';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }
        $fileTmpPath    = $_FILES['comprobante_imagen']['tmp_name'];
        $fileName       = $_FILES['comprobante_imagen']['name'];
        $fileExtension  = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
        $allowedExts    = ['jpg', 'jpeg', 'png', 'gif', 'pdf', 'webp'];

        if (in_array($fileExtension, $allowedExts)) {
            $newFileName = md5(time() . $fileName) . '.' . $fileExtension;
            $dest_path   = $uploadDir . $newFileName;
            if (move_uploaded_file($fileTmpPath, $dest_path)) {
                $comprobante_imagen = $newFileName;
            } else {
                echo json_encode(['success' => false, 'message' => 'Error al mover el archivo subido.']);
                exit;
            }
        } else {
            echo json_encode(['success' => false, 'message' => 'Tipo de archivo no permitido.']);
            exit;
        }
    }

    // Para pagos en divisas el capture es OBLIGATORIO
    if ($is_usd && empty($comprobante_imagen)) {
        echo json_encode(['success' => false, 'message' => 'El capture del comprobante es obligatorio para pagos en divisas (Zelle, Binance, PayPal, Efectivo USD).']);
        exit;
    }

    $stmt = $conn->prepare(
        "INSERT INTO OFRENDAS (cedula_de_identidad, nombre_y_apellido, forma_de_pago, comprobante_ultimos_6_digitos, monto, fecha_de_la_transaccion, peticion_de_oracion, comprobante_imagen, pendiente)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1)"
    );
    $stmt->bind_param("ssssdsss", $cedula, $nombre, $metodo, $ref, $monto_float, $fecha, $peticion, $comprobante_imagen);

    if ($stmt->execute()) {
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Error al guardar en base de datos.']);
    }
    exit;
}

echo json_encode(['success' => false, 'message' => 'Accion no valida']);
?>
