<?php
// desktop/api/whatsapp/send_manual_message.php
require_once __DIR__ . '/../../../includes/auth_check.php';
require_once __DIR__ . '/../../../includes/db_connection.php';
require_once __DIR__ . '/whatsapp_helper.php';

header('Content-Type: application/json');

if (!in_array($_SESSION['role'], ['Admin', 'Pastor'])) {
    echo json_encode(['status' => 'error', 'message' => 'No autorizado']);
    exit;
}

$data = json_decode(file_get_contents('php://input'), true);
$phone = $data['phone'] ?? '';
$message = $data['message'] ?? '';

if (!$phone || !$message) {
    echo json_encode(['status' => 'error', 'message' => 'Datos incompletos']);
    exit;
}

try {
    $result = enviarMensajeWhatsApp($phone, $message);
    if ($result['success']) {
        echo json_encode(['status' => 'success', 'message' => 'Enviado']);
    } else {
        echo json_encode(['status' => 'error', 'message' => $result['message']]);
    }
} catch (Exception $e) {
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}
?>
