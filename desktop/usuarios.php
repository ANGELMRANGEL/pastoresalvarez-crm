<?php
require_once '../includes/auth_check.php';

// Roles con acceso a esta página
$allowed_roles = ['Admin', 'Pastor', 'Coordinador de Alcance', 'Coordinador de Acompañamiento', 'Coordinador de Formación', 'Coordinador de Enlace'];
if (!in_array($_SESSION['role'], $allowed_roles)) {
    header("location: dashboard.php");
    exit;
}

ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once '../includes/db_connection.php';

// --- Mapa de roles que ocupan una columna en la tabla TERRITORIOS (DUEÑOS/ROLES) ---
$territory_owner_map = [
    'Pastor' => 'pastor_id',
    'Enlace Alcance' => 'enlace_alcance_id',
    'Enlace Acompañamiento' => 'enlace_acompanamiento_id',
    'Enlace Formación' => 'enlace_formacion_id',
    'Mayordomo' => 'mayordomo_id' 
];


// --- Mapa de configuración de Roles de OBRERO (Para ser asignados a un Enlace) ---
$enlace_role_map = [
    'Enlace Alcance' => [
        'columna_id' => 'enlace_alcance_id',
        'obrero_flag' => 'hacedor',
        'nombre_plural' => 'Hacedores',
        'input_name' => 'hacedores_asignados',
        'js_key_plural' => 'hacedores'
    ],
    'Enlace Acompañamiento' => [
        'columna_id' => 'enlace_acompanamiento_id',
        'obrero_flag' => 'acompanante',
        'nombre_plural' => 'Acompañantes',
        'input_name' => 'acompanantes_asignados',
        'js_key_plural' => 'acompanantes'
    ],
    'Enlace Formación' => [
        'columna_id' => 'enlace_formacion_id',
        'obrero_flag' => 'mentor',
        'nombre_plural' => 'Mentores',
        'input_name' => 'mentores_asignados',
        'js_key_plural' => 'mentores'
    ]
];

// --- Mapa de configuración de Roles de ENLACE (Para ser asignados a un Territorio/Mayordomo) ---
$mayordomo_enlace_config = [
    'Enlace Alcance' => [
        'columna_id' => 'enlace_alcance_id',
        'nombre_singular' => 'Enlace Alcance',
        'input_name' => 'enlace_alcance_asignado',
        'js_key' => 'alcance',
        'select_id' => 13 // ID de "Sin Enlace" por defecto para esta etapa
    ],
    'Enlace Acompañamiento' => [
        'columna_id' => 'enlace_acompanamiento_id',
        'nombre_singular' => 'Enlace Acompañamiento',
        'input_name' => 'enlace_acompanamiento_asignado',
        'js_key' => 'acompanamiento',
        'select_id' => 14
    ],
    'Enlace Formación' => [
        'columna_id' => 'enlace_formacion_id',
        'nombre_singular' => 'Enlace Formación',
        'input_name' => 'enlace_formacion_asignado',
        'js_key' => 'formacion',
        'select_id' => 15
    ]
];

// --- Lógica para el enlace de "volver" ---
$back_link = 'dashboard.php';
if (isset($_GET['tab'])) {
    $back_link .= '?tab=' . urlencode($_GET['tab']);
}

// --- AJAX HANDLER: OBTENER OBREROS ASIGNADOS A UN ENLACE ---
if (isset($_GET['action']) && $_GET['action'] === 'get_assigned_obreros' && isset($_GET['user_id'])) {
    header('Content-Type: application/json');
    $userId = filter_input(INPUT_GET, 'user_id', FILTER_VALIDATE_INT);
    $rol = $_GET['rol'] ?? '';

    if (!$userId || !isset($enlace_role_map[$rol])) {
        echo json_encode(['status' => 'error', 'message' => 'ID de usuario o rol de enlace inválido.']);
        exit;
    }

    $role_config = $enlace_role_map[$rol];
    $column_to_check = $role_config['columna_id'];
    
    $obreros_ids = [];
    try {
        $stmt = $conn->prepare("SELECT cedula FROM OBREROS WHERE {$column_to_check} = ?");
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) {
            $obreros_ids[] = (string)$row['cedula'];
        }
        $stmt->close();
        echo json_encode(['status' => 'success', 'cedulas' => $obreros_ids]);
    } catch (Exception $e) {
        echo json_encode(['status' => 'error', 'message' => 'Error al obtener obreros asignados: ' . $e->getMessage()]);
    }
    exit;
}

// --- AJAX HANDLER: OBTENER ENLACES ASIGNADOS A UN TERRITORIO (Mayordomo) ---
if (isset($_GET['action']) && $_GET['action'] === 'get_assigned_enlaces' && isset($_GET['territorio_id'])) {
    header('Content-Type: application/json');
    $territorioId = filter_input(INPUT_GET, 'territorio_id', FILTER_VALIDATE_INT);

    if (!$territorioId) {
        echo json_encode(['status' => 'error', 'message' => 'ID de territorio inválido.']);
        exit;
    }

    $assigned_enlaces = [];
    try {
        $stmt = $conn->prepare("SELECT enlace_alcance_id, enlace_acompanamiento_id, enlace_formacion_id FROM TERRITORIOS WHERE id_territorio = ?");
        $stmt->bind_param("i", $territorioId);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($row = $result->fetch_assoc()) {
            foreach ($mayordomo_enlace_config as $config) {
                $columna = $config['columna_id'];
                $js_key = $config['js_key'];
                $assigned_id = (int)$row[$columna] > 0 ? (string)$row[$columna] : (string)$config['select_id']; 
                $assigned_enlaces[$js_key] = $assigned_id;
            }
        }
        $stmt->close();
        echo json_encode(['status' => 'success', 'enlaces' => $assigned_enlaces]);
    } catch (Exception $e) {
        echo json_encode(['status' => 'error', 'message' => 'Error al obtener enlaces asignados: ' . $e->getMessage()]);
    }
    exit;
}

$page_title = 'Gestión de Usuarios';
$mensaje = '';
$error = '';

// --- LÓGICA DE ROLES: Consolidar todos los roles en una sola lista ---
$all_system_roles = [
    'Admin', 'Pastor', 'Auditor', 'Mayordomo',
    'Coordinador de Alcance', 'Coordinador de Acompañamiento', 'Coordinador de Formación', 
    'Coordinador Toma de Datos', 'Coordinador de Evangelismo', 'Coordinador de Encuentro', 'Coordinador de Enlace', 
    'Enlace Alcance', 'Enlace Acompañamiento', 'Enlace Formación'
];
sort($all_system_roles); 

$roles_permitidos_formulario = $all_system_roles;
$roles_secundarios_permitidos = $all_system_roles;


// --- OBTENER TODOS LOS ENLACES DISPONIBLES (Para la asignación a Territorios) ---
$available_enlaces = [];
try {
    $all_owner_roles_keys = array_keys($territory_owner_map); 
    $roles_for_query = $all_owner_roles_keys; 
    $roles_for_query_placeholders = implode(',', array_fill(0, count($roles_for_query), '?'));

    $sql = "SELECT u.id, CONCAT(SUBSTRING_INDEX(a.nombre, ' ', 1), ' ', SUBSTRING_INDEX(a.apellido, ' ', 1)) as nombre_real, u.rol, u.rol_secundario FROM USUARIOS u LEFT JOIN ALMAS a ON u.cedula = a.cedula WHERE u.rol IN ({$roles_for_query_placeholders}) OR u.rol_secundario IN ({$roles_for_query_placeholders}) ORDER BY nombre_real ASC";
    $stmt = $conn->prepare($sql);
    
    $types = str_repeat('s', count($roles_for_query) * 2);
    $stmt->bind_param($types, ...array_merge($roles_for_query, $roles_for_query));
    $stmt->execute();
    $result = $stmt->get_result();
    
    while ($row = $result->fetch_assoc()) {
        $available_enlaces[] = $row;
    }
    $stmt->close();
    
    foreach ($mayordomo_enlace_config as $config) {
        $id = $config['select_id'];
        $nombre_sin_enlace = "Sin Enlace (" . substr($config['nombre_singular'], strpos($config['nombre_singular'], ' ') + 1) . ")"; 
        if (!in_array($id, array_column($available_enlaces, 'id'))) {
             $available_enlaces[] = ['id' => $id, 'nombre_real' => $nombre_sin_enlace, 'rol' => $config['nombre_singular'], 'rol_secundario' => NULL];
        }
    }
    
} catch (Exception $e) {
    $error .= " Error al cargar los enlaces disponibles: " . $e->getMessage();
}

