<?php
ini_set('session.cookie_path', '/');
session_start();

// --- COMPATIBILIDAD DESKTOP ---
// Asegura que las variables de escritorio se trasladen a la nomenclatura de las APIs móviles
if (empty($_SESSION['user_rol']) && !empty($_SESSION['role'])) {
    $_SESSION['user_rol'] = $_SESSION['role'];
}
if ($_SESSION['user_rol'] === 'Coordinador Territorial') {
    $_SESSION['user_rol'] = 'Mayordomo';
}
if (empty($_SESSION['user_id']) && !empty($_SESSION['userid'])) {
    $_SESSION['user_id'] = $_SESSION['userid'];
}
if (empty($_SESSION['user_cedula']) && !empty($_SESSION['cedula'])) {
    $_SESSION['user_cedula'] = $_SESSION['cedula'];
}

require_once '../../../includes/db_connection.php';
require_once 'helpers.php';

header('Content-Type: application/json');
ini_set('display_errors', 0);
error_reporting(E_ALL);
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/php_error.log');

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
} catch (Throwable $e) {
    error_log("General Error (Action: {$action}): " . $e->getMessage() . " in " . $e->getFile() . " on line " . $e->getLine());
    $httpCode = 500;
    if (strpos($e->getMessage(), 'No autorizado') !== false || strpos($e->getMessage(), 'Acceso no permitido') !== false) $httpCode = 401;
    elseif (strpos($e->getMessage(), 'inválido') !== false) $httpCode = 400;
    http_response_code($httpCode);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}

// --- FUNCIÓN handleLogin MOVIDA A login.php ---

function checkSession($conn) {
    if (isset($_SESSION['user_rol'])) {
        // Obtener territorio_id si es Mayordomo
        $territorio_id = null;
        $territorio_nombre = null;
        
        // Buscar territorio por cédula (Mayordomo)
        if (isset($_SESSION['user_cedula']) && $_SESSION['user_cedula']) {
             $stmt = execute_query($conn, "SELECT id_territorio, territorio FROM TERRITORIOS WHERE mayordomo_id = ?", [$_SESSION['user_cedula']]);
             $res_t = $stmt->get_result();
             $row_t = $res_t->fetch_assoc();
             if ($row_t) {
                 $territorio_id = (int)$row_t['id_territorio'];
                 $territorio_nombre = $row_t['territorio'];
             }
        }

        // Buscar territorio por ID de usuario (Enlace) si no se encontró arriba
        if (!$territorio_id && isset($_SESSION['user_id']) && $_SESSION['user_id']) {
             $uid = $_SESSION['user_id'];
             $stmt = execute_query($conn, "SELECT id_territorio, territorio FROM TERRITORIOS WHERE enlace_alcance_id = ? OR enlace_acompanamiento_id = ? OR enlace_formacion_id = ?", [$uid, $uid, $uid]);
             $res_t = $stmt->get_result();
             $row_t = $res_t->fetch_assoc();
             if ($row_t) {
                 $territorio_id = (int)$row_t['id_territorio'];
                 $territorio_nombre = $row_t['territorio'];
             }
        }

        echo json_encode([
            'loggedIn' => true,
            'user' => [
                'id' => $_SESSION['user_id'] ?? null,
                'nombre' => $_SESSION['user_nombre'] ?? '',
                'rol' => $_SESSION['user_rol'] ?? '',
                'roles_raw' => $_SESSION['user_roles_raw'] ?? [],
                'cedula' => $_SESSION['user_cedula'] ?? null,
                'territorio_id' => $territorio_id,
                'territorio_nombre' => $territorio_nombre,
                'es_reforma' => $_SESSION['es_reforma'] ?? 0,
                'es_kids' => $_SESSION['es_kids'] ?? 0
            ]
        ]);
    } else {
        echo json_encode(['loggedIn' => false]);
    }
    exit;
}

