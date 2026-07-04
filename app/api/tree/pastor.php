<?php
ini_set('session.cookie_path', '/');
session_start();

require_once '../../../includes/db_connection.php';
require_once 'helpers.php';
require_once '../auth/auth_helpers.php';

header('Content-Type: application/json');
ini_set('display_errors', 0); // Desactivar mostrar errores en producción
error_reporting(E_ALL); // Reportar todos los errores
ini_set('log_errors', 1); // Activar log de errores
ini_set('error_log', __DIR__ . '/php_error.log'); // Usar ruta completa para logs

if ($conn->connect_error) {
    error_log("DB Connection Error: " . $conn->connect_error);
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Error interno del servidor [Code: DBConnect]']);
    exit;
}

// La función execute_query ahora se encuentra centralizada en /includes/db_connection.php

$action = $_GET['action'] ?? '';

try {
    switch ($action) {
        case 'login':
            require_once 'login.php';
            break;
        case 'check_session':
            checkSession($conn);
            break;
        case 'get_data':
            getData($conn);
            break;
        default:
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Acción no válida.']);
            exit;
    }
} catch (Exception $e) {
    error_log("General Error (Action: {$action}): " . $e->getMessage() . " in " . $e->getFile() . " on line " . $e->getLine());
    $httpCode = 500;
    // Ajustar código HTTP si es un error específico
    if (strpos($e->getMessage(), 'No autorizado') !== false || strpos($e->getMessage(), 'Acceso no permitido') !== false) {
        $httpCode = 401; // Unauthorized
    } elseif (strpos($e->getMessage(), 'inválido') !== false) {
        $httpCode = 400; // Bad Request
    }
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}

function checkSession($conn = null)
{
    // Verifica si existe la variable de sesión clave 'user_rol'
    if (isset($_SESSION['user_rol'])) {
        $territorio_id = null;
        $territorio_nombre = null;

        if (isset($_SESSION['user_cedula']) && $_SESSION['user_cedula'] && $conn) {
            $stmt = execute_query($conn, "SELECT id_territorio, territorio FROM TERRITORIOS WHERE mayordomo_id = ?", [$_SESSION['user_cedula']]);
            $res_t = $stmt->get_result();
            $row_t = $res_t->fetch_assoc();
            if ($row_t) {
                $territorio_id = (int) $row_t['id_territorio'];
                $territorio_nombre = $row_t['territorio'];
            }
        }

        if (!$territorio_id && isset($_SESSION['user_id']) && $_SESSION['user_id'] && $conn) {
            $uid = $_SESSION['user_id'];
            $stmt = execute_query($conn, "SELECT id_territorio, territorio FROM TERRITORIOS WHERE enlace_alcance_id = ? OR enlace_acompanamiento_id = ? OR enlace_formacion_id = ?", [$uid, $uid, $uid]);
            $res_t = $stmt->get_result();
            $row_t = $res_t->fetch_assoc();
            if ($row_t) {
                $territorio_id = (int) $row_t['id_territorio'];
                $territorio_nombre = $row_t['territorio'];
            }
        }

        $impersonation = getImpersonationData($conn, $_SESSION['user_id'] ?? null, $_SESSION['user_roles_raw'] ?? [$_SESSION['user_rol']]);

        $user_data = [
            'id' => $_SESSION['user_id'] ?? null,
            'nombre' => $_SESSION['user_nombre'] ?? '',
            'rol' => $_SESSION['user_rol'] ?? '',
            'roles_raw' => $_SESSION['user_roles_raw'] ?? [],
            'rol_secundario' => $_SESSION['user_rol_secundario'] ?? null,
            'cedula' => $_SESSION['user_cedula'] ?? null,
            'territorio_id' => $territorio_id,
            'territorio_nombre' => $territorio_nombre,
            'es_reforma' => $_SESSION['es_reforma'] ?? 0,
            'es_kids' => $_SESSION['es_kids'] ?? 0
        ];

        echo json_encode([
            'loggedIn' => true,
            'user' => array_merge($user_data, $impersonation)
        ]);
    } else {
        // Si no existe 'user_rol', la sesión no es válida
        echo json_encode(['loggedIn' => false]);
    }
    exit;
}

