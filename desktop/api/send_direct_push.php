<?php
session_start();
header('Content-Type: application/json');
require_once '../../includes/db_connection.php';
require_once '../../app/api/push/push_helper.php';

// Seguridad: Solo Admin o Pastor pueden enviar
if (!isset($_SESSION['role']) || !in_array($_SESSION['role'], ['Admin', 'Pastor'])) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'No autorizado']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
$cedula = $input['cedula'] ?? null;
$title = $input['title'] ?? 'Sistema de Vida';
$message = $input['message'] ?? '';

if (empty($cedula) || empty($message)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Faltan datos (cédula o mensaje).']);
    exit;
}

$result = sendPushNotification($conn, $cedula, $title, $message);

echo json_encode($result);
?>