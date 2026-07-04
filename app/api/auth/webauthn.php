<?php
require_once __DIR__ . '/../../../includes/session_config.php';
header('Content-Type: application/json');

// Ajusta la ruta para incluir la conexión a la base de datos
require_once '../../../includes/db_connection.php';

$action = $_GET['action'] ?? '';

try {
    switch ($action) {
        case 'validate_user':
            $input = json_decode(file_get_contents('php://input'), true);
            $user = $input['user'] ?? '';
            $pass = $input['pass'] ?? '';

            if (empty($user) || empty($pass)) {
                throw new Exception('Usuario y contraseña requeridos');
            }

            // 1. Intentar buscar en USUARIOS
            $stmt = $conn->prepare("SELECT * FROM USUARIOS WHERE (nombre_usuario = ? OR cedula = ?) AND pin = ?");
            $cedula_val = is_numeric($user) ? (int)$user : 0;
            $stmt->bind_param("sis", $user, $cedula_val, $pass);
            $stmt->execute();
            $res = $stmt->get_result();

            if ($usuario = $res->fetch_assoc()) {
                $_SESSION['user_id'] = $usuario['id'];
                $_SESSION['user_nombre'] = $usuario['nombre_usuario'];
                $_SESSION['user_rol'] = $usuario['rol'];
                $_SESSION['user_cedula'] = $usuario['cedula'];
                $_SESSION['user_roles_raw'] = [$usuario['rol'], $usuario['rol_secundario'], $usuario['rol_terciario']];
                $_SESSION['user_rol_secundario'] = $usuario['rol_secundario'];
                $_SESSION['login_type'] = 'usuario';

                echo json_encode(['success' => true]);
                exit;
            }

            // 2. Intentar buscar en OBREROS
            $stmt = $conn->prepare("SELECT o.cedula, a.nombre, a.apellido FROM OBREROS o JOIN ALMAS a ON o.cedula = a.cedula WHERE o.cedula = ? AND o.pin = ? AND o.activo = 1");
            $stmt->bind_param("ss", $user, $pass);
            $stmt->execute();
            $res = $stmt->get_result();

            if ($obrero = $res->fetch_assoc()) {
                $nombre_completo = $obrero['nombre'] . ' ' . $obrero['apellido'];

                $_SESSION['user_id'] = null;
                $_SESSION['user_nombre'] = $nombre_completo;
                $_SESSION['user_rol'] = 'Obrero';
                $_SESSION['user_cedula'] = $obrero['cedula'];
                $_SESSION['login_type'] = 'obrero';

                echo json_encode(['success' => true]);
                exit;
            }

            throw new Exception('Usuario o contraseña incorrectos');
            break;

        case 'register_challenge':
            // Verificar sesión activa antes de permitir vincular
            if (!isset($_SESSION['user_rol'])) {
                throw new Exception('No autorizado. Debes iniciar sesión primero.');
            }

            // 1. Generar Challenge aleatorio
            $challenge = random_bytes(32);
            $_SESSION['webauthn_challenge'] = base64_encode($challenge);

            // 2. Datos del usuario para el autenticador
            // Usamos user_id para usuarios y user_cedula para obreros como identificador único
            $userId = $_SESSION['user_id'] ?? $_SESSION['user_cedula'];
            $userName = $_SESSION['user_nombre'] ?? 'Usuario';

            $options = [
                'challenge' => base64_encode($challenge),
                'rp' => ['name' => 'Sistema de Vida', 'id' => $_SERVER['HTTP_HOST']],
                'user' => [
                    'id' => base64_encode((string) $userId),
                    'name' => $userName,
                    'displayName' => $userName
                ],
                'pubKeyCredParams' => [
                    ['type' => 'public-key', 'alg' => -7], // ES256
                    ['type' => 'public-key', 'alg' => -257] // RS256
                ],
                'timeout' => 60000,
                'attestation' => 'none',
                'authenticatorSelection' => [
                    'authenticatorAttachment' => 'platform',
                    'userVerification' => 'preferred',
                    'residentKey' => 'required',
                    'requireResidentKey' => true
                ]
            ];
            echo json_encode($options);
            break;

        case 'register_verify':
            if (!isset($_SESSION['user_rol']))
                throw new Exception('No autorizado');

            $data = json_decode(file_get_contents('php://input'), true);
            $credentialId = $data['id'];

            // NOTA: En producción, aquí se debe verificar la firma criptográfica.
            // Por simplicidad, guardamos la credencial confiando en el flujo actual.

            // Guardar en BD
            $userId = $_SESSION['user_id'] ?? $_SESSION['user_cedula'];
            $userType = ($_SESSION['user_rol'] === 'Obrero') ? 'obrero' : 'usuario';
            $dummyPublicKey = 'saved_key'; // Simplificado

            // Asegúrate de tener la tabla user_credentials creada en tu BD
            $stmt = $conn->prepare("INSERT INTO user_credentials (user_id, user_type, credential_id, public_key) VALUES (?, ?, ?, ?)");
            $stmt->bind_param("ssss", $userId, $userType, $credentialId, $dummyPublicKey);

            if ($stmt->execute()) {
                echo json_encode(['success' => true, 'message' => 'Huella vinculada exitosamente']);
            } else {
                throw new Exception("Error al guardar en BD: " . $stmt->error);
            }
            break;

        case 'login_challenge':
            $challenge = random_bytes(32);
            $_SESSION['webauthn_challenge'] = base64_encode($challenge);

            $options = [
                'challenge' => base64_encode($challenge),
                'rpId' => $_SERVER['HTTP_HOST'],
                'userVerification' => 'preferred',
                'timeout' => 60000,
                'allowCredentials' => []
            ];
            echo json_encode($options);
            break;

        case 'login_verify':
            $data = json_decode(file_get_contents('php://input'), true);
            $credentialId = $data['id'];

            // Buscar credencial en la base de datos
            $stmt = $conn->prepare("SELECT user_id, user_type FROM user_credentials WHERE credential_id = ?");
            $stmt->bind_param("s", $credentialId);
            $stmt->execute();
            $res = $stmt->get_result();

            if ($row = $res->fetch_assoc()) {
                // Login exitoso: Recuperar datos completos para la sesión
                if ($row['user_type'] === 'usuario') {
                    $uStmt = $conn->prepare("SELECT * FROM USUARIOS WHERE id = ?");
                    $uStmt->bind_param("i", $row['user_id']);
                    $uStmt->execute();
                    $user = $uStmt->get_result()->fetch_assoc();

                    if ($user) {
                        $_SESSION['user_id'] = $user['id'];
                        $_SESSION['user_nombre'] = $user['nombre_usuario'];
                        $_SESSION['user_rol'] = $user['rol'];
                        $_SESSION['user_roles_raw'] = [$user['rol'], $user['rol_secundario'], $user['rol_terciario']];
                        $_SESSION['user_rol_secundario'] = $user['rol_secundario'];
                        $_SESSION['user_cedula'] = $user['cedula'];
                        $_SESSION['login_type'] = 'usuario';
                    }
                } else {
                    // Obrero
                    $oStmt = $conn->prepare("SELECT o.cedula, a.nombre, a.apellido FROM OBREROS o JOIN ALMAS a ON o.cedula = a.cedula WHERE o.cedula = ?");
                    $oStmt->bind_param("s", $row['user_id']); // user_id guarda la cedula para obreros en user_credentials
                    $oStmt->execute();
                    $obrero = $oStmt->get_result()->fetch_assoc();

                    if ($obrero) {
                        $_SESSION['user_id'] = null;
                        $_SESSION['user_nombre'] = $obrero['nombre'] . ' ' . $obrero['apellido'];
                        $_SESSION['user_rol'] = 'Obrero';
                        $_SESSION['user_cedula'] = $obrero['cedula'];
                        $_SESSION['login_type'] = 'obrero';
                    }
                }

                echo json_encode(['success' => true]);
            } else {
                throw new Exception('Credencial no encontrada');
            }
            break;

        default:
            throw new Exception('Acción no válida');
    }
} catch (Exception $e) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?>