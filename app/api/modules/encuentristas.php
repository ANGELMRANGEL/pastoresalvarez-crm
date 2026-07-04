<?php
// =========================================================================
// API ENCUENTRISTAS: Autenticación, Jerarquía (Coordinador/Enlace -> Acompañante -> Alma)
// =========================================================================
ini_set('display_errors', 0); // Ocultar errores al usuario final
error_reporting(E_ALL);
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/php_error_encuentristas.log'); // Log específico
session_start();
header('Content-Type: application/json');

// NOTA: Si la ruta a la DB falla, por favor usa la ruta absoluta: require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/db_connection.php';
require_once '../../../includes/db_connection.php'; 

// Verifica la conexión
if (!isset($conn) || $conn->connect_error) {
    http_response_code(500);
    die(json_encode(["error" => "Error de conexión: " . ($conn->connect_error ?? 'Conexión no inicializada')]));
}

$action = $_GET['action'] ?? '';

// --- Variables de Sesión ---
$user_id = $_SESSION['user_id'] ?? null;
$user_rol = $_SESSION['user_rol'] ?? null;
$output = [];

// Roles autorizados para esta vista
$authorized_roles = ['Coordinador de Encuentro', 'Enlace Acompañamiento', 'Coordinador de Evangelismo', 'Pastor'];

// =========================================================================
// DEFINICIÓN DE FUNCIONES AUXILIARES
// =========================================================================

/**
 * Obtiene los IDs numéricos de la BD para los estatus activos de Encuentro por nombre.
 * @param mysqli $conn
 * @return array Lista de IDs de estatus activos (En acompañamiento, Pre-encuentro, Encuentrista).
 * @throws Exception
 */
function getActiveEncuentroStatusIds($conn) {
    $allowed_statuses_list = ['En acompañamiento', 'Pre-encuentro', 'Encuentrista'];
    $placeholders = implode(',', array_fill(0, count($allowed_statuses_list), '?'));

    $stmt_ids = $conn->prepare("SELECT id FROM ESTATUS_DE_ACOMPANAMIENTO WHERE estatus IN ($placeholders)");
    if (!$stmt_ids) throw new Exception("Error al preparar consulta de estatus ID: " . $conn->error);
    
    $types = str_repeat('s', count($allowed_statuses_list));

    // Usando call_user_func_array para bind_param dinámico
    $params = array_merge([$types], $allowed_statuses_list);
    $refs = [];
    foreach ($params as $key => $value) {
        $refs[$key] = &$params[$key];
    }
    call_user_func_array([$stmt_ids, 'bind_param'], $refs);

    $stmt_ids->execute();
    $result_ids = $stmt_ids->get_result();
    
    $active_status_ids = [];
    while($row = $result_ids->fetch_assoc()) {
        $active_status_ids[] = (int)$row['id'];
    }
    $stmt_ids->close();
    return $active_status_ids;
}

/**
 * Obtiene las almas para un obrero en la etapa de alcance.
 * Reutiliza la lógica de get_tree_pastor.php
 * @param mysqli $conn
 * @param int $obrero_cedula
 * @return array
 * @throws Exception
 */
function getAlmasForHacedor($conn, $obrero_cedula) {
    $sql = "
        SELECT 
            a.alma_id,
            a.nombre,
            a.apellido,
            a.telefono,
            a.whatsapp,
            a.propio,
            s.estatus AS Estatus,
            ea.observaciones_alcance AS Observaciones,
            ea.fecha_ultimo_contacto,
            ea.fecha_ultimo_estatus_alcance AS fecha_estatus,
            ea.fecha_ingreso_alcance,
            vla.nombre AS via_llegada_alcance,
            ea.necesidad_inmediata,
            ea.emergencia_911
        FROM ETAPA_ALCANCE ea
        JOIN ALMAS a ON ea.alma_id = a.alma_id
        LEFT JOIN ESTATUS_DE_ALCANCE s ON ea.estatus_alcance_id = s.id
        LEFT JOIN VIA_LLEGADA_ALCANCE vla ON ea.via_llegada_alcance_id = vla.id
        WHERE ea.cedula_hacedor = ?
        AND ea.estatus_alcance_id NOT IN (
            SELECT id FROM ESTATUS_DE_ALCANCE WHERE estatus IN ('alcanzado', 'no alcanzado')
        )
        ORDER BY a.nombre ASC, a.apellido ASC;
    ";
    
    $stmt = $conn->prepare($sql);
    if (!$stmt) throw new Exception("Error al preparar consulta de almas: " . $conn->error);
    
    $stmt->bind_param("i", $obrero_cedula);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $almas = [];
    while($row = $result->fetch_assoc()) {
        $almas[] = $row;
    }
    $stmt->close();
    return $almas;
}

