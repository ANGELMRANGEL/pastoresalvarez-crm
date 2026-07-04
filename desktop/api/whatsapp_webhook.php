<?php
require_once __DIR__ . '/../../includes/db_connection.php';

// Endpoint para recibir Webhooks de WhatsApp (Ejemplo genérico para Meta/Evolution/Baileys)
$payload = file_get_contents('php://input');
$data = json_decode($payload, true);

if (!$data) {
    http_response_code(400);
    exit("Invalid Payload");
}

// Dependiendo de tu proveedor (Meta API, Evolution, Wapi, etc), el JSON es diferente.
// Este es un extractor genérico simulado:
$phone_number = '';
$message_body = '';
$contact_name = 'Desconocido';

// Ejemplo para Meta Cloud API
if (isset($data['entry'][0]['changes'][0]['value']['messages'][0])) {
    $msg = $data['entry'][0]['changes'][0]['value']['messages'][0];
    $contact = $data['entry'][0]['changes'][0]['value']['contacts'][0] ?? [];
    
    $phone_number = $msg['from'];
    $message_body = $msg['text']['body'] ?? '';
    $contact_name = $contact['profile']['name'] ?? 'Desconocido';
}
// Ejemplo si usaras otro formato genérico
elseif (isset($data['message']) && isset($data['from'])) {
    $phone_number = $data['from'];
    $message_body = $data['message'];
    $contact_name = $data['name'] ?? 'Desconocido';
}

if ($phone_number && $message_body) {
    // 1. Verificar si el chat ya existe
    $stmt = $conn->prepare("SELECT id FROM whatsapp_chats WHERE phone_number = ?");
    $stmt->bind_param("s", $phone_number);
    $stmt->execute();
    $res = $stmt->get_result();
    
    if ($res->num_rows > 0) {
        $chat = $res->fetch_assoc();
        $chat_id = $chat['id'];
        
        // Actualizar chat existente
        $stmt2 = $conn->prepare("UPDATE whatsapp_chats SET last_message = ?, last_message_time = NOW(), unread_count = unread_count + 1 WHERE id = ?");
        $stmt2->bind_param("si", $message_body, $chat_id);
        $stmt2->execute();
    } else {
        // Crear nuevo chat
        $stmt2 = $conn->prepare("INSERT INTO whatsapp_chats (phone_number, contact_name, last_message, last_message_time, unread_count) VALUES (?, ?, ?, NOW(), 1)");
        $stmt2->bind_param("sss", $phone_number, $contact_name, $message_body);
        $stmt2->execute();
        $chat_id = $stmt2->insert_id;
    }
    
    // 2. Insertar mensaje
    $stmt3 = $conn->prepare("INSERT INTO whatsapp_messages (chat_id, direction, message_body, status, timestamp) VALUES (?, 'inbound', ?, 'received', NOW())");
    $stmt3->bind_param("is", $chat_id, $message_body);
    $stmt3->execute();
}

http_response_code(200);
echo "OK";
?>
