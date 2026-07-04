<?php
// Configuración de cabeceras para permitir peticiones AJAX y devolver JSON
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *'); 
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

// --- 0. SEGURIDAD: VERIFICAR HTTP_REFERER (PUNTO CRÍTICO) ---
$referer = $_SERVER['HTTP_REFERER'] ?? '';
$allowed_origin_path = '/app/seguimiento'; // Permite /app/seguimiento.html o /app/seguimiento2.html, etc.

if (strpos($referer, $allowed_origin_path) === false) {
    // Si la solicitud no proviene de la URL esperada, rechazarla
    http_response_code(403); // Forbidden
    echo json_encode(['success' => false, 'message' => 'Acceso no permitido. Solicitud de origen inválido.']);
    exit;
}
// ----------------------------------------------------


// --- INCLUSIÓN Y CONEXIÓN A LA BASE DE DATOS ---
require_once '../../../includes/db_connection.php'; 

// --- FUNCIÓN DE CONEXIÓN (CON CREDENCIALES) ---
if (!function_exists('getDBConnection')) {
    function getDBConnection() {
        // Credenciales insertadas directamente
        $servername = "localhost";
        $username = "amweb_sv"; 
        $password = "Amro8812$$$"; 
        $dbname = "amweb_sv"; 
        $conn = new mysqli($servername, $username, $password, $dbname);
        return $conn;
    }
}
// ----------------------------------------------------

// 1. Verificar el método de la solicitud
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Método no permitido. Solo POST.']);
    exit;
}

// 2. Autenticación y Autorización (SOLO SESIÓN ACTIVA, SIN RESTRICCIÓN DE ROL)
ini_set('session.cookie_path', '/');
session_start();

// Verifica si la sesión tiene un user_id (para usuarios) O un user_cedula (para obreros/hacedores)
if (!isset($_SESSION['user_id']) && !isset($_SESSION['user_cedula'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Acceso denegado. La sesión es inválida o expiró. Por favor, reinicie la aplicación.']);
    exit;
}
// ----------------------------------------------------


// 3. Obtener y decodificar los datos JSON
$input = file_get_contents('php://input');
$data = json_decode($input, true);

if (json_last_error() !== JSON_ERROR_NONE || !isset($data['alma_id'])) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Datos inválidos o falta el ID del alma.']);
    exit;
}

$alma_id = (int)($data['alma_id']);
$nombre = trim($data['nombre'] ?? '');
$apellido = trim($data['apellido'] ?? '');
$cedula = !empty($data['cedula']) ? trim($data['cedula']) : null;
$telefono = trim($data['telefono'] ?? '');
$sexo = !empty($data['sexo']) ? $data['sexo'] : null;
$fecha_nacimiento = !empty($data['fecha_nacimiento']) ? $data['fecha_nacimiento'] : null;
$rango_edad_texto = $data['rango_edad'] ?? ''; // Texto del rango

// 4. Conexión a la base de datos
if (!isset($conn)) {
    $conn = getDBConnection();
}

if ($conn->connect_error) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Error de conexión a la BD: ' . $conn->connect_error]);
    exit;
}


// --- LÓGICA DE BÚSQUEDA DEL ID (rango_edad_id) ---
$rango_edad_id = null; 

if (!empty($rango_edad_texto)) {
    // Consulta para obtener el ID de la tabla RANGO_EDAD
    $stmt_id = $conn->prepare("SELECT id FROM RANGO_EDAD WHERE rango = ?");
    
    if ($stmt_id) {
        $stmt_id->bind_param("s", $rango_edad_texto);
        $stmt_id->execute();
        $result_id = $stmt_id->get_result();
        
        if ($result_id->num_rows > 0) {
            // Capturamos el ID numérico
            $rango_edad_id = (int)$result_id->fetch_assoc()['id'];
        }
        $stmt_id->close();
    }
}
// ----------------------------------------------------


// 5. Preparar y ejecutar la consulta de actualización
$sql = "UPDATE ALMAS SET 
            nombre = ?, 
            apellido = ?, 
            cedula = ?,
            telefono = ?, 
            sexo = ?,
            fecha_nacimiento = ?,
            rango_edad_id = ? 
        WHERE alma_id = ?";

$stmt = $conn->prepare($sql);

if ($stmt === false) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Error al preparar la consulta: ' . $conn->error]);
    $conn->close();
    exit;
}

// Parámetros: ssssss (6 strings), i (rango_edad_id), i (alma_id)
$stmt->bind_param("ssssssii", $nombre, $apellido, $cedula, $telefono, $sexo, $fecha_nacimiento, $rango_edad_id, $alma_id);

if ($stmt->execute()) {
    if ($stmt->affected_rows > 0) {
        echo json_encode(['success' => true, 'message' => 'Datos del alma actualizados.']);
    } else {
        echo json_encode(['success' => true, 'message' => 'Datos enviados, pero no se detectaron cambios.']);
    }
} else {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Error al actualizar en la BD: ' . $stmt->error]);
}

// 6. Cerrar recursos
$stmt->close();
$conn->close();
?>