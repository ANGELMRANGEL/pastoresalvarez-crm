<?php
// app/api/send_manual_push.php
session_start();
header('Content-Type: application/json');
require_once '../../../includes/db_connection.php';
require_once 'push_helper.php';

// Seguridad: Solo Admin o Pastor pueden enviar
if (!isset($_SESSION['user_rol']) || !in_array($_SESSION['user_rol'], ['Admin', 'Pastor'])) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'No autorizado']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true);
    
    $targetUserId = $input['user_id'] ?? null; // Cédula o ID del destinatario
    $message = $input['message'] ?? 'Tienes una nueva actualización.';
    $title = $input['title'] ?? 'Sistema de Vida';
    
    if (!$targetUserId) {
        echo json_encode(['success' => false, 'message' => 'Falta ID de usuario']);
        exit;
    }

    // Personalización: Buscar nombre del usuario para el mensaje
    // (Opcional, podrías hacerlo aquí o enviar el mensaje ya personalizado desde el frontend)
    
    $result = sendPushNotification($conn, $targetUserId, $title, $message);
    echo json_encode($result);
} else {
    echo json_encode(['success' => false, 'message' => 'Método no permitido']);
}
?>