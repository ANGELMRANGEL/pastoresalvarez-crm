<?php
// Configuración de cookies de sesión (opcional pero bueno tenerlo)
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'samesite' => 'Lax' 
    // Añade 'secure' => true, 'httponly' => true si usas HTTPS
]);
header("Access-Control-Allow-Origin: https://sistemadevida.org");
session_start();
header('Content-Type: application/json');
require_once '../../../includes/db_connection.php'; // Asegúrate que la ruta sea correcta
require_once '../../../includes/stage_transitions.php';


// --- Activación de logs para depuración ---
ini_set('display_errors', 0); // No mostrar errores al usuario final
error_reporting(E_ALL);
ini_set('log_errors', 1);
// Asegúrate de que esta ruta sea escribible por el servidor web
ini_set('error_log', __DIR__ . '/php_error_seguimiento.log'); 
// --- Fin activación de logs ---

$response = ['success' => false, 'message' => ''];

// Verifica si la sesión está iniciada y tiene los datos necesarios
// Usamos user_rol como indicador principal. Si es Obrero, necesitamos user_cedula. Si es otro, user_id.
if (!isset($_SESSION['user_rol'])) {
    http_response_code(401); // No autorizado
    error_log("ERROR: procesar_seguimiento.php - Sesión no válida o user_rol no establecido.");
    echo json_encode(['success' => false, 'message' => 'Sesión no válida. Por favor, inicie sesión de nuevo.']);
    exit;
}

// Obtener el identificador correcto del usuario según su rol
$user_identifier = null;
$is_obrero = ($_SESSION['user_rol'] === 'Obrero');

if ($is_obrero) {
    if (!isset($_SESSION['user_cedula']) || empty($_SESSION['user_cedula'])) {
        http_response_code(401);
        error_log("ERROR: procesar_seguimiento.php - Rol Obrero pero user_cedula no está en sesión.");
        echo json_encode(['success' => false, 'message' => 'Error de sesión (Obrero sin cédula).']);
        exit;
    }
    $user_identifier = (int)$_SESSION['user_cedula'];
} else {
    if (!isset($_SESSION['user_id']) || empty($_SESSION['user_id'])) {
        http_response_code(401);
        error_log("ERROR: procesar_seguimiento.php - Rol no Obrero pero user_id no está en sesión.");
        echo json_encode(['success' => false, 'message' => 'Error de sesión (Usuario sin ID).']);
        exit;
    }
    $user_identifier = (int)$_SESSION['user_id'];
}

// --- Log inicial con datos de sesión correctos ---
error_log("INFO: procesar_seguimiento.php - Request received.");
error_log("INFO: User Rol: " . $_SESSION['user_rol']);
error_log("INFO: User Identifier: " . $user_identifier . ($is_obrero ? " (Cedula)" : " (ID)"));
error_log("INFO: POST DUMP: " . print_r($_POST, true));
// --- Fin log inicial ---


