<?php
// /api/api_login.php

// Suppress display errors for API endpoints and log them instead
ini_set('display_errors', 0); // Set to 0 for production APIs
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/php_error.log'); // Specify a log file for API errors (ensure this file is writable)

error_log("api_login.php: Script started. Session status: " . session_status() . ", ID: " . session_id());
require_once '../../includes/session_config.php';

require_once '../../includes/db_connection.php';

header('Content-Type: application/json');

$response = ['success' => false, 'message' => 'Credenciales incorrectas.'];
$userInput = '';
$pin = '';
$is_desktop = false;

// --- Paso 1: Detectar el tipo de datos de entrada (JSON o Formulario) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (strpos($_SERVER['CONTENT_TYPE'], 'application/json') !== false) {
        // Entrada JSON desde la app móvil (sv.html)
        $input = json_decode(file_get_contents('php://input'), true);
        $userInput = $input['userInput'] ?? '';
        $pin = $input['pin'] ?? '';
    } else {
        // Entrada de formulario desde el login de escritorio (login.php)
        $userInput = $_POST['username'] ?? $_POST['cedula'] ?? '';
        $pin = $_POST['pin'] ?? '';
        $is_desktop = true;
    }
}

if (empty($userInput) || empty($pin)) {
    $response['message'] = 'Usuario/Cédula y PIN son requeridos.';
    http_response_code(400);
    echo json_encode($response);
    exit;
}

