<?php
/**
 * /app/api/auth/biometric_login.php
 * Procesa el inicio de sesión mediante un token biométrico reusando la tabla user_credentials.
 */
require_once '../../../includes/session_config.php';
require_once '../../../includes/db_connection.php';

header('Content-Type: application/json');

$input = json_decode(file_get_contents('php://input'), true);
$token = $input['token'] ?? '';
$userId = $input['userId'] ?? '';

if (empty($token) || empty($userId)) {
    echo json_encode(['success' => false, 'message' => 'Token o Usuario faltante.']);
    exit;
}

try {
    // Validar el token en la tabla user_credentials
    $stmt = $conn->prepare("SELECT user_id, user_type FROM user_credentials WHERE user_id = ? AND credential_id = ?");
    $stmt->bind_param("ss", $userId, $token);
    $stmt->execute();
    $res = $stmt->get_result();

    if ($res->num_rows === 1) {
        $row = $res->fetch_assoc();
        
        // Cargar datos completos para la sesión
        if ($row['user_type'] === 'usuario') {
            $uStmt = $conn->prepare("SELECT u.id, CONCAT(SUBSTRING_INDEX(a.nombre, ' ', 1), ' ', SUBSTRING_INDEX(a.apellido, ' ', 1)) as nombre_real, u.rol, u.rol_secundario, u.rol_terciario, u.territorio_id FROM USUARIOS u LEFT JOIN ALMAS a ON u.cedula = a.cedula WHERE u.id = ?");
            $uStmt->bind_param("i", $row['user_id']);
            $uStmt->execute();
            $user = $uStmt->get_result()->fetch_assoc();
            
            if ($user) {
                $_SESSION['loggedin'] = true;
                $_SESSION['userid'] = $user['id'];
                $_SESSION['username'] = $user['nombre_real'];
                $_SESSION['role'] = $user['rol'];
                $_SESSION['user_type'] = 'desktop';
                // ... más variables ...
                echo json_encode(['success' => true]);
                exit;
            }
        } else {
            // Obrero
            $oStmt = $conn->prepare("SELECT o.cedula, CONCAT(a.nombre, ' ', a.apellido) as nombre_completo FROM OBREROS o JOIN ALMAS a ON o.cedula = a.cedula WHERE o.cedula = ?");
            $oStmt->bind_param("s", $row['user_id']);
            $oStmt->execute();
            $obrero = $oStmt->get_result()->fetch_assoc();
            
            if ($obrero) {
                $_SESSION['loggedin'] = true;
                $_SESSION['userid'] = $obrero['cedula'];
                $_SESSION['username'] = $obrero['nombre_completo'];
                $_SESSION['role'] = 'Obrero';
                $_SESSION['user_type'] = 'app';
                echo json_encode(['success' => true]);
                exit;
            }
        }
    }

    echo json_encode(['success' => false, 'message' => 'Acceso biométrico no reconocido.']);

} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
}