function getData($conn) {
    if (!isset($_SESSION['user_rol'])) {
        throw new Exception('No autorizado.');
    }

    $level = $_GET['level'] ?? '';
    $etapa = $_GET['etapa'] ?? 'alcance';
    // MODIFICADO: Obtener mayordomo_id directamente para evitar problemas de filtrado estricto inicial
    $mayordomo_id = $_GET['mayordomo_id'] ?? null;
    $enlace_id = $_GET['enlace_id'] ?? null;
    $obrero_cedula_param = $_GET['obrero_id'] ?? null;
    $reforma_filter = $_GET['reforma_filter'] ?? null;
    $territorio_id = isset($_GET['territorio_id']) && $_GET['territorio_id'] !== '' ? (int)$_GET['territorio_id'] : null;
    $api_mode = $_GET['api_mode'] ?? '';

    // --- INTELIGENCIA DE RED: Detección automática por Rol ---
    if (!$reforma_filter && isset($_SESSION['user_roles_raw'])) {
        foreach ($_SESSION['user_roles_raw'] as $r) {
            if (stripos($r, 'Reforma') !== false && stripos($r, 'Kids') === false) {
                $reforma_filter = 'reforma';
                break;
            } else if (stripos($r, 'Kids') !== false) {
                $reforma_filter = 'kids';
                break;
            }
        }
    }

    // REGLA DE NEGOCIO: El Mayordomo (Territorial) suele ver el 100% de su gente.
    // Sin embargo, si se pasa un filtro de red explícito (Reforma/Kids), lo respetamos para mantener la consistencia en la navegación.
    // Si no viene filtro, se mantiene null.

    // Preparar el filtro de array para las funciones internas
    $filterReformaArray = false;
    if ($reforma_filter === 'kids') $filterReformaArray = [1];
    elseif ($reforma_filter === 'reforma') $filterReformaArray = [2, 3, 4];

    $data = [];
    $currentUserRol = $_SESSION['user_rol'] ?? 'Obrero';
    $currentUserId = $_SESSION['user_id'] ?? null;
    $currentUserCedula = $_SESSION['user_cedula'] ?? $_SESSION['cedula'] ?? null;
    $currentUserNombre = $_SESSION['user_nombre'] ?? $_SESSION['username'] ?? '';
    $userFirstName = !empty($currentUserNombre) ? explode(' ', trim($currentUserNombre))[0] : '';

    // --- DETECCIÓN DE ETAPA DE RED ---
    $user_network_stage = '';
    $roles_raw = $_SESSION['user_roles_raw'] ?? [$currentUserRol];
    
    // PRIORIDAD: Si es Coordinador General de Reforma/Kids, NO forzar etapa única (Visión Global)
    $is_high_rank_reforma = (stripos($currentUserRol, 'Coordinador Reforma') !== false || stripos($currentUserRol, 'Coordinador Reforma Kids') !== false);
    
    if (!$is_high_rank_reforma) {
        foreach ($roles_raw as $r) {
            if (stripos($r, 'Alcance') !== false) { $user_network_stage = 'alcance'; break; }
            if (stripos($r, 'Acompañamiento') !== false || stripos($r, 'Acompañante') !== false) { $user_network_stage = 'acompanamiento'; break; }
            if (stripos($r, 'Formación') !== false || stripos($r, 'Mentor') !== false) { $user_network_stage = 'formacion'; break; }
        }
    }
    
    // Fallback para obreros de hormiga (sin rol de etapa específico)
    if (empty($user_network_stage) && !$is_high_rank_reforma) $user_network_stage = 'alcance';

    // --- CORRECCIÓN DE SEGURIDAD: Si es un Coordinador de Reforma/Kids y no viene TerritorioID, forzar el suyo ---
    if ($level === 'mayordomo' && empty($territorio_id) && $reforma_filter) {
        $territorio_id = ($reforma_filter === 'kids') ? 8 : 1;
    }

    // --- ATERRIZAJE DIRECTO: Auto-detección de nivel si viene vacío ---

    if ($level === '') {
        if (in_array($currentUserRol, ['Pastor', 'Pastora', 'Admin'])) {
            $level = 'pastor';
        } else if ($currentUserRol === 'Mayordomo') {
            $level = 'mayordomo';
        } else if (stripos($currentUserRol, 'Enlace') !== false) {
            $level = 'enlace';
        } else {
            // Es un obrero de hormiga o no tiene un rol jerárquico reconocido
            $level = 'obrero';
            if (empty($etapa)) $etapa = 'alcance'; // Por defecto Alcance como pidió el usuario
        }
    }

    switch ($level) {
        case 'pastor':
            // CORRECCIÓN: Añadido 'Pastora' a la lista de roles permitidos
            // Permitir acceso a todos los usuarios logueados para la vista de dashboard
            $sql = "SELECT
                        t.id_territorio,
                        COALESCE(u.id, t.mayordomo_id) AS user_id,
                        t.mayordomo_id AS id,
                        t.mayordomo_id AS cedula,
                        COALESCE(NULLIF(TRIM(CONCAT(SUBSTRING_INDEX(a.nombre, ' ', 1), IF(LOCATE(' ', a.nombre) > 0, CONCAT(' ', SUBSTR(TRIM(SUBSTR(a.nombre, LOCATE(' ', a.nombre) + 1)), 1, 1)), ''), ' ', IF(LENGTH(SUBSTRING_INDEX(a.apellido, ' ', 1)) <= 3, SUBSTRING_INDEX(a.apellido, ' ', 2), SUBSTRING_INDEX(a.apellido, ' ', 1)))), ''), 'Sin Datos') AS nombre_real,
                        t.territorio AS nombre_territorio
                    FROM
                        TERRITORIOS t
                    LEFT JOIN
                        ALMAS a ON t.mayordomo_id = a.cedula
                    LEFT JOIN
                        USUARIOS u ON t.mayordomo_id = u.cedula
                    WHERE
                        t.mayordomo_id IS NOT NULL AND t.mayordomo_id != 0";
            
            // Filtrar por territorio si el usuario es Mayordomo (y no es Reforma/Kids)
            $currentUserRol = $_SESSION['user_rol'] ?? '';
            $currentUserId = $_SESSION['user_id'] ?? 0;
            $currentUserCedula = $_SESSION['user_cedula'] ?? 0;
            
            // Si es Reforma/Kids (tiene reforma_filter), le permitimos ver TODOS los territorios (como el Coordinador de Etapa)
            $is_network_super_user = $reforma_filter || in_array($currentUserRol, ['Pastor', 'Pastora', 'Admin', 'Coordinador de Alcance', 'Coordinador de Acompañamiento', 'Coordinador de Formación']);
            
            if ($currentUserRol === 'Mayordomo' && !$is_network_super_user) {
                $stmt_t = $conn->prepare("SELECT id_territorio FROM TERRITORIOS WHERE mayordomo_id = ? OR mayordomo_id = ?");
                $stmt_t->bind_param("ii", $currentUserCedula, $currentUserId);
                $stmt_t->execute();
                $res_t = $stmt_t->get_result();
                $row_t = $res_t->fetch_row();
                if ($row_t && !in_array($row_t[0], [1, 8])) {
                    $sql .= " AND t.id_territorio = " . (int)$row_t[0];
                }
                $stmt_t->close();
            }
            
            $sql .= " ORDER BY nombre_real ASC";
            $result = $conn->query($sql);
            $rows = $result->fetch_all(MYSQLI_ASSOC);
            $mayordomo_ids = array_column($rows, 'cedula');
            $batch_counts = getBatchCountsForMayordomos($conn, $mayordomo_ids, $reforma_filter);

            foreach ($rows as $row) {
                $row['nombre'] = $row['nombre_real'];
                $row['subtext'] = $row['nombre_territorio'];
                $row['counts'] = $batch_counts[$row['cedula']] ?? ['green' => 0, 'yellow' => 0, 'red' => 0, 'blue' => 0, 'total' => 0, 'total_911' => 0];
                
                if ($row['counts']['total'] > 0) {
                    $data[] = $row;
                }
            }
            break;

        case 'mayordomo':
            // BAIPÁS DE COORDINACION DE ETAPA: Si es un Coordinador de Etapa o Enlace de Reforma
            $is_coord = (stripos($currentUserRol, 'Coordinador') !== false || stripos(implode(',', $roles_raw), 'Coordinador') !== false);
            $is_reforma_enlace = ($reforma_filter && (stripos($currentUserRol, 'Enlace') !== false || stripos(implode(',', $roles_raw), 'Enlace') !== false));
            
            // Si es una petición de Territorio Específico (Reforma/Kids), NO entrar en el bypass de coordinación global
            $is_territory_view = !empty($territorio_id);
            
            // Si es Reforma Enlace o Coordinador con api_mode=coordinacion, mostrar lista global de ENLACES
            if ($user_network_stage && ($is_coord || $is_reforma_enlace) && !$is_territory_view) {



                // Si el usuario es un Enlace de Reforma y NO tiene api_mode=coordinacion, pero está en el nivel 'mayordomo', 
                // forzamos la vista de ENLACES si el usuario así lo requiere (Pseudo-Coordinador)
                // O si explícitamente se pidió 'coordinacion'
                if ($api_mode === 'coordinacion' || ($is_reforma_enlace && $level === 'mayordomo')) {
                    $rol_search = 'Enlace ' . ($user_network_stage === 'acompanamiento' ? 'Acompañamiento' : ($user_network_stage === 'formacion' ? 'Formación' : 'Alcance'));
                    
                    $sql = "SELECT DISTINCT 
                                u.id, 
                                COALESCE(NULLIF(TRIM(CONCAT(SUBSTRING_INDEX(a.nombre, ' ', 1), IF(LOCATE(' ', a.nombre) > 0, CONCAT(' ', SUBSTR(TRIM(SUBSTR(a.nombre, LOCATE(' ', a.nombre) + 1)), 1, 1)), ''), ' ', IF(LENGTH(SUBSTRING_INDEX(a.apellido, ' ', 1)) <= 3, SUBSTRING_INDEX(a.apellido, ' ', 2), SUBSTRING_INDEX(a.apellido, ' ', 1)))), ''), 'Sin Datos') AS nombre_real, 
                                u.rol, u.rol_secundario, u.rol_terciario,
                                (SELECT t.territorio FROM TERRITORIOS t WHERE t.enlace_alcance_id = u.id OR t.enlace_acompanamiento_id = u.id OR t.enlace_formacion_id = u.id LIMIT 1) AS nombre_territorio
                            FROM USUARIOS u
                            LEFT JOIN ALMAS a ON u.cedula = a.cedula
                            WHERE (u.rol LIKE ? OR u.rol_secundario LIKE ? OR u.rol_terciario LIKE ?)
                            ORDER BY nombre_real ASC";
                    
                    $rol_like = $rol_search . '%';
                    $stmt = execute_query($conn, $sql, [$rol_like, $rol_like, $rol_like]);
                    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
                    
                    foreach ($rows as $row) {
                        $row['nombre'] = $row['nombre_real'];
                        $row['subtext'] = $row['nombre_territorio'] ?: $row['rol'];
                        $row['etapa'] = $user_network_stage;
                        $row['counts'] = getCountsForEnlace($conn, $row['id'], $user_network_stage, null, $filterReformaArray);
                        $data[] = $row;
                    }
                    
                    $etapa_label = ($user_network_stage === 'alcance') ? 'Alcance' : (($user_network_stage === 'acompanamiento') ? 'Acompañamiento' : 'Formación');
                    $net_label = $reforma_filter ? ($reforma_filter === 'kids' ? ' Reforma Kids' : ' Reforma') : '';
    
                    echo json_encode([
                        'success' => true, 
                        'data' => $data, 
                        'level' => $level, 
                        'user_first_name' => $userFirstName,
                        'custom_title' => 'Coordinación ' . $etapa_label . $net_label
                    ]);
                    return;
                }
            }

            // BAIPÁS DE RED EXTRA: Si sigue siendo Reforma Enlace pero por alguna razón no entró arriba (ej. quiere sus OBREROS locales)
            // Esto solo se mantiene como fallback o si el frontend lo pide explícitamente sin api_mode
            if ($reforma_filter && stripos($currentUserRol, 'Enlace') !== false && $user_network_stage && $api_mode !== 'coordinacion') {
                // ... (Obreros de su etapa) ...
                $etapa_label = ($user_network_stage === 'alcance') ? 'Hacedores' : (($user_network_stage === 'acompanamiento') ? 'Acompañantes' : 'Mentores');
                $net_label = ($reforma_filter === 'kids') ? 'Kids' : 'Reforma';
                
                $sql = "
                    SELECT DISTINCT 
                        u.id, 
                        o.cedula,
                        o.nombre_completo as nombre, 
                        u.rol, 
                        u.rol_secundario, 
                        u.rol_terciario 
                    FROM OBREROS o
                    INNER JOIN USUARIOS u ON o.cedula = u.cedula
                    INNER JOIN " . getStageColumnMap()[$user_network_stage]['etapa_table'] . " ae ON o.cedula = ae." . getStageColumnMap()[$user_network_stage]['obrero_col'] . "
                    INNER JOIN ALMAS a ON ae.alma_id = a.alma_id
                    WHERE a.rango_edad_id IN (" . implode(',', $filterReformaArray) . ")
                    ORDER BY o.nombre_completo ASC";
                
                $stmt = execute_query($conn, $sql, []);
                $obreros = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
                
                foreach ($obreros as &$row) {
                    $row['counts'] = getCountsForObrero($conn, $row['cedula'], $user_network_stage, $filterReformaArray);
                    $row['type'] = 'obrero_global';
                    $row['etapa'] = $user_network_stage; // Forzar etapa correcta
                }
                
                echo json_encode([
                    'success' => true, 
                    'data' => $obreros, 
                    'level' => $level, 
                    'user_first_name' => $userFirstName,
                    'custom_title' => $etapa_label . ' ' . $net_label
                ]);
                return;
            }

            // 1. Determinar el identificador (Cédula o ID de Usuario)
            $identifier = null;
            if ($territorio_id && ($reforma_filter || in_array($currentUserRol, ['Pastor', 'Pastora', 'Admin']))) {
                // Para Reforma/Kids, el identificador principal es el Territorio mismo
                $mayordomo_cedula = 0; 
                $mayordomo_user_id = 0;
                // Al ponerlos en 0, la consulta WHERE (t.mayordomo_id = ? OR t.id_territorio = ?) 
                // funcionará exclusivamente por el id_territorio (1 o 8)
            } else {
                if (in_array($currentUserRol, ['Pastor', 'Pastora', 'Admin']) || $reforma_filter || $currentUserRol === 'Mayordomo') {
                    $identifier = $mayordomo_id ?: $currentUserId;
                }
                
                if (!$identifier) throw new Exception('ID de Mayordomo inválido o no autorizado.');

                $mayordomo_cedula = null;
                $mayordomo_user_id = null;

                if ($currentUserRol === 'Mayordomo' && !$reforma_filter) {
                    $mayordomo_cedula = $currentUserCedula;
                    $mayordomo_user_id = $currentUserId;
                } else {
                    $stmt_o = execute_query($conn, "SELECT cedula FROM OBREROS WHERE cedula = ? OR cedula = (SELECT cedula FROM USUARIOS WHERE id = ?)", [$identifier, $identifier]);
                    if ($row_o = $stmt_o->get_result()->fetch_assoc()) {
                        $mayordomo_cedula = $row_o['cedula'];
                        $stmt_u = execute_query($conn, "SELECT id FROM USUARIOS WHERE cedula = ?", [$mayordomo_cedula]);
                        $mayordomo_user_id = ($row_u = $stmt_u->get_result()->fetch_assoc()) ? $row_u['id'] : $mayordomo_cedula;
                    } else {
                        $stmt_u = execute_query($conn, "SELECT id, cedula FROM USUARIOS WHERE id = ? OR cedula = ?", [$identifier, $identifier]);
                        if ($row_u = $stmt_u->get_result()->fetch_assoc()) {
                            $mayordomo_user_id = $row_u['id'];
                            $mayordomo_cedula = $row_u['cedula'];
                        } else {
                            throw new Exception('Identidad no encontrada en el sistema.');
                        }
                    }
                }
            }


            // 2. SQL ACTUALIZADO: Buscar enlaces usando USUARIOS y ALMAS
            $sql = "
                SELECT 
                    u.id AS id,
                    COALESCE(NULLIF(TRIM(CONCAT(SUBSTRING_INDEX(a.nombre, ' ', 1), IF(LOCATE(' ', a.nombre) > 0, CONCAT(' ', SUBSTR(TRIM(SUBSTR(a.nombre, LOCATE(' ', a.nombre) + 1)), 1, 1)), ''), ' ', IF(LENGTH(SUBSTRING_INDEX(a.apellido, ' ', 1)) <= 3, SUBSTRING_INDEX(a.apellido, ' ', 2), SUBSTRING_INDEX(a.apellido, ' ', 1)))), ''), 'Sin Datos') AS nombre_real,
                    'Enlace Alcance' as rol,
                    t.territorio AS nombre_territorio, 
                    'alcance' as etapa_detectada, 
                    1 as sort_order 
                FROM TERRITORIOS t 
                JOIN USUARIOS u ON t.enlace_alcance_id = u.id 
                LEFT JOIN ALMAS a ON u.cedula = a.cedula 
                WHERE (t.mayordomo_id = ? OR t.mayordomo_id = ? OR t.id_territorio = ?) 

                UNION

                SELECT 
                    u.id AS id,
                    COALESCE(NULLIF(TRIM(CONCAT(SUBSTRING_INDEX(a.nombre, ' ', 1), IF(LOCATE(' ', a.nombre) > 0, CONCAT(' ', SUBSTR(TRIM(SUBSTR(a.nombre, LOCATE(' ', a.nombre) + 1)), 1, 1)), ''), ' ', IF(LENGTH(SUBSTRING_INDEX(a.apellido, ' ', 1)) <= 3, SUBSTRING_INDEX(a.apellido, ' ', 2), SUBSTRING_INDEX(a.apellido, ' ', 1)))), ''), 'Sin Datos') AS nombre_real, 
                    'Enlace Acompañamiento' as rol, 
                    t.territorio AS nombre_territorio, 
                    'acompanamiento' as etapa_detectada, 
                    2 as sort_order 
                FROM TERRITORIOS t 
                JOIN USUARIOS u ON t.enlace_acompanamiento_id = u.id 
                LEFT JOIN ALMAS a ON u.cedula = a.cedula 
                WHERE (t.mayordomo_id = ? OR t.mayordomo_id = ? OR t.id_territorio = ?)

                UNION

                SELECT 
                    u.id AS id,
                    COALESCE(NULLIF(TRIM(CONCAT(SUBSTRING_INDEX(a.nombre, ' ', 1), IF(LOCATE(' ', a.nombre) > 0, CONCAT(' ', SUBSTR(TRIM(SUBSTR(a.nombre, LOCATE(' ', a.nombre) + 1)), 1, 1)), ''), ' ', IF(LENGTH(SUBSTRING_INDEX(a.apellido, ' ', 1)) <= 3, SUBSTRING_INDEX(a.apellido, ' ', 2), SUBSTRING_INDEX(a.apellido, ' ', 1)))), ''), 'Sin Datos') AS nombre_real, 
                    'Enlace Formación' as rol,
                    t.territorio AS nombre_territorio, 
                    'formacion' as etapa_detectada, 
                    3 as sort_order 
                FROM TERRITORIOS t 
                JOIN USUARIOS u ON t.enlace_formacion_id = u.id 
                LEFT JOIN ALMAS a ON u.cedula = a.cedula 
                WHERE (t.mayordomo_id = ? OR t.mayordomo_id = ? OR t.id_territorio = ?) 

                ORDER BY sort_order ASC, nombre_real ASC";
                
                // Parámetros: [cedula, id, territorio_id] repetido 3 veces
                $stmt = execute_query($conn, $sql, [
                    $mayordomo_cedula, $mayordomo_user_id, (int)$territorio_id,
                    $mayordomo_cedula, $mayordomo_user_id, (int)$territorio_id,
                    $mayordomo_cedula, $mayordomo_user_id, (int)$territorio_id
                ]);
            
            $fetched_rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            
            // --- CONTEO MASIVO MULTI-ETAPA ---
            // Agrupamos los IDs de enlace por su etapa detectada para pedir sus conteos correctos
            $enlace_ids_by_stage = ['alcance' => [], 'acompanamiento' => [], 'formacion' => []];
            foreach ($fetched_rows as $row) {
                if (isset($enlace_ids_by_stage[$row['etapa_detectada']])) {
                    $enlace_ids_by_stage[$row['etapa_detectada']][] = $row['id'];
                }
            }

            $batch_counts = [];
            foreach ($enlace_ids_by_stage as $stg => $ids) {
                if (!empty($ids)) {
                    $stg_counts = getBatchCountsForEnlaces($conn, $ids, $stg, $filterReformaArray);
                    foreach ($stg_counts as $eid => $counts) {
                        $batch_counts[$stg][$eid] = $counts;
                    }
                }
            }
            
            foreach ($fetched_rows as $row) {
                $row['nombre'] = $row['nombre_real'];
                $enlaceEtapa = $row['etapa_detectada'];
                $row['etapa'] = $enlaceEtapa;
                $currentRole = $row['rol'];
                
                if (stripos($currentRole, 'Enlace') === false) {
                    $currentRole = 'Enlace ' . ucfirst($enlaceEtapa);
                    if ($enlaceEtapa === 'acompanamiento') $currentRole = 'Enlace Acompañamiento';
                    if ($enlaceEtapa === 'formacion') $currentRole = 'Enlace Formación';
                }

                $row['subtext'] = $currentRole;
                $row['counts'] = $batch_counts[$enlaceEtapa][$row['id']] ?? ['green' => 0, 'yellow' => 0, 'red' => 0, 'blue' => 0, 'total' => 0, 'total_911' => 0];
                $data[] = $row;
            }


            if ($territorio_id) {
                $net_label = ($reforma_filter === 'kids') ? 'Reforma Kids' : 'Reforma';
                $response_extra = ['custom_title' => "Territorio::{$net_label}"];
                echo json_encode(array_merge(['success' => true, 'data' => $data, 'level' => $level, 'user_first_name' => $userFirstName], $response_extra));
                return;
            }
            break;

            
        case 'enlace':
            // Si el usuario es de alto nivel o es de Reforma y mandó un ID, ver ese ID.
            $enlace_id_to_use = ((in_array($currentUserRol, ['Admin', 'Pastor', 'Pastora', 'Mayordomo']) || $reforma_filter) && $enlace_id) ? $enlace_id : $currentUserId;
            if (!$enlace_id_to_use) throw new Exception('ID de Enlace inválido o no autorizado.');

            // --- RESOLUCIÓN DE ID VS CÉDULA para el Enlace ---
            $enlace_resolved_id = $enlace_id_to_use;
            $enlace_resolved_cedula = 0;
            if ($enlace_id_to_use > 1000000) {
                $enlace_resolved_cedula = $enlace_id_to_use;
                $stmt_uid = execute_query($conn, "SELECT id FROM USUARIOS WHERE cedula = ?", [$enlace_id_to_use]);
                if ($row_uid = $stmt_uid->get_result()->fetch_assoc()) $enlace_resolved_id = $row_uid['id'];
            } else if ($enlace_id_to_use > 0) {
                $stmt_ced = execute_query($conn, "SELECT cedula FROM USUARIOS WHERE id = ?", [$enlace_id_to_use]);
                if ($row_ced = $stmt_ced->get_result()->fetch_assoc()) $enlace_resolved_cedula = $row_ced['cedula'];
            }

            $enlace_col = "t.enlace_{$etapa}_id";
            $subtext_label = ($etapa === 'alcance') ? 'Hacedor' : (($etapa === 'acompanamiento') ? 'Acompañante' : 'Mentor');

            $etapa_map = getStageColumnMap()[$etapa];
            $hide_statuses_sql = "";
            $sql_params = [$enlace_resolved_id, (int)$enlace_resolved_cedula];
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
                        OBREROS o
                    JOIN ALMAS a ON o.cedula = a.cedula
                    JOIN {$etapa_map['etapa_table']} et ON o.cedula = et.{$etapa_map['obrero_col']}
                    LEFT JOIN TERRITORIOS t ON o.territorio_id = t.id_territorio
                    WHERE ({$enlace_col} = ? OR {$enlace_col} = ?) AND o.activo = 1 AND o.cedula != 0
                    $hide_statuses_sql";

            if ($territorio_id) {
                $sql .= " AND t.id_territorio = ?";
                $sql_params[] = (int)$territorio_id;
            }

            // Filtrar por Mayordomo (Territorio) si aplica
            $mayordomo_filter = null;
            if ($currentUserRol === 'Mayordomo' && !$reforma_filter) $mayordomo_filter = $currentUserCedula;
            elseif ($mayordomo_id && !$reforma_filter) $mayordomo_filter = $mayordomo_id;

            if ($mayordomo_filter) {
                $sql .= " AND t.mayordomo_id = ?";
                $sql_params[] = $mayordomo_filter;
            }

            $sql .= " ORDER BY nombre_completo";

            $stmt = execute_query($conn, $sql, $sql_params);
            $results = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $obrero_cedulas = array_column($results, 'cedula');
            $batch_counts = getBatchCountsForObreros($conn, $obrero_cedulas, $etapa, $filterReformaArray);

            foreach ($results as $row) {
                $obrero_cedula = $row['cedula'];
                $counts = $batch_counts[$obrero_cedula] ?? ['green' => 0, 'yellow' => 0, 'red' => 0, 'blue' => 0, 'total' => 0, 'total_911' => 0];
                if ($counts['total'] > 0) {
                    $row['id'] = $obrero_cedula;
                    $row['nombre'] = $row['nombre_completo'];
                    $row['subtext'] = $subtext_label;
                    $row['counts'] = $counts;
                    $data[] = $row;
                }
            }
            break;

        case 'obrero':
            error_log("DEBUG OBRERO: Start resolution. rol={$currentUserRol}, cedula_param={$obrero_cedula_param}, session_cedula={$currentUserCedula}, session_id={$currentUserId}");
            
            // Intentar usar la cédula provista por parámetro
            $obrero_cedula_to_use = $obrero_cedula_param;
            
            // Si no viene por parámetro, usar la de la sesión del usuario actual
            if (!$obrero_cedula_to_use) {
                $obrero_cedula_to_use = $currentUserCedula;
                error_log("DEBUG OBRERO: Parameter empty, using session_cedula: {$obrero_cedula_to_use}");
            }
            
            // Si aún no tenemos cédula (ej. logueado por rol o sesión parcial), intentamos buscar la del Obrero asociada a su ID de usuario
            if (!$obrero_cedula_to_use && $currentUserId) {
                $stmt_o = execute_query($conn, "SELECT cedula FROM OBREROS WHERE cedula = ? OR cedula = (SELECT cedula FROM USUARIOS WHERE id = ?)", [$currentUserId, $currentUserId]);
                $row_o = $stmt_o->get_result()->fetch_assoc();
                if ($row_o) {
                    $obrero_cedula_to_use = $row_o['cedula'];
                    error_log("DEBUG OBRERO: Found cedula via currentUserId={$currentUserId} query: {$obrero_cedula_to_use}");
                } else {
                    error_log("DEBUG OBRERO: Query by currentUserId={$currentUserId} returned no results in OBREROS.");
                }
            }
            
            // Si la cédula provista es en realidad un ID de usuario (caso de fallback de JS en desktop/mobile)
            // Validamos si existe un obrero con esta cédula. Si no existe, pero sí existe un usuario con este ID, buscamos su cédula.
            if ($obrero_cedula_to_use) {
                $stmt_v = execute_query($conn, "SELECT COUNT(*) as cant FROM OBREROS WHERE cedula = ?", [$obrero_cedula_to_use]);
                $row_v = $stmt_v->get_result()->fetch_assoc();
                error_log("DEBUG OBRERO: Validation check in OBREROS for {$obrero_cedula_to_use}. Count: {$row_v['cant']}");
                if ($row_v['cant'] == 0) {
                    // No hay obrero con esa cédula. ¿Podría ser un ID de usuario?
                    $stmt_u = execute_query($conn, "SELECT cedula FROM USUARIOS WHERE id = ? OR cedula = ?", [$obrero_cedula_to_use, $obrero_cedula_to_use]);
                    $row_u = $stmt_u->get_result()->fetch_assoc();
                    if ($row_u && $row_u['cedula']) {
                        $obrero_cedula_to_use = $row_u['cedula'];
                        error_log("DEBUG OBRERO: Resolved user ID to cedula via USUARIOS table: {$obrero_cedula_to_use}");
                    } else {
                        error_log("DEBUG OBRERO: Could not resolve {$obrero_cedula_to_use} to a user cedula in USUARIOS table.");
                    }
                }
            }

            error_log("DEBUG OBRERO: Final resolved cedula: " . ($obrero_cedula_to_use ?? "NULL"));

            if (!$obrero_cedula_to_use) {
                throw new Exception('Cédula de Obrero inválida o no encontrada.');
            }
            
            $data = getAlmasForObrero($conn, $obrero_cedula_to_use, $etapa, $filterReformaArray, $territorio_id);
            break;

        case 'all_obreros':
            // Lista plana de obreros (para Pastor o Mayordomo)
            $reformaWhereAlcance = "";
            $reformaWhereAcomp = "";
            $reformaWhereForm = "";
            
            if ($filterReformaArray) {
                $ids = implode(',', $filterReformaArray);
                $reformaWhereAlcance = " AND a2.rango_edad_id IN ($ids)";
                $reformaWhereAcomp = " AND a3.rango_edad_id IN ($ids)";
                $reformaWhereForm = " AND a4.rango_edad_id IN ($ids)";
            }

            $sql = "SELECT o.cedula, COALESCE(NULLIF(TRIM(CONCAT(SUBSTRING_INDEX(a.nombre, ' ', 1), IF(LOCATE(' ', a.nombre) > 0, CONCAT(' ', SUBSTR(TRIM(SUBSTR(a.nombre, LOCATE(' ', a.nombre) + 1)), 1, 1)), ''), ' ', IF(LENGTH(SUBSTRING_INDEX(a.apellido, ' ', 1)) <= 3, SUBSTRING_INDEX(a.apellido, ' ', 2), SUBSTRING_INDEX(a.apellido, ' ', 1)))), ''), 'Sin Datos') AS nombre_completo, t.territorio as nombre_territorio 
                    FROM OBREROS o 
                    JOIN ALMAS a ON o.cedula = a.cedula 
                    LEFT JOIN TERRITORIOS t ON o.territorio_id = t.id_territorio 
                    WHERE o.activo = 1 AND o.cedula != 0
                    AND (
                        EXISTS (SELECT 1 FROM ETAPA_ALCANCE ea JOIN ALMAS a2 ON ea.alma_id = a2.alma_id WHERE ea.cedula_hacedor = o.cedula AND ea.estatus_alcance_id NOT IN (4, 5) $reformaWhereAlcance)
                        OR
                        EXISTS (SELECT 1 FROM ETAPA_ACOMPANAMIENTO eac JOIN ALMAS a3 ON eac.alma_id = a3.alma_id WHERE eac.cedula_acompanante = o.cedula AND eac.estatus_acompanamiento_id NOT IN (5, 6, 7) $reformaWhereAcomp)
                        OR
                        EXISTS (SELECT 1 FROM ETAPA_FORMACION ef JOIN ALMAS a4 ON ef.alma_id = a4.alma_id WHERE ef.cedula_mentor = o.cedula AND ef.estatus_formacion_id NOT IN (6, 7) $reformaWhereForm)
                    )";

            
            $params = [];
            
            if ($currentUserRol === 'Mayordomo' && !$reforma_filter) {
                // Filtrar por territorio del Mayordomo
                $mayordomo_identifier = $_GET['mayordomo_id'] ?? $currentUserId;
                
                $stmt_t = execute_query($conn, "SELECT id_territorio FROM TERRITORIOS WHERE mayordomo_id = (SELECT cedula FROM USUARIOS WHERE id = ?) OR mayordomo_id = ?", [$mayordomo_identifier, $mayordomo_identifier]);
                $res_t = $stmt_t->get_result();
                $terr_ids = [];
                while($row_t = $res_t->fetch_row()) $terr_ids[] = $row_t[0];
                
                if (!empty($terr_ids)) {
                    $ids_str = implode(',', $terr_ids);
                    $sql .= " AND o.territorio_id IN ($ids_str)";
                } else {
                    $sql .= " AND 1=0"; // No territory found
                }
            }
            
            $sql .= " ORDER BY nombre_completo";
            $stmt = execute_query($conn, $sql, $params);
            $result = $stmt->get_result();
            
            // --- OPTIMIZACIÓN: Precargar todos los obreros primero para evitar el problema N+1 ---
            $obreros_list = [];
            $obrero_cedulas = [];
            while ($row = $result->fetch_assoc()) {
                $obreros_list[] = $row;
                $obrero_cedulas[] = $row['cedula'];
            }

            // Precarga de conteos masivos en solo 3 consultas globales (una por etapa)
            $batchAlcance = ($level === 'all_obreros' || empty($etapa) || $etapa === 'alcance') ? getBatchCountsForObreros($conn, $obrero_cedulas, 'alcance', $filterReformaArray) : [];
            $batchAcompanamiento = ($level === 'all_obreros' || empty($etapa) || $etapa === 'acompanamiento') ? getBatchCountsForObreros($conn, $obrero_cedulas, 'acompanamiento', $filterReformaArray) : [];
            $batchFormacion = ($level === 'all_obreros' || empty($etapa) || $etapa === 'formacion') ? getBatchCountsForObreros($conn, $obrero_cedulas, 'formacion', $filterReformaArray) : [];

            foreach ($obreros_list as $row) {
                $obrero_cedula = $row['cedula'];
                $countsAlcance = $batchAlcance[$obrero_cedula] ?? ['green' => 0, 'yellow' => 0, 'red' => 0, 'blue' => 0, 'total' => 0, 'total_911' => 0];
                $countsAcomp = $batchAcompanamiento[$obrero_cedula] ?? ['green' => 0, 'yellow' => 0, 'red' => 0, 'blue' => 0, 'total' => 0, 'total_911' => 0];
                $countsForm = $batchFormacion[$obrero_cedula] ?? ['green' => 0, 'yellow' => 0, 'red' => 0, 'blue' => 0, 'total' => 0, 'total_911' => 0];

                if ($level !== 'all_obreros' && isset($etapa) && !empty($etapa)) {
                    // Si estamos en una etapa específica (modo jerarquía), usar solo los conteos de esa etapa
                    $currentCounts = ($etapa === 'alcance') ? $countsAlcance : (($etapa === 'acompanamiento') ? $countsAcomp : $countsForm);
                    if ($currentCounts['total'] == 0) continue;
                    $totalCounts = $currentCounts;
                } else {
                    $totalCounts = [
                        'green' => $countsAlcance['green'] + $countsAcomp['green'] + $countsForm['green'],
                        'yellow' => $countsAlcance['yellow'] + $countsAcomp['yellow'] + $countsForm['yellow'],
                        'red' => $countsAlcance['red'] + $countsAcomp['red'] + $countsForm['red'],
                        'blue' => $countsAlcance['blue'] + $countsAcomp['blue'] + $countsForm['blue'],
                        'total' => $countsAlcance['total'] + $countsAcomp['total'] + $countsForm['total'],
                        'total_911' => ($countsAlcance['total_911'] ?? 0) + ($countsAcomp['total_911'] ?? 0) + ($countsForm['total_911'] ?? 0),
                        'by_stage' => [
                            'alcance' => $countsAlcance['total'],
                            'acompanamiento' => $countsAcomp['total'],
                            'formacion' => $countsForm['total']
                        ]
                    ];
                    if ($totalCounts['total'] == 0) continue;
                }

                
                $row['id'] = $obrero_cedula;
                $row['nombre'] = $row['nombre_completo'];
                $row['subtext'] = $row['nombre_territorio'] ?? 'Sin Territorio';
                $row['counts'] = $totalCounts;
                $data[] = $row;
            }
            break;

        default:
            throw new Exception('Nivel de jerarquía no reconocido.');
    }

    echo json_encode(['success' => true, 'data' => $data, 'level' => $level, 'user_first_name' => $userFirstName]);
}

// --- FIN DE ARCHIVO ---