function getData($conn)
{
    // COMPATIBILIDAD: Si viene del Desktop, 'role' puede estar seteado pero 'user_rol' no.
    if (!isset($_SESSION['user_rol']) && isset($_SESSION['role'])) {
        $_SESSION['user_rol'] = $_SESSION['role'];
    }

    // Verifica si hay una sesión activa por el rol
    if (!isset($_SESSION['user_rol'])) {
        error_log("get_tree_pastor.php: 401 Unauthorized. Session ID: " . session_id() . ". Session vars: " . print_r($_SESSION, true));
        throw new Exception('No autorizado.');
    }

    // Obtiene parámetros de la URL
    $level = $_GET['level'] ?? ''; // Nivel jerárquico solicitado (pastor, coordinador, enlace, obrero)
    $etapa = $_GET['etapa'] ?? 'alcance'; // Etapa actual (alcance, acompanamiento, formacion)
    $coordinador_id = filter_input(INPUT_GET, 'coordinador_id', FILTER_VALIDATE_INT);
    $enlace_id = filter_input(INPUT_GET, 'enlace_id', FILTER_VALIDATE_INT);
    // El coordinador_id ya se obtiene arriba, lo usaremos en el 'case' de enlace.
    $obrero_cedula_param = filter_input(INPUT_GET, 'obrero_id', FILTER_VALIDATE_INT); // Cédula del obrero si se navega
    $reforma_filter = $_GET['reforma_filter'] ?? null;

    $data = []; // Array para almacenar los resultados
    $currentUserRol = $_SESSION['user_rol']; // Rol del usuario logueado
    $currentUserRolesRaw = $_SESSION['user_roles_raw'] ?? []; // Get all roles
    $currentUserId = $_SESSION['user_id'] ?? null; // ID del usuario logueado (null si es Obrero)
    $currentUserCedula = $_SESSION['user_cedula'] ?? null; // Cédula del usuario logueado (null si no es Obrero)
    $currentUserNombre = $_SESSION['user_nombre'] ?? '';
    $userFirstName = !empty($currentUserNombre) ? explode(' ', trim($currentUserNombre))[0] : '';
    
    // --- AUTODETECCIÓN DE ETAPA PARA ENLACES ---
    // Si el usuario es SOLO enlace de una etapa, y la etapa pedida es 'alcance' (defecto),
    // verificamos si tiene datos en su etapa real para evitar que vea 0 personas al entrar.
    if (stripos($currentUserRol, 'Enlace') !== false && $etapa === 'alcance' && stripos($currentUserRol, 'Alcance') === false) {
        if (stripos($currentUserRol, 'Acompañamiento') !== false) $etapa = 'acompanamiento';
        else if (stripos($currentUserRol, 'Formación') !== false) $etapa = 'formacion';
    }



    // Check if Mayordomo Reforma (Territory ID 1)
    $isMayordomoReforma = false;
    if ($currentUserRol === 'Mayordomo' && $currentUserCedula) {
        $stmt = execute_query($conn, "SELECT id_territorio FROM TERRITORIOS WHERE mayordomo_id = ?", [$currentUserCedula]);
        $res = $stmt->get_result();
        $row = $res->fetch_row();
        if ($row && $row[0] == 1)
            $isMayordomoReforma = true;
    }

    // --- START REFORMA CONTEXT DETECTION ---
    $isReformaContextForCounts = false;
    $reformaFilterForCounts = false;

    // 1. Detección por Variables de Sesión (Más robusta por BD)
    if (!empty($_SESSION['es_kids'])) {
        $isReformaContextForCounts = true;
        $reformaFilterForCounts = [1];
    } elseif (!empty($_SESSION['es_reforma'])) {
        $isReformaContextForCounts = true;
        $reformaFilterForCounts = [2, 3, 4];
    }

    // 2. Detección por Roles (Backup por si falla la sesión)
    if (!$isReformaContextForCounts) {
        foreach ($currentUserRolesRaw as $role) {
            if ($role && (stripos($role, 'Reforma') !== false && (stripos($role, 'Coordinador') !== false || stripos($role, 'Enlace') !== false))) {
                $isReformaContextForCounts = true;
                $reformaFilterForCounts = (stripos($role, 'Kids') !== false) ? [1] : [2, 3, 4];
                break;
            }
        }
        // Fallback if not in roles_raw but in main rol
        if (!$isReformaContextForCounts && $currentUserRol && stripos($currentUserRol, 'Reforma') !== false && (stripos($currentUserRol, 'Coordinador') !== false || stripos($currentUserRol, 'Enlace') !== false)) {
            $isReformaContextForCounts = true;
            $reformaFilterForCounts = (stripos($currentUserRol, 'Kids') !== false) ? [1] : [2, 3, 4];
        }
    }
    // --- END REFORMA CONTEXT DETECTION ---

    switch ($level) {
        case 'reforma_root': // NUEVO NIVEL: Vista raíz para Coordinador Reforma
            // --- FIX: Definir isReformaCoord basado en la sesión actual ---
            $isReformaCoord = false;
            $reformaFilter = [2, 3, 4]; // Default Reforma

            // Si el rol principal tiene 'Reforma', es acceso directo
            if (strpos($currentUserRol, 'Reforma') !== false) {
                $isReformaCoord = true;
                if (strpos($currentUserRol, 'Kids') !== false)
                    $reformaFilter = [1];
            }

            // Si es Pastor/Admin, se le permite acceso total por defecto
            if (in_array($currentUserRol, ['Pastor', 'Pastora', 'Admin'])) {
                $isReformaCoord = true;
            }

            // Verificar en roles secundarios/terciarios
            if (!$isReformaCoord && isset($_SESSION['user_roles_raw'])) {
                foreach ($_SESSION['user_roles_raw'] as $r) {
                    if ($r && strpos($r, 'Reforma') !== false) {
                        $isReformaCoord = true;
                        if (strpos($r, 'Kids') !== false)
                            $reformaFilter = [1];
                        break;
                    }
                }
            }
            // ------------------------------------------------------------

            // DETERMINAR SI ES VISTA GLOBAL O FILTRADA POR TERRITORIO
            $territorio_id = isset($_GET['territorio_id']) && $_GET['territorio_id'] !== '' ? intval($_GET['territorio_id']) : null;
            $isTerritoryView = $territorio_id !== null;

            // PERMITIR ACCESO A PASTOR/ADMIN SI VIENE CON UN ID ESPECÍFICO
            $targetCoordId = $currentUserId;
            if (in_array($currentUserRol, ['Pastor', 'Pastora', 'Admin']) && isset($_GET['coordinador_id'])) {
                $isReformaCoord = true;
                $targetCoordId = $_GET['coordinador_id'];

                // Determinar filtro basado en el coordinador objetivo
                $stmtRole = execute_query($conn, "SELECT rol, rol_secundario, rol_terciario FROM USUARIOS WHERE id = ?", [$targetCoordId]);
                $uRoles = $stmtRole->get_result()->fetch_assoc();
                if ($uRoles) {
                    $allRolesStr = implode(' ', [$uRoles['rol'], $uRoles['rol_secundario'], $uRoles['rol_terciario']]);
                    if (stripos($allRolesStr, 'Kids') !== false)
                        $reformaFilter = [1];
                }
            }

            // PERMITIR ACCESO FORZADO (Desde Dashboard con Switch)
            if (isset($_GET['force_reforma_view'])) {
                $isReformaCoord = true;
                $reformaFilter = [2, 3, 4]; // Default Reforma
                // Intentar obtener un ID de coordinador real para contexto, o usar el actual
                $stmtCR = execute_query($conn, "SELECT id FROM USUARIOS WHERE rol LIKE '%Coordinador%Reforma%' LIMIT 1");
                if ($rowCR = $stmtCR->get_result()->fetch_assoc()) {
                    $targetCoordId = $rowCR['id'];
                }
            }

            if (!$isReformaCoord)
                throw new Exception('Acceso no permitido.');

            $subtextLabel = ($reformaFilter === [1]) ? 'Reforma Kids' : 'Reforma';

            // Obtener nombres reales de los coordinadores para mostrar en las carpetas
            $coord_names = [];

            // --- PARCHE: Usurpar nombres con los Enlaces del Territorio (Reforma/Kids) ---
            // DETERMINAR ID BASE PARA LOS NOMBRES (Reforma = 1, Kids = 8)
            $baseTerritoryIdForNames = ($subtextLabel === 'Reforma Kids') ? 8 : 1;

            if ($baseTerritoryIdForNames) {
                // Buscar los nombres e IDs de los enlaces asignados a este territorio específico
                $sql_enlaces_terr = "SELECT 
                    t.enlace_alcance_id, t.enlace_acompanamiento_id, t.enlace_formacion_id,
                    (SELECT COALESCE(NULLIF(TRIM(CONCAT(SUBSTRING_INDEX(a.nombre, ' ', 1), IF(LOCATE(' ', a.nombre) > 0, CONCAT(' ', SUBSTR(TRIM(SUBSTR(a.nombre, LOCATE(' ', a.nombre) + 1)), 1, 1)), ''), ' ', IF(LENGTH(SUBSTRING_INDEX(a.apellido, ' ', 1)) <= 3, SUBSTRING_INDEX(a.apellido, ' ', 2), SUBSTRING_INDEX(a.apellido, ' ', 1)))), ''), u.nombre_usuario) FROM USUARIOS u LEFT JOIN ALMAS a ON u.cedula = a.cedula WHERE u.id = t.enlace_alcance_id) as nombre_alcance,
                    (SELECT COALESCE(NULLIF(TRIM(CONCAT(SUBSTRING_INDEX(a.nombre, ' ', 1), IF(LOCATE(' ', a.nombre) > 0, CONCAT(' ', SUBSTR(TRIM(SUBSTR(a.nombre, LOCATE(' ', a.nombre) + 1)), 1, 1)), ''), ' ', IF(LENGTH(SUBSTRING_INDEX(a.apellido, ' ', 1)) <= 3, SUBSTRING_INDEX(a.apellido, ' ', 2), SUBSTRING_INDEX(a.apellido, ' ', 1)))), ''), u.nombre_usuario) FROM USUARIOS u LEFT JOIN ALMAS a ON u.cedula = a.cedula WHERE u.id = t.enlace_acompanamiento_id) as nombre_acompanamiento,
                    (SELECT COALESCE(NULLIF(TRIM(CONCAT(SUBSTRING_INDEX(a.nombre, ' ', 1), IF(LOCATE(' ', a.nombre) > 0, CONCAT(' ', SUBSTR(TRIM(SUBSTR(a.nombre, LOCATE(' ', a.nombre) + 1)), 1, 1)), ''), ' ', IF(LENGTH(SUBSTRING_INDEX(a.apellido, ' ', 1)) <= 3, SUBSTRING_INDEX(a.apellido, ' ', 2), SUBSTRING_INDEX(a.apellido, ' ', 1)))), ''), u.nombre_usuario) FROM USUARIOS u LEFT JOIN ALMAS a ON u.cedula = a.cedula WHERE u.id = t.enlace_formacion_id) as nombre_formacion
                    FROM TERRITORIOS t WHERE t.id_territorio = ?";

                $stmt_names = execute_query($conn, $sql_enlaces_terr, [$baseTerritoryIdForNames]);
                $row_names = $stmt_names->get_result()->fetch_assoc();

                $coord_names['alcance'] = ['nombre' => $row_names['nombre_alcance'] ?? 'Sin Asignar', 'id' => $row_names['enlace_alcance_id']];
                $coord_names['acompanamiento'] = ['nombre' => $row_names['nombre_acompanamiento'] ?? 'Sin Asignar', 'id' => $row_names['enlace_acompanamiento_id']];
                $coord_names['formacion'] = ['nombre' => $row_names['nombre_formacion'] ?? 'Sin Asignar', 'id' => $row_names['enlace_formacion_id']];
            } else {
                // Lógica original (Coordinadores Globales)
                $roles_map = [
                    'alcance' => 'Coordinador de Alcance',
                    'acompanamiento' => 'Coordinador de Acompañamiento',
                    'formacion' => 'Coordinador de Formación'
                ];

                foreach ($roles_map as $key => $role) {
                    $stmt_name = execute_query($conn, "
                        SELECT u.id, COALESCE(NULLIF(TRIM(CONCAT(SUBSTRING_INDEX(a.nombre, ' ', 1), IF(LOCATE(' ', a.nombre) > 0, CONCAT(' ', SUBSTR(TRIM(SUBSTR(a.nombre, LOCATE(' ', a.nombre) + 1)), 1, 1)), ''), ' ', IF(LENGTH(SUBSTRING_INDEX(a.apellido, ' ', 1)) <= 3, SUBSTRING_INDEX(a.apellido, ' ', 2), SUBSTRING_INDEX(a.apellido, ' ', 1)))), ''), u.nombre_usuario) as nombre_real 
                        FROM USUARIOS u 
                        LEFT JOIN ALMAS a ON u.cedula = a.cedula 
                        WHERE u.rol = ? OR u.rol_secundario = ? OR u.rol_terciario = ? 
                        LIMIT 1
                    ", [$role, $role, $role]);
                    $res_name = $stmt_name->get_result();
                    $row_data = $res_name->fetch_assoc();
                    $name = $row_data ? $row_data['nombre_real'] : null;
                    $coord_names[$key] = ['nombre' => $name ? $name : $role, 'id' => $row_data['id'] ?? null];
                }
            }

            $areas = [
                ['id' => 'ref_alc', 'nombre' => $coord_names['alcance']['nombre'], 'enlace_id' => $coord_names['alcance']['id'], 'etapa_target' => 'alcance', 'subtext' => 'Coordinador de Alcance', 'type' => 'folder'],
                ['id' => 'ref_aco', 'nombre' => $coord_names['acompanamiento']['nombre'], 'enlace_id' => $coord_names['acompanamiento']['id'], 'etapa_target' => 'acompanamiento', 'subtext' => 'Coordinador de Acompañamiento', 'type' => 'folder'],
                ['id' => 'ref_for', 'nombre' => $coord_names['formacion']['nombre'], 'enlace_id' => $coord_names['formacion']['id'], 'etapa_target' => 'formacion', 'subtext' => 'Coordinador de Formación', 'type' => 'folder']
            ];
            foreach ($areas as &$area) {
                // Calcular conteos específicos para esta etapa: 
                // Si es Reforma, SIEMPRE usamos reformaFilter para la edad.
                // territorio_id controlará si es global o de zona.
                // Si el usuario es Coordinador de Etapa, pedimos los conteos globales (territorio_id = null)
                $area['counts'] = getCountsForCoordinador($conn, $targetCoordId, $area['etapa_target'], $reformaFilter, true, true, null);
            }
            $data = $areas;
            break;

        case 'pastor': // Muestra lista de Coordinadores
            // Permitir acceso a todos los usuarios logueados para la vista de dashboard

            $coordRoles = ['Coordinador de Alcance', 'Coordinador de Acompañamiento', 'Coordinador de Formación', 'Coordinador Reforma', 'Coordinador de Reforma', 'Coordinador Reforma Kids'];
            $rolesStr = "'" . implode("','", $coordRoles) . "'";

            // DEBUG: Log para verificar roles buscados
            error_log("DEBUG: Buscando roles en SQL: " . $rolesStr);

            // MODIFICADO: Buscar en rol, rol_secundario y rol_terciario
            $sql = "SELECT 
                        u.id, 
                        COALESCE(NULLIF(TRIM(CONCAT(SUBSTRING_INDEX(a.nombre, ' ', 1), IF(LOCATE(' ', a.nombre) > 0, CONCAT(' ', SUBSTR(TRIM(SUBSTR(a.nombre, LOCATE(' ', a.nombre) + 1)), 1, 1)), ''), ' ', IF(LENGTH(SUBSTRING_INDEX(a.apellido, ' ', 1)) <= 3, SUBSTRING_INDEX(a.apellido, ' ', 2), SUBSTRING_INDEX(a.apellido, ' ', 1)))), ''), 'Sin Datos') as nombre_real, 
                        TRIM(u.rol) as rol, 
                        TRIM(u.rol_secundario) as rol_secundario, 
                        TRIM(u.rol_terciario) as rol_terciario 
                    FROM USUARIOS u 
                    LEFT JOIN ALMAS a ON u.cedula = a.cedula 
                    WHERE TRIM(u.rol) IN ($rolesStr) 
                       OR TRIM(u.rol_secundario) IN ($rolesStr) 
                       OR TRIM(u.rol_terciario) IN ($rolesStr)
                       OR (u.rol LIKE '%Reforma%' AND u.rol LIKE '%Coordinador%')
                       OR (u.rol_secundario LIKE '%Reforma%' AND u.rol_secundario LIKE '%Coordinador%')
                       OR (u.rol_terciario LIKE '%Reforma%' AND u.rol_terciario LIKE '%Coordinador%')
                    ORDER BY nombre_real ASC";

            // DEBUG: Log SQL
            error_log("DEBUG: SQL Executed: " . $sql);

            $result = $conn->query($sql);
            $rows = $result->fetch_all(MYSQLI_ASSOC);

            error_log("DEBUG: Filas encontradas: " . count($rows));

            foreach ($rows as $row) {
                error_log("DEBUG: Procesando Usuario ID: " . $row['id'] . " | Roles DB: '" . $row['rol'] . "', '" . $row['rol_secundario'] . "', '" . $row['rol_terciario'] . "'");

                // Identificar qué roles de coordinador tiene este usuario
                $userCoordRoles = [];
                // Usar comparación insensible a mayúsculas para robustez
                foreach ($coordRoles as $cr) {
                    if (
                        (isset($row['rol']) && strcasecmp($row['rol'], $cr) === 0) ||
                        (isset($row['rol_secundario']) && strcasecmp($row['rol_secundario'], $cr) === 0) ||
                        (isset($row['rol_terciario']) && strcasecmp($row['rol_terciario'], $cr) === 0)
                    ) {
                        $userCoordRoles[] = $cr;
                    }
                }

                // Fallback: Si no se encontró por nombre exacto, buscar por coincidencia parcial para Reforma, pero SOLO si es Coordinador (Lexicon: estructura)
                if (empty($userCoordRoles)) {
                    $r1 = $row['rol'] ?? '';
                    $r2 = $row['rol_secundario'] ?? '';
                    $r3 = $row['rol_terciario'] ?? '';
                    if (
                        (stripos($r1, 'Reforma') !== false && stripos($r1, 'Coordinador') !== false) ||
                        (stripos($r2, 'Reforma') !== false && stripos($r2, 'Coordinador') !== false) ||
                        (stripos($r3, 'Reforma') !== false && stripos($r3, 'Coordinador') !== false)
                    ) {
                        $userCoordRoles[] = 'Coordinador Reforma';
                    }
                }

                $userCoordRoles = array_unique($userCoordRoles);

                // Generar una entrada por cada rol de coordinador encontrado
                foreach ($userCoordRoles as $roleFound) {
                    $item = $row;

                    $rowEtapa = 'alcance';
                    $isReformaCoord = false;
                    $reformaFilter = false;
                    if (strpos($roleFound, 'Acompañamiento') !== false)
                        $rowEtapa = 'acompanamiento';
                    elseif (strpos($roleFound, 'Formación') !== false)
                        $rowEtapa = 'formacion';
                    elseif (strpos($roleFound, 'Reforma') !== false) {
                        $rowEtapa = 'alcance'; // Default to alcance to avoid SQL error
                        $isReformaCoord = true;
                        $reformaFilter = (strpos($roleFound, 'Kids') !== false) ? [1] : [2, 3, 4];
                    }

                    $item['etapa'] = $rowEtapa;
                    $item['nombre'] = $row['nombre_real'] . ($isMayordomoReforma ? ' (Reforma)' : '');
                    $item['subtext'] = $roleFound; // Usar el rol específico encontrado

                    if ($isReformaCoord) {
                        $item['type'] = 'reforma_coordinator';
                    }

                    // PASS TERRITORY FILTER IF MAYORDOMO (NOT REFORMA) - Skip if global view requested
                    $mayordomo_territorio = ($currentUserRol === 'Mayordomo' && !$isMayordomoReforma && !isset($_GET['global'])) ? ($_SESSION['territorio_id'] ?? null) : null;
                    $item['counts'] = getCountsForCoordinador($conn, $row['id'], $rowEtapa, ($isReformaCoord ? $reformaFilter : $isMayordomoReforma), $isReformaCoord, false, $mayordomo_territorio);

                    $data[] = $item;
                }
            }

            // Ordenar el resultado final: Alcance, Acompañamiento, Formación
            usort($data, function ($a, $b) {
                $order = ['Coordinador de Alcance' => 1, 'Coordinador de Acompañamiento' => 2, 'Coordinador de Formación' => 3, 'Coordinador Reforma' => 4, 'Coordinador de Reforma' => 4, 'Coordinador Reforma Kids' => 5];
                $roleA = $order[$a['subtext']] ?? 99;
                $roleB = $order[$b['subtext']] ?? 99;

                if ($roleA !== $roleB) {
                    return $roleA - $roleB;
                }
                return strcmp($a['nombre'], $b['nombre']);
            });
            break;

        case 'coordinador': // Muestra lista de Enlaces bajo un Coordinador
            // Determina qué ID de Coordinador usar (el logueado o el pasado por parámetro si es Pastor)
            $coord_id_to_use = (in_array($currentUserRol, ['Pastor', 'Pastora', 'Admin']) && $coordinador_id) ? $coordinador_id : ((strpos($currentUserRol, 'Coordinador') === 0 || $currentUserRol === 'Mayordomo') ? $currentUserId : null);

            $impersonation = null;

            // --- FIX: Permitir que Enlaces con permiso de usurpación usen el ID de coordinador ---
            if (!$coord_id_to_use && strpos($currentUserRol, 'Enlace') === 0 && $coordinador_id) {
                $impersonation = getImpersonationData($conn, $currentUserId, $_SESSION['user_roles_raw'] ?? [$currentUserRol]);
                if ($impersonation['impersonate_coord_id'] == $coordinador_id) {
                    $coord_id_to_use = $coordinador_id;
                }
            }

            if (!$coord_id_to_use)
                throw new Exception('ID de Coordinador inválido.');

            // Obtener territorio para filtrar si es Reforma
            $territorio_id = isset($_GET['territorio_id']) && $_GET['territorio_id'] !== '' ? intval($_GET['territorio_id']) : null;


            // Check if this coordinator is 'Coordinador Reforma'
            $stmtRole = execute_query($conn, "SELECT rol, rol_secundario, rol_terciario FROM USUARIOS WHERE id = ?", [$coord_id_to_use]);
            $uRoles = $stmtRole->get_result()->fetch_assoc();
            $isReformaCoord = false;
            $reformaFilter = [2, 3, 4];
            if ($uRoles) {
                $allRolesStr = implode(' ', [$uRoles['rol'], $uRoles['rol_secundario'], $uRoles['rol_terciario']]);
                if (stripos($allRolesStr, 'Reforma') !== false) {
                    $isReformaCoord = true;
                    if (stripos($allRolesStr, 'Kids') !== false)
                        $reformaFilter = [1];
                }
            }

            // --- OVERRIDE FOR IMPERSONATION (Aplicar filtro si es un Enlace de Reforma/Kids usurpando) ---
            if ($impersonation && $impersonation['impersonate_view'] === 'coordinador') {
                $isReformaCoord = true;
                $reformaFilter = ($impersonation['impersonate_filter'] === 'Reforma Kids') ? [1] : [2, 3, 4];
            }

            // Nombres dinámicos de columnas y rol a buscar
            $enlace_col = "enlace_{$etapa}_id";
            $coord_col = "coordinador_{$etapa}_id";
            $rol_name = ($etapa === 'acompanamiento') ? 'Acompañamiento' : ucfirst($etapa); // Maneja la 'ñ'
            $rol_like = 'Enlace ' . $rol_name . '%';

            // --- LÓGICA RESTAURADA (BASADA EN EL BACKUP) ---
            // La relación Coordinador -> Enlace se establece a través de los Obreros que tienen en común.
            // Esta consulta busca a todos los usuarios (u) que son enlaces de los obreros (o)
            // que a su vez están asignados al coordinador actual.
            // MODIFICADO: Unir con ALMAS y obtener territorio
            if ($isReformaCoord) {
                // Coordinaciones por Edad (Reforma y Reforma Kids)
                $queries = [];
                $params = [];

                // Alcance (Si se pide 'alcance' o no se especifica etapa)
                if ($etapa === 'alcance' || empty($etapa)) {
                    $queries[] = "SELECT DISTINCT 
                        u.id,
                        COALESCE(NULLIF(TRIM(CONCAT(SUBSTRING_INDEX(a.nombre, ' ', 1), IF(LOCATE(' ', a.nombre) > 0, CONCAT(' ', SUBSTR(TRIM(SUBSTR(a.nombre, LOCATE(' ', a.nombre) + 1)), 1, 1)), ''), ' ', IF(LENGTH(SUBSTRING_INDEX(a.apellido, ' ', 1)) <= 3, SUBSTRING_INDEX(a.apellido, ' ', 2), SUBSTRING_INDEX(a.apellido, ' ', 1)))), ''), u.nombre_usuario, 'Sin Datos') AS nombre_real,
                        u.rol,
                        u.rol_secundario,
                        u.rol_terciario,
                        (SELECT t.territorio FROM TERRITORIOS t WHERE t.enlace_alcance_id = u.id LIMIT 1) AS nombre_territorio,
                        'alcance' as etapa_detectada,
                        1 as sort_order
                    FROM USUARIOS u
                    LEFT JOIN ALMAS a ON u.cedula = a.cedula
                    JOIN TERRITORIOS t ON (u.id = t.enlace_alcance_id OR u.cedula = t.enlace_alcance_id)
                    JOIN OBREROS o ON t.id_territorio = o.territorio_id
                    WHERE o.activo = 1 AND (u.rol LIKE 'Enlace Alcance%' OR u.rol_secundario LIKE 'Enlace Alcance%' OR u.rol_terciario LIKE 'Enlace Alcance%')";
                }

                // Acompañamiento
                if ($etapa === 'acompanamiento' || empty($etapa)) {
                    $queries[] = "SELECT DISTINCT 
                        u.id,
                        COALESCE(NULLIF(TRIM(CONCAT(SUBSTRING_INDEX(a.nombre, ' ', 1), IF(LOCATE(' ', a.nombre) > 0, CONCAT(' ', SUBSTR(TRIM(SUBSTR(a.nombre, LOCATE(' ', a.nombre) + 1)), 1, 1)), ''), ' ', IF(LENGTH(SUBSTRING_INDEX(a.apellido, ' ', 1)) <= 3, SUBSTRING_INDEX(a.apellido, ' ', 2), SUBSTRING_INDEX(a.apellido, ' ', 1)))), ''), u.nombre_usuario, 'Sin Datos') AS nombre_real,
                        u.rol,
                        u.rol_secundario,
                        u.rol_terciario,
                        (SELECT t.territorio FROM TERRITORIOS t WHERE t.enlace_acompanamiento_id = u.id LIMIT 1) AS nombre_territorio,
                        'acompanamiento' as etapa_detectada,
                        2 as sort_order
                    FROM USUARIOS u
                    LEFT JOIN ALMAS a ON u.cedula = a.cedula
                    JOIN TERRITORIOS t ON (u.id = t.enlace_acompanamiento_id OR u.cedula = t.enlace_acompanamiento_id)
                    JOIN OBREROS o ON t.id_territorio = o.territorio_id
                    WHERE o.activo = 1 AND (u.rol LIKE 'Enlace Acompañamiento%' OR u.rol_secundario LIKE 'Enlace Acompañamiento%' OR u.rol_terciario LIKE 'Enlace Acompañamiento%')";
                }

                // Formación
                if ($etapa === 'formacion' || empty($etapa)) {
                    $queries[] = "SELECT DISTINCT 
                        u.id,
                        COALESCE(NULLIF(TRIM(CONCAT(SUBSTRING_INDEX(a.nombre, ' ', 1), IF(LOCATE(' ', a.nombre) > 0, CONCAT(' ', SUBSTR(TRIM(SUBSTR(a.nombre, LOCATE(' ', a.nombre) + 1)), 1, 1)), ''), ' ', IF(LENGTH(SUBSTRING_INDEX(a.apellido, ' ', 1)) <= 3, SUBSTRING_INDEX(a.apellido, ' ', 2), SUBSTRING_INDEX(a.apellido, ' ', 1)))), ''), u.nombre_usuario, 'Sin Datos') AS nombre_real,
                        u.rol,
                        u.rol_secundario,
                        u.rol_terciario,
                        (SELECT t.territorio FROM TERRITORIOS t WHERE t.enlace_formacion_id = u.id LIMIT 1) AS nombre_territorio,
                        'formacion' as etapa_detectada,
                        3 as sort_order
                    FROM USUARIOS u
                    LEFT JOIN ALMAS a ON u.cedula = a.cedula
                    JOIN TERRITORIOS t ON (u.id = t.enlace_formacion_id OR u.cedula = t.enlace_formacion_id)
                    JOIN OBREROS o ON t.id_territorio = o.territorio_id
                    WHERE o.activo = 1 AND (u.rol LIKE 'Enlace Formación%' OR u.rol_secundario LIKE 'Enlace Formación%' OR u.rol_terciario LIKE 'Enlace Formación%')";
                }

                // --- FIX #8: Aplicar filtro de territorio a TODAS las queries (Alcance, Acompañamiento, Formación)
                // Antes solo se aplicaba dentro del bloque de Formación, ignorando Alcance y Acompañamiento.
                if ($territorio_id && !empty($queries)) {
                    $params = [];
                    foreach ($queries as &$q) {
                        $q .= " AND o.territorio_id = ?";
                        $params[] = (int)$territorio_id;
                    }
                    unset($q);
                }

                if (empty($queries)) {
                    // Caso borde: no se pidió ninguna etapa válida
                    $stmt = execute_query($conn, "SELECT 1 FROM DUAL WHERE 0");
                } else {
                    $sql = implode(" UNION ", $queries) . " ORDER BY sort_order ASC, nombre_real ASC";
                    $stmt = execute_query($conn, $sql, $params);
                }
            } else {
                // Coordinaciones Generales (Coordinador de Alcance, Acompañamiento, Formación)
                $sql = "SELECT DISTINCT u.id, 
                    COALESCE(NULLIF(TRIM(CONCAT(SUBSTRING_INDEX(a.nombre, ' ', 1), IF(LOCATE(' ', a.nombre) > 0, CONCAT(' ', SUBSTR(TRIM(SUBSTR(a.nombre, LOCATE(' ', a.nombre) + 1)), 1, 1)), ''), ' ', IF(LENGTH(SUBSTRING_INDEX(a.apellido, ' ', 1)) <= 3, SUBSTRING_INDEX(a.apellido, ' ', 2), SUBSTRING_INDEX(a.apellido, ' ', 1)))), ''), 'Sin Datos') as nombre_real, 
                    u.rol, u.rol_secundario, u.rol_terciario,
                    (SELECT t2.territorio FROM TERRITORIOS t2 WHERE t2.enlace_{$etapa}_id = u.id LIMIT 1) AS nombre_territorio
                    FROM USUARIOS u
                    LEFT JOIN ALMAS a ON u.cedula = a.cedula
                    JOIN TERRITORIOS t ON (u.id = t.enlace_{$etapa}_id OR u.cedula = t.enlace_{$etapa}_id)
                    JOIN OBREROS o ON t.id_territorio = o.territorio_id
                    WHERE (o.{$coord_col} = ? OR o.{$coord_col} = ?) AND (u.rol LIKE ? OR u.rol_secundario LIKE ? OR u.rol_terciario LIKE ?) AND u.id > 0
                    ORDER BY nombre_real";

                // Resolve Coordinator ID/Cedula
                $c_res_id = $coord_id_to_use;
                $c_res_ced = 0;
                if ($coord_id_to_use > 1000000) {
                    $c_res_ced = $coord_id_to_use;
                    $st_cid = execute_query($conn, "SELECT id FROM USUARIOS WHERE cedula = ?", [$coord_id_to_use]);
                    if ($rw_cid = $st_cid->get_result()->fetch_assoc())
                        $c_res_id = $rw_cid['id'];
                } else if ($coord_id_to_use > 0) {
                    $st_cced = execute_query($conn, "SELECT cedula FROM USUARIOS WHERE id = ?", [$coord_id_to_use]);
                    if ($rw_cced = $st_cced->get_result()->fetch_assoc())
                        $c_res_ced = $rw_cced['cedula'];
                }

                $stmt = execute_query($conn, $sql, [$c_res_id, (int) $c_res_ced, $rol_like, $rol_like, $rol_like]);
            }

            $result = $stmt->get_result();
            while ($row = $result->fetch_assoc()) {
                $row['nombre'] = $row['nombre_real'];

                // Determine etapa for counting if it's Reforma
                $etapaForCount = $etapa;
                if ($isReformaCoord && isset($row['etapa_detectada'])) {
                    $etapaForCount = $row['etapa_detectada'];
                    $row['etapa'] = $etapaForCount; // Pass to frontend
                }

                // Lógica para mostrar el rol correcto (Enlace) si el usuario es Coordinador
                $rolesToCheck = [$row['rol'], $row['rol_secundario'], $row['rol_terciario']];
                $foundRole = $row['rol']; // Default

                $searchStr = 'Enlace ' . ucfirst($etapaForCount);
                if ($etapaForCount === 'acompanamiento')
                    $searchStr = 'Enlace Acompañamiento';
                if ($etapaForCount === 'formacion')
                    $searchStr = 'Enlace Formación';

                // 1. Buscar coincidencia exacta con la etapa
                foreach ($rolesToCheck as $r) {
                    if ($r && stripos($r, $searchStr) !== false) {
                        $foundRole = $r;
                        break;
                    }
                }
                // 2. Si no se encontró o el rol encontrado no es de Enlace, buscar cualquier rol de Enlace
                if (stripos($foundRole, 'Enlace') === false) {
                    foreach ($rolesToCheck as $r) {
                        if ($r && stripos($r, 'Enlace') !== false) {
                            $foundRole = $r;
                            break;
                        }
                    }
                }

                // Fallback visual si aún así no encontramos un rol de Enlace (ej. solo tiene rol Pastor)
                if (stripos($foundRole, 'Enlace') === false) {
                    $foundRole = 'Enlace ' . ucfirst($etapaForCount);
                    if ($etapaForCount === 'acompanamiento')
                        $foundRole = 'Enlace Acompañamiento';
                    if ($etapaForCount === 'formacion')
                        $foundRole = 'Enlace Formación';
                }

                // Prioridad visual: Si tiene nombre de territorio, mostrarlo (Lexicon: estructura)
                if (!empty($row['nombre_territorio'])) {
                    $row['subtext'] = $row['nombre_territorio'];
                } else {
                    $row['subtext'] = $foundRole;
                }

                // --- INICIO CORRECCIÓN CONTEOS ---
                // Para que la vista sea global como la del Pastor, pasamos territorio_id = null y coordinador_id = null
                $row['counts'] = getCountsForEnlace($conn, $row['id'], $etapaForCount, null, ($isReformaCoord ? $reformaFilter : false), null);
                // --- FIN CORRECCIÓN CONTEOS ---

                // Filter out empty enlaces for Reforma
                if ($isReformaCoord && $row['counts']['total'] == 0) {
                    continue;
                }

                $data[] = $row;
            }
            break;

        case 'enlaces_coordinacion': // Vista especial: Todos los Enlaces de la etapa (Global)
            $target_etapa = '';

            // Buscar la etapa en TODOS los roles (roles_raw), no solo en el principal
            $roles_to_check = $currentUserRolesRaw;
            if (empty($roles_to_check))
                $roles_to_check = [$currentUserRol];

            foreach ($roles_to_check as $r) {
                if (stripos($r, 'Alcance') !== false && (stripos($r, 'Coordinador') !== false || stripos($r, 'Enlace') !== false)) {
                    $target_etapa = 'alcance';
                    break;
                }
                if ((stripos($r, 'Acompañamiento') !== false || stripos($r, 'Acompañante') !== false) && (stripos($r, 'Coordinador') !== false || stripos($r, 'Enlace') !== false)) {
                    $target_etapa = 'acompanamiento';
                    break;
                }
                if ((stripos($r, 'Formación') !== false || stripos($r, 'Mentor') !== false) && (stripos($r, 'Coordinador') !== false || stripos($r, 'Enlace') !== false)) {
                    $target_etapa = 'formacion';
                    break;
                }
            }

            // Fallback para Pastor/Admin
            if (empty($target_etapa) && ($currentUserRol === 'Pastor' || $currentUserRol === 'Admin')) {
                $target_etapa = 'alcance';
            }

            if (empty($target_etapa))
                throw new Exception('Rol no autorizado para esta vista.');

            $rol_name = ucfirst($target_etapa);
            if ($target_etapa === 'acompanamiento')
                $rol_name = 'Acompañamiento';
            if ($target_etapa === 'formacion')
                $rol_name = 'Formación';

            $enlace_col = "enlace_{$target_etapa}_id";

            // Búsqueda más flexible para soportar roles como "Enlace Alcance Reforma"
            $sql = "SELECT DISTINCT u.id, 
                    COALESCE(NULLIF(TRIM(CONCAT(SUBSTRING_INDEX(a.nombre, ' ', 1), IF(LOCATE(' ', a.nombre) > 0, CONCAT(' ', SUBSTR(TRIM(SUBSTR(a.nombre, LOCATE(' ', a.nombre) + 1)), 1, 1)), ''), ' ', IF(LENGTH(SUBSTRING_INDEX(a.apellido, ' ', 1)) <= 3, SUBSTRING_INDEX(a.apellido, ' ', 2), SUBSTRING_INDEX(a.apellido, ' ', 1)))), ''), 'Sin Datos') as nombre_real, 
                    u.rol, u.rol_secundario, u.rol_terciario,
                    (SELECT t.territorio FROM TERRITORIOS t WHERE t.enlace_{$target_etapa}_id = u.id LIMIT 1) AS nombre_territorio
                    FROM USUARIOS u
                    LEFT JOIN ALMAS a ON u.cedula = a.cedula
                    WHERE (
                        (u.rol LIKE '%Enlace%' AND u.rol LIKE ?) OR 
                        (u.rol_secundario LIKE '%Enlace%' AND u.rol_secundario LIKE ?) OR 
                        (u.rol_terciario LIKE '%Enlace%' AND u.rol_terciario LIKE ?)
                    ) AND u.id > 0";

            $rol_search = '%' . $rol_name . '%';
            $params = [$rol_search, $rol_search, $rol_search];

            // La columna es_reforma o es_kids solo habilita el acceso.
            // La vista en sí muestra a TODOS los enlaces de la etapa a nivel global.

            $sql .= " ORDER BY nombre_real";
            $stmt = execute_query($conn, $sql, $params);
            $result = $stmt->get_result();

            while ($row = $result->fetch_assoc()) {
                $row['nombre'] = $row['nombre_real'];
                $row['subtext'] = $row['nombre_territorio'] ?: ('Enlace ' . $rol_name);
                $row['etapa'] = $target_etapa;
                $row['counts'] = getCountsForEnlace($conn, $row['id'], $target_etapa, null, $reformaFilterForCounts);
                $data[] = $row;
            }
            break;

        case 'enlace': // Muestra lista de Obreros bajo un Enlace
            $is_allowed_to_pass_enlace = (in_array($currentUserRol, ['Admin', 'Pastor', 'Pastora', 'Mayordomo']) || stripos($currentUserRol, 'Coordinador') !== false);
            $is_enlace_role = (stripos($currentUserRol, 'Enlace') !== false);
            $enlace_id_to_use = ($is_allowed_to_pass_enlace && $enlace_id) ? $enlace_id : ($is_enlace_role ? $currentUserId : null);



            // --- FIX: Permitir que Enlaces con permiso de usurpación vean otros enlaces ---
            $impersonation = null;
            if (strpos($currentUserRol, 'Enlace') === 0) {
                $impersonation = getImpersonationData($conn, $currentUserId, $_SESSION['user_roles_raw'] ?? [$currentUserRol]);
                if ($impersonation['impersonate_view'] === 'coordinador' && $enlace_id) {
                    $enlace_id_to_use = $enlace_id;
                }
            }

            if (!$enlace_id_to_use)
                throw new Exception('ID de Enlace inválido.');

            // Detectar si el contexto es Reforma (basado en el coordinador padre)
            $isReformaContext = $isMayordomoReforma;
            if (!$isReformaContext && $coordinador_id) {
                $stmtRole = execute_query($conn, "SELECT rol, rol_secundario, rol_terciario FROM USUARIOS WHERE id = ?", [$coordinador_id]);
                $uRoles = $stmtRole->get_result()->fetch_assoc();
                if ($uRoles) {
                    $allRolesStr = implode(' ', [$uRoles['rol'], $uRoles['rol_secundario'], $uRoles['rol_terciario']]);
                    if (stripos($allRolesStr, 'Reforma') !== false) {
                        $isReformaContext = (stripos($allRolesStr, 'Kids') !== false) ? [1] : [2, 3, 4];
                    }
                }
            }

            // Robustez: Si aún no es contexto Reforma, verificar el territorio del usuario actual (Enlace)
            if (!$isReformaContext && $currentUserId) {
                $stmt_terr_check = execute_query($conn, "SELECT territorio_id FROM USUARIOS WHERE id = ?", [$currentUserId]);
                $row_terr = $stmt_terr_check->get_result()->fetch_assoc();
                if ($row_terr && ($row_terr['territorio_id'] == 1 || $row_terr['territorio_id'] == 8)) {
                    $isReformaContext = ($row_terr['territorio_id'] == 8) ? [1] : [2, 3, 4];
                }
            }

            if ($impersonation && $impersonation['impersonate_view'] === 'coordinador') {
                $isReformaContext = ($impersonation['impersonate_filter'] === 'Reforma Kids') ? [1] : [2, 3, 4];
            }

            // --- RESOLUCIÓN DE ID VS CÉDULA para el Enlace ---
            $enlace_resolved_id = $enlace_id_to_use;
            $enlace_resolved_cedula = 0;
            if ($enlace_id_to_use > 1000000) {
                $enlace_resolved_cedula = $enlace_id_to_use;
                $stmt_uid = execute_query($conn, "SELECT id FROM USUARIOS WHERE cedula = ?", [$enlace_id_to_use]);
                if ($row_uid = $stmt_uid->get_result()->fetch_assoc())
                    $enlace_resolved_id = $row_uid['id'];
            } else if ($enlace_id_to_use > 0) {
                $stmt_ced = execute_query($conn, "SELECT cedula FROM USUARIOS WHERE id = ?", [$enlace_id_to_use]);
                if ($row_ced = $stmt_ced->get_result()->fetch_assoc())
                    $enlace_resolved_cedula = $row_ced['cedula'];
            }

            // --- RESOLUCIÓN PARA COORDINADOR (si aplica) ---
            $coord_resolved_id = $coordinador_id;
            $coord_resolved_cedula = 0;
            if ($coordinador_id) {
                if ($coordinador_id > 1000000) {
                    $coord_resolved_cedula = $coordinador_id;
                    $stmt_cid = execute_query($conn, "SELECT id FROM USUARIOS WHERE cedula = ?", [$coordinador_id]);
                    if ($row_cid = $stmt_cid->get_result()->fetch_assoc())
                        $coord_resolved_id = $row_cid['id'];
                } else if ($coordinador_id > 0) {
                    $stmt_cced = execute_query($conn, "SELECT cedula FROM USUARIOS WHERE id = ?", [$coordinador_id]);
                    if ($row_cced = $stmt_cced->get_result()->fetch_assoc())
                        $coord_resolved_cedula = $row_cced['cedula'];
                }
            }

            $enlace_col = "enlace_{$etapa}_id"; // Columna de enlace en OBREROS


            // Definir el subtexto según la etapa
            $subtext_label = 'Obrero'; // Valor por defecto
            if ($etapa === 'alcance') {
                $subtext_label = 'Hacedor';
            } elseif ($etapa === 'acompanamiento') {
                $subtext_label = 'Acompanante'; // Usando la "n" consistente
            } elseif ($etapa === 'formacion') {
                $subtext_label = 'Mentor';
            }

            $etapa_map = getStageColumnMap()[$etapa];
            $hide_statuses_sql = "";
            $sql_params = [$enlace_resolved_id, (int) $enlace_resolved_cedula];
            if (!empty($etapa_map['statuses_hide_ids'])) {
                $hide_placeholders = implode(',', array_fill(0, count($etapa_map['statuses_hide_ids']), '?'));
                $hide_statuses_sql = " AND (et.{$etapa_map['estatus_id_col']} NOT IN ($hide_placeholders) OR et.{$etapa_map['estatus_id_col']} IS NULL)";
                $sql_params = array_merge($sql_params, $etapa_map['statuses_hide_ids']);
            }

            $sql = "SELECT DISTINCT
                        o.cedula,
                        COALESCE(NULLIF(TRIM(CONCAT(SUBSTRING_INDEX(a.nombre, ' ', 1), IF(LOCATE(' ', a.nombre) > 0, CONCAT(' ', SUBSTR(TRIM(SUBSTR(a.nombre, LOCATE(' ', a.nombre) + 1)), 1, 1)), ''), ' ', IF(LENGTH(SUBSTRING_INDEX(a.apellido, ' ', 1)) <= 3, SUBSTRING_INDEX(a.apellido, ' ', 2), SUBSTRING_INDEX(a.apellido, ' ', 1)))), ''), 'Sin Datos') AS nombre_completo,
                        SUBSTRING_INDEX(a.nombre, ' ', 1) as primer_nombre,
                        a.telefono,
                        t.territorio AS nombre_territorio
                    FROM
                        OBREROS o JOIN ALMAS a ON o.cedula = a.cedula 
                        JOIN {$etapa_map['etapa_table']} et ON o.cedula = et.{$etapa_map['obrero_col']}
                        LEFT JOIN TERRITORIOS t ON o.territorio_id = t.id_territorio
                        WHERE (t.{$enlace_col} = ? OR t.{$enlace_col} = ?) AND o.activo = 1 AND o.cedula != 0
                        $hide_statuses_sql";

            // --- INICIO CORRECCIÓN ---
            // La consulta ahora debe filtrar también por el coordinador_id si se proporciona.
            // Esto es crucial cuando se navega desde un Coordinador hacia sus Enlaces y luego a los Obreros.
            $coord_col = "coordinador_{$etapa}_id";

            // $sql = "SELECT cedula, nombre_completo FROM OBREROS WHERE {$enlace_col} = ? AND activo = 1 AND cedula != 0"; // Old line

            // Filtro de coordinador eliminado por ser redundante y propenso a errores de inconsistencia de datos
            // al navegar desde el nivel Enlace.


            $sql .= " ORDER BY nombre_completo";
            $stmt = execute_query($conn, $sql, $sql_params);
            // --- FIN CORRECCIÓN ---


            // --- OPTIMIZACIÓN: Reemplaza N+1 queries por batch (igual que mayordomo.php) ---
            $obreros_rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $obrero_cedulas = array_column($obreros_rows, 'cedula');
            $batch_counts = getBatchCountsForObreros($conn, $obrero_cedulas, $etapa, $isReformaContext ?: false);

            foreach ($obreros_rows as $row) {
                $obrero_cedula = $row['cedula'];
                $counts = $batch_counts[$obrero_cedula] ?? ['green' => 0, 'yellow' => 0, 'red' => 0, 'blue' => 0, 'total' => 0, 'total_911' => 0];

                // Solo incluir al obrero si tiene almas en esta etapa
                if ($counts['total'] > 0) {
                    $row['id'] = $obrero_cedula; // ID para navegación es la cédula
                    $row['nombre'] = $row['nombre_completo'];
                    $row['subtext'] = $subtext_label; // Subtexto dinámico
                    $row['counts'] = $counts;
                    $data[] = $row;
                }
            }

            $etapa_label = ($etapa === 'acompanamiento') ? 'Acompañamiento' : ucfirst($etapa);
            $response_extra = ['custom_title' => "Obreros Locales::{$etapa_label}"];
            echo json_encode(array_merge(['success' => true, 'data' => $data, 'level' => $level, 'user_first_name' => $userFirstName], $response_extra));
            return;
            break;


        case 'obrero': // Muestra lista de Almas bajo un Obrero
            // Determina qué Cédula de Obrero usar
            // FIX: Permitir que cualquier rol vea sus propias almas si no se especifica un ID externo (para casos donde un Coordinador/Enlace usa la app móvil)
            $obrero_cedula_to_use = $obrero_cedula_param ? $obrero_cedula_param : $currentUserCedula;

            error_log("DEBUG: getData case 'obrero'. Cedula to use: " . json_encode($obrero_cedula_to_use));
            if (!$obrero_cedula_to_use)
                throw new Exception('Cédula de Obrero inválida.');

            // Detectar si el contexto es Reforma para filtrar almas por edad
            $isReformaContext = $isMayordomoReforma;
            if (!$isReformaContext && $coordinador_id) {
                $stmtRole = execute_query($conn, "SELECT rol, rol_secundario, rol_terciario FROM USUARIOS WHERE id = ?", [$coordinador_id]);
                $uRoles = $stmtRole->get_result()->fetch_assoc();
                if ($uRoles) {
                    $allRolesStr = implode(' ', [$uRoles['rol'], $uRoles['rol_secundario'], $uRoles['rol_terciario']]);
                    if (stripos($allRolesStr, 'Reforma') !== false) {
                        $isReformaContext = (stripos($allRolesStr, 'Kids') !== false) ? [1] : [2, 3, 4];
                    }
                }
            }
            if (!$isReformaContext && $reforma_filter) {
                $isReformaContext = ($reforma_filter === 'kids') ? [1] : [2, 3, 4];
            }

            // --- OVERRIDE FOR IMPERSONATION (Aplicar filtro si es un Enlace de Reforma/Kids usurpando) ---
            if (strpos($currentUserRol, 'Enlace') === 0) {
                $impersonation = getImpersonationData($conn, $currentUserId, $_SESSION['user_roles_raw'] ?? [$currentUserRol]);
                if ($impersonation && $impersonation['impersonate_view'] === 'coordinador') {
                    $isReformaContext = ($impersonation['impersonate_filter'] === 'Reforma Kids') ? [1] : [2, 3, 4];
                }
            }

            // --- FIX: Si el usuario está viendo sus propias almas (responsabilidad individual), desactivar filtro de contexto ---
            if ($obrero_cedula_to_use == $currentUserCedula) {
                $isReformaContext = false;
            }

            $territorio_id_param = isset($_GET['territorio_id']) && $_GET['territorio_id'] !== '' ? intval($_GET['territorio_id']) : null;
            // Llama a la función que obtiene y procesa las almas
            $data = getAlmasForObrero($conn, $obrero_cedula_to_use, $etapa, $isReformaContext, $territorio_id_param);
            break;

        case 'all_obreros':
            // Lista plana de obreros global (Motor Pastor) con filtro de edad Reforma
            $filterReformaArray = null;
            if ($reforma_filter === 'kids') $filterReformaArray = [1];
            elseif ($reforma_filter === 'reforma') $filterReformaArray = [2, 3, 4];

            $reformaWhereAlcance = "";
            $reformaWhereAcomp = "";
            $reformaWhereForm = "";
            
            if ($filterReformaArray) {
                $ids = implode(',', $filterReformaArray);
                $reformaWhereAlcance = " AND a2.rango_edad_id IN ($ids)";
                $reformaWhereAcomp = " AND a3.rango_edad_id IN ($ids)";
                $reformaWhereForm = " AND a4.rango_edad_id IN ($ids)";
            }

            // Si es un Enlace, solo ver obreros que tengan almas en SU etapa
            $stageConstraint = "";
            if (stripos($currentUserRol, 'Enlace') !== false) {
                if (stripos($currentUserRol, 'Alcance') !== false) {
                    $stageConstraint = "AND EXISTS (SELECT 1 FROM ETAPA_ALCANCE ea JOIN ALMAS a2 ON ea.alma_id = a2.alma_id WHERE ea.cedula_hacedor = o.cedula AND ea.estatus_alcance_id NOT IN (4, 5) $reformaWhereAlcance)";
                } else if (stripos($currentUserRol, 'Acompañamiento') !== false) {
                    $stageConstraint = "AND EXISTS (SELECT 1 FROM ETAPA_ACOMPANAMIENTO eac JOIN ALMAS a3 ON eac.alma_id = a3.alma_id WHERE eac.cedula_acompanante = o.cedula AND eac.estatus_acompanamiento_id NOT IN (5, 6, 7) $reformaWhereAcomp)";
                } else if (stripos($currentUserRol, 'Formación') !== false) {
                    $stageConstraint = "AND EXISTS (SELECT 1 FROM ETAPA_FORMACION ef JOIN ALMAS a4 ON ef.alma_id = a4.alma_id WHERE ef.cedula_mentor = o.cedula AND ef.estatus_formacion_id NOT IN (6, 7) $reformaWhereForm)";
                }
            } else {
                // Coordinador ve todos los que tengan actividad en cualquier etapa
                $stageConstraint = "AND (
                    EXISTS (SELECT 1 FROM ETAPA_ALCANCE ea JOIN ALMAS a2 ON ea.alma_id = a2.alma_id WHERE ea.cedula_hacedor = o.cedula AND ea.estatus_alcance_id NOT IN (4, 5) $reformaWhereAlcance)
                    OR
                    EXISTS (SELECT 1 FROM ETAPA_ACOMPANAMIENTO eac JOIN ALMAS a3 ON eac.alma_id = a3.alma_id WHERE eac.cedula_acompanante = o.cedula AND eac.estatus_acompanamiento_id NOT IN (5, 6, 7) $reformaWhereAcomp)
                    OR
                    EXISTS (SELECT 1 FROM ETAPA_FORMACION ef JOIN ALMAS a4 ON ef.alma_id = a4.alma_id WHERE ef.cedula_mentor = o.cedula AND ef.estatus_formacion_id NOT IN (6, 7) $reformaWhereForm)
                )";
            }

            $sql = "SELECT o.cedula, COALESCE(NULLIF(TRIM(CONCAT(SUBSTRING_INDEX(a.nombre, ' ', 1), IF(LOCATE(' ', a.nombre) > 0, CONCAT(' ', SUBSTR(TRIM(SUBSTR(a.nombre, LOCATE(' ', a.nombre) + 1)), 1, 1)), ''), ' ', IF(LENGTH(SUBSTRING_INDEX(a.apellido, ' ', 1)) <= 3, SUBSTRING_INDEX(a.apellido, ' ', 2), SUBSTRING_INDEX(a.apellido, ' ', 1)))), ''), 'Sin Datos') AS nombre_completo, t.territorio as nombre_territorio 
                    FROM OBREROS o 
                    JOIN ALMAS a ON o.cedula = a.cedula 
                    LEFT JOIN TERRITORIOS t ON o.territorio_id = t.id_territorio 
                    WHERE o.activo = 1 AND o.cedula != 0
                    $stageConstraint
                    ORDER BY nombre_completo";

            $stmt = execute_query($conn, $sql, []);
            $obreros_list = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $obrero_cedulas = array_column($obreros_list, 'cedula');

            // Precarga de conteos masivos (Filtrados por Edad)
            $batchAlcance = getBatchCountsForObreros($conn, $obrero_cedulas, 'alcance', $filterReformaArray);
            $batchAcompanamiento = getBatchCountsForObreros($conn, $obrero_cedulas, 'acompanamiento', $filterReformaArray);
            $batchFormacion = getBatchCountsForObreros($conn, $obrero_cedulas, 'formacion', $filterReformaArray);

            foreach ($obreros_list as $row) {
                $ced = $row['cedula'];
                $countsAlcance = $batchAlcance[$ced] ?? ['total' => 0, 'green' => 0, 'yellow' => 0, 'red' => 0, 'blue' => 0, 'total_911' => 0];
                $countsAcomp = $batchAcompanamiento[$ced] ?? ['total' => 0, 'green' => 0, 'yellow' => 0, 'red' => 0, 'blue' => 0, 'total_911' => 0];
                $countsForm = $batchFormacion[$ced] ?? ['total' => 0, 'green' => 0, 'yellow' => 0, 'red' => 0, 'blue' => 0, 'total_911' => 0];

                $totalCounts = [
                    'green' => $countsAlcance['green'] + $countsAcomp['green'] + $countsForm['green'],
                    'yellow' => $countsAlcance['yellow'] + $countsAcomp['yellow'] + $countsForm['yellow'],
                    'red' => $countsAlcance['red'] + $countsAcomp['red'] + $countsForm['red'],
                    'blue' => $countsAlcance['blue'] + $countsAcomp['blue'] + $countsForm['blue'],
                    'total' => $countsAlcance['total'] + $countsAcomp['total'] + $countsForm['total'],
                    'total_911' => ($countsAlcance['total_911'] ?? 0) + ($countsAcomp['total_911'] ?? 0) + ($countsForm['total_911'] ?? 0)
                ];

                if ($totalCounts['total'] > 0) {
                    $row['id'] = $ced;
                    $row['nombre'] = $row['nombre_completo'];
                    $row['subtext'] = $row['nombre_territorio'] ?? 'Sin Territorio';
                    $row['counts'] = $totalCounts;
                    $data[] = $row;
                }
            }
            break;


        default: // Nivel no reconocido
            throw new Exception('Nivel de jerarquía no reconocido.');
    }

    // Devuelve los datos en formato JSON
    echo json_encode(['success' => true, 'data' => $data, 'level' => $level, 'user_first_name' => $userFirstName]);
}

// --- FUNCIONES AUXILIARES DE ALMAS MOVIDAS A get_almas_for_obreros.php ---

// Las funciones getCountsForEnlace y getCountsForCoordinador se han centralizado en helpers.php
// Las funciones getCountsForEnlace y getCountsForCoordinador se han centralizado en helpers.php
