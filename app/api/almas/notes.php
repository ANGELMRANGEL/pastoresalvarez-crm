<?php
session_start();
header('Content-Type: application/json');
require_once '../../../includes/db_connection.php';

// Verificar sesión
if (!isset($_SESSION['user_id']) && !isset($_SESSION['user_cedula'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'No autorizado']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    // Obtener notas
    $alma_id = $_GET['alma_id'] ?? 0;
    if (!$alma_id) {
        echo json_encode(['success' => false, 'message' => 'ID faltante']);
        exit;
    }
    
    $stmt = $conn->prepare("SELECT notas FROM ALMAS WHERE alma_id = ?");
    $stmt->bind_param("i", $alma_id);
    $stmt->execute();
    $res = $stmt->get_result();
    if ($row = $res->fetch_assoc()) {
        echo json_encode(['success' => true, 'notas' => $row['notas']]);
    } else {
        echo json_encode(['success' => false, 'message' => 'No encontrado']);
    }
    $stmt->close();

} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Guardar notas
    $data = json_decode(file_get_contents('php://input'), true);
    $alma_id = $data['alma_id'] ?? 0;
    $notas = $data['notas'] ?? '';
    
    $stmt = $conn->prepare("UPDATE ALMAS SET notas = ? WHERE alma_id = ?");
    $stmt->bind_param("si", $notas, $alma_id);
    if ($stmt->execute()) {
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Error al guardar']);
    }
    $stmt->close();
}
?>