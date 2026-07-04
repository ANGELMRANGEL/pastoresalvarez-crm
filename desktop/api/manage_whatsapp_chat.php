<?php
require_once __DIR__ . '/../../includes/db_connection.php';
header('Content-Type: application/json; charset=utf-8');

// Asegurar que las tablas existan
$conn->query("CREATE TABLE IF NOT EXISTS whatsapp_chats (
    id INT AUTO_INCREMENT PRIMARY KEY,
    phone_number VARCHAR(20) NOT NULL UNIQUE,
    contact_name VARCHAR(100),
    last_message TEXT,
    last_message_time DATETIME,
    unread_count INT DEFAULT 0
)");

$conn->query("CREATE TABLE IF NOT EXISTS whatsapp_messages (
    id INT AUTO_INCREMENT PRIMARY KEY,
    chat_id INT NOT NULL,
    direction ENUM('inbound', 'outbound') NOT NULL,
    message_body TEXT,
    status VARCHAR(20) DEFAULT 'sent',
    timestamp DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX (chat_id)
)");

$action = $_GET['action'] ?? '';

switch ($action) {
    case 'get_chats':
        $res = $conn->query("SELECT * FROM whatsapp_chats ORDER BY last_message_time DESC");
        $chats = [];
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $chats[] = $row;
            }
        }
        echo json_encode(['status' => 'success', 'chats' => $chats]);
        break;

    case 'get_messages':
        $chat_id = (int)($_GET['chat_id'] ?? 0);
        $stmt = $conn->prepare("SELECT * FROM whatsapp_messages WHERE chat_id = ? ORDER BY timestamp ASC");
        $stmt->bind_param("i", $chat_id);
        $stmt->execute();
        $res = $stmt->get_result();
        $messages = [];
        while ($row = $res->fetch_assoc()) {
            $messages[] = $row;
        }
        
        // Mark as read
        $stmt2 = $conn->prepare("UPDATE whatsapp_chats SET unread_count = 0 WHERE id = ?");
        $stmt2->bind_param("i", $chat_id);
        $stmt2->execute();
        
        echo json_encode(['status' => 'success', 'messages' => $messages]);
        break;

    case 'send_message':
        $data = json_decode(file_get_contents('php://input'), true);
        $chat_id = (int)($data['chat_id'] ?? 0);
        $body = $data['message'] ?? '';
        
        if (!$chat_id || !$body) {
            echo json_encode(['status' => 'error', 'message' => 'Faltan datos']);
            exit;
        }
        
        // Guardar mensaje
        $stmt = $conn->prepare("INSERT INTO whatsapp_messages (chat_id, direction, message_body, status, timestamp) VALUES (?, 'outbound', ?, 'sent', NOW())");
        $stmt->bind_param("is", $chat_id, $body);
        $stmt->execute();
        
        // Actualizar chat
        $stmt2 = $conn->prepare("UPDATE whatsapp_chats SET last_message = ?, last_message_time = NOW() WHERE id = ?");
        $stmt2->bind_param("si", $body, $chat_id);
        $stmt2->execute();
        
        // Aquí iría el código real para enviar por cURL a tu API de WhatsApp
        // enviarPorAPIWhatsApp($phone_number, $body);
        
        echo json_encode(['status' => 'success', 'message' => 'Enviado']);
        break;

    default:
        echo json_encode(['status' => 'error', 'message' => 'Acción no válida']);
}
?>
