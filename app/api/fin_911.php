<?php
header("Access-Control-Allow-Origin: https://sistemadevida.org");
ini_set('session.cookie_path', '/');
session_start();
header('Content-Type: application/json');

require_once '../../includes/db_connection.php';

$response = [
    'success' => false,
    'message' => ''
];

// 1. Compatibilidad de Sesión Desktop/Móvil
if (empty($_SESSION['user_rol']) && !empty($_SESSION['role'])) {
    $_SESSION['user_rol'] = $_SESSION['role'];
}
if (isset($_SESSION['user_rol']) && $_SESSION['user_rol'] === 'Coordinador Territorial') {
    $_SESSION['user_rol'] = 'Mayordomo';
}
if (empty($_SESSION['user_id']) && !empty($_SESSION['userid'])) {
    $_SESSION['user_id'] = $_SESSION['userid'];
}
if (empty($_SESSION['user_cedula']) && !empty($_SESSION['cedula'])) {
    $_SESSION['user_cedula'] = $_SESSION['cedula'];
}

// Verificar Autenticación (SESIÓN ACTIVA)
if (!isset($_SESSION['user_id']) && !isset($_SESSION['user_cedula'])) {
    http_response_code(401);
    $response['message'] = 'Acceso denegado. La sesión es inválida o expiró.';
    echo json_encode($response);
    exit;
}

// 2. Conexión a la base de datos
if (!isset($conn) || $conn->connect_error) {
    http_response_code(500);
    $response['message'] = 'Error de conexión a la BD.';
    echo json_encode($response);
    exit;
}

// 3. Obtener alma_id
$alma_id = $_POST['alma_id'] ?? null;

if (!$alma_id) {
    http_response_code(400); 
    $response['message'] = 'ID de alma no proporcionado.';
    echo json_encode($response);
    exit;
}

// 4. Chequeo de Jerarquía
$user_cedula = $_SESSION['user_cedula'] ?? '';
$user_rol = $_SESSION['user_rol'] ?? '';

// Definir si es un rol con acceso global
$global_roles = ['Admin', 'Pastor', 'Pastora', 'Coordinador Reforma', 'Coordinador Reforma Kids', 'Coordinador de Alcance', 'Coordinador de Acompañamiento', 'Coordinador de Formación'];
$is_global = false;
foreach ($global_roles as $role) {
    if (stripos($user_rol, $role) !== false) {
        $is_global = true;
        break;
    }
}

$authorized = false;

if ($is_global) {
    $authorized = true;
} else {
    // Buscar hacedor de la persona
    $cedula_hacedor = null;
    $stmt_alma = $conn->prepare("SELECT cedula_hacedor FROM ETAPA_ALCANCE WHERE alma_id = ?");
    if ($stmt_alma) {
        $stmt_alma->bind_param("i", $alma_id);
        $stmt_alma->execute();
        $res_alma = $stmt_alma->get_result()->fetch_assoc();
        if ($res_alma) {
            $cedula_hacedor = $res_alma['cedula_hacedor'];
        }
        $stmt_alma->close();
    }

    if ($cedula_hacedor) {
        // A) Si es el hacedor asignado directamente
        if (!empty($user_cedula) && $user_cedula === $cedula_hacedor) {
            $authorized = true;
        } else {
            // B) Obtener el territorio del hacedor de la persona
            $alma_territorio_id = null;
            $stmt_at = $conn->prepare("SELECT territorio_id FROM OBREROS WHERE cedula = ?");
            if ($stmt_at) {
                $stmt_at->bind_param("s", $cedula_hacedor);
                $stmt_at->execute();
                $res_at = $stmt_at->get_result()->fetch_assoc();
                if ($res_at) {
                    $alma_territorio_id = $res_at['territorio_id'];
                }
                $stmt_at->close();
            }

            // C) Obtener territorio del usuario logueado
            $user_territorio_id = null;
            if (!empty($user_cedula)) {
                $stmt_ut = $conn->prepare("SELECT territorio_id FROM OBREROS WHERE cedula = ?");
                if ($stmt_ut) {
                    $stmt_ut->bind_param("s", $user_cedula);
                    $stmt_ut->execute();
                    $res_ut = $stmt_ut->get_result()->fetch_assoc();
                    if ($res_ut) {
                        $user_territorio_id = $res_ut['territorio_id'];
                    }
                    $stmt_ut->close();
                }
            }
            if (!$user_territorio_id && !empty($_SESSION['user_id'])) {
                $stmt_ut = $conn->prepare("SELECT territorio_id FROM USUARIOS WHERE id = ?");
                if ($stmt_ut) {
                    $stmt_ut->bind_param("i", $_SESSION['user_id']);
                    $stmt_ut->execute();
                    $res_ut = $stmt_ut->get_result()->fetch_assoc();
                    if ($res_ut) {
                        $user_territorio_id = $res_ut['territorio_id'];
                    }
                    $stmt_ut->close();
                }
            }

            // D) Validar coincidencia de territorio para roles de jerarquía local
            if ($alma_territorio_id && $user_territorio_id && $alma_territorio_id == $user_territorio_id) {
                if (stripos($user_rol, 'Mayordomo') !== false || stripos($user_rol, 'Enlace') !== false || stripos($user_rol, 'Coordinador Territorial') !== false) {
                    $authorized = true;
                }
            }
        }
    }
}

if (!$authorized) {
    http_response_code(403);
    $response['message'] = 'Acceso denegado. No tienes permisos jerárquicos sobre este territorio o hacedor.';
    echo json_encode($response);
    exit;
}

// 5. Ejecución de la consulta: Poner emergencia_911 en 0
try {
    $stmt = $conn->prepare("UPDATE ETAPA_ALCANCE SET emergencia_911 = 0 WHERE alma_id = ?");
    $stmt->bind_param("i", $alma_id);
    
    if ($stmt->execute()) {
        $response['success'] = true;
        $response['message'] = 'Emergencia concluida correctamente.';
    } else {
        $response['message'] = 'Error al actualizar el registro.';
    }
    $stmt->close();
} catch (Exception $e) {
    error_log("fin_911.php: Exception caught: " . $e->getMessage());
    $response['message'] = 'Error en el servidor: ' . $e->getMessage();
}

$conn->close();
echo json_encode($response);
?>
