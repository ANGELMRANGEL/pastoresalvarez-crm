<?php
// api/whatsapp/send_single_whatsapp.php
session_start();
header('Content-Type: application/json');

require_once '../../includes/db_connection.php';
require_once 'whatsapp_helper.php';

// Seguridad: Solo Admin y Pastor
if (!isset($_SESSION['role']) || !in_array($_SESSION['role'], ['Admin', 'Pastor'])) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Acceso no autorizado.']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
$phone = $input['phone'] ?? '';
$message = $input['message'] ?? '';

if (empty($phone) || empty($message)) {
    echo json_encode(['success' => false, 'message' => 'Faltan datos requeridos (teléfono o mensaje).']);
    exit;
}

// Registro específico para esta API de "Canal Único"
$logMsg = date('Y-m-d H:i:s') . " | SINGLE API | Tel: $phone | User: " . ($_SESSION['nombre'] ?? 'Desconocido') . PHP_EOL;
file_put_contents(__DIR__ . '/whatsapp_log.txt', $logMsg, FILE_APPEND);

// Enviar mensaje
$result = enviarMensajeWhatsApp($phone, $message);

if ($result['success']) {
    echo json_encode(['success' => true, 'message' => 'Mensaje enviado correctamente vía Canal Único.']);
} else {
    echo json_encode(['success' => false, 'message' => $result['message'] ?? 'Error al enviar mensaje.']);
}
?>
