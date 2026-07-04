<?php
/**
 * /app/api/login.php
 * Endpoint centralizado de autenticación para Usuarios y Obreros.
 */
require_once __DIR__ . '/../../../includes/session_config.php';
require_once __DIR__ . '/../../../includes/db_connection.php';
require_once __DIR__ . '/auth_helpers.php';

header('Content-Type: application/json');
ini_set('display_errors', 0);
error_reporting(E_ALL);

if ($conn->connect_error) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Error de conexión']);
    exit;
}

$data = json_decode(file_get_contents('php://input'), true);
$userInput = $data['userInput'] ?? '';
$pin = $data['pin'] ?? '';

if (empty($userInput) || empty($pin)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Usuario y PIN requeridos.']);
    exit;
}

try {
    // 1. Intentar login como USUARIO (Admin, Pastor, Mayordomo, Coordinador, Enlace)
    $allowed_roles = [
        'Admin', 'Pastor', 'Pastora', 'Mayordomo', 'Coordinador Territorial', 
        'Coordinador de Alcance', 'Coordinador de Acompañamiento', 'Coordinador de Formación', 
        'Enlace Alcance', 'Enlace Acompañamiento', 'Enlace Formación', 
        // Variantes Reforma
        'Enlace Alcance Reforma', 'Enlace Acompañamiento Reforma', 'Enlace Formación Reforma',
        'Enlace Reforma Alcance', 'Enlace Reforma Acompañamiento', 'Enlace Reforma Formación',
        'Coordinador Reforma', 'Coordinador de Reforma',
        // Variantes Kids
        'Enlace Alcance Kids', 'Enlace Acompañamiento Kids', 'Enlace Formación Kids',
        'Enlace Kids Alcance', 'Enlace Kids Acompañamiento', 'Enlace Kids Formación',
        'Coordinador Kids', 'Coordinador Reforma Kids',
        // Otros coordinadores
        'Coordinador de Evangelismo', 'Coordinador de Encuentro', 'Coordinador de Auditoría', 'Coordinador Toma de Datos'
    ];
    $placeholders = implode(',', array_fill(0, count($allowed_roles), '?'));

    if (is_numeric($userInput)) {
        $sql = "SELECT u.id, u.cedula, u.es_reforma, u.es_kids,
                COALESCE(NULLIF(SUBSTRING_INDEX(TRIM(a.nombre), ' ', 1), ''), 'Sin Datos') as nombre_real,
                u.rol, u.rol_secundario, u.rol_terciario, u.nombre_usuario 
                FROM USUARIOS u 
                LEFT JOIN ALMAS a ON u.cedula = a.cedula 
                WHERE (LOWER(u.nombre_usuario) = LOWER(?) OR u.cedula = ?) AND u.pin = ? 
                AND (u.rol IN ($placeholders) OR u.rol_secundario IN ($placeholders) OR u.rol_terciario IN ($placeholders))";
        $params = array_merge([$userInput, (int)$userInput, $pin], $allowed_roles, $allowed_roles, $allowed_roles);
    } else {
        $sql = "SELECT u.id, u.cedula, u.es_reforma, u.es_kids,
                COALESCE(NULLIF(SUBSTRING_INDEX(TRIM(a.nombre), ' ', 1), ''), 'Sin Datos') as nombre_real,
                u.rol, u.rol_secundario, u.rol_terciario, u.nombre_usuario 
                FROM USUARIOS u 
                LEFT JOIN ALMAS a ON u.cedula = a.cedula 
                WHERE LOWER(u.nombre_usuario) = LOWER(?) AND u.pin = ? 
                AND (u.rol IN ($placeholders) OR u.rol_secundario IN ($placeholders) OR u.rol_terciario IN ($placeholders))";
        $params = array_merge([$userInput, $pin], $allowed_roles, $allowed_roles, $allowed_roles);
    }

    $stmt = execute_query($conn, $sql, $params);
    $user = $stmt->get_result()->fetch_assoc();

    if ($user) {
        processUserSession($conn, $user);
        exit;
    }

    // 2. Intentar login como OBRERO
    if (is_numeric($userInput)) {
        $sql = "SELECT o.cedula, COALESCE(NULLIF(SUBSTRING_INDEX(TRIM(a.nombre), ' ', 1), ''), 'Sin Datos') AS nombre_completo, o.pin
                FROM OBREROS o 
                JOIN ALMAS a ON o.cedula = a.cedula
                WHERE o.cedula = ? AND o.pin = ? AND o.activo = 1";
        $stmt = execute_query($conn, $sql, [(int) $userInput, $pin]);
        $obreroData = $stmt->get_result()->fetch_assoc();

        if ($obreroData) {
            // Intentar ELEVACIÓN (Ver si es un usuario administrativo logueándose por PIN de obrero)
            $sqlCheckUser = "SELECT u.id, u.cedula, u.rol, u.rol_secundario, u.rol_terciario, u.nombre_usuario, u.es_reforma, u.es_kids,
                            NULLIF(SUBSTRING_INDEX(TRIM(a.nombre), ' ', 1), '') as nombre_real
                            FROM USUARIOS u 
                            LEFT JOIN ALMAS a ON u.cedula = a.cedula
                            WHERE u.cedula = ?";
            $stmtCheck = execute_query($conn, $sqlCheckUser, [$obreroData['cedula']]);
            $userAsUser = $stmtCheck->get_result()->fetch_assoc();

            if ($userAsUser) {
                $userRoles = array_values(array_filter([$userAsUser['rol'], $userAsUser['rol_secundario'], $userAsUser['rol_terciario']]));
                $hasAllowedRole = false;
                $allowed_roles_lower = array_map('strtolower', $allowed_roles);
                foreach ($userRoles as $r) {
                    if (in_array(strtolower($r), $allowed_roles_lower)) {
                        $hasAllowedRole = true;
                        break;
                    }
                }
                if ($hasAllowedRole) {
                    // Es un usuario administrativo
                    processUserSession($conn, array_merge($obreroData, $userAsUser));
                    exit;
                }
            }

            // Login como Obrero Puro
            $_SESSION['user_id'] = null;
            $_SESSION['user_nombre'] = $obreroData['nombre_completo'];
            $_SESSION['user_rol'] = 'Obrero';
            $_SESSION['user_cedula'] = $obreroData['cedula'];
            $_SESSION['login_type'] = 'obrero';
            execute_query($conn, "UPDATE OBREROS SET last_login = NOW() WHERE cedula = ?", [$obreroData['cedula']]);

            // --- GESTIÓN DE TOKEN BIOMÉTRICO ---
            $bioToken = bin2hex(random_bytes(32));
            
            // Intentar actualizar o insertar el token en user_credentials
            $stmt_check = $conn->prepare("SELECT id FROM user_credentials WHERE user_id = ? AND user_type = 'obrero'");
            $stmt_check->bind_param("s", $obreroData['cedula']);
            $stmt_check->execute();
            $res_check = $stmt_check->get_result();
            
            if ($res_check->num_rows > 0) {
                $stmt_upd = $conn->prepare("UPDATE user_credentials SET credential_id = ?, created_at = NOW() WHERE user_id = ? AND user_type = 'obrero'");
                $stmt_upd->bind_param("ss", $bioToken, $obreroData['cedula']);
                $stmt_upd->execute();
            } else {
                $dummyPK = 'saved_key';
                $stmt_ins = $conn->prepare("INSERT INTO user_credentials (user_id, user_type, credential_id, public_key) VALUES (?, 'obrero', ?, ?)");
                $stmt_ins->bind_param("sss", $obreroData['cedula'], $bioToken, $dummyPK);
                $stmt_ins->execute();
            }

            echo json_encode([
                'success' => true,
                'biometric_token' => $bioToken,
                'user' => ['id' => null, 'nombre' => $obreroData['nombre_completo'], 'rol' => 'Obrero', 'cedula' => $obreroData['cedula']]
            ]);
            exit;
        }
    }

    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Usuario o PIN incorrectos.']);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}

/**
 * Función auxiliar para inicializar la sesión de un usuario administrativo.
 */
function processUserSession($conn, $user)
{
    $roles_found = array_values(array_filter([$user['rol'], $user['rol_secundario'], $user['rol_terciario']]));
    if (empty($roles_found))
        $roles_found = [$user['rol']];

    $effective_rol = $user['rol'];
    $roles_lower = array_map('strtolower', $roles_found);
    if (in_array('admin', $roles_lower))
        $effective_rol = 'Admin';
    elseif (in_array('pastor', $roles_lower) || in_array('pastora', $roles_lower))
        $effective_rol = 'Pastor';
    elseif (in_array('mayordomo', $roles_lower))
        $effective_rol = 'Mayordomo';

    $_SESSION['user_id'] = $user['id'];
    $_SESSION['user_nombre'] = $user['nombre_real'] ?? $user['nombre_usuario'];
    $_SESSION['user_rol'] = $effective_rol;
    $_SESSION['user_roles_raw'] = $roles_found;
    $_SESSION['user_cedula'] = $user['cedula'];
    $_SESSION['es_reforma'] = isset($user['es_reforma']) ? $user['es_reforma'] : 0;
    $_SESSION['es_kids'] = isset($user['es_kids']) ? $user['es_kids'] : 0;
    $_SESSION['login_type'] = 'usuario';

    // Obtener datos de territorio
    $territorio_id = null;
    $territorio_nombre = null;
    if ($user['cedula']) {
        $stmt_t = execute_query($conn, "SELECT id_territorio, territorio FROM TERRITORIOS WHERE mayordomo_id = ?", [$user['cedula']]);
        $row_t = $stmt_t->get_result()->fetch_assoc();
        if ($row_t) {
            $territorio_id = (int) $row_t['id_territorio'];
            $territorio_nombre = $row_t['territorio'];
        }
    }
    if (!$territorio_id) {
        $stmt_t = execute_query($conn, "SELECT id_territorio, territorio FROM TERRITORIOS WHERE enlace_alcance_id = ? OR enlace_acompanamiento_id = ? OR enlace_formacion_id = ?", [$user['id'], $user['id'], $user['id']]);
        $row_t = $stmt_t->get_result()->fetch_assoc();
        if ($row_t) {
            $territorio_id = (int) $row_t['id_territorio'];
            $territorio_nombre = $row_t['territorio'];
        }
    }

    $impersonation = getImpersonationData($conn, $user['id'], $roles_found);

    echo json_encode([
        'success' => true,
        'user' => array_merge([
            'id' => $user['id'],
            'nombre' => $_SESSION['user_nombre'],
            'rol' => $effective_rol,
            'cedula' => $user['cedula'],
            'roles_raw' => $roles_found,
            'territorio_id' => $territorio_id,
            'territorio_nombre' => $territorio_nombre,
            'es_reforma' => $_SESSION['es_reforma'],
            'es_kids' => $_SESSION['es_kids']
        ], $impersonation)
    ]);
}
