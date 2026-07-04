<?php
// app/api/push/test_push.php
session_start();
header('Content-Type: application/json');
require_once '../../../includes/db_connection.php';
require_once 'push_helper.php';

// Verificar sesión
$cedula = $_SESSION['user_cedula'] ?? $_SESSION['user_id'] ?? null;

if (!$cedula) {
    http_response_code(401);
    exit(json_encode(['success' => false, 'message' => 'Sesión no iniciada']));
}

$title = "🔔 Prueba de Notificación";
$message = "¡Felicidades! Si estás viendo esto, tu dispositivo está correctamente configurado para recibir alertas.";
$url = "/app/seguimiento.php#notifications";

$result = sendPushNotification($conn, $cedula, $title, $message, $url);

if ($result['success']) {
    echo json_encode(['success' => true, 'message' => 'Notificación de prueba enviada con éxito.']);
} else {
    http_response_code(500);
    echo json_encode($result);
}
?>
