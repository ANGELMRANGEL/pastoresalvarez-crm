<?php
// api/whatsapp/webhook_whatsapp.php
require_once '../../includes/db_connection.php';

// Webhook Secret for security
$webhook_secret = '39cffa7ba50ae4a8443f9285137736ea';
$provided_secret = $_GET['token'] ?? $_SERVER['HTTP_X_WEBHOOK_SIGNATURE'] ?? $_SERVER['HTTP_X_API_KEY'] ?? '';

// Log ALL incoming requests for debugging
$log_headers = [
    'URI' => $_SERVER['REQUEST_URI'],
    'METHOD' => $_SERVER['REQUEST_METHOD'],
    'GET' => $_GET,
    'REMOTE_ADDR' => $_SERVER['REMOTE_ADDR'],
    'HEADERS' => getallheaders() // Capture all headers for better debugging
];
file_put_contents(__DIR__ . '/webhook_log.txt', "[" . date('Y-m-d H:i:s') . "] Incoming Request: " . json_encode($log_headers) . PHP_EOL, FILE_APPEND);

if ($provided_secret !== $webhook_secret) {
    http_response_code(401);
    file_put_contents(__DIR__ . '/webhook_log.txt', "[" . date('Y-m-d H:i:s') . "] Unauthorized Access attempt. Provided: '$provided_secret'" . PHP_EOL, FILE_APPEND);
    exit("Unauthorized");
}

$raw_input = file_get_contents('php://input');
file_put_contents(__DIR__ . '/webhook_log.txt', "[" . date('Y-m-d H:i:s') . "] Payload: " . $raw_input . PHP_EOL, FILE_APPEND);

$payload = json_decode($raw_input, true);

if (!$payload || !isset($payload['event'])) {
    http_response_code(400);
    exit;
}

$event = $payload['event'];
$data = $payload['data'] ?? [];

switch ($event) {
    case 'messages.received':
        // Mensaje recibido (Entrante)
        if (isset($data['messages'])) {
            $msg = $data['messages'];
            $message_id = $msg['key']['id'] ?? '';
            $phone = $msg['key']['cleanedSenderPn'] ?? '';
            $body = $msg['messageBody'] ?? '';
            
            if ($message_id && $phone) {
                $sql = "INSERT INTO mensajes_whatsapp (message_id, phone, body, direction, status, leido) 
                        VALUES (?, ?, ?, 'IN', 4, 0) 
                        ON DUPLICATE KEY UPDATE body = VALUES(body)";
                execute_query($conn, $sql, [$message_id, $phone, $body]);
            }
        }
        break;

    case 'messages.update':
        // Actualización de estado (Entregado, Leído, etc.)
        if (isset($data['update']) && isset($data['key'])) {
            $message_id = $data['key']['id'] ?? '';
            $status = $data['update']['status'] ?? null;
            
            if ($message_id && $status !== null) {
                $sql = "UPDATE mensajes_whatsapp SET status = ? WHERE message_id = ?";
                execute_query($conn, $sql, [$status, $message_id]);
            }
        }
        break;
        
    case 'message-receipt.update':
        // Específico para recibos de lectura (Checks azules)
        if (isset($data['receipt'])) {
            foreach ($data['receipt'] as $receipt) {
                $message_id = $receipt['key']['id'] ?? '';
                if ($message_id) {
                    // Status 4 suele ser "Read"
                    $sql = "UPDATE mensajes_whatsapp SET status = 4 WHERE message_id = ?";
                    execute_query($conn, $sql, [$message_id]);
                }
            }
        }
        break;
}

echo json_encode(['success' => true]);