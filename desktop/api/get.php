<?php
ini_set('display_errors', 0);
ini_set('display_startup_errors', 0);
error_reporting(E_ALL & ~E_NOTICE & ~E_WARNING);
session_start();
header('Content-Type: application/json');
require_once '../../includes/db_connection.php';

// Verificar que la conexión fue exitosa
if ($conn->connect_error) {
    http_response_code(500);
    die(json_encode(["error" => "Error de conexión: " . $conn->connect_error]));
}

// Obtener la acción de la URL
$action = isset($_GET['action']) ? $_GET['action'] : '';
error_log("get_informe.php: Script started. Action: " . $action);
$output = [];

// --- NEW SESSION CHECK ---
if ($action !== 'login' && (!isset($_SESSION['user_id']) || !isset($_SESSION['user_rol']))) {
    http_response_code(401); // Unauthorized
    echo json_encode(["error" => "Acceso no autorizado. Por favor, inicie sesión."]);
    $conn->close();
    exit();
}
// --- END NEW SESSION CHECK ---

try {
    switch ($action) {
        case 'login':
            error_log("get_informe.php: Entering case: login (Combined)");
            $input = json_decode(file_get_contents('php://input'), true);
            $userInput = $input['userInput'] ?? '';
            $pin = $input['pin'] ?? '';

            $output = null;

            // 1. Try to authenticate against USUARIOS table
            $sql_users = "SELECT u.id, u.nombre_usuario, 
                      CONCAT(SUBSTRING_INDEX(a.nombre, ' ', 1), IF(LOCATE(' ', a.nombre) > 0, CONCAT(' ', SUBSTR(TRIM(SUBSTR(a.nombre, LOCATE(' ', a.nombre) + 1)), 1, 1)), ''), ' ', IF(LENGTH(SUBSTRING_INDEX(a.apellido, ' ', 1)) <= 3, SUBSTRING_INDEX(a.apellido, ' ', 2), SUBSTRING_INDEX(a.apellido, ' ', 1))) as nombre_real, 
                      u.rol 
                      FROM USUARIOS u 
                      LEFT JOIN ALMAS a ON u.cedula = a.cedula 
                      WHERE (u.nombre_usuario = ? OR u.id = ?) AND u.pin = ?";

            $stmt_users = execute_query($conn, $sql_users, [$userInput, $userInput, $pin]);
            $result_users = $stmt_users->get_result();

            if ($result_users->num_rows > 0) {
                $user = $result_users->fetch_assoc();
                $user_id = $user['id'];
                $user_rol = $user['rol'];
                $user_name_display = !empty($user['nombre_real']) ? $user['nombre_real'] : $user['nombre_usuario'];

                // Si el nombre_real está vacío, se intenta buscar en la tabla OBREROS como último recurso.
                // Esto mantiene la compatibilidad con usuarios que solo existen en OBREROS.
                $sql_obrero_name = "SELECT nombre_completo FROM OBREROS WHERE cedula = '$user_id'";
                $result_obrero_name = $conn->query($sql_obrero_name);
                if (empty($user['nombre_real']) && $result_obrero_name->num_rows > 0) {
                    $obrero_data = $result_obrero_name->fetch_assoc();
                    $user_name_display = $obrero_data['nombre_completo'];
                }

                $_SESSION['user_id'] = $user_id;
                $_SESSION['user_name'] = $user_name_display;
                $_SESSION['user_rol'] = $user_rol;

                $output = [
                    'id' => $user_id,
                    'nombre_usuario' => $user['nombre_usuario'],
                    'nombre_completo' => $user_name_display, // nombre_completo se usa en el saludo inicial
                    'rol' => $user_rol
                ];
                if ($user_rol === 'Coordinador de Evangelismo') {
                    $output['redirect_url'] = '/app/hacedoresactivos.php';
                }
                if ($user_rol === 'Coordinador de Encuentro') {
                    $output['redirect_url'] = '../app/encuentristas.php';
                }
            }
            $stmt_users->close();

            // 2. If not found in USUARIOS, try to authenticate against OBREROS table
            if ($output === null) {
                $stmt_obrero = $conn->prepare("SELECT cedula, nombre_completo FROM OBREROS WHERE cedula = ? AND pin = ?");
                $cedula_obrero = (int) $userInput; // Cast userInput to int for cedula
                $pin_obrero = (int) $pin; // Cast pin to int
                $stmt_obrero->bind_param("ii", $cedula_obrero, $pin_obrero);
                $stmt_obrero->execute();
                $result_obrero = $stmt_obrero->get_result();

                if ($result_obrero->num_rows > 0) {
                    $obrero = $result_obrero->fetch_assoc();
                    $_SESSION['user_id'] = $obrero['cedula'];
                    $_SESSION['user_name'] = $obrero['nombre_completo'];
                    $_SESSION['user_rol'] = 'Obrero'; // Assign 'Obrero' role

                    $output = [
                        'id' => $obrero['cedula'],
                        'nombre_usuario' => $obrero['nombre_completo'],
                        'nombre_completo' => $obrero['nombre_completo'],
                        'rol' => 'Obrero',
                        'redirect_url' => '../../app/sv.html' // Redirect for OBREROS
                    ];
                }
                $stmt_obrero->close();
            }
            break;

        case 'login_encuentristas':
            error_log("get_informe.php: Entering case: login_encuentristas");
            $input = json_decode(file_get_contents('php://input'), true);
            $userInput = $conn->real_escape_string($input['userInput']);
            $pin = $conn->real_escape_string($input['pin']);

            $output = null;

            // Authenticate ONLY against USUARIOS table
            $stmt_users = $conn->prepare("SELECT id, nombre_usuario, nombre_real, rol FROM USUARIOS WHERE (nombre_usuario = ? OR id = ?) AND pin = ?");
            $stmt_users->bind_param("sss", $userInput, $userInput, $pin);
            $stmt_users->execute();
            $result_users = $stmt_users->get_result();

            if ($result_users->num_rows > 0) {
                $user = $result_users->fetch_assoc();
                $user_id = $user['id'];
                $user_rol = $user['rol'];
                $user_name_display = !empty($user['nombre_real']) ? $user['nombre_real'] : $user['nombre_usuario'];

                $sql_obrero_name = "SELECT nombre_completo FROM OBREROS WHERE cedula = '$user_id'";
                $result_obrero_name = $conn->query($sql_obrero_name);
                if (empty($user['nombre_real']) && $result_obrero_name->num_rows > 0) {
                    $obrero_data = $result_obrero_name->fetch_assoc();
                    $user_name_display = $obrero_data['nombre_completo'];
                }

                $_SESSION['user_id'] = $user_id;
                $_SESSION['user_name'] = $user_name_display;
                $_SESSION['user_rol'] = $user_rol;

                $output = [
                    'id' => $user_id,
                    'nombre_usuario' => $user['nombre_usuario'],
                    'nombre_completo' => $user_name_display,
                    'rol' => $user_rol
                ];
            }
            $stmt_users->close();

            break;

        case 'get_coordinadores':
            $etapa = isset($_GET['etapa']) ? $conn->real_escape_string($_GET['etapa']) : 'Alcance';
            $coordinador_id_field = '';
            $coordinador_rol_filter = '';
            $is_pastor = (isset($_SESSION['user_rol']) && $_SESSION['user_rol'] === 'Pastor');
            $enlace_id_field = '';

            // Definir el campo de enlace basado en la etapa para la vista no-pastor
            if (!$is_pastor) {
                switch ($etapa) {
                    case 'Alcance':
                        $enlace_id_field = 'enlace_alcance_id';
                        break;
                    case 'Acompañamiento':
                        $enlace_id_field = 'enlace_acompanamiento_id';
                        break;
                    case 'Formación':
                    case 'Formacion':
                        $enlace_id_field = 'enlace_formacion_id';
                        break;
                }
            }

            if ($is_pastor) {
                $sql = "
                SELECT
                    U.id,
                    COALESCE(NULLIF(U.nombre_real, ''), U.nombre_usuario) as nombre_display,
                    U.nombre_usuario, -- Mantenido por si se necesita
                    U.rol,
                    COALESCE(SUM(Dots.blue_dots), 0) AS blue_dots,
                    COALESCE(SUM(Dots.red_dots), 0) AS red_dots,
                    COALESCE(SUM(Dots.orange_dots), 0) AS orange_dots,
                    COALESCE(SUM(Dots.yellow_dots), 0) AS yellow_dots,
                    COALESCE(SUM(Dots.green_dots), 0) AS green_dots
                FROM
                    USUARIOS U
                LEFT JOIN
                    (
                        -- Dots for Alcance Coordinators
                        SELECT
                            O.coordinador_alcance_id AS coordinator_id,
                            COUNT(DISTINCT CASE WHEN EA.estatus_alcance_id = 0 THEN EA.alma_id ELSE NULL END) AS blue_dots,
                            COUNT(DISTINCT CASE WHEN EA.estatus_alcance_id != 0 AND DATEDIFF(CURDATE(), GREATEST(IFNULL(EA.fecha_ultimo_contacto, '1970-01-01'), IFNULL(EA.fecha_ultimo_estatus_alcance, '1970-01-01'))) > 30 THEN EA.alma_id ELSE NULL END) AS red_dots,
                            COUNT(DISTINCT CASE WHEN EA.estatus_alcance_id != 0 AND DATEDIFF(CURDATE(), GREATEST(IFNULL(EA.fecha_ultimo_contacto, '1970-01-01'), IFNULL(EA.fecha_ultimo_estatus_alcance, '1970-01-01'))) > 21 AND DATEDIFF(CURDATE(), GREATEST(IFNULL(EA.fecha_ultimo_contacto, '1970-01-01'), IFNULL(EA.fecha_ultimo_estatus_alcance, '1970-01-01'))) <= 30 THEN EA.alma_id ELSE NULL END) AS orange_dots,
                            COUNT(DISTINCT CASE WHEN EA.estatus_alcance_id != 0 AND DATEDIFF(CURDATE(), GREATEST(IFNULL(EA.fecha_ultimo_contacto, '1970-01-01'), IFNULL(EA.fecha_ultimo_estatus_alcance, '1970-01-01'))) > 8 AND DATEDIFF(CURDATE(), GREATEST(IFNULL(EA.fecha_ultimo_contacto, '1970-01-01'), IFNULL(EA.fecha_ultimo_estatus_alcance, '1970-01-01'))) <= 21 THEN EA.alma_id ELSE NULL END) AS yellow_dots,
                            COUNT(DISTINCT CASE WHEN EA.estatus_alcance_id != 0 AND DATEDIFF(CURDATE(), GREATEST(IFNULL(EA.fecha_ultimo_contacto, '1970-01-01'), IFNULL(EA.fecha_ultimo_estatus_alcance, '1970-01-01'))) <= 8 THEN EA.alma_id ELSE NULL END) AS green_dots
                        FROM
                            OBREROS O
                        LEFT JOIN
                            ETAPA_ALCANCE EA ON O.cedula = EA.cedula_hacedor
                        JOIN USUARIOS U_coord ON O.coordinador_alcance_id = U_coord.id
                        LEFT JOIN
                            TERRITORIOS T ON O.territorio_id = T.id_territorio
                        WHERE
                            EA.estatus_alcance_id NOT IN (4, 5) AND T.enlace_alcance_id IS NOT NULL AND T.enlace_alcance_id != 0
                            AND O.coordinador_alcance_id IS NOT NULL AND O.coordinador_alcance_id != 0
                            AND U_coord.rol = 'Coordinador de Alcance'
                            AND O.cedula != '0'
                        GROUP BY
                            O.coordinador_alcance_id

                        UNION ALL

                        -- Dots for Acompañamiento Coordinators
                        SELECT
                            O.coordinador_acompanamiento_id AS coordinator_id,
                            COUNT(DISTINCT CASE WHEN EAc.estatus_acompanamiento_id IS NULL OR EAc.estatus_acompanamiento_id = 0 THEN EAc.alma_id ELSE NULL END) AS blue_dots,
                            COUNT(DISTINCT CASE WHEN EAc.estatus_acompanamiento_id > 0 AND DATEDIFF(CURDATE(), GREATEST(IFNULL(EAc.fecha_ultimo_contacto, '1970-01-01'), IFNULL(EAc.fecha_ultimo_estatus_acompanamiento, '1970-01-01'))) > 30 THEN EAc.alma_id ELSE NULL END) AS red_dots,
                            COUNT(DISTINCT CASE WHEN EAc.estatus_acompanamiento_id > 0 AND DATEDIFF(CURDATE(), GREATEST(IFNULL(EAc.fecha_ultimo_contacto, '1970-01-01'), IFNULL(EAc.fecha_ultimo_estatus_acompanamiento, '1970-01-01'))) > 21 AND DATEDIFF(CURDATE(), GREATEST(IFNULL(EAc.fecha_ultimo_contacto, '1970-01-01'), IFNULL(EAc.fecha_ultimo_estatus_acompanamiento, '1970-01-01'))) <= 30 THEN EAc.alma_id ELSE NULL END) AS orange_dots,
                            COUNT(DISTINCT CASE WHEN EAc.estatus_acompanamiento_id > 0 AND DATEDIFF(CURDATE(), GREATEST(IFNULL(EAc.fecha_ultimo_contacto, '1970-01-01'), IFNULL(EAc.fecha_ultimo_estatus_acompanamiento, '1970-01-01'))) > 8 AND DATEDIFF(CURDATE(), GREATEST(IFNULL(EAc.fecha_ultimo_contacto, '1970-01-01'), IFNULL(EAc.fecha_ultimo_estatus_acompanamiento, '1970-01-01'))) <= 21 THEN EAc.alma_id ELSE NULL END) AS yellow_dots,
                            COUNT(DISTINCT CASE WHEN EAc.estatus_acompanamiento_id > 0 AND DATEDIFF(CURDATE(), GREATEST(IFNULL(EAc.fecha_ultimo_contacto, '1970-01-01'), IFNULL(EAc.fecha_ultimo_estatus_acompanamiento, '1970-01-01'))) <= 8 THEN EAc.alma_id ELSE NULL END) AS green_dots
                        FROM
                            OBREROS O
                        JOIN
                            ETAPA_ACOMPANAMIENTO EAc ON O.cedula = EAc.cedula_acompanante
                        JOIN USUARIOS U_coord ON O.coordinador_acompanamiento_id = U_coord.id
                        LEFT JOIN
                            TERRITORIOS T ON O.territorio_id = T.id_territorio
                        WHERE
                            EAc.estatus_acompanamiento_id NOT IN (5, 6) AND T.enlace_acompanamiento_id IS NOT NULL AND T.enlace_acompanamiento_id != 0
                            AND O.coordinador_acompanamiento_id IS NOT NULL AND O.coordinador_acompanamiento_id != 0
                            AND U_coord.rol = 'Coordinador de Acompañamiento'
                            AND O.cedula != '0'
                        GROUP BY
                            O.coordinador_acompanamiento_id

                        UNION ALL

                        -- Dots for Formación Coordinators
                        SELECT
                            O.coordinador_formacion_id AS coordinator_id,
                            COUNT(DISTINCT CASE WHEN EF.estatus_formacion_id IS NULL OR EF.estatus_formacion_id = 0 THEN EF.alma_id ELSE NULL END) AS blue_dots,
                            COUNT(DISTINCT CASE WHEN EF.estatus_formacion_id > 0 AND DATEDIFF(CURDATE(), GREATEST(IFNULL(EF.fecha_ultimo_contacto, '1970-01-01'), IFNULL(EF.fecha_ultimo_estatus_formacion, '1970-01-01'))) > 30 THEN EF.alma_id ELSE NULL END) AS red_dots,
                            COUNT(DISTINCT CASE WHEN EF.estatus_formacion_id > 0 AND DATEDIFF(CURDATE(), GREATEST(IFNULL(EF.fecha_ultimo_contacto, '1970-01-01'), IFNULL(EF.fecha_ultimo_estatus_formacion, '1970-01-01'))) > 21 AND DATEDIFF(CURDATE(), GREATEST(IFNULL(EF.fecha_ultimo_contacto, '1970-01-01'), IFNULL(EF.fecha_ultimo_estatus_formacion, '1970-01-01'))) <= 30 THEN EF.alma_id ELSE NULL END) AS orange_dots,
                            COUNT(DISTINCT CASE WHEN EF.estatus_formacion_id > 0 AND DATEDIFF(CURDATE(), GREATEST(IFNULL(EF.fecha_ultimo_contacto, '1970-01-01'), IFNULL(EF.fecha_ultimo_estatus_formacion, '1970-01-01'))) > 8 AND DATEDIFF(CURDATE(), GREATEST(IFNULL(EF.fecha_ultimo_contacto, '1970-01-01'), IFNULL(EF.fecha_ultimo_estatus_formacion, '1970-01-01'))) <= 21 THEN EF.alma_id ELSE NULL END) AS yellow_dots,
                            COUNT(DISTINCT CASE WHEN EF.estatus_formacion_id > 0 AND DATEDIFF(CURDATE(), GREATEST(IFNULL(EF.fecha_ultimo_contacto, '1970-01-01'), IFNULL(EF.fecha_ultimo_estatus_formacion, '1970-01-01'))) <= 8 THEN EF.alma_id ELSE NULL END) AS green_dots
                        FROM
                            OBREROS O
                        JOIN
                            ETAPA_FORMACION EF ON O.cedula = EF.cedula_mentor
                        JOIN USUARIOS U_coord ON O.coordinador_formacion_id = U_coord.id
                        LEFT JOIN
                            TERRITORIOS T ON O.territorio_id = T.id_territorio
                        WHERE EF.estatus_formacion_id NOT IN (4, 6) -- Excluye 'Rescate' y 'Desistió'
                        AND T.enlace_formacion_id IS NOT NULL AND T.enlace_formacion_id != 0
                        AND O.coordinador_formacion_id IS NOT NULL AND O.coordinador_formacion_id != 0
                        AND U_coord.rol = 'Coordinador de Formación'
                        AND O.cedula != '0'
                        GROUP BY
                            O.coordinador_formacion_id
                    ) AS Dots ON U.id = Dots.coordinator_id
                WHERE
                    U.rol IN ('Coordinador de Alcance', 'Coordinador de Acompañamiento', 'Coordinador de Formación')
                GROUP BY U.id, nombre_display, U.nombre_usuario, U.rol;
            ";
            } else {
                switch ($etapa) {
                    case 'Alcance':
                        $coordinador_id_field = 'coordinador_alcance_id';
                        $coordinador_rol_filter = 'Coordinador de Alcance';
                        break;
                    case 'Acompañamiento':
                        $coordinador_id_field = 'coordinador_acompanamiento_id';
                        $coordinador_rol_filter = 'Coordinador de Acompañamiento';
                        break;
                    case 'Formación':
                        $coordinador_id_field = 'coordinador_formacion_id';
                        $coordinador_rol_filter = 'Coordinador de Formación';
                        break;
                    default:
                        http_response_code(400);
                        echo json_encode(["error" => "Etapa no válida."]);
                        $conn->close();
                        exit();
                }

                $sql = "
                SELECT
                    U.id,
                    COALESCE(NULLIF(U.nombre_real, ''), U.nombre_usuario) as nombre_display,
                    U.nombre_usuario, -- Mantenido por si se necesita
                    U.rol,
                    COALESCE(SUM(Dots.blue_dots), 0) AS blue_dots,
                    COALESCE(SUM(Dots.red_dots), 0) AS red_dots,
                    COALESCE(SUM(Dots.orange_dots), 0) AS orange_dots,
                    COALESCE(SUM(Dots.yellow_dots), 0) AS yellow_dots,
                    COALESCE(SUM(Dots.green_dots), 0) AS green_dots
                FROM
                    USUARIOS U
                LEFT JOIN
                    (OBREROS O 
                     INNER JOIN TERRITORIOS T ON O.territorio_id = T.id_territorio AND T.{$enlace_id_field} IS NOT NULL AND T.{$enlace_id_field} != 0
                    ) ON U.id = O.$coordinador_id_field AND O.cedula != '0'
                LEFT JOIN
                    (
                        SELECT
                            obrero_cedula,
                            COUNT(DISTINCT CASE WHEN is_blue > 0 THEN alma_id ELSE NULL END) AS blue_dots,
                            COUNT(DISTINCT CASE WHEN is_blue = 0 AND DATEDIFF(CURDATE(), most_recent_date) > 30 THEN alma_id ELSE NULL END) AS red_dots,
                            COUNT(DISTINCT CASE WHEN is_blue = 0 AND DATEDIFF(CURDATE(), most_recent_date) > 21 AND DATEDIFF(CURDATE(), most_recent_date) <= 30 THEN alma_id ELSE NULL END) AS orange_dots,
                            COUNT(DISTINCT CASE WHEN is_blue = 0 AND DATEDIFF(CURDATE(), most_recent_date) > 8 AND DATEDIFF(CURDATE(), most_recent_date) <= 21 THEN alma_id ELSE NULL END) AS yellow_dots,
                            COUNT(DISTINCT CASE WHEN is_blue = 0 AND DATEDIFF(CURDATE(), most_recent_date) <= 8 THEN alma_id ELSE NULL END) AS green_dots
                        FROM
                            (
                                SELECT
                                    alma_id,
                                    cedula_hacedor AS obrero_cedula,
                                    GREATEST(IFNULL(fecha_ultimo_contacto, '1970-01-01'), IFNULL(fecha_ultimo_estatus_alcance, '1970-01-01')) AS most_recent_date,
                                    (CASE WHEN estatus_alcance_id = 0 THEN 1 ELSE 0 END) as is_blue
                                FROM ETAPA_ALCANCE
                                WHERE '$etapa' = 'Alcance' AND estatus_alcance_id NOT IN (4, 5)

                                UNION ALL

                                SELECT
                                    alma_id,
                                    cedula_acompanante AS obrero_cedula,
                                    GREATEST(IFNULL(fecha_ultimo_contacto, '1970-01-01'), IFNULL(fecha_ultimo_estatus_acompanamiento, '1970-01-01')) AS most_recent_date,
                                    (CASE WHEN estatus_acompanamiento_id IS NULL OR estatus_acompanamiento_id = 0 THEN 1 ELSE 0 END) as is_blue
                                FROM ETAPA_ACOMPANAMIENTO
                                WHERE '$etapa' = 'Acompañamiento' AND estatus_acompanamiento_id NOT IN (5, 6)

                                UNION ALL

                                SELECT
                                    alma_id,
                                    cedula_mentor AS obrero_cedula,
                                    fecha_ultimo_estatus_formacion AS most_recent_date,
                                    (CASE WHEN fecha_ultimo_estatus_formacion IS NULL THEN 1 ELSE 0 END) as is_blue
                                FROM ETAPA_FORMACION
                                WHERE '$etapa' = 'Formación' AND estatus_formacion_id NOT IN (4, 6) -- Excluye 'Rescate' y 'Desistió'
                            ) AS AllAlmas
                        GROUP BY
                            obrero_cedula
                    ) AS Dots ON O.cedula = Dots.obrero_cedula
                WHERE
                    U.rol = '$coordinador_rol_filter'
                GROUP BY
                    U.id, nombre_display, U.nombre_usuario, U.rol
                ORDER BY
                    CASE 
                        WHEN U.nombre_usuario = 'Sin enlace' THEN 1
                        ELSE 0
                    END,
                    U.nombre_usuario ASC;
            ";
            }
            error_log("SQL for get_coordinadores: " . $sql);
            $result = $conn->query($sql);
            if ($result === false) {
                error_log("SQL Error in get_coordinadores: " . $conn->error);
                http_response_code(500);
                echo json_encode(["error" => "Error en la consulta SQL para coordinadores: " . $conn->error]);
                $conn->close();
                exit();
            }
            if ($result->num_rows > 0) {
                while ($row = $result->fetch_assoc()) {
                    $output[] = $row;
                }
            }
            break;

        case 'get_enlaces':
            if (!isset($_GET['coordinador_id']) || !isset($_GET['etapa'])) {
                http_response_code(400);
                $output = ["error" => "Parámetros coordinador_id y etapa son requeridos."];
                break;
            }
            $coordinador_id = $conn->real_escape_string($_GET['coordinador_id']);
            $etapa = $conn->real_escape_string($_GET['etapa']);

            $coordinador_id_field = '';
            $enlace_id_field = '';
            $enlace_rol_filter = '';
            $select_clause = '';
            $join_table = '';
            $join_obrero_field = '';
            $join_condition = '';

            switch ($etapa) {
                case 'Alcance':
                    $coordinador_id_field = 'coordinador_alcance_id';
                    $enlace_id_field = 'enlace_alcance_id';
                    $enlace_rol_filter = 'Enlace Alcance';
                    $select_clause = "
                    COUNT(DISTINCT CASE WHEN E.estatus_alcance_id = 0 THEN E.alma_id ELSE NULL END) AS blue_dots,
                    COUNT(DISTINCT CASE WHEN E.estatus_alcance_id != 0 AND DATEDIFF(CURDATE(), GREATEST(IFNULL(E.fecha_ultimo_contacto, '1970-01-01'), IFNULL(E.fecha_ultimo_estatus_alcance, '1970-01-01'))) >= 30 THEN E.alma_id ELSE NULL END) AS red_dots,
                    COUNT(DISTINCT CASE WHEN E.estatus_alcance_id != 0 AND DATEDIFF(CURDATE(), GREATEST(IFNULL(E.fecha_ultimo_contacto, '1970-01-01'), IFNULL(E.fecha_ultimo_estatus_alcance, '1970-01-01'))) BETWEEN 16 AND 29 THEN E.alma_id ELSE NULL END) AS yellow_dots,
                    COUNT(DISTINCT CASE WHEN E.estatus_alcance_id != 0 AND DATEDIFF(CURDATE(), GREATEST(IFNULL(E.fecha_ultimo_contacto, '1970-01-01'), IFNULL(E.fecha_ultimo_estatus_alcance, '1970-01-01'))) <= 15 THEN E.alma_id ELSE NULL END) AS green_dots
                ";
                    $join_table = "ETAPA_ALCANCE";
                    $join_obrero_field = "cedula_hacedor";
                    $join_condition = "AND E.estatus_alcance_id NOT IN (4, 5)";
                    break;
                case 'Acompañamiento':
                    $coordinador_id_field = 'coordinador_acompanamiento_id';
                    $enlace_id_field = 'enlace_acompanamiento_id';
                    $enlace_rol_filter = 'Enlace Acompañamiento';
                    // For Acompañamiento, a blue dot can be considered for those with no status set yet.
                    $select_clause = "
                    COUNT(DISTINCT CASE WHEN E.estatus_acompanamiento_id IS NULL OR E.estatus_acompanamiento_id = 0 THEN E.alma_id ELSE NULL END) AS blue_dots,
                    COUNT(DISTINCT CASE WHEN E.estatus_acompanamiento_id > 0 AND DATEDIFF(CURDATE(), GREATEST(IFNULL(E.fecha_ultimo_contacto, '1970-01-01'), IFNULL(E.fecha_ultimo_estatus_acompanamiento, '1970-01-01'))) >= 30 THEN E.alma_id ELSE NULL END) AS red_dots,
                    COUNT(DISTINCT CASE WHEN E.estatus_acompanamiento_id > 0 AND DATEDIFF(CURDATE(), GREATEST(IFNULL(E.fecha_ultimo_contacto, '1970-01-01'), IFNULL(E.fecha_ultimo_estatus_acompanamiento, '1970-01-01'))) BETWEEN 16 AND 29 THEN E.alma_id ELSE NULL END) AS yellow_dots,
                    COUNT(DISTINCT CASE WHEN E.estatus_acompanamiento_id > 0 AND DATEDIFF(CURDATE(), GREATEST(IFNULL(E.fecha_ultimo_contacto, '1970-01-01'), IFNULL(E.fecha_ultimo_estatus_acompanamiento, '1970-01-01'))) <= 15 THEN E.alma_id ELSE NULL END) AS green_dots
                ";
                    $join_table = "ETAPA_ACOMPANAMIENTO";
                    $join_obrero_field = "cedula_acompanante";
                    $join_condition = "AND E.estatus_acompanamiento_id NOT IN (5, 6)";
                    break;
                case 'Formación':
                case 'Formacion': // Aceptar sin tilde
                    $coordinador_id_field = 'coordinador_formacion_id';
                    $enlace_id_field = 'enlace_formacion_id';
                    $enlace_rol_filter = 'Enlace Formación';
                    $select_clause = "
                    COUNT(DISTINCT CASE WHEN E.estatus_formacion_id IS NULL OR E.estatus_formacion_id = 0 THEN E.alma_id ELSE NULL END) AS blue_dots,
                    COUNT(DISTINCT CASE WHEN E.estatus_formacion_id > 0 AND DATEDIFF(CURDATE(), GREATEST(IFNULL(E.fecha_ultimo_contacto, '1970-01-01'), IFNULL(E.fecha_ultimo_estatus_formacion, '1970-01-01'))) >= 30 THEN E.alma_id ELSE NULL END) AS red_dots,
                    COUNT(DISTINCT CASE WHEN E.estatus_formacion_id > 0 AND DATEDIFF(CURDATE(), GREATEST(IFNULL(E.fecha_ultimo_contacto, '1970-01-01'), IFNULL(E.fecha_ultimo_estatus_formacion, '1970-01-01'))) BETWEEN 16 AND 29 THEN E.alma_id ELSE NULL END) AS yellow_dots,
                    COUNT(DISTINCT CASE WHEN E.estatus_formacion_id > 0 AND DATEDIFF(CURDATE(), GREATEST(IFNULL(E.fecha_ultimo_contacto, '1970-01-01'), IFNULL(E.fecha_ultimo_estatus_formacion, '1970-01-01'))) <= 15 THEN E.alma_id ELSE NULL END) AS green_dots
                ";
                    $join_table = "ETAPA_FORMACION";
                    $join_obrero_field = "cedula_mentor";
                    $join_condition = "AND E.estatus_formacion_id NOT IN (4, 6)"; // Excluye 'Rescate' y 'Desistió'
                    break;
                default:
                    http_response_code(400);
                    echo json_encode(["error" => "Etapa no válida."]);
                    $conn->close();
                    exit();
            }

            $sql = "
            SELECT
                U.id,
                COALESCE(NULLIF(U.nombre_real, ''), U.nombre_usuario) as nombre_display,
                U.nombre_usuario, -- Mantenido por si se necesita
                U.rol,
                $select_clause
            FROM
                USUARIOS U
            JOIN
                (OBREROS O 
                 INNER JOIN TERRITORIOS T ON O.territorio_id = T.id_territorio
                ) ON U.id = T.$enlace_id_field AND O.cedula != '0'
            LEFT JOIN
                $join_table E ON O.cedula = E.$join_obrero_field $join_condition
            WHERE
                O.$coordinador_id_field = '$coordinador_id' 
                AND U.rol = '$enlace_rol_filter'
                AND U.nombre_usuario != 'Por asignar'
            GROUP BY
                U.id, nombre_display, U.nombre_usuario, U.rol
            ORDER BY
                CASE 
                    WHEN U.nombre_usuario = 'Sin enlace' THEN 1
                    ELSE 0
                END,
                U.nombre_usuario ASC;
        ";
            error_log("SQL for get_enlaces: " . $sql);
            $result = $conn->query($sql);
            if ($result === false) {
                error_log("SQL Error in get_enlaces: " . $conn->error);
                http_response_code(500);
                echo json_encode(["error" => "Error en la consulta SQL para enlaces: " . $conn->error]);
                $conn->close();
                exit();
            }
            if ($result->num_rows > 0) {
                while ($row = $result->fetch_assoc()) {
                    $output[] = $row;
                }
                error_log("Result for get_enlaces (" . $result->num_rows . " rows): " . json_encode($output));
            } else {
                error_log("No results for get_enlaces");
            }
            break;

        case 'get_obreros':
            if (!isset($_GET['usuario_id']) || !isset($_GET['etapa'])) {
                http_response_code(400);
                $output = ["error" => "Parámetros usuario_id y etapa son requeridos."];
                break;
            }
            $usuario_id = $conn->real_escape_string($_GET['usuario_id']);
            $etapa = $conn->real_escape_string($_GET['etapa']);

            $enlace_id_field = '';
            switch ($etapa) {
                case 'Alcance':
                    $enlace_id_field = 'enlace_alcance_id';
                    break;
                case 'Acompañamiento':
                    $enlace_id_field = 'enlace_acompanamiento_id';
                    break;
                case 'Formación':
                    $enlace_id_field = 'enlace_formacion_id';
                    break;
                default:
                    http_response_code(400);
                    echo json_encode(["error" => "Etapa no válida."]);
                    $conn->close();
                    exit();
            }

            $sql = "SELECT
                    O.cedula,
                    CONCAT(SUBSTRING_INDEX(AL.nombre, ' ', 1), IF(LOCATE(' ', AL.nombre) > 0, CONCAT(' ', SUBSTR(TRIM(SUBSTR(AL.nombre, LOCATE(' ', AL.nombre) + 1)), 1, 1)), ''), ' ', IF(LENGTH(SUBSTRING_INDEX(AL.apellido, ' ', 1)) <= 3, SUBSTRING_INDEX(AL.apellido, ' ', 2), SUBSTRING_INDEX(AL.apellido, ' ', 1))) AS nombre_completo,
                    'Obrero' AS rol,
                    COUNT(DISTINCT CASE WHEN A.estatus_alcance_id = 0 THEN A.alma_id ELSE NULL END) AS blue_dots,
                    COUNT(DISTINCT CASE WHEN A.estatus_alcance_id != 0 AND DATEDIFF(CURDATE(), A.most_recent_date) >= 30 THEN A.alma_id ELSE NULL END) AS red_dots,
                    COUNT(DISTINCT CASE WHEN A.estatus_alcance_id != 0 AND DATEDIFF(CURDATE(), A.most_recent_date) BETWEEN 16 AND 29 THEN A.alma_id ELSE NULL END) AS yellow_dots,
                    COUNT(DISTINCT CASE WHEN A.estatus_alcance_id != 0 AND DATEDIFF(CURDATE(), A.most_recent_date) <= 15 THEN A.alma_id ELSE NULL END) AS green_dots
                FROM
                    OBREROS O
                INNER JOIN TERRITORIOS T ON O.territorio_id = T.id_territorio
                JOIN ALMAS AL ON O.cedula = AL.cedula
                LEFT JOIN
                    (
                        SELECT
                            alma_id,
                            cedula_hacedor AS obrero_cedula,
                            GREATEST(IFNULL(fecha_ultimo_contacto, '1970-01-01'), IFNULL(fecha_ultimo_estatus_alcance, '1970-01-01')) AS most_recent_date,
                            estatus_alcance_id
                        FROM ETAPA_ALCANCE
                        WHERE '$etapa' = 'Alcance' AND estatus_alcance_id NOT IN (4, 5)

                        UNION ALL

                        SELECT
                            alma_id,
                            cedula_acompanante AS obrero_cedula,
                            GREATEST(IFNULL(fecha_ultimo_contacto, '1970-01-01'), IFNULL(fecha_ultimo_estatus_acompanamiento, '1970-01-01')) AS most_recent_date,
                            99 AS estatus_alcance_id
                        FROM ETAPA_ACOMPANAMIENTO
                        WHERE '$etapa' = 'Acompañamiento' AND estatus_acompanamiento_id NOT IN (5, 6)

                        UNION ALL

                        SELECT
                            alma_id,
                            cedula_mentor AS obrero_cedula,
                            GREATEST(IFNULL(fecha_ultimo_contacto, '1970-01-01'), IFNULL(fecha_ultimo_estatus_formacion, '1970-01-01')) AS most_recent_date,
                            (CASE WHEN estatus_formacion_id IS NULL OR estatus_formacion_id = 0 THEN 0 ELSE 99 END) as estatus_alcance_id
                        FROM ETAPA_FORMACION
                        WHERE '$etapa' = 'Formación' AND estatus_formacion_id NOT IN (4, 6) -- Excluye 'Rescate' y 'Desistió'
                    ) AS A ON O.cedula = A.obrero_cedula
                WHERE
                    T.$enlace_id_field = '$usuario_id'
                    AND O.nombre_completo != 'Por asignar'
                    AND O.cedula != '0'
                GROUP BY
                    O.cedula, nombre_completo
                ORDER BY
                    nombre_completo ASC;";
            error_log("SQL for get_obreros: " . $sql);
            $result = $conn->query($sql);
            if ($result === false) {
                error_log("SQL Error in get_obreros: " . $conn->error);
                http_response_code(500);
                echo json_encode(["error" => "Error en la consulta SQL para obreros: " . $conn->error]);
                $conn->close();
                exit();
            }
            if ($result->num_rows > 0) {
                while ($row = $result->fetch_assoc()) {
                    $output[] = $row;
                }
            }
            break;

        case 'get_almas':
            if (!isset($_GET['obrero_cedula']) || !isset($_GET['etapa'])) {
                http_response_code(400);
                $output = ["error" => "Parámetros obrero_cedula y etapa son requeridos."];
                break;
            }
            $obrero_cedula = $_GET['obrero_cedula'];
            $etapa = $_GET['etapa'];
            $sql = "";
            $params = [$obrero_cedula];

            switch ($etapa) {
                case 'Alcance':
                    $sql = "SELECT 
                            ea.alma_id,
                            a.nombre,
                            a.apellido,
                            a.telefono,
                            ea.necesidad_inmediata,
                            ea.fecha_ultimo_contacto,
                            ea.fecha_ultimo_estatus_alcance AS fecha_estatus,
                            ea.estatus_alcance_id,
                            esa.estatus as estatus_nombre,
                            ea.observaciones_alcance,
                            ea.fecha_ingreso_alcance,
                            vla.nombre as via_llegada_alcance
                        FROM ETAPA_ALCANCE ea
                        JOIN ALMAS a ON ea.alma_id = a.alma_id
                        LEFT JOIN ESTATUS_DE_ALCANCE esa ON ea.estatus_alcance_id = esa.id
                        LEFT JOIN VIA_LLEGADA_ALCANCE vla ON ea.via_llegada_alcance_id = vla.id
                        WHERE ea.cedula_hacedor = ? AND ea.estatus_alcance_id NOT IN (4, 5)
                        ORDER BY a.nombre ASC, a.apellido ASC";
                    break;
                case 'Acompañamiento':
                    $sql = "SELECT 
                            ea.alma_id,
                            a.nombre,
                            a.apellido,
                            a.telefono,
                            ea.fecha_ultimo_contacto,
                            ea.fecha_ultimo_estatus_acompanamiento AS fecha_estatus,
                            ea.estatus_acompanamiento_id,
                            esa.estatus as estatus_nombre,
                            ea.observaciones_acompanamiento,
                            ea.fecha_ingreso_acompanamiento,
                            vla.nombre as via_llegada_acompanamiento
                        FROM ETAPA_ACOMPANAMIENTO ea
                        JOIN ALMAS a ON ea.alma_id = a.alma_id
                        LEFT JOIN ESTATUS_DE_ACOMPANAMIENTO esa ON ea.estatus_acompanamiento_id = esa.id
                        LEFT JOIN VIA_LLEGADA_ACOMPANAMIENTO vla ON ea.via_llegada_acompanamiento_id = vla.id
                        WHERE ea.cedula_acompanante = ? AND ea.estatus_acompanamiento_id NOT IN (5, 6)
                        ORDER BY a.nombre ASC, a.apellido ASC";
                    break;
                case 'Formación':
                    $sql = "SELECT 
                            ef.alma_id,
                            a.nombre,
                            a.apellido,
                            a.telefono,
                            ef.fecha_ultimo_contacto,
                            ef.fecha_ultimo_estatus_formacion AS fecha_estatus,
                            ef.estatus_formacion_id,
                            esf.estatus as estatus_nombre,
                            ef.observaciones_formacion,
                            ef.fecha_ingreso_formacion,
                            vlf.nombre as via_llegada_formacion
                        FROM ETAPA_FORMACION ef
                        JOIN ALMAS a ON ef.alma_id = a.alma_id
                        LEFT JOIN ESTATUS_DE_FORMACION esf ON ef.estatus_formacion_id = esf.id
                        LEFT JOIN VIA_LLEGADA_FORMACION vlf ON ef.via_llegada_formacion_id = vlf.id
                        WHERE ef.cedula_mentor = ? AND ef.estatus_formacion_id NOT IN (4, 6) -- Excluye 'Rescate' y 'Desistió'
                        ORDER BY a.nombre ASC, a.apellido ASC";
                    break;
            }

            if ($sql !== "") {
                $stmt = execute_query($conn, $sql, $params);
                $result = $stmt->get_result();
                if ($result->num_rows > 0) {
                    while ($row = $result->fetch_assoc()) {
                        $row['etapa'] = $etapa;
                        $output[] = $row;
                    }
                }
            }
            break;

        case 'get_enlaces_encuentristas':
            $sql = "
            SELECT
                U.id,
                COALESCE(NULLIF(U.nombre_real, ''), U.nombre_usuario) as nombre_display,
                U.nombre_usuario,
                U.rol,
                COALESCE(SUM(CASE WHEN DATEDIFF(CURDATE(), GREATEST(IFNULL(EAc.fecha_ultimo_contacto, '1970-01-01'), IFNULL(EAc.fecha_ultimo_estatus_acompanamiento, '1970-01-01'))) <= 15 THEN 1 ELSE 0 END), 0) AS green_dots,
                COALESCE(SUM(CASE WHEN DATEDIFF(CURDATE(), GREATEST(IFNULL(EAc.fecha_ultimo_contacto, '1970-01-01'), IFNULL(EAc.fecha_ultimo_estatus_acompanamiento, '1970-01-01'))) BETWEEN 16 AND 29 THEN 1 ELSE 0 END), 0) AS yellow_dots,
                COALESCE(SUM(CASE WHEN DATEDIFF(CURDATE(), GREATEST(IFNULL(EAc.fecha_ultimo_contacto, '1970-01-01'), IFNULL(EAc.fecha_ultimo_estatus_acompanamiento, '1970-01-01'))) >= 30 THEN 1 ELSE 0 END), 0) AS red_dots,
                0 AS blue_dots
            FROM
                USUARIOS U
            JOIN
                (OBREROS O 
                 INNER JOIN TERRITORIOS T ON O.territorio_id = T.id_territorio
                ) ON U.id = T.enlace_acompanamiento_id AND O.cedula != '0'
            JOIN
                ETAPA_ACOMPANAMIENTO EAc ON O.cedula = EAc.cedula_acompanante
            WHERE
                U.rol = 'Enlace Acompañamiento'
                AND EAc.estatus_acompanamiento_id IN (2, 3, 4) -- 2:En acompañamiento, 3:Pre-encuentrista, 4:Encuentrista
            GROUP BY
                U.id, nombre_display, U.nombre_usuario, U.rol
            HAVING 
                COUNT(EAc.alma_id) > 0
            ORDER BY
                nombre_display ASC;
        ";
            error_log("SQL for get_enlaces_encuentristas: " . $sql);
            $result = $conn->query($sql);
            if ($result === false) {
                error_log("SQL Error in get_enlaces_encuentristas: " . $conn->error);
                http_response_code(500);
                echo json_encode(["error" => "Error en la consulta SQL para enlaces de encuentristas: " . $conn->error]);
            } else {
                while ($row = $result->fetch_assoc()) {
                    $output[] = $row;
                }
            }
            break;

        case 'get_obreros_encuentristas':
            if (!isset($_GET['enlace_id'])) {
                http_response_code(400);
                $output = ["error" => "Parámetro enlace_id es requerido."];
                break;
            }
            $enlace_id = $conn->real_escape_string($_GET['enlace_id']);
            $sql = "
            SELECT
                O.cedula,
                O.nombre_completo,
                'Obrero' AS rol,
                COALESCE(SUM(CASE WHEN DATEDIFF(CURDATE(), GREATEST(IFNULL(EAc.fecha_ultimo_contacto, '1970-01-01'), IFNULL(EAc.fecha_ultimo_estatus_acompanamiento, '1970-01-01'))) <= 15 THEN 1 ELSE 0 END), 0) AS green_dots,
                COALESCE(SUM(CASE WHEN DATEDIFF(CURDATE(), GREATEST(IFNULL(EAc.fecha_ultimo_contacto, '1970-01-01'), IFNULL(EAc.fecha_ultimo_estatus_acompanamiento, '1970-01-01'))) BETWEEN 16 AND 29 THEN 1 ELSE 0 END), 0) AS yellow_dots,
                COALESCE(SUM(CASE WHEN DATEDIFF(CURDATE(), GREATEST(IFNULL(EAc.fecha_ultimo_contacto, '1970-01-01'), IFNULL(EAc.fecha_ultimo_estatus_acompanamiento, '1970-01-01'))) >= 30 THEN 1 ELSE 0 END), 0) AS red_dots,
                0 AS blue_dots
            FROM
                OBREROS O
            INNER JOIN
                TERRITORIOS T ON O.territorio_id = T.id_territorio
            JOIN
                ETAPA_ACOMPANAMIENTO EAc ON O.cedula = EAc.cedula_acompanante
            WHERE
                T.enlace_acompanamiento_id = '$enlace_id'
                AND O.cedula != '0'
                AND EAc.estatus_acompanamiento_id IN (2, 3, 4) -- 2:En acompañamiento, 3:Pre-encuentrista, 4:Encuentrista
            GROUP BY
                O.cedula, O.nombre_completo
            HAVING 
                COUNT(EAc.alma_id) > 0
            ORDER BY
                O.nombre_completo ASC;
        ";
            error_log("SQL for get_obreros_encuentristas: " . $sql);
            $result = $conn->query($sql);
            if ($result === false) {
                error_log("SQL Error in get_obreros_encuentristas: " . $conn->error);
                http_response_code(500);
                echo json_encode(["error" => "Error en la consulta SQL para obreros de encuentristas: " . $conn->error]);
            } else {
                while ($row = $result->fetch_assoc()) {
                    $output[] = $row;
                }
            }
            break;

        case 'get_almas_encuentristas':
            if (!isset($_GET['obrero_cedula'])) {
                http_response_code(400);
                $output = ["error" => "Parámetro obrero_cedula es requerido."];
                break;
            }
            $obrero_cedula = $conn->real_escape_string($_GET['obrero_cedula']);
            $sql = "SELECT 
                    ea.alma_id,
                    a.nombre,
                    a.apellido,
                    a.telefono,
                    ea.fecha_ultimo_contacto,
                    ea.fecha_ultimo_estatus_acompanamiento AS fecha_estatus,
                    ea.estatus_acompanamiento_id,
                    esa.estatus as estatus_nombre,
                    ea.observaciones_acompanamiento,
                    ea.fecha_ingreso_acompanamiento,
                    vla.nombre as via_llegada_acompanamiento
                FROM ETAPA_ACOMPANAMIENTO ea
                JOIN ALMAS a ON ea.alma_id = a.alma_id
                LEFT JOIN ESTATUS_DE_ACOMPANAMIENTO esa ON ea.estatus_acompanamiento_id = esa.id
                LEFT JOIN VIA_LLEGADA_ACOMPANAMIENTO vla ON ea.via_llegada_acompanamiento_id = vla.id
                WHERE ea.cedula_acompanante = '$obrero_cedula' AND ea.estatus_acompanamiento_id IN (2, 3, 4)
                ORDER BY a.nombre ASC, a.apellido ASC";

            $result = $conn->query($sql);
            while ($row = $result->fetch_assoc()) {
                $output[] = $row;
            }
            break;

        case 'get_alma_details':
            if (!isset($_GET['alma_id']) || !isset($_GET['etapa'])) {
                http_response_code(400);
                $output = ["error" => "Parámetros alma_id y etapa son requeridos."];
                break;
            }
            $alma_id = $conn->real_escape_string($_GET['alma_id']);
            $etapa = $conn->real_escape_string($_GET['etapa']);
            $sql = "";

            switch ($etapa) {
                case 'Alcance':
                    $sql = "SELECT a.*, 
                               ea.fecha_ultimo_contacto, 
                               s.estatus AS estatus_nombre, 
                               ea.fecha_ultimo_estatus_alcance AS fecha_estatus,
                               ea.fecha_ingreso_alcance,
                               vla.nombre as via_llegada_alcance,
                               ea.observaciones_alcance
                        FROM ALMAS a
                        LEFT JOIN ETAPA_ALCANCE ea ON a.alma_id = ea.alma_id
                        LEFT JOIN ESTATUS_DE_ALCANCE s ON ea.estatus_alcance_id = s.id
                        LEFT JOIN VIA_LLEGADA_ALCANCE vla ON ea.via_llegada_alcance_id = vla.id
                        WHERE a.alma_id = '$alma_id'";
                    break;
                case 'Acompañamiento':
                    $sql = "SELECT a.*, 
                               ea.fecha_ultimo_contacto, 
                               s.estatus AS estatus_nombre, 
                               ea.fecha_ultimo_estatus_acompanamiento AS fecha_estatus,
                               ea.fecha_ingreso_acompanamiento,
                               vla.nombre as via_llegada_acompanamiento,
                               ea.observaciones_acompanamiento
                        FROM ALMAS a
                        LEFT JOIN ETAPA_ACOMPANAMIENTO ea ON a.alma_id = ea.alma_id
                        LEFT JOIN ESTATUS_DE_ACOMPANAMIENTO s ON ea.estatus_acompanamiento_id = s.id
                        LEFT JOIN VIA_LLEGADA_ACOMPANAMIENTO vla ON ea.via_llegada_acompanamiento_id = vla.id
                        WHERE a.alma_id = '$alma_id'";
                    break;
                case 'Formación':
                    $sql = "SELECT a.*, 
                               ef.fecha_ultimo_estatus_formacion AS fecha_ultimo_contacto, 
                               s.estatus AS estatus_nombre, 
                               ef.fecha_ultimo_estatus_formacion AS fecha_estatus,
                               ef.fecha_ingreso_formacion,
                               vlf.nombre as via_llegada_formacion,
                               ef.observaciones_formacion
                        FROM ALMAS a
                        LEFT JOIN ETAPA_FORMACION ef ON a.alma_id = ef.alma_id
                        LEFT JOIN ESTATUS_DE_FORMACION s ON ef.estatus_formacion_id = s.id
                        LEFT JOIN VIA_LLEGADA_FORMACION vlf ON ef.via_llegada_formacion_id = vlf.id
                        WHERE a.alma_id = '$alma_id'";
                    break;
            }

            if ($sql) {
                $result = $conn->query($sql);
                if ($result->num_rows > 0) {
                    $output = $result->fetch_assoc();
                }
            }
            break;

        case 'get_statuses':
            $output = ['status' => 'error', 'message' => 'Invalid stage'];
            if (isset($_GET['etapa'])) {
                $etapa = $_GET['etapa'];
                $sql = "";
                switch ($etapa) {
                    case 'Alcance':
                        $sql = "SELECT id, estatus FROM ESTATUS_DE_ALCANCE";
                        break;
                    case 'Acompañamiento':
                        $sql = "SELECT id, estatus FROM ESTATUS_DE_ACOMPANAMIENTO";
                        break;
                    case 'Formación':
                        $sql = "SELECT id, estatus FROM ESTATUS_DE_FORMACION";
                        break;
                }
                if ($sql) {
                    $result = $conn->query($sql);
                    if ($result->num_rows > 0) {
                        $statuses = [];
                        while ($row = $result->fetch_assoc()) {
                            $statuses[] = $row;
                        }
                        $output = ['status' => 'success', 'data' => $statuses];
                    } else {
                        $output = ['status' => 'success', 'data' => []];
                    }
                }
            } else {
                // Return all statuses if no specific etapa is requested
                $output = [
                    'status' => 'success',
                    'data' => [
                        'Alcance' => [],
                        'Acompañamiento' => [],
                        'Formación' => []
                    ]
                ];
                $sql_alcance = "SELECT id, estatus FROM ESTATUS_DE_ALCANCE";
                $result_alcance = $conn->query($sql_alcance);
                if ($result_alcance->num_rows > 0) {
                    while ($row = $result_alcance->fetch_assoc()) {
                        $output['data']['Alcance'][] = $row;
                    }
                }
                $sql_acompanamiento = "SELECT id, estatus FROM ESTATUS_DE_ACOMPANAMIENTO";
                $result_acompanamiento = $conn->query($sql_acompanamiento);
                if ($result_acompanamiento->num_rows > 0) {
                    while ($row = $result_acompanamiento->fetch_assoc()) {
                        $output['data']['Acompañamiento'][] = $row;
                    }
                }
                $sql_formacion = "SELECT id, estatus FROM ESTATUS_DE_FORMACION";
                $result_formacion = $conn->query($sql_formacion);
                if ($result_formacion->num_rows > 0) {
                    while ($row = $result_formacion->fetch_assoc()) {
                        $output['data']['Formación'][] = $row;
                    }
                }
            }
            break;

        default:
            http_response_code(400);
            $output = ["error" => "Acción no válida"];
            break;
    }
} catch (Exception $e) {
    http_response_code(500);
    error_log("Caught exception in get_informe.php: " . $e->getMessage());
    echo json_encode(["error" => "Error interno del servidor: " . $e->getMessage()]);
    $conn->close();
    exit();
}

error_log("get_informe.php: Final output before json_encode: " . json_encode($output));
echo json_encode($output);
$conn->close();
