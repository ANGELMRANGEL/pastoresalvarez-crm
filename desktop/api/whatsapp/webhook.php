<?php
require_once __DIR__ . '/../../../includes/db_connection.php';

// Webhook para recibir mensajes de Meta / Chat API / Evolution
// Lee el payload JSON entrante
$payload = file_get_contents('php://input');
$data = json_decode($payload, true);

if (!$data) {
    http_response_code(400);
    exit("Invalid Payload");
}

// Inicializar variables
$phone = '';
$body = '';
$message_id = uniqid('msg_');

// 1. Detección genérica (Evolution / Wapi / Z-API)
if (isset($data['data']['message'])) {
    $phone = $data['data']['from'] ?? $data['data']['phone'] ?? '';
    $body = $data['data']['message'] ?? '';
} 
// 2. Detección Meta Oficial
elseif (isset($data['entry'][0]['changes'][0]['value']['messages'][0])) {
    $msg = $data['entry'][0]['changes'][0]['value']['messages'][0];
    $phone = $msg['from'];
    $body = $msg['text']['body'] ?? '';
    $message_id = $msg['id'] ?? uniqid('msg_');
}
// 3. Formato Simple
elseif (isset($data['from']) && isset($data['text'])) {
    $phone = $data['from'];
    $body = $data['text'];
}

// Limpiar el teléfono para que coincida con el formato local (+58...)
$phone = preg_replace('/[^0-9]/', '', $phone);

// Si se detectó un mensaje entrante
if ($phone && $body) {
    $direction = 'IN';
    $status = 1; // 1 = Recibido

    $stmt = $conn->prepare("INSERT INTO mensajes_whatsapp (message_id, phone, body, direction, status, created_at) VALUES (?, ?, ?, ?, ?, NOW())");
    $stmt->bind_param("ssssi", $message_id, $phone, $body, $direction, $status);
    $stmt->execute();
}

http_response_code(200);
echo "OK";
?>
