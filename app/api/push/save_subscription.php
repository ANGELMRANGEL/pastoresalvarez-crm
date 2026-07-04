<?php
ini_set('session.cookie_path', '/');
session_start();
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/push_error.log');

header('Content-Type: application/json');
require_once '../../../includes/db_connection.php';

// --- REPARACIÓN AUTOMÁTICA DE BASE DE DATOS ---
// Ampliamos el campo endpoint para que quepan los tokens largos de la App (FCM)
$conn->query("ALTER TABLE push_subscriptions MODIFY COLUMN endpoint TEXT");
$conn->query("ALTER TABLE push_subscriptions MODIFY COLUMN public_key TEXT");
$conn->query("ALTER TABLE push_subscriptions MODIFY COLUMN auth_token TEXT");
// --- FIN DE LA REPARACIÓN ---

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit(json_encode(['success' => false, 'message' => 'Método no permitido']));
}

// Verificar sesión buscando múltiples fuentes de identidad (Unificación)
$cedula = $_SESSION['user_cedula'] ?? $_SESSION['cedula'] ?? null;
if (!$cedula) {
    $session_uid = $_SESSION['userid'] ?? $_SESSION['user_id'] ?? null;
    if ($session_uid) {
        $stmt_user = $conn->prepare("SELECT cedula FROM USUARIOS WHERE id = ?");
        $stmt_user->bind_param("i", $session_uid);
        $stmt_user->execute();
        $res_user = $stmt_user->get_result()->fetch_assoc();
        if ($res_user && !empty($res_user['cedula'])) {
            $cedula = $res_user['cedula'];
            $_SESSION['cedula'] = $cedula;
        }
        $stmt_user->close();
    }
}
if (!$cedula) {
    $cedula = 'anonymous';
}
$isAdmin = isset($_SESSION['role']) && ($_SESSION['role'] === 'Pastor' || $_SESSION['role'] === 'Admin');

$rawData = file_get_contents('php://input');
// Log de emergencia para ver qué está enviando la App exactamente
error_log("DEBUG APP PUSH - Raw Body: " . $rawData);
error_log("DEBUG APP PUSH - Headers: " . json_encode(getallheaders()));

$input = json_decode($rawData, true);

if (!$input && !empty($rawData)) {
    error_log("Error: JSON inválido pero body no vacío en save_subscription.php");
}
if (!$input && empty($rawData)) {
    error_log("Error: Body de petición totalmente vacío en save_subscription.php");
}

// --- SOPORTE NATIVO: Si viene un token nativo, lo guardamos como un endpoint especial ---
if (!empty($input['native_token'])) {
    $endpoint = 'native:' . $input['native_token'];
    $publicKey = 'native_fcm';
    $authToken = 'native_fcm';
} else {
    // Validación estándar para Web Push
    if (empty($input['endpoint']) || empty($input['keys']['p256dh']) || empty($input['keys']['auth'])) {
        $endpoint = null; 
    } else {
        $endpoint = $input['endpoint'];
        $publicKey = $input['keys']['p256dh'];
        $authToken = $input['keys']['auth'];
    }
}

if (empty($endpoint)) {
    error_log("CRITICAL: Intento de registro con endpoint NULO o VACÍO. Input recibido: " . json_encode($input));
    http_response_code(400);
    exit(json_encode(['success' => false, 'message' => 'Token de dispositivo no recibido o inválido']));
}

// 1. Verificar si ya existe este dispositivo registrado (endpoint)
$check = $conn->prepare("SELECT id FROM push_subscriptions WHERE endpoint = ?");
$check->bind_param("s", $endpoint);
$check->execute();
$result = $check->get_result();
$row = $result->fetch_assoc();
$exists = $result->num_rows > 0;
$check->close();

if ($exists) {
    // 2. Si existe, actualizamos el propietario (cédula) y las credenciales
    $stmt = $conn->prepare("UPDATE push_subscriptions SET cedula = ?, public_key = ?, auth_token = ? WHERE endpoint = ?");
    $stmt->bind_param("ssss", $cedula, $publicKey, $authToken, $endpoint);
} else {
    // 3. Si no existe, insertamos como nuevo
    $stmt = $conn->prepare("INSERT INTO push_subscriptions (cedula, endpoint, public_key, auth_token) VALUES (?, ?, ?, ?)");
    $stmt->bind_param("ssss", $cedula, $endpoint, $publicKey, $authToken);
}

if ($stmt->execute()) {
    echo json_encode(['success' => true]);
} else {
    http_response_code(500);
    error_log("Error DB Push: " . $stmt->error);
    echo json_encode(['success' => false, 'message' => 'Error de base de datos: ' . $stmt->error]);
}
?>