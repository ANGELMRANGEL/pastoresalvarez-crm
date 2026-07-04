<?php
session_start();
header('Content-Type: application/json');
require_once '../../../includes/db_connection.php';

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'No session']);
    exit;
}

$cedula = $_SESSION['cedula'] ?? null;
if (!$cedula) {
    echo json_encode(['success' => false, 'message' => 'No cedula found in session']);
    exit;
}

$stmt = $conn->prepare("UPDATE user_notifications SET is_read = 1 WHERE cedula = ? AND is_read = 0");
$stmt->bind_param("s", $cedula);
$stmt->execute();
$affected = $stmt->affected_rows;
$stmt->close();

echo json_encode([
    'success' => true,
    'message' => "Se marcaron $affected notificaciones como leídas."
]);
?>