// --- LÓGICA DE CRUD DE USUARIOS (POST) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (isset($_POST['action_add']) || isset($_POST['action_update']))) {
    $action = isset($_POST['action_add']) ? 'add' : 'update';
    $cedula = trim($_POST['cedula'] ?? '');
    $nombre_usuario = trim($_POST['nombre_usuario'] ?? '');
    $pin = trim($_POST['pin'] ?? '');
    
    $territorio_id_raw = filter_input(INPUT_POST, 'territorio_id', FILTER_VALIDATE_INT); 
    $territorio_id = $territorio_id_raw === false || $territorio_id_raw === 0 ? NULL : $territorio_id_raw; 
    
    $rol_principal = $_POST['rol_principal'] ?? '';
    $rol_secundario = $_POST['rol_secundario'] ?? NULL;
    
    $usuario_id = filter_input(INPUT_POST, 'usuario_id', FILTER_VALIDATE_INT);
    
    $enlace_alcance_asignado = filter_input(INPUT_POST, $mayordomo_enlace_config['Enlace Alcance']['input_name'], FILTER_VALIDATE_INT);
    $enlace_acompanamiento_asignado = filter_input(INPUT_POST, $mayordomo_enlace_config['Enlace Acompañamiento']['input_name'], FILTER_VALIDATE_INT);
    $enlace_formacion_asignado = filter_input(INPUT_POST, $mayordomo_enlace_config['Enlace Formación']['input_name'], FILTER_VALIDATE_INT);
    
    $rol_secundario = empty($rol_secundario) ? NULL : $rol_secundario;
    $is_mayordomo_in_roles = ($rol_principal === 'Mayordomo' || $rol_secundario === 'Mayordomo'); 
    
    if (empty($nombre_usuario) || empty($rol_principal)) {
        $error = "El nombre de usuario y el rol principal son obligatorios.";
    } elseif (($action === 'add' || !empty($pin)) && (!ctype_digit($pin) || strlen($pin) > 6)) {
        $error = "El PIN debe ser numérico y de hasta 6 dígitos.";
    } elseif ($is_mayordomo_in_roles && $territorio_id === NULL) {
        $error = "El Coordinador Territorial debe tener un Territorio asignado.";
    } else {
        
        $conn->begin_transaction();
        try {
            // 1. AÑADIR/ACTUALIZAR USUARIO
            if ($action === 'add') {
                $stmt = $conn->prepare("INSERT INTO USUARIOS (cedula, nombre_usuario, pin, rol, rol_secundario, territorio_id) VALUES (?, ?, ?, ?, ?, ?)");
                $stmt->bind_param("sssssi", $cedula, $nombre_usuario, $pin, $rol_principal, $rol_secundario, $territorio_id);
                $stmt->execute();
                $usuario_id = $conn->insert_id;
                $stmt->close();
                $mensaje = "Usuario '{$nombre_usuario}' añadido correctamente.";
            } elseif ($action === 'update' && $usuario_id) {
                $sql_update_pin = "UPDATE USUARIOS SET cedula = ?, nombre_usuario = ?, pin = ?, rol = ?, rol_secundario = ?, territorio_id = ? WHERE id = ?";
                $sql_no_pin = "UPDATE USUARIOS SET cedula = ?, nombre_usuario = ?, rol = ?, rol_secundario = ?, territorio_id = ? WHERE id = ?";
                
                $sql = !empty($pin) ? $sql_update_pin : $sql_no_pin;
                $stmt = $conn->prepare($sql);
                
                if (!empty($pin)) {
                    $stmt->bind_param("sssssii", $cedula, $nombre_usuario, $pin, $rol_principal, $rol_secundario, $territorio_id, $usuario_id);
                } else {
                    $stmt->bind_param("ssssii", $cedula, $nombre_usuario, $rol_principal, $rol_secundario, $territorio_id, $usuario_id);
                }
                $stmt->execute();
                $stmt->close();
                $mensaje = "Usuario '{$nombre_usuario}' actualizado correctamente.";
            }
            
            // LIMPIEZA GLOBAL DE ASIGNACIONES ANTIGUAS (antes de reasignar)
            if ($action === 'update' && $usuario_id) {
                $all_territory_owner_cols = array_values($territory_owner_map); 
                foreach ($all_territory_owner_cols as $col) {
                    $stmt_clear = $conn->prepare("UPDATE TERRITORIOS SET {$col} = NULL WHERE {$col} = ?");
                    $stmt_clear->bind_param("i", $usuario_id);
                    $stmt_clear->execute();
                    $stmt_clear->close();
                }
            }

            // GESTIONAR ASIGNACIONES EN TERRITORIOS
            if ($territorio_id) {
                $roles_to_assign = array_unique(array_filter([$rol_principal, $rol_secundario]));
                $update_message_parts = [];
                
                foreach ($roles_to_assign as $role) {
                    if (isset($territory_owner_map[$role])) {
                        $columna = $territory_owner_map[$role];
                        $stmt_owner = $conn->prepare("UPDATE TERRITORIOS SET {$columna} = ? WHERE id_territorio = ?");
                        $stmt_owner->bind_param("ii", $usuario_id, $territorio_id); 
                        $stmt_owner->execute();
                        $stmt_owner->close();
                        $update_message_parts[] = $role;
                    }
                }
                
                if (!empty($update_message_parts)) {
                    $mensaje .= " Roles de dueño (" . implode(', ', $update_message_parts) . ") asignados al territorio.";
                }

                // ASIGNACIONES DE ENLACES SUBYACENTES (Solo si el Mayordomo está entre los roles)
                if ($is_mayordomo_in_roles) {
                    $alcance_val = ($enlace_alcance_asignado && $enlace_alcance_asignado < 100) ? $enlace_alcance_asignado : NULL;
                    $acompa_val = ($enlace_acompanamiento_asignado && $enlace_acompanamiento_asignado < 100) ? $enlace_acompanamiento_asignado : NULL;
                    $formacion_val = ($enlace_formacion_asignado && $enlace_formacion_asignado < 100) ? $enlace_formacion_asignado : NULL;

                    $update_enlace_sql = "UPDATE TERRITORIOS SET enlace_alcance_id = ?, enlace_acompanamiento_id = ?, enlace_formacion_id = ? WHERE id_territorio = ?";
                    $stmt_enlace = $conn->prepare($update_enlace_sql);
                    $stmt_enlace->bind_param("iiii", $alcance_val, $acompa_val, $formacion_val, $territorio_id);
                    $stmt_enlace->execute();
                    $stmt_enlace->close();
                    $mensaje .= " Asignaciones de Enlaces subordinados actualizadas.";
                }
            }
            
            // GESTIONAR ASIGNACIONES DE OBREROS (Si el rol principal O secundario es de Enlace)
            $roles_to_check_for_obreros = array_unique(array_filter([$rol_principal, $rol_secundario]));
            $roles_enlace_to_manage = array_intersect($roles_to_check_for_obreros, array_keys($enlace_role_map));

            foreach ($roles_enlace_to_manage as $enlace_rol) {
                $role_config = $enlace_role_map[$enlace_rol];
                $columna_id = $role_config['columna_id'];
                $input_name = $role_config['input_name'];
                
                $obreros_a_asignar = $_POST[$input_name] ?? [];

                // Desvincular obreros previamente asignados a este usuario para este rol
                $stmt_clear = $conn->prepare("UPDATE OBREROS SET {$columna_id} = 0 WHERE {$columna_id} = ?");
                $stmt_clear->bind_param("i", $usuario_id);
                $stmt_clear->execute();
                $stmt_clear->close();

                // Asignar los nuevos obreros
                if (!empty($obreros_a_asignar)) {
                    $placeholders = implode(',', array_fill(0, count($obreros_a_asignar), '?'));
                    $stmt_assign = $conn->prepare("UPDATE OBREROS SET {$columna_id} = ? WHERE cedula IN ({$placeholders})");
                    $types = 'i' . str_repeat('s', count($obreros_a_asignar));
                    $bind_params = array_merge([$usuario_id], $obreros_a_asignar);
                    $stmt_assign->bind_param($types, ...$bind_params);
                    $stmt_assign->execute();
                    $stmt_assign->close();
                    $mensaje .= " Asignaciones de {$role_config['nombre_plural']} para {$enlace_rol} actualizadas.";
                }
            }

            $conn->commit();
        } catch (Exception $e) {
            $conn->rollback();
            $error = "Ocurrió un error en la operación: " . $e->getMessage();
            $mensaje = '';
        }
    }
}

