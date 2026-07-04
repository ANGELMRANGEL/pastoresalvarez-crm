<?php
session_start();
header('Content-Type: application/json');
require_once '../../includes/db_connection.php';

if (!isset($_SESSION['userid'])) {
    echo json_encode(['status' => 'error', 'message' => 'No autorizado']);
    exit;
}

$user_id = $_SESSION['userid'];
$action = $_GET['action'] ?? '';

if ($action === 'save' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = json_decode(file_get_contents('php://input'), true);
    $page = $data['page'] ?? '';
    $prefs = json_encode($data['prefs'] ?? []);

    if (!$page) exit;

    $stmt = $conn->prepare("INSERT INTO USER_PREFERENCES (user_id, page_name, preferences) 
                            VALUES (?, ?, ?) 
                            ON DUPLICATE KEY UPDATE preferences = ?");
    $stmt->bind_param("isss", $user_id, $page, $prefs, $prefs);
    
    if ($stmt->execute()) {
        echo json_encode(['status' => 'success']);
    } else {
        echo json_encode(['status' => 'error', 'message' => $conn->error]);
    }
    $stmt->close();
} 
elseif ($action === 'get') {
    $page = $_GET['page'] ?? '';
    if (!$page) exit;

    $stmt = $conn->prepare("SELECT preferences FROM USER_PREFERENCES WHERE user_id = ? AND page_name = ?");
    $stmt->bind_param("is", $user_id, $page);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($row = $result->fetch_assoc()) {
        echo json_encode(['status' => 'success', 'prefs' => json_decode($row['preferences'])]);
    } else {
        echo json_encode(['status' => 'success', 'prefs' => null]);
    }
    $stmt->close();
}

$conn->close();
?>