<?php
header('Content-Type: application/json');
require_once '../../../includes/db_connection.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $cedula = $_POST['cedula'] ?? $_POST['representante_cedula'] ?? '';
    $latitud = $_POST['latitud'] ?? null;
    $longitud = $_POST['longitud'] ?? null;

    if (empty($cedula) || empty($latitud) || empty($longitud)) {
        echo json_encode(['success' => false, 'message' => 'Faltan campos obligatorios (Cédula y Ubicación).']);
        exit;
    }

    try {
        // 1. Obtener datos personales del responsable
        $sql_val = "SELECT alma_id, nombre, apellido, telefono 
                    FROM ALMAS 
                    WHERE cedula = ?";
        
        $stmt_val = $conn->prepare($sql_val);
        $stmt_val->bind_param("s", $cedula);
        $stmt_val->execute();
        $result_val = $stmt_val->get_result();

        $user_data = $result_val->fetch_assoc();
        $stmt_val->close();

        // 2. Preparar datos para insertar en FAMILIAS
        $apellido_familia = !empty($_POST['apellido_familia']) ? $_POST['apellido_familia'] : ($user_data['apellido'] ?? '');
        $representante_nombre = ($user_data['nombre'] ?? '') . ' ' . ($user_data['apellido'] ?? '');
        $representante_telefono = $user_data['telefono'] ?? '';
        
        // El territorio puede venir del form (vía hidden) o del usuario si lo tuviera
        $territorio_id = !empty($_POST['territorio_id']) ? $_POST['territorio_id'] : ($user_data['territorio_id'] ?? null);

        // 2.5 Validar si ya existe un registro de lámpara congregacional para esta cédula
        $sql_check = "SELECT id FROM LAMPARAS WHERE representante_cedula = ? AND es_congregacional = 1 LIMIT 1";
        $stmt_check = $conn->prepare($sql_check);
        $stmt_check->bind_param("s", $cedula);
        $stmt_check->execute();
        if ($stmt_check->get_result()->fetch_assoc()) {
            echo json_encode(['success' => false, 'message' => 'Esta cédula ya tiene un registro de Lámpara Congregacional.']);
            exit;
        }

        // 3. Insertar en la tabla LAMPARAS
        $sql_ins = "INSERT INTO LAMPARAS (apellido_familia, representante_nombre, representante_cedula, representante_telefono, latitud, longitud, territorio_id, es_congregacional, es_mayordomo) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, 1, 0)";
        
        $stmt_ins = $conn->prepare($sql_ins);
        $stmt_ins->bind_param("ssssssi", $apellido_familia, $representante_nombre, $cedula, $representante_telefono, $latitud, $longitud, $territorio_id);
        
        if ($stmt_ins->execute()) {
            echo json_encode(['success' => true, 'message' => 'Lámpara Congregacional registrada con éxito.']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Error al guardar el registro: ' . $stmt_ins->error]);
        }
        $stmt_ins->close();

    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => 'Error en el servidor: ' . $e->getMessage()]);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Método no permitido.']);
}
?>
