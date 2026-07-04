<?php
header('Content-Type: application/json');
ini_set('display_errors', 0);
session_start();

// Seguridad: Solo usuarios autenticados
if (!isset($_SESSION['user_id'])) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Acceso no autorizado.']);
    exit;
}

require_once __DIR__ . '/whatsapp_helper.php';

// 1. Recibir datos del sistema
$input = json_decode(file_get_contents("php://input"), true);
$phone = $input['phone'] ?? '';
$message = $input['message'] ?? '';

if (empty($phone) || empty($message)) {
    echo json_encode(['success' => false, 'message' => 'Faltan datos.']);
    exit;
}

// Usar la función centralizada
$resultado = enviarMensajeWhatsApp($phone, $message);
echo json_encode($resultado);
?>