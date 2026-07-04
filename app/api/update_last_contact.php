<?php
session_start();
header('Content-Type: application/json');
require_once '../../includes/db_connection.php';

error_log("update_last_contact.php: Script started.");
$response = [
    'success' => false,
    'message' => ''
];

if (!isset($_SESSION['user_id']) && !isset($_SESSION['user_cedula'])) {
    http_response_code(401);
    $response['message'] = 'Sesión no válida.';
    echo json_encode($response);
    exit;
}

$alma_id = $_POST['alma_id'] ?? null;
$fecha_ultimo_contacto = $_POST['fecha_ultimo_contacto'] ?? null;
$type = $_POST['type'] ?? null;

if (!$alma_id || !$fecha_ultimo_contacto || !$type) {
    http_response_code(400);
    $response['message'] = 'Datos incompletos.';
    echo json_encode($response);
    exit;
}

$table = '';
switch ($type) {
    case 'alcance':
        $table = 'ETAPA_ALCANCE';
        break;
    case 'acompanamiento':
        $table = 'ETAPA_ACOMPANAMIENTO';
        break;
    case 'formacion':
        $table = 'ETAPA_FORMACION';
        break;
    default:
        $response['message'] = 'Tipo de etapa no válido.';
        echo json_encode($response);
        exit;
}

try {
    $conn->begin_transaction();

    // 1. Actualizar la fecha del último contacto (acción principal)
    $stmt_fecha = $conn->prepare("UPDATE {$table} SET fecha_ultimo_contacto = ? WHERE alma_id = ?");
    $stmt_fecha->bind_param("si", $fecha_ultimo_contacto, $alma_id);
    $stmt_fecha->execute();
    $stmt_fecha->close();

    // 2. Si estamos en Alcance, verificar si el estatus es "Por Contactar" y cambiarlo a "Contactándolo"
    if ($type === 'alcance') {
        $sql_update_status = "
            UPDATE ETAPA_ALCANCE 
            SET estatus_alcance_id = (SELECT id FROM ESTATUS_DE_ALCANCE WHERE estatus = 'Contactándolo' LIMIT 1)
            WHERE alma_id = ? 
            AND estatus_alcance_id = (SELECT id FROM ESTATUS_DE_ALCANCE WHERE estatus = 'Por Contactar' LIMIT 1)
        ";
        $stmt_status = $conn->prepare($sql_update_status);
        $stmt_status->bind_param("i", $alma_id);
        $stmt_status->execute();
        $stmt_status->close();
    }

    if ($conn->commit()) {
        $response = [
            'success' => true,
            'message' => 'Seguimiento guardado y estatus actualizado correctamente.'
        ];
    } else {
        $response['message'] = 'Error al confirmar la transacción.';
    }
} catch (Exception $e) {
    error_log("update_last_contact.php: Exception caught: " . $e->getMessage());
    $response['message'] = 'Error en el servidor: ' . $e->getMessage();
    $conn->rollback();
}

$conn->close();
echo json_encode($response);
?>