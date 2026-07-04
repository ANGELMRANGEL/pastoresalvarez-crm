<?php
// desktop/api/whatsapp/get_chat_data.php
require_once __DIR__ . '/../../../includes/auth_check.php';
require_once __DIR__ . '/../../../includes/db_connection.php';
require_once __DIR__ . '/whatsapp_helper.php';

header('Content-Type: application/json');

if (!in_array($_SESSION['role'], ['Admin', 'Pastor'])) {
    echo json_encode(['status' => 'error', 'message' => 'No autorizado']);
    exit;
}

$action = $_GET['action'] ?? '';

try {
    switch ($action) {
        case 'list_contacts':
            // Obtener teléfonos únicos de la tabla de mensajes (los más recientes primero)
            $sql = "SELECT phone, MAX(created_at) as last_msg, 
                    (SELECT body FROM mensajes_whatsapp WHERE phone = m.phone ORDER BY created_at DESC LIMIT 1) as last_msg_body
                    FROM mensajes_whatsapp m
                    GROUP BY phone 
                    ORDER BY last_msg DESC 
                    LIMIT 20";
            $res = $conn->query($sql);
            $contacts = [];
            while ($row = $res->fetch_assoc()) {
                $phone = $row['phone'];
                // Buscar nombre en ALMAS
                $cleanPhone = ltrim($phone, '+'); 
                $res_alma = $conn->query("SELECT nombre, apellido FROM ALMAS WHERE telefono LIKE '%$cleanPhone%' OR telefono = '$cleanPhone' LIMIT 1");
                $alma = $res_alma->fetch_assoc();
                $contacts[] = [
                    'phone' => $phone,
                    'name' => $alma ? $alma['nombre'] . ' ' . $alma['apellido'] : $phone,
                    'last_msg' => $row['last_msg'],
                    'last_msg_body' => $row['last_msg_body']
                ];
            }
            echo json_encode(['status' => 'success', 'contacts' => $contacts]);
            break;

        case 'search_almas':
            $term = $_GET['term'] ?? '';
            if (strlen($term) < 2) {
                echo json_encode(['status' => 'success', 'contacts' => []]);
                exit;
            }
            $sql = "SELECT nombre, apellido, telefono FROM ALMAS 
                    WHERE (nombre LIKE ? OR apellido LIKE ? OR cedula LIKE ?) 
                    AND telefono IS NOT NULL AND telefono != '' 
                    LIMIT 10";
            $stmt = $conn->prepare($sql);
            $search = "%$term%";
            $stmt->bind_param("sss", $search, $search, $search);
            $stmt->execute();
            $nodes = $stmt->get_result();
            $contacts = [];
            while ($row = $nodes->fetch_assoc()) {
                $contacts[] = [
                    'phone' => $row['telefono'],
                    'name' => $row['nombre'] . ' ' . $row['apellido']
                ];
            }
            echo json_encode(['status' => 'success', 'contacts' => $contacts]);
            break;

        case 'get_history':
            $phone = $_GET['phone'] ?? '';
            if (!$phone) throw new Exception("Teléfono requerido");
            
            // Normalizar para la consulta
            $phoneNorm = normalizeVEPhone($phone);

            $sql = "SELECT id, body, direction, status, created_at 
                    FROM mensajes_whatsapp 
                    WHERE (phone = ? OR phone LIKE ?) 
                    ORDER BY created_at ASC 
                    LIMIT 100";
            $stmt = $conn->prepare($sql);
            $likePhone = "%$phoneNorm%";
            $stmt->bind_param("ss", $phoneNorm, $likePhone);
            $stmt->execute();
            $history = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            
            echo json_encode(['status' => 'success', 'history' => $history]);
            break;

        default:
            throw new Exception("Acción no válida");
    }
} catch (Exception $e) {
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}
?>
