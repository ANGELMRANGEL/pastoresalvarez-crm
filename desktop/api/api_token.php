<?php
/**
 * API para registrar el FCM Token de dispositivos Android Nativo.
 */
require_once '../../includes/auth_check.php';
require_once '../../includes/db_connection.php';

header('Content-Type: application/json');

// Obtener datos del cuerpo de la petición
$data = json_decode(file_get_contents("php://input"), true);
$token = $data['fcm_token'] ?? null;
$cedula = $_SESSION['cedula'] ?? null;

if (!$cedula && isset($_SESSION['userid'])) {
    $stmt_user = $conn->prepare("SELECT cedula FROM USUARIOS WHERE id = ?");
    $stmt_user->bind_param("i", $_SESSION['userid']);
    $stmt_user->execute();
    $res_user = $stmt_user->get_result()->fetch_assoc();
    if ($res_user && !empty($res_user['cedula'])) {
        $cedula = $res_user['cedula'];
        $_SESSION['cedula'] = $cedula;
    }
    $stmt_user->close();
}

if (!$token || !$cedula) {
    echo json_encode(['success' => false, 'message' => 'Token o Sesión no válidos.']);
    exit;
}

try {
    // 1. Usamos el hacedor/obrero logueado para asignar el token en OBREROS (Legacy/Fallback)
    $stmt = $conn->prepare("UPDATE OBREROS SET fcm_token = ? WHERE cedula = ?");
    $stmt->bind_param("ss", $token, $cedula);
    $stmt->execute();
    $stmt->close();

    // 2. Registrar/Actualizar en la tabla centralizada push_subscriptions
    $endpoint = 'native:' . $token;
    $publicKey = 'native_fcm';
    $authToken = 'native_fcm';

    $check = $conn->prepare("SELECT id FROM push_subscriptions WHERE endpoint = ?");
    $check->bind_param("s", $endpoint);
    $check->execute();
    $exists = $check->get_result()->num_rows > 0;
    $check->close();

    if ($exists) {
        $stmt_sub = $conn->prepare("UPDATE push_subscriptions SET cedula = ?, public_key = ?, auth_token = ? WHERE endpoint = ?");
        $stmt_sub->bind_param("ssss", $cedula, $publicKey, $authToken, $endpoint);
    } else {
        $stmt_sub = $conn->prepare("INSERT INTO push_subscriptions (cedula, endpoint, public_key, auth_token) VALUES (?, ?, ?, ?)");
        $stmt_sub->bind_param("ssss", $cedula, $endpoint, $publicKey, $authToken);
    }
    $stmt_sub->execute();
    $stmt_sub->close();

    echo json_encode([
        'success' => true, 
        'message' => 'Dispositivo sincronizado correctamente.',
        'timestamp' => date('Y-m-d H:i:s')
    ]);

} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?>
