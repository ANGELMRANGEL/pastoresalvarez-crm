<?php
header('Content-Type: application/json');
require_once '../includes/auth_check.php';
require_once '../includes/db_connection.php';

// Solo permitir roles administrativos
$allowed_roles = ['Admin', 'Pastor', 'Mayordomo', 'Coordinador Territorial'];
if (!isset($_SESSION['role']) || !in_array($_SESSION['role'], $allowed_roles)) {
    echo json_encode(['success' => false, 'message' => 'No tienes permisos para realizar esta acción.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $familia_id = $_POST['familia_id'] ?? null;
    $territorio_id = $_POST['territorio_id'] ?? null;

    if (!$familia_id || $territorio_id === null) {
        echo json_encode(['success' => false, 'message' => 'Datos incompletos.']);
        exit;
    }

    try {
        $stmt = $conn->prepare("UPDATE FAMILIAS SET territorio_id = ? WHERE id = ? AND es_mayordomo = 0");
        $stmt->bind_param("ii", $territorio_id, $familia_id);
        
        if ($stmt->execute()) {
            echo json_encode(['success' => true, 'message' => 'Vínculo actualizado con éxito.']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Error al actualizar el registro.']);
        }
        $stmt->close();
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => 'Error del servidor: ' . $e->getMessage()]);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Método no permitido.']);
}
