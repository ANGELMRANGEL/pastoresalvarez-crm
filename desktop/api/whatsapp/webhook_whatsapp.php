<?php
// api/whatsapp/webhook_whatsapp.php
require_once '../../../includes/db_connection.php';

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
    case 'messages.upsert':
        // Mensaje recibido (Entrante)
        if (isset($data['messages'])) {
            $msg = $data['messages'];
            $message_id = $msg['key']['id'] ?? '';
            $phone = $msg['key']['cleanedSenderPn'] ?? '';
            $body = $msg['messageBody'] ?? '';
            
            if ($message_id && $phone) {
                // 1. Guardar en historial
                $sql = "INSERT INTO mensajes_whatsapp (message_id, phone, body, direction, status, leido) 
                        VALUES (?, ?, ?, 'IN', 4, 0) 
                        ON DUPLICATE KEY UPDATE body = VALUES(body)";
                $stmt = $conn->prepare($sql);
                $stmt->bind_param("sss", $message_id, $phone, $body);
                $stmt->execute();
                $stmt->close();

                // 2. GESTIÓN DE OPT-OUT (STOP / BAJA)
                $txt = strtoupper(trim($body));
                if ($txt === 'STOP' || $txt === 'BAJA' || $txt === 'CANCELAR' || $txt === 'SALIR') {
                    // Marcar en ALMAS para no enviar más automáticos
                    // El teléfono en webhook suele venir como 58424...
                    $phone_clean = ltrim($phone, '+');
                    $sql_opt = "UPDATE ALMAS SET whatsapp_opt_out = 1 WHERE telefono LIKE ? OR telefono = ?";
                    $stmt_opt = $conn->prepare($sql_opt);
                    $like_p = "%$phone_clean%";
                    $stmt_opt->bind_param("ss", $like_p, $phone_clean);
                    $stmt_opt->execute();
                    $stmt_opt->close();
                    
                    file_put_contents(__DIR__ . '/webhook_log.txt', "[" . date('Y-m-d H:i:s') . "] OPT-OUT Detectado para $phone" . PHP_EOL, FILE_APPEND);
                }

                // 3. GESTIÓN DE CONFIRMACIÓN DE OBREROS (AMÉN / LISTO / OK / ENTENDIDO / COPIADO / RECIBIDO)
                $txt_clean = preg_replace('/[^\p{L}\p{N}\s]/u', '', $txt); // Limpiar emojis y puntuación
                $txt_clean = strtoupper(trim($txt_clean));
                if ($txt_clean === 'AMEN' || $txt_clean === 'LISTO' || $txt_clean === 'OK' || $txt_clean === 'ENTENDIDO' || $txt_clean === 'COPIADO' || $txt_clean === 'RECIBIDO') {
                    $phone_clean = ltrim($phone, '+');
                    
                    // Verificar si el que responde es un Obrero registrado
                    $sql_worker = "SELECT a.cedula FROM ALMAS a JOIN OBREROS o ON a.cedula = o.cedula WHERE a.telefono LIKE ? OR a.telefono = ? LIMIT 1";
                    $stmt_w = $conn->prepare($sql_worker);
                    $like_p = "%$phone_clean%";
                    $stmt_w->bind_param("ss", $like_p, $phone_clean);
                    $stmt_w->execute();
                    $res_w = $stmt_w->get_result();
                    
                    if ($w_row = $res_w->fetch_assoc()) {
                        $cedula = $w_row['cedula'];
                        
                        // Actualizar la última notificación de este obrero a estado 'confirmed'
                        $sql_update_log = "UPDATE CORE_NOTIFICATION_LOGS 
                                           SET status = 'confirmed' 
                                           WHERE user_cedula = ? AND channel = 'whatsapp' AND status = 'sent'
                                           ORDER BY execution_date DESC LIMIT 1";
                        $stmt_up_log = $conn->prepare($sql_update_log);
                        $stmt_up_log->bind_param("s", $cedula);
                        $stmt_up_log->execute();
                        $stmt_up_log->close();
                        
                        file_put_contents(__DIR__ . '/webhook_log.txt', "[" . date('Y-m-d H:i:s') . "] CONFIRMACIÓN registrada para Obrero $phone" . PHP_EOL, FILE_APPEND);
                    }
                    $stmt_w->close();
                }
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