// ELIMINAR USUARIO
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_delete'])) {
    $usuario_id = filter_input(INPUT_POST, 'usuario_id', FILTER_VALIDATE_INT);
    if ($usuario_id) {
        if ($usuario_id == $_SESSION['userid']) {
            $error = "No puedes eliminar tu propia cuenta.";
        } else {
            $conn->begin_transaction();
            try {
                // Desvincular de TERRITORIOS
                $cols_to_clear = array_unique(array_values($territory_owner_map)); 
                foreach ($cols_to_clear as $col) {
                    $stmt_unassign_terr = $conn->prepare("UPDATE TERRITORIOS SET {$col} = NULL WHERE {$col} = ?");
                    $stmt_unassign_terr->bind_param("i", $usuario_id);
                    $stmt_unassign_terr->execute();
                    $stmt_unassign_terr->close();
                }

                // Desvincular de OBREROS
                foreach ($enlace_role_map as $config) {
                    $columna_id = $config['columna_id'];
                    $stmt_unassign = $conn->prepare("UPDATE OBREROS SET {$columna_id} = 0 WHERE {$columna_id} = ?");
                    $stmt_unassign->bind_param("i", $usuario_id);
                    $stmt_unassign->execute();
                    $stmt_unassign->close();
                }

                // Eliminar el usuario
                $stmt_delete = $conn->prepare("DELETE FROM USUARIOS WHERE id = ?");
                $stmt_delete->bind_param("i", $usuario_id);
                $stmt_delete->execute();
                $stmt_delete->close();
                
                $conn->commit();
                $mensaje = "Usuario eliminado y todas las asignaciones desvinculadas correctamente.";
            } catch (Exception $e) {
                $conn->rollback();
                $error = "Error al eliminar el usuario: " . $e->getMessage();
            }
        }
    }
}

// --- OBTENER DATOS PARA MOSTRAR ---
$usuarios = [];
$obreros = ['hacedores' => [], 'acompanantes' => [], 'mentores' => []];
$territorios_map = [];

try {
    // 1. Obtener Territorios
    $result_terr = $conn->query("SELECT id_territorio, territorio, mayordomo_id FROM TERRITORIOS");
    while ($row = $result_terr->fetch_assoc()) {
        $territorios_map[$row['id_territorio']] = $row;
    }
    
    // 2. Obtener todos los usuarios
    $result_users = $conn->query("SELECT u.id, CONCAT(a.nombre, ' ', a.apellido) as nombre_real, u.nombre_usuario, a.telefono, u.rol, u.rol_secundario, u.territorio_id, u.pin, u.cedula FROM USUARIOS u LEFT JOIN ALMAS a ON u.cedula = a.cedula WHERE u.nombre_usuario != 'Sin enlace' AND u.nombre_usuario != 'sinmayordomo' ORDER BY nombre_real ASC");
    while ($row = $result_users->fetch_assoc()) {
        $row['territorio_nombre'] = $territorios_map[$row['territorio_id']]['territorio'] ?? '';
        $usuarios[] = $row;
    }

    // 3. Obtener Obreros 
    $obreros_sql = "SELECT O.cedula, CONCAT(SUBSTRING_INDEX(A.nombre, ' ', 1), ' ', SUBSTRING_INDEX(A.apellido, ' ', 1)) AS nombre_completo, O.enlace_alcance_id, O.enlace_acompanamiento_id, O.enlace_formacion_id, O.hacedor, O.acompanante, O.mentor 
                    FROM OBREROS O JOIN ALMAS A ON O.cedula = A.cedula 
                    WHERE O.activo = 1";
    $result_obreros = $conn->query($obreros_sql);
    while($row = $result_obreros->fetch_assoc()) {
        if ($row['hacedor'] == 1) $obreros['hacedores'][] = $row;
        if ($row['acompanante'] == 1) $obreros['acompanantes'][] = $row;
        if ($row['mentor'] == 1) $obreros['mentores'][] = $row;
    }

} catch (Exception $e) {
    $error = "Error al cargar los datos: " . $e->getMessage();
}

// Mapeo de IDs de Usuario a Nombres (para el JS del Dual List Manager)
$all_usuarios_map = array_column($usuarios, 'nombre_real', 'id');
$all_usuarios_map[13] = 'Sin Enlace Alcance';
$all_usuarios_map[14] = 'Sin Enlace Acompañamiento';
$all_usuarios_map[15] = 'Sin Enlace Formación';

require_once '../includes/sidebar.php';
?>

