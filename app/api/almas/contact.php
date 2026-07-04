<?php
header("Access-Control-Allow-Origin: https://sistemadevida.org");
ini_set('session.cookie_path', '/');
session_start();
header('Content-Type: application/json');

// --- 0. SEGURIDAD: VERIFICAR HTTP_REFERER ---
$referer = $_SERVER['HTTP_REFERER'] ?? '';
$allowed_origins = ['/app/seguimiento', 'mayordomos.html'];
$is_allowed = false;
foreach ($allowed_origins as $origin) {
    if (strpos($referer, $origin) !== false) {
        $is_allowed = true;
        break;
    }
}

if (!$is_allowed) {
    // Si la solicitud no proviene de una URL esperada, rechazarla
    http_response_code(403); // Forbidden
    echo json_encode(['success' => false, 'message' => 'Acceso no permitido. Solicitud de origen inválido.']);
    exit;
}
// ----------------------------------------------------


// --- INCLUSIÓN Y CONEXIÓN A LA BASE DE DATOS ---
// Es necesario replicar la lógica de conexión usada en otros archivos.
require_once '../../../includes/db_connection.php';

// --- FUNCIÓN DE CONEXIÓN (CON CREDENCIALES) ---
// Replicamos la función de conexión que usa las credenciales correctas
if (!function_exists('getDBConnection')) {
    function getDBConnection() {
        // CREDENCIALES: amweb_sv / Amro8812$$$
        $servername = "localhost";
        $username = "amweb_sv"; 
        $password = "Amro8812$$$"; 
        $dbname = "amweb_sv"; 
        $conn = new mysqli($servername, $username, $password, $dbname);
        return $conn;
    }
}
// ----------------------------------------------------

error_log("update_last_contact.php: Script started.");
$response = [
    'success' => false,
    'message' => ''
];

// 1. Verificar Autenticación (SESIÓN ACTIVA)
// Comprueba si tiene un user_id (para usuarios) O un user_cedula (para obreros/hacedores)
if (!isset($_SESSION['user_id']) && !isset($_SESSION['user_cedula'])) {
    http_response_code(401);
    $response['message'] = 'Acceso denegado. La sesión es inválida o expiró.';
    echo json_encode($response);
    exit;
}

// 2. Conexión a la base de datos
if (!isset($conn)) {
    $conn = getDBConnection();
}

if ($conn->connect_error) {
    http_response_code(500);
    error_log("update_last_contact.php: DB Connection Error: " . $conn->connect_error);
    $response['message'] = 'Error de conexión a la BD.';
    echo json_encode($response);
    exit;
}
// ----------------------------------------------------


// 3. Obtener y validar datos POST
$alma_id = $_POST['alma_id'] ?? null;
$fecha_ultimo_contacto = $_POST['fecha_ultimo_contacto'] ?? null;
$type = $_POST['type'] ?? null;

if (!$alma_id || !$fecha_ultimo_contacto || !$type) {
    $response['message'] = 'Datos incompletos.';
    echo json_encode($response);
    $conn->close();
    exit;
}

$table = '';
switch ($type) {
    case 'alcance':
        $table = 'ETAPA_ALCANCE';
        break;
    case 'acompanamiento':
        $table = 'ETAPA_ACOMPANAMIENTO';
        break;
    case 'formacion':
        $table = 'ETAPA_FORMACION';
        break;
    default:
        $response['message'] = 'Tipo de etapa no válido.';
        echo json_encode($response);
        $conn->close();
        exit;
}

// 4. Ejecución de la consulta
try {
    $conn->begin_transaction();
    
    // 1. Actualizar la fecha del último contacto (acción principal)
    $stmt_fecha = $conn->prepare("UPDATE {$table} SET fecha_ultimo_contacto = ? WHERE alma_id = ?");
    $stmt_fecha->bind_param("si", $fecha_ultimo_contacto, $alma_id);
    $stmt_fecha->execute();
    $stmt_fecha->close();

    // 2. Si estamos en Alcance, verificar si el estatus es "Por Contactar" y cambiarlo a "Contactándolo"
    if ($type === 'alcance') {
        $sql_update_status = "
            UPDATE ETAPA_ALCANCE 
            SET estatus_alcance_id = (SELECT id FROM ESTATUS_DE_ALCANCE WHERE estatus = 'Contactándolo' LIMIT 1)
            WHERE alma_id = ? 
            AND estatus_alcance_id = (SELECT id FROM ESTATUS_DE_ALCANCE WHERE estatus = 'Por Contactar' LIMIT 1)
        ";
        $stmt_status = $conn->prepare($sql_update_status);
        $stmt_status->bind_param("i", $alma_id);
        $stmt_status->execute();
        $stmt_status->close();
    }
    
    if ($conn->commit()) {
        $response = [
            'success' => true,
            'message' => 'Seguimiento guardado y estatus actualizado correctamente.'
        ];
    } else {
        // This part is unlikely to be reached with autocommit off, but as a fallback.
        $conn->rollback();
        $response['message'] = 'Error al confirmar la transacción.';
    }
} catch (Exception $e) {
    $conn->rollback();
    error_log("update_last_contact.php: Exception caught: " . $e->getMessage());
    $response['message'] = 'Error en el servidor: ' . $e->getMessage();
}

$conn->close();
echo json_encode($response);
?>