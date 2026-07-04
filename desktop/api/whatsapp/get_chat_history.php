<?php
// api/whatsapp/get_chat_history.php
require_once '../../../includes/db_connection.php';
header('Content-Type: application/json');

$phone = $_GET['phone'] ?? '';

if (empty($phone)) {
    echo json_encode(['success' => false, 'message' => 'Teléfono requerido']);
    exit;
}

try {
    // 1. Si se solicita, marcar como leídos
    $mark_read = $_GET['mark_read'] ?? 0;
    if ($mark_read == 1) {
        $sql_read = "UPDATE mensajes_whatsapp SET leido = 1 WHERE phone = ? AND direction = 'IN' AND leido = 0";
        execute_query($conn, $sql_read, [$phone]);
    }

    $sql = "SELECT direction, body, status, created_at, message_id 
            FROM mensajes_whatsapp 
            WHERE phone = ? 
               OR phone = CONCAT('58', ?) 
               OR phone = CONCAT('+', ?)
               OR phone LIKE CONCAT('%', ?)
            ORDER BY created_at ASC 
            LIMIT 100";
    
    $stmt = execute_query($conn, $sql, [$phone, $phone, $phone, $phone]);
    $result = $stmt->get_result();
    
    $messages = [];
    while ($row = $result->fetch_assoc()) {
        $messages[] = $row;
    }
    
    echo json_encode(['success' => true, 'messages' => $messages]);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
