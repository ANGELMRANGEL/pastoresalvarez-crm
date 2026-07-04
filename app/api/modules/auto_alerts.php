<?php
session_start();
header('Content-Type: application/json');
require_once '../../../includes/db_connection.php';

if (!isset($_SESSION['role']) || !in_array($_SESSION['role'], ['Admin', 'Pastor'])) {
    http_response_code(403);
    exit(json_encode(['success' => false, 'message' => 'No autorizado']));
}

$input = json_decode(file_get_contents('php://input'), true);
$action = $input['action'] ?? '';
$id = $input['id'] ?? 0;

if ($action === 'toggle') {
    $active = $input['active'] ?? 0;
    $stmt = $conn->prepare("UPDATE AUTOMATIC_ALERTS_CONFIG SET is_active = ? WHERE id = ?");
    $stmt->bind_param("ii", $active, $id);
    $stmt->execute();
    echo json_encode(['success' => true]);

} elseif ($action === 'toggle_by_name') {
    $active = $input['active'] ?? 0;
    $name = $input['name'] ?? '';
    // Usar LIKE para manejar variaciones como 'WhatsApp Red Dots'
    $stmt = $conn->prepare("UPDATE AUTOMATIC_ALERTS_CONFIG SET is_active = ? WHERE name LIKE ?");
    $searchTerm = "%$name%";
    $stmt->bind_param("is", $active, $searchTerm);
    $stmt->execute();
    
    // Si no existe, podrías insertarlo aquí, pero asumiremos que existe o se creará.
    echo json_encode(['success' => true]);

    echo json_encode(['success' => true]);

} elseif ($action === 'update_template') {
    $title = $input['title'] ?? '';
    $body = $input['body'] ?? '';
    $stmt = $conn->prepare("UPDATE AUTOMATIC_ALERTS_CONFIG SET template_title = ?, template_body = ? WHERE id = ?");
    $stmt->bind_param("ssi", $title, $body, $id);
    if ($stmt->execute()) {
        echo json_encode(['status' => 'success']);
    } else {
        echo json_encode(['status' => 'error', 'message' => $conn->error]);
    }

} elseif ($action === 'update_time') {
    $time = $input['time'] ?? '';
    $stmt = $conn->prepare("UPDATE AUTOMATIC_ALERTS_CONFIG SET execution_time = ? WHERE id = ?");
    $stmt->bind_param("si", $time, $id);
    if ($stmt->execute()) {
        echo json_encode(['status' => 'success']);
    } else {
        echo json_encode(['status' => 'error', 'message' => $conn->error]);
    }

} elseif ($action === 'execute') {
    // Obtener ruta del script
    $stmt = $conn->prepare("SELECT script_path FROM AUTOMATIC_ALERTS_CONFIG WHERE id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $res = $stmt->get_result();
    
    if ($row = $res->fetch_assoc()) {
        $scriptPath = __DIR__ . '/../../' . $row['script_path'];
        
        if (file_exists($scriptPath)) {
            // Capturar salida del script
            ob_start();
            $force_alert_id = $id; // Variable para el script incluido
            include $scriptPath;
            $output = ob_get_clean();
            
            
            echo json_encode([
                'success' => true, 
                'message' => 'Script ejecutado',
                'output' => strip_tags($output) // Limpiar HTML si lo hubiera
            ]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Archivo no encontrado: ' . $row['script_path']]);
        }
    } else {
        echo json_encode(['success' => false, 'message' => 'Alerta no encontrada']);
    }

} else {
    echo json_encode(['success' => false, 'message' => 'Acción inválida']);
}
?>