/**
 * Obtiene las almas de la etapa de formación que deben repetir encuentro.
 * @param mysqli $conn
 * @param int $obrero_cedula Cédula del Mentor
 * @return array
 * @throws Exception
 */
function getAlmasFormacionRepite($conn, $obrero_cedula) {
    $sql = "SELECT a.alma_id, a.nombre, a.apellido, a.telefono, a.whatsapp, a.propio, 'Repite Encuentro' AS Estatus, ef.observaciones_formacion AS Observaciones, ef.fecha_ultimo_estatus_formacion AS fecha_estatus FROM ETAPA_FORMACION ef JOIN ALMAS a ON ef.alma_id = a.alma_id WHERE ef.cedula_mentor = ? AND ef.repite_encuentro = 1 ORDER BY a.nombre ASC, a.apellido ASC";
    $stmt = $conn->prepare($sql);
    if (!$stmt) throw new Exception("Error al preparar consulta de almas (formación): " . $conn->error);
    $stmt->bind_param("i", $obrero_cedula);
    $stmt->execute();
    $result = $stmt->get_result();
    return $result->fetch_all(MYSQLI_ASSOC);
}

// =========================================================================
// VALIDACIÓN DE SESIÓN y ROL
// =========================================================================
if ($action !== 'login' && $action !== 'check_session') {
    if (!$user_id || !in_array($user_rol, $authorized_roles)) {
        http_response_code(401);
        echo json_encode(["error" => "Acceso no autorizado. Credenciales o rol incorrecto."]);
        $conn->close();
        exit();
    }
}