if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $alma_id = (int)($_POST['alma_id'] ?? 0);
    $observaciones = $_POST['observaciones'] ?? null; // Permitir null si no se envían
    $new_estatus = $_POST['new_estatus'] ?? null; // Nombre del estatus
    $type = $_POST['type'] ?? null; // 'alcance', 'acompanamiento', or 'formacion'

    if ($alma_id === 0 || !$type) {
        http_response_code(400); // Bad request
        error_log("ERROR: procesar_seguimiento.php - alma_id o type faltante/inválido.");
        echo json_encode(['success' => false, 'message' => 'ID de alma o tipo de etapa incorrecto.']);
        exit;
    }
    
    // Mapeo de configuración por etapa
    $config_map = [
        'alcance' => [
            'etapa_table' => 'ETAPA_ALCANCE',
            'estatus_table' => 'ESTATUS_DE_ALCANCE',
            'estatus_column' => 'estatus_alcance_id',
            'observaciones_column' => 'observaciones_alcance',
            'fecha_estatus_column' => 'fecha_ultimo_estatus_alcance',
            'cedula_column_name' => 'cedula_hacedor'
        ],
        'acompanamiento' => [
            'etapa_table' => 'ETAPA_ACOMPANAMIENTO',
            'estatus_table' => 'ESTATUS_DE_ACOMPANAMIENTO',
            'estatus_column' => 'estatus_acompanamiento_id',
            'observaciones_column' => 'observaciones_acompanamiento',
            'fecha_estatus_column' => 'fecha_ultimo_estatus_acompanamiento',
            'cedula_column_name' => 'cedula_acompanante'
        ],
        'formacion' => [
            'etapa_table' => 'ETAPA_FORMACION',
            'estatus_table' => 'ESTATUS_DE_FORMACION',
            'estatus_column' => 'estatus_formacion_id',
            'observaciones_column' => 'observaciones_formacion',
            'fecha_estatus_column' => 'fecha_ultimo_estatus_formacion',
            'cedula_column_name' => 'cedula_mentor' // Asumiendo este nombre, ajusta si es diferente
        ]
    ];

    if (!isset($config_map[$type])) {
        http_response_code(400);
        error_log("ERROR: procesar_seguimiento.php - Tipo de etapa no válido: " . $type);
        echo json_encode(['success' => false, 'message' => 'Tipo de etapa no válido.']);
        exit;
    }

    $config = $config_map[$type];
    $estatus_id = null; // ID numérico del estatus

    // --- Buscar el ID del estatus si se proporcionó un nombre ---
    if ($new_estatus) {
        error_log("INFO: Buscando ID para estatus '" . $new_estatus . "' en tabla '" . $config['estatus_table'] . "'");
        $stmt_lookup_status = $conn->prepare("SELECT id FROM " . $config['estatus_table'] . " WHERE estatus = ?");
        if (!$stmt_lookup_status) {
            http_response_code(500);
            error_log('ERROR: Fallo al preparar consulta lookup: ' . $conn->error);
            echo json_encode(['success' => false, 'message' => 'Error interno del servidor [Code: LKUPPREP].']);
            exit;
        }
        $stmt_lookup_status->bind_param("s", $new_estatus);
        if (!$stmt_lookup_status->execute()) {
             http_response_code(500);
             error_log('ERROR: Fallo al ejecutar consulta lookup: ' . $stmt_lookup_status->error);
             echo json_encode(['success' => false, 'message' => 'Error interno del servidor [Code: LKUPEXEC].']);
             exit;
        }
        $result_lookup_status = $stmt_lookup_status->get_result();
        if ($row_lookup_status = $result_lookup_status->fetch_assoc()) {
            $estatus_id = (int)$row_lookup_status['id'];
            error_log("INFO: Estatus ID encontrado: " . $estatus_id);
        } else {
            http_response_code(400);
            error_log("ERROR: Estatus '" . $new_estatus . "' no encontrado en tabla '" . $config['estatus_table'] . "'");
            echo json_encode(['success' => false, 'message' => 'Estatus proporcionado no válido (' . htmlspecialchars($new_estatus) . ').']);
            exit;
        }
        $stmt_lookup_status->close();
    }

    // --- Construir y ejecutar la consulta UPDATE ---
    try {
        $sql = "UPDATE " . $config['etapa_table'] . " SET ";
        $update_fields = [];
        $param_types = "";
        $params = []; // Array para los valores a enlazar

        // Siempre añadir observaciones (incluso si son null o vacías)
        $update_fields[] = $config['observaciones_column'] . " = ?";
        $param_types .= "s"; // Tipo string
        $params[] = $observaciones; // Añadir valor al array de parámetros

        // Añadir estatus y fecha si se cambió el estatus
        if ($estatus_id !== null) {
            $update_fields[] = $config['estatus_column'] . " = ?";
            $param_types .= "i"; // Tipo integer
            $params[] = $estatus_id; // Añadir valor

            // Usar CURDATE() o NOW() directamente en SQL es más fiable
            $update_fields[] = $config['fecha_estatus_column'] . " = CURDATE()"; 
        }
        
        // Si no hay campos para actualizar (ej. solo se envió alma_id y type sin observaciones ni estatus)
        if (empty($update_fields)) {
             $response['success'] = true; // Técnicamente no es un error
             $response['message'] = 'No hay datos para actualizar.';
             echo json_encode($response);
             exit;
        }

        $sql .= implode(", ", $update_fields);

        // --- Lógica de Autorización Corregida ---
        // Definir roles autorizados (usa los nombres exactos de tu tabla USUARIOS o de la sesión)
        $authorized_roles = [
            'Admin', 
            'Pastor', 
            'Mayordomo',
            'Coordinador de Alcance', 
            'Coordinador de Acompañamiento', // Asegúrate que coincida exactamente
            'Coordinador de Formación',    // Asegúrate que coincida exactamente
            'Enlace Alcance', 
            'Enlace Acompañamiento', 
            'Enlace Formación'
        ];
        // Comprobar usando user_rol
        $is_authorized_user = in_array($_SESSION['user_rol'], $authorized_roles); 
        error_log("INFO: Rol '" . $_SESSION['user_rol'] . "' está autorizado? " . ($is_authorized_user ? 'Sí' : 'No'));

        // Condición WHERE base
        $sql .= " WHERE alma_id = ?";
        $param_types .= "i";
        $params[] = $alma_id; // Añadir alma_id al array de parámetros

        // Si NO es un usuario autorizado (implícitamente es Obrero u otro rol no listado),
        // añadir la restricción por su cédula/id
        if (!$is_authorized_user) {
            // Asegurarnos que $config['cedula_column_name'] existe y no está vacío
            if (empty($config['cedula_column_name'])) {
                 http_response_code(500);
                 error_log("ERROR: Falta cedula_column_name en config_map para etapa " . $type);
                 echo json_encode(['success' => false, 'message' => 'Error de configuración interna [Code: CFGMISCCOL].']);
                 exit;
            }
            $sql .= " AND " . $config['cedula_column_name'] . " = ?"; // Usar la columna correcta
            $param_types .= "i"; // Tipo integer
            $params[] = $user_identifier; // Añadir la CÉDULA (o ID para otros) correcta
            error_log("INFO: Añadiendo condición WHERE: " . $config['cedula_column_name'] . " = " . $user_identifier);
        }
        // --- Fin Lógica de Autorización Corregida ---

        error_log("INFO: SQL Preparado: " . $sql);
        error_log("INFO: Tipos de Parámetros: " . $param_types);
        error_log("INFO: Valores de Parámetros: " . print_r($params, true));

        $stmt = $conn->prepare($sql);
        
        if (!$stmt) {
             http_response_code(500);
             error_log("ERROR: Fallo al preparar UPDATE: " . $conn->error);
             throw new Exception("Error al preparar la consulta SQL [Code: UPDPREP].");
        }

        // Enlazar parámetros dinámicamente
        if (!empty($param_types)) {
             $stmt->bind_param($param_types, ...$params); // Usar '...' para pasar los elementos del array
        }
        
        if ($stmt->execute()) {
            error_log("INFO: UPDATE ejecutado. Filas afectadas: " . $stmt->affected_rows);
            $response['success'] = true; // El comando SQL se ejecutó sin error de sintaxis/conexión
            
            $transitioned = false;
            if ($type === 'alcance' && $estatus_id !== null && (int)$estatus_id === 4) {
                $trans_res = transition_alcance_to_acompanamiento($conn, $alma_id);
                if ($trans_res['status'] === 'success') {
                    $transitioned = true;
                } else {
                    error_log("ERROR: Falló transición automática en app process: " . $trans_res['message']);
                }
            }

            if ($stmt->affected_rows > 0 || $transitioned) {
                if ($transitioned) {
                    $response['message'] = 'Seguimiento actualizado y transferido a Acompañamiento.';
                } else {
                    $response['message'] = 'Seguimiento actualizado exitosamente.';
                }
            } else {
                // Verificar si el registro existe y si el usuario tenía permiso
                // Esto ayuda a diferenciar entre "no hubo cambios" y "no tenías permiso / ID no existe"
                 $check_sql = "SELECT COUNT(*) as count FROM " . $config['etapa_table'] . " WHERE alma_id = ?";
                 $check_params = [$alma_id];
                 $check_types = "i";
                 if(!$is_authorized_user) {
                     $check_sql .= " AND " . $config['cedula_column_name'] . " = ?";
                     $check_params[] = $user_identifier;
                     $check_types .= "i";
                 }
                 $stmt_check = $conn->prepare($check_sql);
                 $stmt_check->bind_param($check_types, ...$check_params);
                 $stmt_check->execute();
                 $result_check = $stmt_check->get_result()->fetch_assoc();
                 $stmt_check->close();

                 if ($result_check['count'] == 0) {
                     error_log("WARN: affected_rows = 0 porque el registro no existe o el usuario no tiene permiso. Alma ID: " . $alma_id . ", User: " . $user_identifier);
                     $response['message'] = 'No se encontró el registro o no tienes permiso para modificarlo.';
                     // Podríamos incluso cambiar success a false aquí si se considera un error
                     // $response['success'] = false; 
                 } else {
                     error_log("INFO: affected_rows = 0, probablemente los datos ya estaban actualizados. Alma ID: " . $alma_id);
                     $response['message'] = 'No se realizaron cambios (los datos ya estaban actualizados).';
                 }
            }
        } else {
             http_response_code(500);
             error_log('ERROR: Fallo al ejecutar UPDATE: ' . $stmt->error);
             $response['message'] = 'Error al actualizar el seguimiento [Code: UPDEXEC].';
        }

        $stmt->close();
    } catch (Exception $e) {
        http_response_code(500);
        error_log('FATAL: Excepción capturada en UPDATE: ' . $e->getMessage());
        $response['message'] = 'Error en el servidor: ' . $e->getMessage();
    }
} else {
    http_response_code(405); // Method Not Allowed
    $response['message'] = 'Método de solicitud no permitido.';
}

$conn->close();
echo json_encode($response);
?>