<?php
ob_start();
session_start();
header('Content-Type: application/json');
require_once '../../../includes/db_connection.php';

// Limpiar cualquier buffer previo que pueda ensuciar el JSON
ob_clean();

if (!isset($_SESSION['user_id']) && !isset($_SESSION['userid'])) {
    echo json_encode(['success' => true, 'notifications' => [], 'unread_count' => 0, 'status' => 'logged_out']);
    exit;
}

$cedula = $_SESSION['user_cedula'] ?? $_SESSION['cedula'] ?? $_SESSION['user_id'] ?? $_SESSION['userid'] ?? null;
if (!$cedula) {
    echo json_encode(['success' => true, 'notifications' => [], 'unread_count' => 0, 'status' => 'no_identity']);
    exit;
}

$action = $_GET['action'] ?? 'list';

if ($action === 'mark_all_read') {
    // Borrado físico de la base de datos
    $stmt = $conn->prepare("DELETE FROM user_notifications WHERE cedula = ?");
    $stmt->bind_param("s", $cedula);
    $stmt->execute();
    echo json_encode(['success' => true]);
    exit;
}

if ($action === 'mark_read') {
    $id = (int)($_GET['id'] ?? 0);
    // Borrado físico de la base de datos
    $stmt = $conn->prepare("DELETE FROM user_notifications WHERE id = ? AND cedula = ?");
    $stmt->bind_param("is", $id, $cedula);
    $stmt->execute();
    echo json_encode(['success' => true]);
    exit;
}

// 1. Obtener conteo de no leídas
$stmtCount = $conn->prepare("SELECT COUNT(*) as unread FROM user_notifications WHERE cedula = ? AND is_read = 0");
$stmtCount->bind_param("s", $cedula);
$stmtCount->execute();
$unread = $stmtCount->get_result()->fetch_assoc()['unread'] ?? 0;
$stmtCount->close();

// 2. Obtener las últimas 20 notificaciones (leídas y no leídas) para que no desaparezcan
$stmt = $conn->prepare("SELECT id, title, message, url, is_read, created_at FROM user_notifications WHERE cedula = ? ORDER BY created_at DESC LIMIT 20");
$stmt->bind_param("s", $cedula);
$stmt->execute();
$result = $stmt->get_result();

$notifications = [];
while ($row = $result->fetch_assoc()) {
    $notifications[] = $row;
}
$stmt->close();

echo json_encode([
    'success' => true,
    'notifications' => $notifications,
    'unread_count' => (int)$unread
]);
?>