try {
    switch ($action) {
    
    // --- AUTENTICACIÓN ---
    case 'login':
        $input = json_decode(file_get_contents('php://input'), true);
        $userInput = $conn->real_escape_string($input['userInput'] ?? '');
        $pin = $conn->real_escape_string($input['pin'] ?? '');
        
        $stmt_users = $conn->prepare("SELECT u.id, u.nombre_usuario, CONCAT(SUBSTRING_INDEX(a.nombre, ' ', 1), ' ', SUBSTRING_INDEX(a.apellido, ' ', 1)) as nombre_real, u.rol FROM USUARIOS u LEFT JOIN ALMAS a ON u.cedula = a.cedula WHERE (u.nombre_usuario = ? OR u.cedula = ?) AND u.pin = ? AND u.rol IN ('Coordinador de Encuentro', 'Enlace Acompañamiento', 'Coordinador de Evangelismo', 'Pastor')");
        
        if (!$stmt_users) {
             http_response_code(500);
             throw new Exception("Error al preparar la consulta de login: " . $conn->error);
        }
        
        $user_id_param = $userInput;
        $stmt_users->bind_param("sss", $userInput, $user_id_param, $pin); 
        
        if (!$stmt_users->execute()) {
             http_response_code(500);
             throw new Exception("Error al ejecutar la consulta de login: " . $stmt_users->error);
        }
        
        $result_users = $stmt_users->get_result();

        if ($result_users->num_rows > 0) {
            $user = $result_users->fetch_assoc();
            
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['user_name'] = !empty($user['nombre_real']) ? $user['nombre_real'] : $user['nombre_usuario'];
            $_SESSION['user_rol'] = $user['rol'];
            
            $output = [
                'success' => true,
                'user' => ['id' => $user['id'], 'nombre_completo' => $_SESSION['user_name'], 'rol' => $user['rol']]
            ];
        } else {
            http_response_code(401);
            $output = ["success" => false, "error" => "Credenciales no válidas o rol no autorizado."];
        }
        $stmt_users->close();
        break;

    // --- VERIFICACIÓN DE SESIÓN ---
    case 'check_session':
        $user_name_session = $_SESSION['user_name'] ?? null;
        if ($user_id && in_array($user_rol, $authorized_roles)) {
            $output = [
                'loggedIn' => true,
                'user' => ['id' => $user_id, 'nombre_completo' => $user_name_session, 'rol' => $user_rol]
            ];
        } else {
             $output = ['loggedIn' => false];
        }
        break;


    // --- NIVEL 1: ENLACES (CONTEO DIRECTO) ---
// --- NIVEL 1: ENLACES (Muestra Enlaces con Conteo) ---
    case 'get_enlaces_encuentristas':
        if ($user_rol !== 'Coordinador de Encuentro') {
            throw new Exception("Acceso no permitido.");
        }
        
        $active_status_ids = getActiveEncuentroStatusIds($conn); 
        if (empty($active_status_ids)) { $output = []; break; }
        $active_status_id_list = implode(', ', $active_status_ids);

        // Consulta que obtiene Enlaces y sus conteos por Estatus
        $sql = "
            SELECT
                u.id,
                COALESCE(NULLIF(CONCAT(SUBSTRING_INDEX(a.nombre, ' ', 1), ' ', SUBSTRING_INDEX(a.apellido, ' ', 1)), ''), u.nombre_usuario) as nombre_display,
                u.rol,

                -- Conteo de Acompañamiento
                COUNT(DISTINCT CASE WHEN EAc.estatus_acompanamiento_id IN ($active_status_id_list) THEN EAc.alma_id END) AS almas_acompanamiento,
                SUM(CASE WHEN EAc.estatus_acompanamiento_id = (SELECT id FROM ESTATUS_DE_ACOMPANAMIENTO WHERE estatus = 'Encuentrista') THEN 1 ELSE 0 END) AS acompanamiento_turquesa,
                SUM(CASE WHEN EAc.estatus_acompanamiento_id = (SELECT id FROM ESTATUS_DE_ACOMPANAMIENTO WHERE estatus = 'Pre-encuentro') THEN 1 ELSE 0 END) AS acompanamiento_morado,
                SUM(CASE WHEN EAc.estatus_acompanamiento_id = (SELECT id FROM ESTATUS_DE_ACOMPANAMIENTO WHERE estatus = 'En acompañamiento') THEN 1 ELSE 0 END) AS acompanamiento_naranja,

                -- Conteo de Formación (Repite Encuentro)
                COUNT(DISTINCT CASE WHEN ef.repite_encuentro = 1 THEN ef.alma_id END) AS almas_formacion_repite

            FROM
                USUARIOS u
            LEFT JOIN
                ALMAS a ON u.cedula = a.cedula
            -- Join para Acompañamiento
            LEFT JOIN TERRITORIOS t_acomp ON u.id = t_acomp.enlace_acompanamiento_id
            LEFT JOIN OBREROS o_acomp ON t_acomp.id_territorio = o_acomp.territorio_id
            LEFT JOIN ETAPA_ACOMPANAMIENTO eac ON o_acomp.cedula = eac.cedula_acompanante
            -- Join para Formación
            LEFT JOIN TERRITORIOS t_form ON u.id = t_form.enlace_acompanamiento_id
            LEFT JOIN OBREROS o_form ON t_form.id_territorio = o_form.territorio_id
            LEFT JOIN ETAPA_FORMACION ef ON o_form.cedula = ef.cedula_mentor
            WHERE
                u.rol = 'Enlace Acompañamiento'
            GROUP BY
                u.id, nombre_display, u.rol
            HAVING 
                almas_acompanamiento > 0 OR almas_formacion_repite > 0
            ORDER BY
                nombre_display ASC;
        ";
        $result = $conn->query($sql);
        if ($result === false) throw new Exception("SQL Error: " . $conn->error);
        
        while($row = $result->fetch_assoc()) {
            $row['almas_acompanamiento'] = (int)($row['almas_acompanamiento'] ?? 0);
            $row['acompanamiento_turquesa'] = (int)($row['acompanamiento_turquesa'] ?? 0);
            $row['acompanamiento_morado'] = (int)($row['acompanamiento_morado'] ?? 0);
            $row['acompanamiento_naranja'] = (int)($row['acompanamiento_naranja'] ?? 0);
            $row['almas_formacion_repite'] = (int)($row['almas_formacion_repite'] ?? 0);
            $output[] = $row;
        }
        break;

    // --- NIVEL 2: ACOMPAÑANTES (Conteo por Estatus) ---
    case 'get_acompanantes':
        $enlace_id = (int)$_GET['enlace_id'] ?? (int)$user_id;
        
        $active_status_ids = getActiveEncuentroStatusIds($conn); 
        if (empty($active_status_ids)) { $output = []; break; }
        $active_status_id_list = implode(', ', $active_status_ids);

        $sql = "
            SELECT
                o.cedula AS id,
                -- CONCATENATE nombre and apellido from ALMAS for display
                CONCAT(SUBSTRING_INDEX(a.nombre, ' ', 1), ' ', SUBSTRING_INDEX(a.apellido, ' ', 1)) AS nombre_display,
                -- O.nombre_completo AS nombre_display, -- Original line
                'Obrero' AS rol,

                -- Conteo de Acompañamiento
                COUNT(DISTINCT CASE WHEN eac.estatus_acompanamiento_id IN ($active_status_id_list) THEN eac.alma_id END) AS almas_acompanamiento,
                SUM(CASE WHEN eac.estatus_acompanamiento_id = (SELECT id FROM ESTATUS_DE_ACOMPANAMIENTO WHERE estatus = 'Encuentrista') THEN 1 ELSE 0 END) AS acompanamiento_turquesa,
                SUM(CASE WHEN eac.estatus_acompanamiento_id = (SELECT id FROM ESTATUS_DE_ACOMPANAMIENTO WHERE estatus = 'Pre-encuentro') THEN 1 ELSE 0 END) AS acompanamiento_morado,
                SUM(CASE WHEN eac.estatus_acompanamiento_id = (SELECT id FROM ESTATUS_DE_ACOMPANAMIENTO WHERE estatus = 'En acompañamiento') THEN 1 ELSE 0 END) AS acompanamiento_naranja,

                -- Conteo de Formación (Repite Encuentro)
                COUNT(DISTINCT CASE WHEN ef.repite_encuentro = 1 THEN ef.alma_id END) AS almas_formacion_repite

            FROM
                OBREROS o
            JOIN ALMAS a ON o.cedula = a.cedula -- Join with ALMAS to get name parts
            INNER JOIN TERRITORIOS t ON o.territorio_id = t.id_territorio
            -- Join para Acompañamiento
            LEFT JOIN ETAPA_ACOMPANAMIENTO eac ON o.cedula = eac.cedula_acompanante
            -- Join para Formación
            LEFT JOIN ETAPA_FORMACION ef ON o.cedula = ef.cedula_mentor
            WHERE
                t.enlace_acompanamiento_id = $enlace_id
            GROUP BY
                o.cedula, o.nombre_completo
            HAVING 
                almas_acompanamiento > 0 OR almas_formacion_repite > 0
            ORDER BY
                o.nombre_completo ASC;
        ";
        $result = $conn->query($sql);
        if ($result === false) throw new Exception("SQL Error: " . $conn->error);
        
        while($row = $result->fetch_assoc()) {
            $row['almas_acompanamiento'] = (int)($row['almas_acompanamiento'] ?? 0);
            $row['acompanamiento_turquesa'] = (int)($row['acompanamiento_turquesa'] ?? 0);
            $row['acompanamiento_morado'] = (int)($row['acompanamiento_morado'] ?? 0);
            $row['acompanamiento_naranja'] = (int)($row['acompanamiento_naranja'] ?? 0);
            $row['almas_formacion_repite'] = (int)($row['almas_formacion_repite'] ?? 0);
            $output[] = $row;
        }
        break;
    case 'get_almas':
        $obrero_cedula = $conn->real_escape_string($_GET['obrero_cedula'] ?? '');
        if (empty($obrero_cedula)) {
             http_response_code(400);
             throw new Exception("Cédula de acompañante es requerida.");
        }
        
        $active_status_ids = getActiveEncuentroStatusIds($conn); 
        if (empty($active_status_ids)) { $output = []; break; }
        $active_status_id_list = implode(', ', $active_status_ids);

        $sql = "
            SELECT 
                ea.alma_id,
                a.nombre,
                a.apellido,
                a.telefono,
                s.estatus AS Estatus,
                ea.observaciones_acompanamiento AS Observaciones,
                ea.fecha_ultimo_contacto,
                ea.fecha_ultimo_estatus_acompanamiento AS fecha_estatus,
                ea.fecha_ingreso_acompanamiento,
                vla.nombre AS via_llegada_acompanamiento
            FROM ETAPA_ACOMPANAMIENTO ea
            JOIN ALMAS a ON ea.alma_id = a.alma_id
            LEFT JOIN ESTATUS_DE_ACOMPANAMIENTO s ON ea.estatus_acompanamiento_id = s.id
            LEFT JOIN VIA_LLEGADA_ACOMPANAMIENTO vla ON ea.via_llegada_acompanamiento_id = vla.id
            WHERE ea.cedula_acompanante = '$obrero_cedula' 
            AND ea.estatus_acompanamiento_id IN ($active_status_id_list)
            ORDER BY a.nombre ASC, a.apellido ASC;
        ";
        $result = $conn->query($sql);
        if ($result === false) throw new Exception("SQL Error: " . $conn->error);
        while($row = $result->fetch_assoc()) {
            $output[] = $row;
        }
        break;
        
    // --- NIVEL 3: ALMAS (Para Hacedores Activos) ---
    case 'get_almas_alcance':
        $hacedor_cedula = (int)($_GET['hacedor_cedula'] ?? 0);
        if ($hacedor_cedula <= 0) {
            http_response_code(400);
            throw new Exception("Cédula de hacedor es requerida.");
        }
        // Solo roles autorizados pueden ver esto. La validación de sesión ya se hizo.
        $output = getAlmasForHacedor($conn, $hacedor_cedula);
        break;
        
    // --- NUEVA ACCIÓN: OBTENER ALMAS DE FORMACIÓN QUE REPITEN ---
    case 'get_almas_formacion_repite':
        $obrero_cedula = (int)($_GET['obrero_cedula'] ?? 0);
        if ($obrero_cedula <= 0) {
            http_response_code(400);
            throw new Exception("Cédula de mentor es requerida.");
        }
        $output = getAlmasFormacionRepite($conn, $obrero_cedula);
        break;

    // --- NUEVA ACCIÓN: OBTENER EVENTO ACTIVO ---
    case 'get_active_evento':
        $evento_sql = "SELECT id FROM ENCUENTROS WHERE culminado = 0 LIMIT 1";
        $result = $conn->query($evento_sql);
        if ($result && $result->num_rows > 0) {
            $output = $result->fetch_assoc();
        } else {
            $output = ['id' => null];
        }
        break;

    // --- NUEVA ACCIÓN: OBTENER CONFIRMADOS ---
    case 'get_confirmados':
        $evento_id = (int)($_GET['evento_id'] ?? 0);
        if ($evento_id <= 0) throw new Exception("ID de evento no válido.");
        
        $sql = "SELECT e.id, a.alma_id, a.nombre AS `Nombre`, a.apellido AS `Apellido`, a.telefono AS `Telefono`, CONCAT(SUBSTRING_INDEX(ao.nombre, ' ', 1), IF(LOCATE(' ', ao.nombre) > 0, CONCAT(' ', SUBSTR(TRIM(SUBSTR(ao.nombre, LOCATE(' ', ao.nombre) + 1)), 1, 1)), ''), ' ', IF(LENGTH(SUBSTRING_INDEX(ao.apellido, ' ', 1)) <= 3, SUBSTRING_INDEX(ao.apellido, ' ', 2), SUBSTRING_INDEX(ao.apellido, ' ', 1))) AS `Mentor`, e.pago, e.referencia, e.asistio
                FROM ENCUENTRISTAS e
                JOIN ALMAS a ON e.alma_id = a.alma_id
                LEFT JOIN OBREROS o ON e.cedula = o.cedula
                LEFT JOIN ALMAS ao ON o.cedula = ao.cedula
                WHERE e.encuentro_id = ? AND e.confirma = 1
                ORDER BY a.nombre ASC, a.apellido ASC";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $evento_id);
        $stmt->execute();
        $output = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        break;

    // --- NUEVA ACCIÓN: OBTENER TODOS LOS CANDIDATOS PARA ENCUENTRO ---
    case 'get_all_encuentristas_candidates':
        $sql = "
            (
                SELECT
                    a.alma_id,
                    'Acompañamiento' AS origen,
                    ea.fecha_ingreso_acompanamiento AS `Fecha Ingreso`,
                    a.nombre AS `Nombre`,
                    a.apellido AS `Apellido`,
                    a.telefono AS `Telefono`,
                    o.cedula AS `MentorCedula`,
                    vla.nombre AS `Via de llegada`,
                    CONCAT(SUBSTRING_INDEX(ao.nombre, ' ', 1), IF(LOCATE(' ', ao.nombre) > 0, CONCAT(' ', SUBSTR(TRIM(SUBSTR(ao.nombre, LOCATE(' ', ao.nombre) + 1)), 1, 1)), ''), ' ', IF(LENGTH(SUBSTRING_INDEX(ao.apellido, ' ', 1)) <= 3, SUBSTRING_INDEX(ao.apellido, ' ', 2), SUBSTRING_INDEX(ao.apellido, ' ', 1))) AS `Mentor`,
                    esa.estatus AS `Estatus`,
                    ea.observaciones_acompanamiento AS `Observaciones`
                FROM ETAPA_ACOMPANAMIENTO ea
                JOIN ALMAS a ON ea.alma_id = a.alma_id
                LEFT JOIN OBREROS o ON ea.cedula_acompanante = o.cedula
                LEFT JOIN ALMAS ao ON o.cedula = ao.cedula
                LEFT JOIN ESTATUS_DE_ACOMPANAMIENTO esa ON ea.estatus_acompanamiento_id = esa.id
                LEFT JOIN VIA_LLEGADA_ACOMPANAMIENTO vla ON ea.via_llegada_acompanamiento_id = vla.id
                WHERE esa.estatus = 'Pre-encuentro'
            )
            UNION ALL
            (
                SELECT
                    a.alma_id,
                    'Formación (Repite)' AS origen,
                    ef.fecha_ingreso_formacion AS `Fecha Ingreso`,
                    a.nombre AS `Nombre`,
                    a.apellido AS `Apellido`,
                    a.telefono AS `Telefono`,
                    o.cedula AS `MentorCedula`,
                    vlf.nombre AS `Via de llegada`,
                    CONCAT(SUBSTRING_INDEX(ao.nombre, ' ', 1), IF(LOCATE(' ', ao.nombre) > 0, CONCAT(' ', SUBSTR(TRIM(SUBSTR(ao.nombre, LOCATE(' ', ao.nombre) + 1)), 1, 1)), ''), ' ', IF(LENGTH(SUBSTRING_INDEX(ao.apellido, ' ', 1)) <= 3, SUBSTRING_INDEX(ao.apellido, ' ', 2), SUBSTRING_INDEX(ao.apellido, ' ', 1))) AS `Mentor`,
                    'Repite Encuentro' AS `Estatus`,
                    ef.observaciones_formacion AS `Observaciones`
                FROM ETAPA_FORMACION ef
                JOIN ALMAS a ON ef.alma_id = a.alma_id
                LEFT JOIN OBREROS o ON ef.cedula_mentor = o.cedula
                LEFT JOIN ALMAS ao ON o.cedula = ao.cedula
                LEFT JOIN VIA_LLEGADA_FORMACION vlf ON ef.via_llegada_formacion_id = vlf.id
                WHERE ef.repite_encuentro = 1
            )
            ORDER BY `Nombre` ASC, `Apellido` ASC;
        ";
        $result = $conn->query($sql);
        if ($result === false) throw new Exception("SQL Error: " . $conn->error);
        $output = $result->fetch_all(MYSQLI_ASSOC);
        break;

    // --- ACTUALIZACIÓN DE ESTATUS ---
    case 'update_status':
        if ($user_rol !== 'Coordinador de Encuentro') {
            http_response_code(401);
            throw new Exception("Solo el Coordinador de Encuentro puede modificar estatus.");
        }
        $alma_id = (int)($_POST['alma_id'] ?? 0);
        $new_estatus = $conn->real_escape_string($_POST['new_estatus'] ?? '');

        if (!$alma_id || empty($new_estatus)) {
            http_response_code(400);
            throw new Exception("Datos incompletos para la actualización.");
        }
        
        // 1. Obtener ID del nuevo estatus (Solo los estatus permitidos)
        $stmt_status = $conn->prepare("SELECT id FROM ESTATUS_DE_ACOMPANAMIENTO WHERE estatus = ? AND estatus IN ('En acompañamiento', 'Pre-encuentro', 'Encuentrista', 'Bautizado')");
        $stmt_status->bind_param("s", $new_estatus);
        $stmt_status->execute();
        $result_status = $stmt_status->get_result();
        
        if ($result_status->num_rows == 0) {
            http_response_code(400);
            throw new Exception("Estatus no permitido o inválido.");
        }
        $estatus_id = $result_status->fetch_assoc()['id'];
        $stmt_status->close();

        // 2. Ejecutar la actualización (Solo estatus)
        $sql = "UPDATE ETAPA_ACOMPANAMIENTO 
                SET estatus_acompanamiento_id = ?, fecha_ultimo_estatus_acompanamiento = CURDATE() 
                WHERE alma_id = ?";
        
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("ii", $estatus_id, $alma_id);
        
        if ($stmt->execute()) {
            $output = ['success' => true, 'message' => 'Estatus actualizado con éxito.', 'affected_rows' => $stmt->affected_rows];
        } else {
            throw new Exception("Fallo al ejecutar la actualización: " . $stmt->error);
        }
        $stmt->close();
        break;

    // --- OBTENER ESTATUS PERMITIDOS PARA DROPDOWN ---
    case 'get_statuses':
        // Solo trae los estatus permitidos para modificar
        $sql = "SELECT estatus FROM ESTATUS_DE_ACOMPANAMIENTO WHERE estatus IN ('En acompañamiento', 'Pre-encuentro', 'Encuentrista', 'Bautizado') ORDER BY estatus";
        $result = $conn->query($sql);
        if ($result === false) throw new Exception("SQL Error: " . $conn->error);
        
        $statuses = [];
        while($row = $result->fetch_assoc()) {
            $statuses[] = $row['estatus'];
        }
        $output = ['status' => 'success', 'data' => $statuses];
        break;

    default:
        http_response_code(400);
        $output = ["error" => "Acción no válida"];
        break;
    }
} catch (Exception $e) {
    if (http_response_code() === 200) http_response_code(500); 
    error_log("FATAL: Excepción capturada: " . $e->getMessage());
    $output = ["error" => "Error interno del servidor: " . $e->getMessage()];
}

echo json_encode($output);
$conn->close();
exit();