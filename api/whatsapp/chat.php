<?php
header('Content-Type: application/json');
header("Cache-Control: no-cache, no-store, must-revalidate"); // Evitar caché en el chat
// Evitar que errores de PHP rompan el JSON
ini_set('display_errors', 0);
error_reporting(E_ALL);
session_start();

if (!isset($_SESSION['user_id'])) {
    http_response_code(403);
    echo json_encode(['success' => false]);
    exit;
}

require_once __DIR__ . '/../core/config.php';
require_once __DIR__ . '/../core/db_connector.php';
require_once __DIR__ . '/whatsapp_helper.php';

try {
    $conn = DBConnector::getConnection('admin');
    if (!$conn) {
        throw new Exception("Error de conexión a la base de datos");
    }

    $method = $_SERVER['REQUEST_METHOD'];

    if ($method === 'GET') {
        // --- OBTENER HISTORIAL ---
        $phone = $_GET['phone'] ?? '';
        // Usar normalización inteligente (0424 -> 58424)
        $phone = normalizeVEPhone($phone);

        if (empty($phone)) {
            echo json_encode(['success' => false, 'messages' => []]);
            exit;
        }

        // --- NUEVO: Marcar como leídos al abrir el chat ---
        // Se marcan solo los entrantes que no han sido leídos
        // Comentado temporalmente hasta asegurar la columna 'leido'
        /*
        $stmt_read = $conn->prepare("UPDATE mensajes_whatsapp SET leido = 1 WHERE phone = ? AND direction = 'IN' AND leido = 0");
        $stmt_read->bind_param("s", $phone);
        $stmt_read->execute();
        $stmt_read->close();
        */

        // Buscar mensajes de este teléfono (entrantes y salientes)
        // Limitamos a los últimos 50 para no saturar
        // CORRECCIÓN: Obtener los ÚLTIMOS 50 mensajes, no los primeros 50
        // Usamos búsqueda exacta por el número normalizado (58...) que es más rápido y seguro
        $stmt = $conn->prepare("SELECT * FROM (SELECT * FROM mensajes_whatsapp WHERE phone = ? ORDER BY created_at DESC LIMIT 50) AS sub ORDER BY created_at ASC");
        if (!$stmt) {
            throw new Exception("Error preparando consulta (¿Existe la tabla mensajes_whatsapp?): " . $conn->error);
        }
        
        $stmt->bind_param("s", $phone);
        $stmt->execute();
        $result = $stmt->get_result();
        $messages = $result->fetch_all(MYSQLI_ASSOC);

        echo json_encode(['success' => true, 'messages' => $messages]);

    } elseif ($method === 'POST') {
        // --- ENVIAR MENSAJE ---
        $input = json_decode(file_get_contents("php://input"), true);
        $phone = $input['phone'] ?? '';
        $message = $input['message'] ?? '';

        if (empty($phone) || empty($message)) {
            echo json_encode(['success' => false, 'message' => 'Datos vacíos']);
            exit;
        }

        // Usar el helper existente (que ya guarda en BD y envía a la API)
        $resultado = enviarMensajeWhatsApp($phone, $message);
        
        echo json_encode($resultado);
    }

    $conn->close();
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?>