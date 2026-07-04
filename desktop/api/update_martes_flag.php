<?php
session_start();
require_once '../../includes/db_connection.php';

header('Content-Type: application/json');

// Basic security check
if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    http_response_code(401);
    echo json_encode(['status' => 'error', 'message' => 'No autorizado.']);
    exit;
}

$data = json_decode(file_get_contents('php://input'), true);
$alma_id = filter_var($data['alma_id'] ?? null, FILTER_VALIDATE_INT);

if (!$alma_id) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'ID de alma no válido.']);
    exit;
}

try {
    $stmt = $conn->prepare("UPDATE ALMAS SET martes = 1 WHERE alma_id = ?");
    $stmt->bind_param("i", $alma_id);
    
    if ($stmt->execute()) {
        if ($stmt->affected_rows > 0) {
            echo json_encode(['status' => 'success', 'message' => 'Asistente añadido a la lista.']);
        } else {
            echo json_encode(['status' => 'info', 'message' => 'El asistente ya estaba en la lista o no se encontró.']);
        }
    } else {
        throw new Exception($stmt->error);
    }
    $stmt->close();
} catch (Exception $e) {
    http_response_code(500);
    error_log("Error en update_martes_flag.php: " . $e->getMessage());
    echo json_encode(['status' => 'error', 'message' => 'Error de base de datos.']);
}

$conn->close();
?>