<style>
    /* Estilos Generales y Reseteo */
    *, *::before, *::after { box-sizing: border-box; }
    
    /* Variables de Color */
    :root {
        --color-primario: #2665ae;
        --color-primario-hover: #1e4a7b;
        --color-secundario: #6c757d;
        --color-blanco: #ffffff;
        --color-texto: #343a40;
        --color-borde: #dee2e6;
        --sombra-contenedor: 0 4px 12px rgba(0, 0, 0, 0.08);
        --fondo-pagina: #f8f9fa;
    }
    
    /* Layout y Contenedores */
    .container--compact { 
        width: 95%; 
        min-height: 85vh; 
        max-width: 1200px; 
        position: relative;
        background-color: var(--color-blanco);
        padding: 25px;
        border-radius: 12px;
        box-shadow: var(--sombra-contenedor);
    }
    .page-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 25px;
        padding-bottom: 20px;
        border-bottom: 1px solid var(--color-borde);
    }

    /* Botones de Acción Global */
    .btn { 
        background-color: var(--color-primario); 
        color: var(--color-blanco); 
        padding: 10px 18px; 
        border: none; 
        border-radius: 6px; 
        cursor: pointer; 
        font-size: 0.9rem;
        font-weight: 600; 
        transition: all 0.2s ease;
        text-decoration: none;
        display: inline-flex;
        align-items: center;
        gap: 8px;
    }
    .btn:hover { 
        background-color: var(--color-primario-hover);
        transform: translateY(-2px); 
        box-shadow: 0 2px 8px rgba(0,0,0,0.1);
    }
    .btn-secondary {
        background-color: var(--color-secundario);
    }
    .btn-secondary:hover {
        background-color: #5a6268;
    }

    /* Lista de Usuarios y Tabla */
    .user-list-container { 
        overflow-y: auto; 
        max-height: calc(100vh - 280px); 
    }
    .user-list-table { 
        width: 100%; 
        border-collapse: collapse; 
        font-size: 0.95rem;
    }
    .user-list-table th, .user-list-table td { 
        padding: 12px 15px; 
        border-bottom: 1px solid var(--color-borde); 
        text-align: left; 
        vertical-align: middle; 
        color: #495057;
    }
    .user-list-table thead th { 
        background-color: #f8f9fa; 
        font-weight: 600; 
        color: #495057; 
        text-transform: uppercase; 
        font-size: 0.8rem; 
        position: sticky;
        top: 0;
        z-index: 10;
    }
    .user-list-table tbody tr:hover { 
        background-color: #f1f3f5; 
    }
    
    /* Botones de Acción en Tabla */
    .actions { text-align: right; white-space: nowrap; }
    .actions .btn-small { 
        padding: 6px 12px; 
        font-size: 0.85rem; 
        margin-left: 5px; 
        border-radius: 5px; 
        color: var(--color-blanco); 
    }
    .btn-edit { background-color: #ffc107; } 
    .btn-delete { background-color: #dc3545; } 

    /* Mensajes de Estado */
    .mensaje { padding: 12px 18px; margin-bottom: 20px; border-radius: 6px; font-weight: 500; }
    .exito { background-color: #d1e7dd; color: #0f5132; border: 1px solid #badbcc; }
    .error { background-color: #f8d7da; color: #842029; border: 1px solid #f5c2c7; }

    /* --- ESTILOS DE MODAL --- */
    .modal-overlay { 
        position: fixed; top: 0; left: 0; width: 100%; height: 100%; 
        background-color: rgba(10, 37, 64, 0.7); 
        display: none; justify-content: center; align-items: center; 
        z-index: 1050; 
        opacity: 0;
        transition: opacity 0.3s ease; 
    }
    .modal-overlay.show { 
        display: flex;
        opacity: 1;
    }
    .modal-content { 
        background-color: var(--color-blanco); 
        border-radius: 12px; 
        box-shadow: var(--sombra-contenedor); 
        width: 90%; 
        transform: translateY(-20px); 
        transition: transform 0.3s ease; 
        max-height: 90vh;
        display: flex;
        flex-direction: column;
    }
    .modal-overlay.show .modal-content {
        transform: translateY(0);
    }
    .modal-header {
        padding: 20px 25px;
        border-bottom: 1px solid var(--color-borde);
        display: flex;
        justify-content: space-between;
        align-items: center;
    }
    .modal-header h2 {
        margin: 0;
        font-size: 1.3rem;
        color: var(--color-primario);
    }
    .modal-body { 
        padding: 25px; 
        overflow-y: auto; 
    }
    .modal-close-btn {
        background: none; border: none; font-size: 1.8rem; color: #aaa;
        cursor: pointer; padding: 0; line-height: 1;
    }
    .modal-close-btn:hover { color: #333; }
    
    /* Formulario en Modal */
    .form-group { margin-bottom: 20px; }
    .form-row { display: flex; gap: 20px; }
    .form-row .form-group { flex: 1; }
    
    .form-group label { 
        display: block; margin-bottom: 8px; font-weight: 600; 
        font-size: 0.9rem; color: var(--color-texto); 
    }
    .form-group input, .form-group select { 
        width: 100%; padding: 12px; border: 1px solid var(--color-borde); 
        border-radius: 6px; font-size: 1rem; 
    }
    
    .modal-footer { 
        padding: 20px 25px; border-top: 1px solid var(--color-borde); 
        display: flex; justify-content: flex-end; gap: 10px; 
        background-color: #f8f9fa; 
        border-bottom-left-radius: 12px; border-bottom-right-radius: 12px; 
    }

    /* Tamaños de Modales */
    #user-modal .modal-content { max-width: 650px; }
    #permissions-modal .modal-content, #territory-permissions-modal .modal-content { max-width: 850px; }
    
    /* --- ESTILOS DUAL LIST MANAGER --- */
    .dual-list-manager { margin-top: 20px; }
    .dual-list-container {
        display: flex; justify-content: center; align-items: stretch;
        gap: 20px; margin-top: 10px;
    }
    .dual-list-box {
        flex: 1; display: flex; flex-direction: column;
        border: 1px solid var(--color-borde); border-radius: 8px;
        background-color: #fdfdfd; height: 380px; min-width: 300px; 
    }
    .dual-list-header {
        padding: 10px 15px; font-weight: 600; background-color: #f1f3f5;
        border-bottom: 1px solid var(--color-borde); border-top-left-radius: 8px; border-top-right-radius: 8px;
    }
    .dual-list-controls {
        display: flex; flex-direction: column; justify-content: center; gap: 10px;
    }
    .dual-list-items {
        list-style: none; margin: 0; padding: 8px;
        overflow-y: auto; flex-grow: 1;
    }
    .dual-list-item {
        padding: 10px 15px; border-radius: 5px; cursor: pointer;
        font-size: 0.9rem; border: 1px solid transparent; margin-bottom: 4px;
    }
    .dual-list-item.selected {
        background-color: var(--color-primario); color: var(--color-blanco);
        border-color: var(--color-primario-hover);
    }
    .dual-list-item small { display: block; font-size: 0.8em; opacity: 0.7; }

    /* Contenedores de asignaciones en el modal principal */
    #enlace-assignments-container, #territory-assignment-container {
        margin-top: 25px; padding-top: 20px; border-top: 1px solid var(--color-borde);
    }
    #enlace-assignments-container h4, #territory-assignment-container h4 {
        margin-top: 0; margin-bottom: 15px; color: var(--color-texto);
    }
    #enlace-assignments-buttons {
        display: flex;
        gap: 10px;
        flex-wrap: wrap;
    }
    /* Modal Confirm Styles */
    .modal-content-confirm { background-color: white; padding: 25px; border-radius: 8px; box-shadow: 0 4px 15px rgba(0,0,0,0.2); width: 90%; max-width: 400px; text-align: center; }
    .modal-content-confirm h3 { margin-top: 0; color: #003764; }
    .modal-buttons-confirm { margin-top: 20px; display: flex; justify-content: center; gap: 15px; }
    .btn-modal { padding: 10px 20px; border: none; border-radius: 5px; cursor: pointer; font-weight: 600; }
    .btn-modal-confirm { background-color: #dc3545; color: white; }
    .btn-modal-cancel { background-color: #ccc; color: #333; }
    /* Modal Animation */
    .modal-overlay.show { display: flex; }
</style>

<div class="container container--compact">
    <div class="page-header">
        <a href="<?php echo $back_link; ?>" class="btn-back">⬅</a>
        <div class="page-title-container">
            <h1><?php echo $page_title; ?></h1>
        </div>
        <button type="button" id="add-user-btn" class="btn btn-primary">Agregar Usuario</button>
    </div>
    <?php if ($mensaje): ?><div class="mensaje exito"><?php echo htmlspecialchars($mensaje); ?></div><?php endif; ?>
    <?php if ($error): ?><div class="mensaje error"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>

    <div class="user-list-container">
        <table class="user-list-table">
            <thead>
                <tr>
                    <th>Nombre Real</th>
                    <th>Usuario</th>
                    <th>Territorio</th>
                    <th>Rol Principal</th>
                    <th>Rol Secundario</th>
                    <th class="actions">Acciones</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($usuarios)): ?>
                    <tr><td colspan="6" style="text-align:center; padding: 20px;">No hay usuarios registrados.</td></tr>
                <?php else: ?>
                    <?php foreach ($usuarios as $usuario): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($usuario['nombre_real']); ?></td>
                            <td><?php echo htmlspecialchars($usuario['nombre_usuario']); ?></td>
                            <td><?php echo htmlspecialchars($usuario['territorio_nombre'] ?? 'N/A'); ?></td>
                            <td><?php echo htmlspecialchars($usuario['rol']); ?></td>
                            <td><?php echo htmlspecialchars($usuario['rol_secundario'] ?? '-'); ?></td>
                            <td class="actions">
                                <button class="btn-small btn-edit" 
                                    data-id="<?php echo $usuario['id']; ?>" 
                                    data-cedula="<?php echo htmlspecialchars($usuario['cedula'] ?? ''); ?>" 
                                    data-nombre_usuario="<?php echo htmlspecialchars($usuario['nombre_usuario']); ?>" 
                                    data-pin="<?php echo htmlspecialchars($usuario['pin'] ?? ''); ?>"
                                    data-territorio_id="<?php echo $usuario['territorio_id'] ?? ''; ?>"
                                    data-rol_principal="<?php echo htmlspecialchars($usuario['rol']); ?>"
                                    data-rol_secundario="<?php echo htmlspecialchars($usuario['rol_secundario'] ?? ''); ?>">Editar</button>
                                
                                <?php if ($usuario['id'] != $_SESSION['userid']): ?>
                                <form action="usuarios.php" method="post" style="display:inline;">
                                    <input type="hidden" name="usuario_id" value="<?php echo $usuario['id']; ?>">
                                    <button type="button" name="action_delete" class="btn-small btn-delete" onclick="confirmDelete(this.form)">Eliminar</button>
                                </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <!-- ======================= -->
    <!-- ==== MODAL USUARIO ==== -->
    <!-- ======================= -->
    <div id="user-modal" class="modal-overlay">
        <div class="modal-content">
            <form action="usuarios.php" method="post" id="user-form">
                <div class="modal-header">
                    <h2 id="modal-title"></h2>
                    <button type="button" class="modal-close-btn">&times;</button>
                </div>
                
                <div class="modal-body">
                    <input type="hidden" name="usuario_id" id="usuario_id">
                    <div class="form-group">
                        <label for="cedula">Cédula (Vincula con Almas)</label>
                        <input type="text" id="cedula" name="cedula" required>
                    </div>
                    
                    <div class="form-group">
                        <label for="nombre_usuario">Nombre de Usuario</label>
                        <input type="text" id="nombre_usuario" name="nombre_usuario" required>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="rol_principal">Rol Principal</label>
                            <select id="rol_principal" name="rol_principal" required>
                                <option value="">Seleccione un rol...</option>
                                <?php foreach ($roles_permitidos_formulario as $rol): ?>
                                    <option value="<?php echo htmlspecialchars($rol); ?>"><?php echo ($rol === 'Mayordomo' ? 'Coordinador Territorial' : htmlspecialchars($rol)); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="rol_secundario">Rol Secundario (Opcional)</label>
                            <select id="rol_secundario" name="rol_secundario">
                                <option value="">Ninguno</option>
                                <?php foreach ($roles_secundarios_permitidos as $rol): ?>
                                    <option value="<?php echo htmlspecialchars($rol); ?>"><?php echo ($rol === 'Mayordomo' ? 'Coordinador Territorial' : htmlspecialchars($rol)); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label for="pin">PIN (hasta 6 dígitos)</label>
                        <input type="password" id="pin" name="pin" maxlength="6" pattern="\d*" autocomplete="new-password">
                        <small>Dejar en blanco para no cambiar el PIN al editar.</small>
                    </div>
                    
                    <!-- Contenedor para Asignación de Territorio (para Mayordomos) -->
                    <div id="territory-assignment-container" style="display: none;">
                        <h4>Asignación de Territorio</h4>
                        <div class="form-group">
                            <label for="territorio_id">Territorio Asignado</label>
                            <select id="territorio_id" name="territorio_id">
                                <option value="">Sin Territorio</option>
                                <?php foreach ($territorios_map as $id => $terr): ?>
                                    <option value="<?php echo $id; ?>"><?php echo htmlspecialchars($terr['territorio']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div id="open-territory-permissions-container" style="display: none;">
                           <button type="button" id="open-territory-permissions-modal-btn" class="btn btn-secondary"></button>
                        </div>
                    </div>

                    <!-- Contenedor para Asignación de Obreros (para Enlaces) -->
                    <div id="enlace-assignments-container" style="display: none;">
                        <h4>Asignación de Obreros</h4>
                        <div id="enlace-assignments-buttons">
                            <!-- Los botones se generan dinámicamente aquí -->
                        </div>
                    </div>

                    <div id="hidden-inputs-container"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary modal-close-btn">Cancelar</button>
                    <button type="submit" name="action_add" id="btn-add" class="btn btn-primary">Añadir Usuario</button>
                    <button type="submit" name="action_update" id="btn-update" class="btn btn-primary" style="display: none;">Actualizar Usuario</button>
                </div>
            </form>
        </div>
    </div>

    <!-- ================================== -->
    <!-- ==== MODAL PERMISOS (OBREROS) ==== -->
    <!-- ================================== -->
    <div id="permissions-modal" class="modal-overlay">
        <div class="modal-content">
            <div class="modal-header">
                <h2 id="permissions-modal-title"></h2>
                <button type="button" class="modal-close-btn permissions-modal-close-btn">&times;</button>
            </div>
            <div class="modal-body">
                <div id="dual-list-manager-container" class="dual-list-manager">
                    <?php foreach ($enlace_role_map as $rol => $config): 
                        $type = $config['js_key_plural'];
                    ?>
                    <div id="dual-list-<?php echo $type; ?>" class="dual-list-wrapper" style="display: none;">
                        <div class="dual-list-container">
                            <div class="dual-list-box">
                                <div class="dual-list-header">Disponibles</div>
                                <ul id="list-available-<?php echo $type; ?>" class="dual-list-items" data-type="<?php echo $type; ?>" data-list-name="available"></ul>
                            </div>
                            <div class="dual-list-controls">
                                <button type="button" class="btn btn-move" data-action="assign" data-type="<?php echo $type; ?>">&gt;</button>
                                <button type="button" class="btn btn-move" data-action="unassign" data-type="<?php echo $type; ?>">&lt;</button>
                            </div>
                            <div class="dual-list-box">
                                <div class="dual-list-header">Asignados</div>
                                <ul id="list-assigned-<?php echo $type; ?>" class="dual-list-items" data-type="<?php echo $type; ?>" data-list-name="assigned"></ul>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-primary permissions-modal-close-btn">Confirmar y Cerrar</button>
            </div>
        </div>
    </div>

    <!-- ====================================== -->
    <!-- ==== MODAL PERMISOS (TERRITORIO) ==== -->
    <!-- ====================================== -->
    <div id="territory-permissions-modal" class="modal-overlay">
        <div class="modal-content">
            <div class="modal-header">
                <h2 id="territory-permissions-modal-title">Asignar Enlaces a: <span id="territory-name-title"></span></h2>
                <button type="button" class="modal-close-btn territory-permissions-modal-close-btn">&times;</button>
            </div>
            <div class="modal-body">
                <p>Arrastre al cuadro de la derecha el Enlace que desea asignar para cada área. Solo puede haber un Enlace por área.</p>
                <div id="territory-dual-list-manager-container" class="dual-list-manager">
                    <?php foreach ($mayordomo_enlace_config as $rol => $config): 
                        $type = $config['js_key'];
                    ?>
                    <div id="terr-dual-list-<?php echo $type; ?>" class="dual-list-wrapper">
                        <h4 style="margin-top: 20px; border-bottom: 1px solid var(--color-borde); padding-bottom: 5px; color: var(--color-primario);"><?php echo $config['nombre_singular']; ?></h4>
                        <div class="dual-list-container" style="height: 250px;">
                            <div class="dual-list-box">
                                <div class="dual-list-header">Enlaces Disponibles</div>
                                <ul id="terr-list-available-<?php echo $type; ?>" class="dual-list-items" data-type="<?php echo $type; ?>" data-list-name="available"></ul>
                            </div>
                            <div class="dual-list-controls">
                                <button type="button" class="btn btn-terr-move" data-action="assign" data-type="<?php echo $type; ?>">&gt;</button>
                                <button type="button" class="btn btn-terr-move" data-action="unassign" data-type="<?php echo $type; ?>">&lt;</button>
                            </div>
                            <div class="dual-list-box">
                                <div class="dual-list-header">Asignado al Territorio</div>
                                <ul id="terr-list-assigned-<?php echo $type; ?>" class="dual-list-items single-assignment" data-type="<?php echo $type; ?>" data-list-name="assigned"></ul>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-primary territory-permissions-modal-close-btn">Confirmar y Cerrar</button>
            </div>
        </div>
    </div>

    <!-- ==================================== -->
    <!-- ==== MODAL CONFIRMAR REASIGNAR ==== -->
    <!-- ==================================== -->
    <div id="reassign-confirm-modal" class="modal-overlay" style="z-index: 1070;">
        <div class="modal-content" style="max-width: 450px;">
            <div class="modal-header">
                <h2 id="reassign-modal-title">Confirmar Reasignación</h2>
            </div>
            <div class="modal-body">
                <p id="reassign-modal-body"></p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary reassign-modal-close-btn">Cancelar</button>
                <button type="button" id="reassign-confirm-btn" class="btn btn-primary">Reasignar</button>
            </div>
        </div>
    </div>
</div>

<div id="confirmDeleteModal" class="modal-overlay">
    <div class="modal-content-confirm">
        <h3>Eliminar Usuario</h3>
        <p>¿Estás seguro de que quieres eliminar a este usuario? Se desvincularán todas sus asignaciones.</p>
        <div class="modal-buttons-confirm">
            <button class="btn-modal btn-modal-cancel" onclick="closeDeleteModal()">Cancelar</button>
            <button class="btn-modal btn-modal-confirm" id="confirmDeleteBtn">Eliminar</button>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    // ===================================================
    // ==== INICIO: Configuración y Variables Globales ====
    // ===================================================
    
    const enlaceRoleMap = <?php echo json_encode($enlace_role_map); ?>;
    const mayordomoEnlaceConfig = <?php echo json_encode($mayordomo_enlace_config); ?>;
    const allObrerosData = <?php echo json_encode($obreros); ?>;
    const allUsuariosMap = <?php echo json_encode($all_usuarios_map); ?>;
    const territoriosMap = <?php echo json_encode(array_column($territorios_map, 'territorio', 'id_territorio')); ?>;
    const available_enlaces_raw = <?php echo json_encode($available_enlaces); ?>; 
    
    const OMIT_ENLACE_IDS = [13, 14, 15]; 
    const ENLACE_ROLES = ['Enlace Alcance', 'Enlace Acompañamiento', 'Enlace Formación'];
    
    let currentUserId = null;
    let currentTerritorioId = null;
    
    let selectedItemsObreros = { available: {}, assigned: {} }; 
    let selectedItemsTerritorio = {}; 
    let reassignData = null; 
    
    const userModal = document.getElementById('user-modal');
    const userForm = document.getElementById('user-form');
    const rolPrincipalSelect = document.getElementById('rol_principal');
    const rolSecundarioSelect = document.getElementById('rol_secundario'); 
    const territorioIdSelect = document.getElementById('territorio_id');
    const hiddenInputsContainer = document.getElementById('hidden-inputs-container');
    
    const enlaceAssignmentsContainer = document.getElementById('enlace-assignments-container');
    const enlaceAssignmentsButtons = document.getElementById('enlace-assignments-buttons');
    const territoryAssignmentContainer = document.getElementById('territory-assignment-container');
    const openTerritoryPermissionsBtn = document.getElementById('open-territory-permissions-modal-btn');

    const dualListManagerContainer = document.getElementById('dual-list-manager-container');
    const permissionsModal = document.getElementById('permissions-modal');
    
    const territoryPermissionsModal = document.getElementById('territory-permissions-modal');
    const territoryNameTitle = document.getElementById('territory-name-title');

    const reassignConfirmBtn = document.getElementById('reassign-confirm-btn');
    const reassignModal = document.getElementById('reassign-confirm-modal');
    
    const territoryDualListManagerContainer = document.getElementById('territory-dual-list-manager-container'); 
    
    // =======================================================
    // ==== INICIO: Lógica del Dual List Manager de OBREROS ====
    // =======================================================

    const obrerosDualListManager = {
        state: { hacedores: {}, acompanantes: {}, mentores: {} },
        
        init() {
            Object.keys(this.state).forEach(type => {
                this.state[type] = { available: [...(allObrerosData[type] || [])], assigned: [] };
                selectedItemsObreros.available[type] = new Set();
                selectedItemsObreros.assigned[type] = new Set();
            });
        },
        
        reset() { this.init(); },

        loadForUser(rol, assignedCedulas) {
            const config = enlaceRoleMap[rol];
            if (!config) return;

            const type = config.js_key_plural;
            const allObrerosOfType = allObrerosData[type] || [];
            const assignedCedulasSet = new Set(assignedCedulas.map(String));

            const newAvailable = allObrerosOfType.filter(obrero => !assignedCedulasSet.has(String(obrero.cedula)));
            const newAssigned = allObrerosOfType.filter(obrero => assignedCedulasSet.has(String(obrero.cedula)));

            this.state[type] = { available: newAvailable, assigned: newAssigned };
        },

        render(type) {
            const config = Object.values(enlaceRoleMap).find(c => c.js_key_plural === type);
            if (!config) return;

            const listAvailable = document.getElementById(`list-available-${type}`);
            const listAssigned = document.getElementById(`list-assigned-${type}`);
            if (!listAvailable || !listAssigned) return;

            const renderList = (element, items, listName) => {
                items.sort((a, b) => a.nombre_completo.localeCompare(b.nombre_completo));
                element.innerHTML = items.map(obrero => this.getItemHTML(obrero, config, type, listName)).join('');
            };

            renderList(listAvailable, this.state[type].available, 'available');
            renderList(listAssigned, this.state[type].assigned, 'assigned');
        },

        getItemHTML(obrero, config, type, listName) {
            const enlaceIdKey = config.columna_id;
            const obreroEnlaceId = parseInt(obrero[enlaceIdKey]);
            
            let smallText = '';
            let isAssignedToOther = false; 
            let otherEnlaceName = '';

            if (listName === 'available') {
                const isAssignedToOmitId = OMIT_ENLACE_IDS.includes(obreroEnlaceId);
                isAssignedToOther = obreroEnlaceId != 0 && obreroEnlaceId != currentUserId && !isAssignedToOmitId;

                if (isAssignedToOther) {
                    otherEnlaceName = allUsuariosMap[obreroEnlaceId] || 'ID: ' + obreroEnlaceId;
                    smallText = `<small>Asignado a: ${otherEnlaceName}</small>`;
                }
            }

            const isSelected = selectedItemsObreros[listName][type].has(String(obrero.cedula));

            return `
                <li class="dual-list-item ${isSelected ? 'selected' : ''}" 
                    data-id="${obrero.cedula}" 
                    data-is-assigned-other="${isAssignedToOther}"
                    data-other-enlace-name="${otherEnlaceName}"
                    data-name="${obrero.nombre_completo}">
                    ${obrero.nombre_completo}
                    ${smallText}
                </li>`;
        },

        moveItems(type, action) {
            const fromList = (action === 'assign') ? 'available' : 'assigned';
            const toList = (action === 'assign') ? 'assigned' : 'available';
            
            const itemsToMove = Array.from(selectedItemsObreros[fromList][type]);
            if (!itemsToMove.length) return;

            const fromState = this.state[type][fromList];
            const toState = this.state[type][toList];
            
            let itemsToMoveData = fromState.filter(item => itemsToMove.includes(String(item.cedula)));
            let itemsToKeep = fromState.filter(item => !itemsToMove.includes(String(item.cedula)));

            this.state[type][fromList] = itemsToKeep;
            this.state[type][toList] = [...toState, ...itemsToMoveData];
            selectedItemsObreros[fromList][type].clear();
            
            this.render(type);
        }
    };

    obrerosDualListManager.init();
    
    // =================================================================
    // ==== INICIO: Lógica del Dual List Manager de TERRITORIOS (Enlaces) ====
    // =================================================================
    
    const territorioDualListManager = {
        state: {}, 
        init() {
            Object.values(mayordomoEnlaceConfig).forEach(config => {
                const type = config.js_key;
                selectedItemsTerritorio[type] = { available: new Set(), assigned: new Set() };
                this.state[type] = { available: [], assigned: [] };
            });
        },
        
        loadForTerritorio(assignedEnlaces) {
            this.init(); 
            
            let allEnlacesCandidates = available_enlaces_raw.map(u => ({
                id: String(u.id), 
                nombre_real: u.nombre_real, 
                rol: u.rol
            }));

            Object.values(mayordomoEnlaceConfig).forEach(config => {
                const type = config.js_key; 
                const assignedId = assignedEnlaces[type];
                
                const assigned = allEnlacesCandidates.find(e => e.id === String(assignedId));
                const available = allEnlacesCandidates.filter(e => e.id !== String(assignedId));

                this.state[type] = { 
                    available: available, 
                    assigned: assigned ? [assigned] : [] 
                };
            });
        },

        render(type) {
            const listAvailable = document.getElementById(`terr-list-available-${type}`);
            const listAssigned = document.getElementById(`terr-list-assigned-${type}`);
            if (!listAvailable || !listAssigned) return; 

            const renderList = (element, items, listName) => {
                items.sort((a, b) => a.nombre_real.localeCompare(b.nombre_real));
                element.innerHTML = items.map(enlace => this.getItemHTML(enlace, type, listName)).join('');
            };

            renderList(listAvailable, this.state[type].available, 'available');
            renderList(listAssigned, this.state[type].assigned, 'assigned');
        },
        
        getItemHTML(enlace, type, listName) {
            const id = String(enlace.id);
            const isSelected = selectedItemsTerritorio[type][listName].has(id);
            return `<li class="dual-list-item ${isSelected ? 'selected' : ''}" data-id="${id}" data-name="${enlace.nombre_real}">${enlace.nombre_real}</li>`;
        },

        moveItems(type, action) {
            const fromList = (action === 'assign') ? 'available' : 'assigned';
            const toList = (action === 'assign') ? 'assigned' : 'available';
            
            const itemsToMoveIds = Array.from(selectedItemsTerritorio[type][fromList]);
            if (!itemsToMoveIds.length) return;
            
            const itemToMove = this.state[type][fromList].find(item => itemsToMoveIds.includes(String(item.id)));

            if (action === 'assign') {
                if (this.state[type].assigned.length > 0) {
                    this.state[type].available.push(...this.state[type].assigned);
                }
                this.state[type].assigned = [itemToMove]; 
                this.state[type].available = this.state[type].available.filter(item => item.id !== itemToMove.id);
            } else {
                this.state[type].available.push(...this.state[type].assigned);
                this.state[type].assigned = [];
            }
            
            selectedItemsTerritorio[type][fromList].clear();
            this.render(type);
        }
    };
    
    territorioDualListManager.init();

    // ==============================================
    // ==== INICIO: Lógica de Modales y Controles ====
    // ==============================================

    const openModal = (modal) => modal ? modal.classList.add('show') : null;
    const closeModal = (modal) => modal ? modal.classList.remove('show') : null;

    const openReassignModal = (itemData) => {
        reassignData = itemData;
        const reassignModalBody = document.getElementById('reassign-modal-body');
        if(reassignModalBody) reassignModalBody.textContent = `Este obrero (${itemData.name}) ya está asignado a "${itemData.otherEnlaceName}". ¿Deseas reasignarlo?`;
        openModal(reassignModal);
    };
    const closeReassignModal = () => {
        closeModal(reassignModal);
        reassignData = null;
    };
    
    // Función central para controlar la visibilidad de los botones de asignación
    const updateAssignmentControls = () => {
        const selectedRolPrincipal = rolPrincipalSelect.value;
        const selectedRolSecundario = rolSecundarioSelect.value;
        const selectedTerritorioId = territorioIdSelect.value;
        
        const userRoles = [selectedRolPrincipal, selectedRolSecundario].filter(Boolean);
        const isMayordomo = userRoles.includes('Mayordomo');
        const activeEnlaceRoles = userRoles.filter(r => ENLACE_ROLES.includes(r));

        // Lógica de Asignación de Obreros (para Enlaces)
        enlaceAssignmentsContainer.style.display = activeEnlaceRoles.length > 0 ? 'block' : 'none';
        enlaceAssignmentsButtons.innerHTML = '';
        if (activeEnlaceRoles.length > 0) {
            activeEnlaceRoles.forEach(rol => {
                const config = enlaceRoleMap[rol];
                if (config) {
                    const btn = document.createElement('button');
                    btn.type = 'button';
                    btn.className = 'btn btn-secondary open-permissions-modal-btn';
                    btn.dataset.role = rol;
                    btn.textContent = `Asignar ${config.nombre_plural}`;
                    enlaceAssignmentsButtons.appendChild(btn);
                }
            });
        }

        // Lógica de Asignación de Territorio y Enlaces (para Mayordomos)
        territoryAssignmentContainer.style.display = isMayordomo ? 'block' : 'none';
        const hasTerritorio = selectedTerritorioId !== "" && selectedTerritorioId !== "0";
        const openTerritoryContainer = document.getElementById('open-territory-permissions-container');
        
        if (isMayordomo && hasTerritorio) {
            const territorioName = territoriosMap[selectedTerritorioId] || '...';
            openTerritoryContainer.style.display = 'block';
            openTerritoryPermissionsBtn.textContent = `Asignar Enlaces al Territorio (${territorioName})`;
        } else {
            openTerritoryContainer.style.display = 'none';
        }
    };
    
    // ==================================
    // ==== INICIO: Listeners de UI ====
    // ==================================

    rolPrincipalSelect.addEventListener('change', updateAssignmentControls);
    rolSecundarioSelect.addEventListener('change', updateAssignmentControls);
    territorioIdSelect.addEventListener('change', updateAssignmentControls);

    // Listeners para cerrar modales
    document.querySelectorAll('.modal-overlay').forEach(modal => {
        modal.addEventListener('click', (e) => {
            if (e.target === modal || e.target.classList.contains('modal-close-btn')) {
                closeModal(modal.id);
            }
        });
    });
    document.querySelector('.territory-permissions-modal-close-btn')?.addEventListener('click', () => closeModal(territoryPermissionsModal));
    document.querySelector('.reassign-modal-close-btn')?.addEventListener('click', closeReassignModal);

    reassignConfirmBtn.addEventListener('click', () => {
        if (!reassignData) return;
        const { type, id, listName } = reassignData;
        selectedItemsObreros[listName][type].add(id);
        obrerosDualListManager.moveItems(type, 'assign');
        closeReassignModal();
    });

    // Botón "Agregar Usuario"
    document.getElementById('add-user-btn').addEventListener('click', () => {
        userForm.reset();
        currentUserId = null;
        currentTerritorioId = null;
        hiddenInputsContainer.innerHTML = '';
        document.getElementById('usuario_id').value = '';
        document.getElementById('modal-title').textContent = 'Agregar Usuario';
        document.getElementById('btn-add').style.display = 'inline-flex';
        document.getElementById('btn-update').style.display = 'none';
        document.getElementById('pin').setAttribute('required', 'required');
        
        obrerosDualListManager.reset();
        territorioDualListManager.init();
        updateAssignmentControls();
        openModal(userModal);
    });

    // Botones "Editar"
    document.querySelectorAll('.btn-edit').forEach(button => {
        button.addEventListener('click', async () => {
            const { id, cedula, nombre_usuario, rol_principal, rol_secundario, territorio_id, pin } = button.dataset; 
            currentUserId = id;
            currentTerritorioId = territorio_id;
            
            userForm.reset();
            hiddenInputsContainer.innerHTML = '';
            
            document.getElementById('usuario_id').value = id;
            document.getElementById('cedula').value = cedula;
            document.getElementById('nombre_usuario').value = nombre_usuario;
            rolPrincipalSelect.value = rol_principal;
            rolSecundarioSelect.value = rol_secundario || '';
            territorioIdSelect.value = territorio_id || '';
            
            document.getElementById('modal-title').textContent = 'Editar Usuario';
            document.getElementById('btn-add').style.display = 'none';
            document.getElementById('btn-update').style.display = 'inline-flex';
            document.getElementById('pin').removeAttribute('required');
            
            obrerosDualListManager.reset();
            territorioDualListManager.init(); 
            
            // Cargar asignaciones de obreros para TODOS los roles de enlace que tenga el usuario
            const rolesToCheckForObreros = [rol_principal, rol_secundario].filter(r => ENLACE_ROLES.includes(r));
            for (const rol of rolesToCheckForObreros) {
                try {
                    const response = await fetch(`usuarios.php?action=get_assigned_obreros&user_id=${id}&rol=${rol}`);
                    const data = await response.json();
                    if (data.status === 'success') {
                        obrerosDualListManager.loadForUser(rol, data.cedulas);
                    }
                } catch (error) { console.error(`Error fetching obreros for role ${rol}:`, error); }
            }
            
            // Cargar enlaces asignados si es mayordomo
            if ((rol_principal === 'Mayordomo' || rol_secundario === 'Mayordomo') && territorio_id) {
                try {
                    const response = await fetch(`usuarios.php?action=get_assigned_enlaces&territorio_id=${territorio_id}`);
                    const data = await response.json();
                    if (data.status === 'success') {
                        territorioDualListManager.loadForTerritorio(data.enlaces);
                    }
                } catch (error) { console.error('Error fetching territorio assignments:', error); }
            }
            
            updateAssignmentControls();
            openModal(userModal);
        });
    });

    // Botones "Asignar..." (Obreros)
    enlaceAssignmentsButtons.addEventListener('click', (e) => {
        const btn = e.target.closest('.open-permissions-modal-btn');
        if (!btn) return;

        const roleToAssign = btn.dataset.role;
        const roleConfig = enlaceRoleMap[roleToAssign];
        if (!roleConfig) return;

        const type = roleConfig.js_key_plural;
        
        document.getElementById('permissions-modal-title').textContent = `Asignar ${roleConfig.nombre_plural}`;
        
        dualListManagerContainer.querySelectorAll('.dual-list-wrapper').forEach(w => w.style.display = 'none');
        document.getElementById(`dual-list-${type}`).style.display = 'block';
        
        obrerosDualListManager.render(type);
        openModal(permissionsModal);
    });
    
    // Botón "Asignar Enlaces al Territorio"
    openTerritoryPermissionsBtn.addEventListener('click', () => {
        const selectedTerritorioId = territorioIdSelect.value;
        if (!selectedTerritorioId) return;

        territoryNameTitle.textContent = territoriosMap[selectedTerritorioId];
        
        Object.values(mayordomoEnlaceConfig).forEach(config => {
            territorioDualListManager.render(config.js_key);
        });
        
        openModal(territoryPermissionsModal);
    });

    // SUBMIT del Formulario Principal
    userForm.addEventListener('submit', (e) => {
        hiddenInputsContainer.innerHTML = '';
        const userRoles = [rolPrincipalSelect.value, rolSecundarioSelect.value].filter(Boolean);
        const isMayordomo = userRoles.includes('Mayordomo');
        const activeEnlaceRoles = userRoles.filter(r => ENLACE_ROLES.includes(r));
        
        // Inputs para asignación de obreros
        activeEnlaceRoles.forEach(enlaceRol => {
            const config = enlaceRoleMap[enlaceRol];
            obrerosDualListManager.state[config.js_key_plural].assigned.forEach(item => {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = `${config.input_name}[]`;
                input.value = item.cedula;
                hiddenInputsContainer.appendChild(input);
            });
        });
        
        // Inputs para asignación de enlaces a territorio
        if (isMayordomo) {
            Object.values(mayordomoEnlaceConfig).forEach(config => {
                const assignedItems = territorioDualListManager.state[config.js_key].assigned;
                const assignedId = assignedItems.length > 0 ? assignedItems[0].id : config.select_id;
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = config.input_name;
                input.value = assignedId;
                hiddenInputsContainer.appendChild(input);
            });
        }
    });

    // ====================================================
    // ==== INICIO: Listeners de Dual List Managers ====
    // ====================================================

    // CLICK en listas de OBREROS (selección)
    dualListManagerContainer.addEventListener('click', (e) => {
        const item = e.target.closest('.dual-list-item');
        if (!item) return;
        
        const list = item.closest('.dual-list-items');
        const type = list.dataset.type;
        const listName = list.dataset.listName;
        const id = item.dataset.id;
        
        if (!e.ctrlKey && !e.metaKey) {
            selectedItemsObreros[listName][type].clear();
        }
        
        if (selectedItemsObreros[listName][type].has(id)) {
            selectedItemsObreros[listName][type].delete(id);
        } else {
            selectedItemsObreros[listName][type].add(id);
        }
        
        obrerosDualListManager.render(type);
    });
    
    // CLICK en listas de TERRITORIOS (selección)
    territoryDualListManagerContainer.addEventListener('click', (e) => {
        const item = e.target.closest('.dual-list-item');
        if (!item) return;
        
        const list = item.closest('.dual-list-items');
        const type = list.dataset.type;
        const listName = list.dataset.listName; 
        const id = item.dataset.id;
        
        selectedItemsTerritorio[type].available.clear();
        selectedItemsTerritorio[type].assigned.clear();
        selectedItemsTerritorio[type][listName].add(id);
        
        territorioDualListManager.render(type);
    });

    // BOTÓN MOVER OBREROS
    dualListManagerContainer.querySelectorAll('.btn-move').forEach(button => {
        button.addEventListener('click', (e) => {
            const type = e.target.dataset.type;
            const action = e.target.dataset.action;
            
            if (action === 'unassign') {
                obrerosDualListManager.moveItems(type, 'unassign');
                return;
            }
            
            const itemsToAssign = Array.from(selectedItemsObreros.available[type]);
            if (!itemsToAssign.length) return;

            const itemToReassign = obrerosDualListManager.state[type].available
                .find(o => itemsToAssign.includes(String(o.cedula)) && o.enlace_id != 0 && o.enlace_id != currentUserId);

            if (itemToReassign) {
                const data = {
                    id: String(itemToReassign.cedula),
                    name: itemToReassign.nombre_completo,
                    otherEnlaceName: allUsuariosMap[itemToReassign.enlace_id] || 'ID: ' + itemToReassign.enlace_id,
                    type: type,
                    listName: 'available'
                };
                openReassignModal(data);
            } else {
                obrerosDualListManager.moveItems(type, 'assign');
            }
        });
    });
    
    // BOTÓN MOVER ENLACES DE TERRITORIO
    territoryDualListManagerContainer.querySelectorAll('.btn-terr-move').forEach(button => {
        button.addEventListener('click', (e) => {
            territorioDualListManager.moveItems(e.target.dataset.type, e.target.dataset.action);
        });
    });

    // --- Logic for Delete Confirmation ---
    window.formToDelete = null;
    window.confirmDelete = function(form) {
        window.formToDelete = form;
        document.getElementById('confirmDeleteModal').classList.add('show');
    };
    window.closeDeleteModal = function() {
        document.getElementById('confirmDeleteModal').classList.remove('show');
        window.formToDelete = null;
    };
    document.getElementById('confirmDeleteBtn').onclick = function() {
        if (window.formToDelete) window.formToDelete.submit();
    };

});
</script>

<?php
require_once '../includes/footer.php';
if (isset($conn) && $conn instanceof mysqli && !$conn->connect_error) { $conn->close(); }
?>