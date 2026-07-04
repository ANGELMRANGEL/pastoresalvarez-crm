<?php
session_start();
header('Content-Type: application/json');
require_once '../../includes/db_connection.php';

// Security
if (!isset($_SESSION['role']) || !in_array($_SESSION['role'], ['Admin', 'Pastor'])) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'No autorizado']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);

if (empty($input)) {
    echo json_encode(['success' => false, 'message' => 'No se recibieron datos.']);
    exit;
}

try {
    $conn->begin_transaction();
    
    $stmt = $conn->prepare("UPDATE WHATSAPP_TEMPLATES_MARTES SET message = ? WHERE id = ?");

    for ($i = 1; $i <= 6; $i++) {
        $template_key = 'template_' . $i;
        if (isset($input[$template_key])) {
            $message = $input[$template_key];
            $stmt->bind_param("si", $message, $i);
            $stmt->execute();
        }
    }
    
    $stmt->close();
    $conn->commit();
    
    echo json_encode(['success' => true, 'message' => 'Plantillas guardadas correctamente.']);

} catch (Exception $e) {
    $conn->rollback();
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Error al guardar las plantillas: ' . $e->getMessage()]);
}

$conn->close();
?>