try {
    error_log("api_login.php: Attempting authentication for userInput: '$userInput'");
    $user_found = false;
    $user_data = [];

    // --- Paso 2: Intentar autenticar contra la tabla USUARIOS (escritorio y roles altos) ---
    // MODIFICADO: Evitar colisión con cédula = 0 (como admin) si el input no es numérico
    if (is_numeric($userInput)) {
        $sql_users = "SELECT u.id, CONCAT(SUBSTRING_INDEX(a.nombre, ' ', 1), IF(LOCATE(' ', a.nombre) > 0, CONCAT(' ', SUBSTR(TRIM(SUBSTR(a.nombre, LOCATE(' ', a.nombre) + 1)), 1, 1)), ''), ' ', IF(LENGTH(SUBSTRING_INDEX(a.apellido, ' ', 1)) <= 3, SUBSTRING_INDEX(a.apellido, ' ', 2), SUBSTRING_INDEX(a.apellido, ' ', 1))) as nombre_real, u.nombre_usuario, u.pin, u.rol, u.rol_secundario, u.rol_terciario, u.territorio_id 
                      FROM USUARIOS u 
                      LEFT JOIN ALMAS a ON u.cedula = a.cedula 
                      WHERE (LOWER(u.nombre_usuario) = LOWER(?) OR u.cedula = ?) AND u.pin = ?";
        $stmt_users = execute_query($conn, $sql_users, [$userInput, (int)$userInput, $pin]);
    } else {
        $sql_users = "SELECT u.id, CONCAT(SUBSTRING_INDEX(a.nombre, ' ', 1), IF(LOCATE(' ', a.nombre) > 0, CONCAT(' ', SUBSTR(TRIM(SUBSTR(a.nombre, LOCATE(' ', a.nombre) + 1)), 1, 1)), ''), ' ', IF(LENGTH(SUBSTRING_INDEX(a.apellido, ' ', 1)) <= 3, SUBSTRING_INDEX(a.apellido, ' ', 2), SUBSTRING_INDEX(a.apellido, ' ', 1))) as nombre_real, u.nombre_usuario, u.pin, u.rol, u.rol_secundario, u.rol_terciario, u.territorio_id 
                      FROM USUARIOS u 
                      LEFT JOIN ALMAS a ON u.cedula = a.cedula 
                      WHERE LOWER(u.nombre_usuario) = LOWER(?) AND u.pin = ?";
        $stmt_users = execute_query($conn, $sql_users, [$userInput, $pin]);
    }
    $result_users = $stmt_users->get_result();

    if ($result_users->num_rows === 1) {
        $user_found = true;
        $user = $result_users->fetch_assoc();
        $user_data = [
            'id' => $user['id'],
            'nombre_usuario' => $user['nombre_usuario'],
            'nombre_completo' => !empty($user['nombre_real']) ? $user['nombre_real'] : $user['nombre_usuario'],
            'rol' => $user['rol'],
            'rol_secundario' => $user['rol_secundario'],
            'rol_terciario' => $user['rol_terciario'],
            'territorio_id' => $user['territorio_id'],
            'login_type' => 'desktop'
        ];
    }
    $stmt_users->close();

    // --- Paso 3: Si no se encontró, intentar autenticar contra OBREROS (app móvil) ---
    if (!$user_found) {
        $obreroCedulaParam = is_numeric($userInput) ? (int)$userInput : 0;
        $sql_obrero = "SELECT O.cedula, CONCAT(SUBSTRING_INDEX(A.nombre, ' ', 1), IF(LOCATE(' ', A.nombre) > 0, CONCAT(' ', SUBSTR(TRIM(SUBSTR(A.nombre, LOCATE(' ', A.nombre) + 1)), 1, 1)), ''), ' ', IF(LENGTH(SUBSTRING_INDEX(A.apellido, ' ', 1)) <= 3, SUBSTRING_INDEX(A.apellido, ' ', 2), SUBSTRING_INDEX(A.apellido, ' ', 1))) AS nombre_completo, O.pin 
                       FROM OBREROS O 
                       JOIN ALMAS A ON O.cedula = A.cedula 
                       WHERE O.cedula = ? AND O.pin = ?";
        $stmt_obrero = execute_query($conn, $sql_obrero, [$obreroCedulaParam, $pin]);
        $result_obrero = $stmt_obrero->get_result();

        if ($result_obrero->num_rows === 1) {
            $user_found = true;
            $obrero = $result_obrero->fetch_assoc();
            $user_data = [
                'id' => $obrero['cedula'],
                'nombre_usuario' => $obrero['nombre_completo'],
                'nombre_completo' => $obrero['nombre_completo'],
                'rol' => 'Obrero',
                'login_type' => 'app'
            ];
        }
        $stmt_obrero->close();
    }

    // --- Paso 4: Si se encontró un usuario, crear la sesión y responder ---
    if ($user_found) {
        // Validar restricción de acceso web para Enlaces
        if ($is_desktop) {
            $userRoles = array_values(array_filter([$user_data['rol'], $user_data['rol_secundario'] ?? null, $user_data['rol_terciario'] ?? null]));
            $allowed_high_roles = [
                'Admin', 'Pastor', 'Pastora', 'Mayordomo', 'Coordinador Territorial', 
                'Coordinador de Alcance', 'Coordinador de Acompañamiento', 'Coordinador de Formación', 
                'Coordinador Reforma', 'Coordinador de Reforma', 'Coordinador Reforma Kids', 'Coordinador Kids', 
                'Coordinador de Evangelismo', 'Coordinador de Encuentro', 'Coordinador de Auditoría', 'Coordinador Toma de Datos'
            ];
            
            $has_high_role = false;
            foreach ($userRoles as $r) {
                if (in_array($r, $allowed_high_roles)) {
                    $has_high_role = true;
                    break;
                }
            }
            // Solo denegar acceso si NO tiene ningún rol administrativo/coordinador habilitado
            if (!$has_high_role) {
                $response['message'] = 'El acceso web no está permitido para Enlaces.';
                echo json_encode($response);
                exit;
            }
        }

        // --- UNIFICACIÓN DE VARIABLES DE SESIÓN ---
        // Establecer todas las variables para compatibilidad con ambos sistemas (escritorio y móvil)
        $_SESSION['loggedin'] = true;
        $_SESSION['userid'] = $user_data['id'];
        $_SESSION['username'] = $user_data['nombre_completo'];
        $_SESSION['role'] = $user_data['rol'];
        $_SESSION['rol_secundario'] = $user_data['rol_secundario'] ?? null;
        $_SESSION['rol_terciario'] = $user_data['rol_terciario'] ?? null;
        $_SESSION['territorio_id'] = $user_data['territorio_id'] ?? null;
        $_SESSION['user_roles_raw'] = array_values(array_filter([$user_data['rol'], $user_data['rol_secundario'] ?? null, $user_data['rol_terciario'] ?? null]));
        
        // Variables específicas para la app móvil (para mantener compatibilidad)
        $_SESSION['user_id'] = $user_data['id'];
        $_SESSION['user_nombre'] = $user_data['nombre_completo'];
        $_SESSION['user_type'] = $user_data['login_type']; // 'desktop' o 'app'
        $_SESSION['user_rol'] = $user_data['rol']; 
        $_SESSION['user_cedula'] = ($user_data['login_type'] === 'app') ? $user_data['id'] : ($user_data['cedula'] ?? null);
        $_SESSION['cedula'] = $_SESSION['user_cedula']; 
        // --- FIN DE LA UNIFICACIÓN ---
        error_log("api_login.php: Login successful. Session ID: " . session_id() . ". Session data: " . print_r($_SESSION, true));
        error_log("Login successful for user: " . $user_data['nombre_usuario'] . ". Session ID: " . session_id() . ". Session loggedin: " . ($_SESSION['loggedin'] ? 'true' : 'false'));
        
        $response['success'] = true;
        $response['message'] = 'Inicio de sesión exitoso.';
        $response['user'] = $user_data; // Devolvemos todos los datos del usuario

    } else {
        error_log("api_login.php: Authentication failed for userInput: '$userInput'. Session ID: " . session_id() . ". Session data: " . print_r($_SESSION, true));
        http_response_code(401); // Unauthorized
    }

} catch (Exception $e) {
    $response['message'] = 'Error en el servidor: ' . $e->getMessage();
    error_log("api_login.php: Exception caught: " . $e->getMessage() . "\nStack trace:\n" . $e->getTraceAsString());
    http_response_code(500);
}

finally {
    // Ensure connection is closed only if it's a valid object and not already closed.
    if (isset($conn) && $conn instanceof mysqli && !$conn->connect_error) {
        $conn->close();
    }
}
echo json_encode($response);
exit; // Ensure no extra output
?>