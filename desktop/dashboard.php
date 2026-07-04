<?php
// Evitar caché en el navegador para asegurar datos reales
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.cookie_path', '/');
    session_start();
}

header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");
header("Expires: Sat, 26 Jul 1997 05:00:00 GMT");

require_once '../includes/auth_check.php';

require_once '../includes/db_connection.php';
require_once '../includes/sidebar.php';
$page_title = 'Dashboard';

// --- COMPATIBILIDAD TEMPRANA ---
if (!isset($_SESSION['user_rol']) && isset($_SESSION['role'])) {
    $_SESSION['user_rol'] = $_SESSION['role'];
}

// --- COMPATIBILIDAD CON API MÓVIL ---
// Asegurar que las variables de sesión que esperan las APIs de la app móvil estén seteadas
if (!isset($_SESSION['user_rol']) && isset($_SESSION['role'])) {
    $_SESSION['user_rol'] = $_SESSION['role'];
}
if (!isset($_SESSION['user_id']) && isset($_SESSION['userid'])) {
    $_SESSION['user_id'] = $_SESSION['userid'];
}
if (!isset($_SESSION['user_cedula'])) {
    $stmt_ced = $conn->prepare("SELECT cedula FROM USUARIOS WHERE id = ?");
    $stmt_ced->bind_param("i", $_SESSION['userid']);
    $stmt_ced->execute();
    if ($row_ced = $stmt_ced->get_result()->fetch_assoc())
        $_SESSION['user_cedula'] = $row_ced['cedula'];
    $stmt_ced->close();
}


$user_role = $_SESSION['role'];
$user_id = $_SESSION['userid'];

$roles = [
    $user_role,
    $_SESSION['rol_secundario'] ?? '',
    $_SESSION['rol_terciario'] ?? ''
];

// --- SEGURIDAD: PROHIBIR ACCESO A ENLACES ---
$is_enlace_only = true;
$allowed_high_roles = [
    'Admin', 'Pastor', 'Pastora', 'Mayordomo', 'Coordinador Territorial', 
    'Coordinador de Alcance', 'Coordinador de Acompañamiento', 'Coordinador de Formación', 
    'Coordinador Reforma', 'Coordinador de Reforma', 'Coordinador Reforma Kids', 'Coordinador Kids',
    'Coordinador de Evangelismo', 'Coordinador de Encuentro', 'Coordinador de Auditoría', 'Coordinador Toma de Datos'
];
foreach ($roles as $r) {
    if (in_array(trim($r), $allowed_high_roles)) {
        $is_enlace_only = false;
        break;
    }
}
// Si el usuario solo tiene roles de enlace (o no tiene roles permitidos), redirigir
if ($is_enlace_only) {
    header("Location: /index.html"); // Redirigir a la landing de login en vez de un portal inexistente si no tiene permisos
    exit;
}

// --- IDENTIFICAR ROLES BÁSICOS DEL USUARIO ---
$is_pastor_or_reforma = false;
$has_territorial_role = false;
$has_stage_role = false;
$stage_role_name = '';
$etapa_enlace_raw = '';
$has_mayordomo_strict_role = false;

foreach ($roles as $r) {
    if (in_array($r, ['Pastor', 'Pastora']) || (strpos((string) $r, 'Coordinador') !== false && strpos((string) $r, 'Reforma') !== false)) {
        $is_pastor_or_reforma = true;
    }

    if (strpos((string) $r, 'Mayordomo') !== false || strpos((string) $r, 'Enlace') !== false || strpos((string) $r, 'Coordinador Territorial') !== false) {
        $has_territorial_role = true;
        if (strpos((string) $r, 'Mayordomo') !== false || strpos((string) $r, 'Coordinador Territorial') !== false) {
            $has_mayordomo_strict_role = true;
        } else {
            if (strpos((string) $r, 'Alcance') !== false)
                $etapa_enlace_raw = 'alcance';
            elseif (strpos((string) $r, 'Acompañamiento') !== false)
                $etapa_enlace_raw = 'acompanamiento';
            elseif (strpos((string) $r, 'Formación') !== false)
                $etapa_enlace_raw = 'formacion';
        }
    }

    if (strpos((string) $r, 'Coordinador de Alcance') !== false && strpos((string) $r, 'Auditor') === false && strpos((string) $r, 'Toma') === false) {
        $has_stage_role = true;
        $stage_role_name = 'alcance';
    } elseif (strpos((string) $r, 'Coordinador Acompañamiento') !== false && strpos((string) $r, 'Auditor') === false && strpos((string) $r, 'Toma') === false) {
        $has_stage_role = true;
        $stage_role_name = 'acompanamiento';
    } elseif (strpos((string) $r, 'Coordinador de Formación') !== false && strpos((string) $r, 'Auditor') === false && strpos((string) $r, 'Toma') === false) {
        $has_stage_role = true;
        $stage_role_name = 'formacion';
    }
}

// Determinar si debemos mostrar el selector de mundos
// Excepción explícita: ni pastores ni coordinadores de reforma tendrán el dropdown.
$show_world_switcher = ($has_territorial_role && $has_stage_role && !$is_pastor_or_reforma);

// Obtener el mundo seleccionado, por defecto 'territorial'
$active_world = $_GET['mundo'] ?? 'territorial';

// Validar que el mundo sea posible
if ($active_world === 'etapa' && !$has_stage_role)
    $active_world = 'territorial';
if ($active_world === 'territorial' && !$has_territorial_role)
    $active_world = 'etapa';

// Asignar variables finales de renderizado
$is_territorial_leader = false;
$is_mayordomo_strict = false;
$etapa_enlace = '';

$is_stage_coordinator = false;
$user_stage_strict = '';

if ($is_pastor_or_reforma) {
    // Para Pastores y Reforma, la vista es GLOBAL (no territorial ni de etapa) a menos que necesitemos forzarla.
    // Actualmente pastor/reforma ven todo global (ambos variables en false).
} elseif ($show_world_switcher) {
    if ($active_world === 'etapa') {
        $is_stage_coordinator = true;
        $user_stage_strict = $stage_role_name;
    } else {
        $is_territorial_leader = true;
        $is_mayordomo_strict = $has_mayordomo_strict_role;
        $etapa_enlace = $etapa_enlace_raw;
    }
} else {
    // Usuario simple (o solo tiene un lado)
    if ($has_territorial_role) {
        $is_territorial_leader = true;
        $is_mayordomo_strict = $has_mayordomo_strict_role;
        $etapa_enlace = $etapa_enlace_raw;
    } elseif ($has_stage_role) {
        $is_stage_coordinator = true;
        $user_stage_strict = $stage_role_name;
    }
}

// Definir quién puede hacer clic para ir a la App (Pastor, Pastora, Coordinadores de Reforma)
$can_click_app = $is_pastor_or_reforma;

// --- DETECCION DE ROLES ESPECIALES (REFORMA / KIDS) ---
$is_reforma_network_coord = false;
$is_kids_network_coord = false;
foreach ($roles as $r) {
    if (stripos((string) $r, 'Coordinador Reforma') !== false && stripos((string) $r, 'Kids') === false) {
        $is_reforma_network_coord = true;
    } elseif (stripos((string) $r, 'Coordinador Reforma Kids') !== false) {
        $is_kids_network_coord = true;
    }
}

// --- LÓGICA DE FILTRO REFORMA AUTOMÁTICO ---
$filter_reforma_active = isset($_GET['filter_reforma']) && $_GET['filter_reforma'] == '1';
$reforma_ids = "2, 3, 4";

if ($is_reforma_network_coord || $is_kids_network_coord) {
    $filter_reforma_active = true;
    $reforma_ids = $is_reforma_network_coord ? "2, 3, 4" : "1";
    // Para coordinadores de red, la vista suele ser global de su red, por lo que desactivamos filtro territorial si existe
    $filter_territorio_active = false;
    $page_title = $is_reforma_network_coord ? 'Dashboard Reforma' : 'Dashboard Kids';
}

$join_almas_alcance = $filter_reforma_active ? " JOIN ALMAS a_filt ON ea.alma_id = a_filt.alma_id " : "";
$join_almas_acompanamiento = $filter_reforma_active ? " JOIN ALMAS a_filt ON ea.alma_id = a_filt.alma_id " : "";
$join_almas_formacion = $filter_reforma_active ? " JOIN ALMAS a_filt ON ef.alma_id = a_filt.alma_id " : "";
$where_reforma = $filter_reforma_active ? " AND a_filt.rango_edad_id IN ($reforma_ids) " : "";

// --- BÚSQUEDA ROBUSTA DEL TERRITORIO ---
$filter_territorio_active = false;
$filter_territorio_id = 0;

// Si el usuario no es de rango global (Pastor/Reforma) Y NO es coordinador de etapa, buscamos su territorio asignado
if (!$is_pastor_or_reforma && !$is_stage_coordinator) {
    // 1. Intentar obtenerlo del perfil de usuario
    $stmt_usr = $conn->prepare("SELECT u.territorio_id FROM USUARIOS u WHERE u.id = ?");
    $stmt_usr->bind_param("i", $_SESSION['userid']);
    $stmt_usr->execute();
    $res_usr = $stmt_usr->get_result();
    if ($row_usr = $res_usr->fetch_assoc()) {
        $filter_territorio_id = (int) $row_usr['territorio_id'];
    }
    $stmt_usr->close();

    // 2. Si no tiene ID en USUARIOS, intentar por la tabla TERRITORIOS (vía cédula como Mayordomo)
    if ($filter_territorio_id <= 0 && isset($_SESSION['user_cedula'])) {
        $stmt_terr = $conn->prepare("SELECT id_territorio FROM TERRITORIOS WHERE mayordomo_id = ?");
        $stmt_terr->bind_param("s", $_SESSION['user_cedula']);
        $stmt_terr->execute();
        $res_terr = $stmt_terr->get_result();
        if ($row_terr = $res_terr->fetch_assoc()) {
            $filter_territorio_id = (int) $row_terr['id_territorio'];
        }
        $stmt_terr->close();
    }

    if ($filter_territorio_id > 0) {
        $filter_territorio_active = true;
    }
}

$where_territorio_alcance = $filter_territorio_active ? " AND ea.territorio_id = $filter_territorio_id " : "";
$where_territorio_acompanamiento = $filter_territorio_active ? " AND ea.territorio_id = $filter_territorio_id " : "";
$where_territorio_formacion = $filter_territorio_active ? " AND ef.territorio_id = $filter_territorio_id " : "";
$join_obreros_alcance = "";
$join_obreros_acompanamiento = "";
$join_obreros_formacion = "";
// -----------------------------------------------

$supervised_people = [];
$supervision_title = '';
$unassigned_people = [];
$unassigned_title = '';
$enlaces_a_cargo = [];
$enlaces_title = '';

// --- INTEGRACIÓN DE INTELIGENCIA DE DATOS ---
require_once '../includes/dashboard_helpers.php';

$stats_context = [
    'filter_reforma_active' => $filter_reforma_active,
    'reforma_ids' => $reforma_ids,
    'filter_territorio_id' => $filter_territorio_id
];

$intStats = getDashboardIntelligentStats($conn, $stats_context);

// Mapeo de variables inteligentes
$total_almas = $intStats['total_registrados'];
$total_personas_en_etapas = $intStats['total']; // Asegurar consistencia

// --- CONTEXTO DE NAVEGACIÓN (Smart URL) ---
$url_context_params = ($filter_reforma_active ? 'filter_reforma=1&reforma_ids=' . urlencode($reforma_ids) : '');
// Para coordinadores de red, la navegación DEBE ser global (bypass territorial)
if ($is_reforma_network_coord || $is_kids_network_coord) {
    $url_context_params .= ($url_context_params ? '&' : '') . 'bypass_territorio=1';
}

if ($filter_territorio_active && $filter_territorio_id > 0 && !$is_reforma_network_coord && !$is_kids_network_coord) {
    $url_context_params .= ($url_context_params ? '&' : '') . 'territorio_id=' . $filter_territorio_id;
}
$url_separator = ($url_context_params ? (strpos($url_context_params, '?') === false ? '?' : '&') : '');
// ------------------------------------------

$hacedores_activos = $intStats['hacedores']['total'];
$hacedores_hombres = $intStats['hacedores']['m'];
$hacedores_mujeres = $intStats['hacedores']['f'];
$alcance_30_dias = $intStats['hacedores']['alarma'];

$acompanantes_activos = $intStats['acompanantes']['total'];
$acompanantes_hombres = $intStats['acompanantes']['m'];
$acompanantes_mujeres = $intStats['acompanantes']['f'];
$acompanamiento_30_dias = $intStats['acompanantes']['alarma'];

$mentores_activos = $intStats['mentores']['total'];
$mentores_hombres = $intStats['mentores']['m'];
$mentores_mujeres = $intStats['mentores']['f'];
$formacion_30_dias = $intStats['mentores']['alarma'];

$personas_bautizadas = $intStats['hitos']['bautizos'];
$personas_encuentristas = $intStats['hitos']['encuentristas'];
$personas_tabernaculo = $intStats['hitos']['tabernaculo'];
$candidatos_encuentro = $intStats['hitos']['candidatos'];

// Consultas de Estatus (Mantener por ahora para los gráficos de barras, pero optimizadas)
$alcance_estatus_names_result = $conn->query("SELECT id, estatus FROM ESTATUS_DE_ALCANCE");
$alcance_estatus_counts_result = $conn->query("
    SELECT ea.estatus_alcance_id, COUNT(DISTINCT ea.alma_id) as count 
    FROM ETAPA_ALCANCE ea
    $join_almas_alcance
    WHERE ea.estatus_alcance_id NOT IN (4, 5)
    $where_reforma
    $where_territorio_alcance
    GROUP BY ea.estatus_alcance_id
");

$acompanamiento_estatus_names_result = $conn->query("SELECT id, estatus FROM ESTATUS_DE_ACOMPANAMIENTO WHERE estatus NOT IN ('Otra red', 'Otra Iglesia', 'Repite Encuentro')");
$acompanamiento_estatus_counts_result = $conn->query("
    SELECT ea.estatus_acompanamiento_id, COUNT(DISTINCT ea.alma_id) as count 
    FROM ETAPA_ACOMPANAMIENTO ea
    $join_almas_acompanamiento
    WHERE ea.estatus_acompanamiento_id NOT IN (5, 6, 7)
      AND ea.estatus_acompanamiento_id NOT IN (SELECT id FROM ESTATUS_DE_ACOMPANAMIENTO WHERE estatus IN ('Otra red', 'Otra Iglesia', 'Repite Encuentro'))
    $where_reforma
    $where_territorio_acompanamiento
    GROUP BY ea.estatus_acompanamiento_id
");

$formacion_estatus_names_result = $conn->query("SELECT id, estatus FROM ESTATUS_DE_FORMACION WHERE estatus NOT IN ('Otra red', 'Otra Iglesia', 'Repite Encuentro')");
$formacion_estatus_counts_result = $conn->query("
    SELECT ef.estatus_formacion_id, COUNT(DISTINCT ef.alma_id) as count 
    FROM ETAPA_FORMACION ef
    $join_almas_formacion
    WHERE ef.estatus_formacion_id NOT IN (6, 7)
      AND ef.estatus_formacion_id NOT IN (SELECT id FROM ESTATUS_DE_FORMACION WHERE estatus IN ('Otra red', 'Otra Iglesia', 'Repite Encuentro'))
    $where_reforma
    $where_territorio_formacion
    GROUP BY ef.estatus_formacion_id
");

$rango_edad_names_result = $conn->query("SELECT id, rango FROM RANGO_EDAD");
$almas_por_rango_edad_result = $conn->query("
    SELECT a.rango_edad_id, COUNT(DISTINCT a.alma_id) as count 
    FROM ALMAS a
    INNER JOIN (
        SELECT ea.alma_id FROM ETAPA_ALCANCE ea WHERE ea.estatus_alcance_id NOT IN (4, 5) $where_territorio_alcance
        UNION ALL
        SELECT ea.alma_id FROM ETAPA_ACOMPANAMIENTO ea WHERE ea.estatus_acompanamiento_id NOT IN (5, 6, 7) AND ea.estatus_acompanamiento_id NOT IN (SELECT id FROM ESTATUS_DE_ACOMPANAMIENTO WHERE estatus IN ('Otra red', 'Otra Iglesia', 'Repite Encuentro')) $where_territorio_acompanamiento
        UNION ALL
        SELECT ef.alma_id FROM ETAPA_FORMACION ef WHERE ef.estatus_formacion_id NOT IN (6, 7) AND ef.estatus_formacion_id NOT IN (SELECT id FROM ESTATUS_DE_FORMACION WHERE estatus IN ('Otra red', 'Otra Iglesia', 'Repite Encuentro')) $where_territorio_formacion
    ) as active ON a.alma_id = active.alma_id
    " . ($filter_reforma_active ? " WHERE a.rango_edad_id IN ($reforma_ids) " : "") . "
    GROUP BY a.rango_edad_id
");

// Mapeo de Obreros y Edades desde el Motor Inteligente
$total_obreros = $intStats['obreros']['total'];
$total_obreros_hombres = $intStats['obreros']['m'];
$total_obreros_mujeres = $intStats['obreros']['f'];
$almas_por_rango_edad = $intStats['edades'];

$total_coordinaciones = $conn->query("SELECT COUNT(*) as count FROM USUARIOS WHERE rol LIKE 'Coordinador%' OR rol_secundario LIKE 'Coordinador%' OR rol_terciario LIKE 'Coordinador%'")->fetch_assoc()['count'];
$total_territorios = $conn->query("SELECT COUNT(*) as count FROM TERRITORIOS")->fetch_assoc()['count'];
$total_servidores = $conn->query("SELECT COUNT(*) as count FROM SERVIDORES")->fetch_assoc()['count'];
$servidores_por_area = [];
$res_serv_area = $conn->query("
    SELECT asv.area_servicio, COUNT(*) as count 
    FROM SERVIDORES s 
    LEFT JOIN AREAS_SERVICIO asv ON s.fijo = asv.id 
    GROUP BY asv.area_servicio 
    ORDER BY count DESC
");
if ($res_serv_area) {
    while ($row = $res_serv_area->fetch_assoc()) {
        if ($row['area_servicio'])
            $servidores_por_area[] = $row;
    }
}

$rango_edad_map = [
    'reforma_kid' => 'Reforma Kid',
    'reforma' => 'Reforma',
    'adultos' => 'Adultos',
    'adulto_mayor' => 'Adulto Mayor'
];
// --- FIN DE INTEGRACIÓN INTELIGENTE ---

// Mapeo detallado para Mini-Tiles (Estatus específicos)
$alcance_estatus_map = [];
while ($row = $alcance_estatus_names_result->fetch_assoc())
    $alcance_estatus_map[$row['id']] = $row['estatus'];
$alcance_estatus_counts = [];
while ($row = $alcance_estatus_counts_result->fetch_assoc())
    $alcance_estatus_counts[$row['estatus_alcance_id']] = $row['count'];

$acompanamiento_estatus_map = [];
while ($row = $acompanamiento_estatus_names_result->fetch_assoc())
    $acompanamiento_estatus_map[$row['id']] = $row['estatus'];
$acompanamiento_estatus_counts = [];
while ($row = $acompanamiento_estatus_counts_result->fetch_assoc())
    $acompanamiento_estatus_counts[$row['estatus_acompanamiento_id']] = $row['count'];

$formacion_estatus_map = [];
while ($row = $formacion_estatus_names_result->fetch_assoc())
    $formacion_estatus_map[$row['id']] = $row['estatus'];
$formacion_estatus_counts = [];
while ($row = $formacion_estatus_counts_result->fetch_assoc())
    $formacion_estatus_counts[$row['estatus_formacion_id']] = $row['count'];

$personas_alcance = array_sum($alcance_estatus_counts);
$personas_acompanamiento = array_sum($acompanamiento_estatus_counts);
$personas_formacion = array_sum($formacion_estatus_counts);

// Obtener el total de emergencias 911 activas según el contexto
$total_911 = 0;
$query_911 = "
    SELECT COUNT(DISTINCT ea.alma_id) as count
    FROM ETAPA_ALCANCE ea
    " . ($join_almas_alcance ?? "") . "
    WHERE ea.emergencia_911 = 1
    " . ($where_reforma ?? "") . "
    " . ($where_territorio_alcance ?? "") . "
";
$result_911 = $conn->query($query_911);
if ($result_911) {
    $row_911 = $result_911->fetch_assoc();
    $total_911 = (int)$row_911['count'];
}



// Fetch event dates for the calendar
$event_dates = [];
$upcoming_events = [];
try {
    $result_events = $conn->query("SELECT DISTINCT dia FROM CALENDARIO");
    if ($result_events) {
        while ($row = $result_events->fetch_assoc()) {
            $event_dates[] = $row['dia'];
        }
    }

    // Fetch upcoming events
    $today_date = date('Y-m-d');
    $sql_upcoming = "SELECT dia, nombre_actividad, hora FROM CALENDARIO WHERE dia >= '$today_date'";
    if ($filter_reforma_active) {
        $sql_upcoming .= " AND (nombre_actividad LIKE '%Reforma%' OR convocados LIKE '%Reforma%' OR convocados = 'Toda la Red')";
    }
    $sql_upcoming .= " ORDER BY dia ASC, hora ASC LIMIT 3";
    $res_upcoming = $conn->query($sql_upcoming);
    if ($res_upcoming) {
        while ($row = $res_upcoming->fetch_assoc()) {
            $upcoming_events[] = $row;
        }
    }
} catch (Exception $e) {
    // Handle error if necessary, for now we don't show anything
}

?>
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard</title>
    <link rel="stylesheet" href="../assets/css/styles.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        /* --- Modern Variables --- */
        :root {
            --primary: #003764;
            --primary-light: #e6f0fa;
            --text-dark: #1f2937;
            --text-gray: #6b7280;
            --bg-page: #f3f4f6;
            --white: #ffffff;
            --radius: 16px;
            --shadow-sm: 0 1px 2px 0 rgba(0, 0, 0, 0.05);
            --shadow-md: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
            --shadow-lg: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
        }

        body {
            background-color: var(--bg-page);
            font-family: 'Inter', sans-serif;
            color: var(--text-dark);
            margin: 0;
            padding: 0;
            text-transform: uppercase;
            /* Manteniendo tu preferencia */
        }

        /* --- Header --- */
        .dashboard-header {
            background: linear-gradient(135deg, var(--primary) 0%, #00509e 100%);
            padding: 1rem 2rem;
            display: flex;
            align-items: center;
            box-shadow: var(--shadow-sm);
            position: sticky;
            top: 0;
            z-index: 100;
            border-radius: 15px;
            width: 1116px;
            margin: 0 auto;
        }

        .header-logo img {
            height: 40px;
            width: auto;
        }

        .header-user {
            font-weight: 600;
            color: white;
            font-size: 0.9rem;
            margin-left: auto;
        }

        /* --- Main Layout --- */
        .dashboard-wrapper {
            max-width: 1400px;
            margin: 1rem auto;
            padding: 0rem;
        }

        /* --- Bento Grid --- */
        .bento-grid {
            display: grid;
            /* Desktop (Landscape): Anchos fijos para tarjetas consistentes */
            grid-template-columns: repeat(6, 180px);
            justify-content: center;
            grid-auto-rows: 160px;
            gap: 20px;
            grid-template-areas:
                "total_almas total_almas territorios territorios coordinaciones coordinaciones"
                "total_almas total_almas territorios territorios coordinaciones coordinaciones"
                "alcance alcance acompanamiento acompanamiento formacion formacion"
                "alcance alcance acompanamiento acompanamiento formacion formacion"
                "obreros obreros servidores servidores calendario calendario"
                "obreros obreros servidores servidores calendario calendario";
        }

        <?php if ($is_stage_coordinator): ?>
            /* Redefinición del grid para Coordinadores de Etapa: Mostrar solo su etapa, coordinaciones y territorios manteniendo proporciones */
            .bento-grid {
                grid-template-areas:
                    "<?php echo $user_stage_strict; ?>     <?php echo $user_stage_strict; ?> territorios territorios coordinaciones coordinaciones"
                    "<?php echo $user_stage_strict; ?>     <?php echo $user_stage_strict; ?> territorios territorios coordinaciones coordinaciones"
                    ". . . . . ."
                    ". . . . . ." !important;
                grid-template-rows: repeat(4, 160px) !important;
            }

            @media (max-width: 1250px) {
                .bento-grid {
                    grid-template-columns: 1fr;
                    grid-auto-rows: auto;
                    grid-template-areas:
                        "<?php echo $user_stage_strict; ?>"
                        "territorios"
                        "coordinaciones" !important;
                }
            }

        <?php elseif ($is_territorial_leader): ?>
            /* Redefinición del grid para Mayordomos/Enlaces: Ocultar las 2 últimas filas enteras */
            .bento-grid {
                grid-template-areas:
                    "total_almas total_almas territorios territorios coordinaciones coordinaciones"
                    "total_almas total_almas territorios territorios coordinaciones coordinaciones"
                    "alcance alcance acompanamiento acompanamiento formacion formacion"
                    "alcance alcance acompanamiento acompanamiento formacion formacion" !important;
                grid-template-rows: repeat(4, 160px) !important;
            }

        <?php endif; ?>

        /* --- Card Base --- */
        .b-card {
            background: var(--white);
            border-radius: var(--radius);
            padding: 1.5rem;
            box-shadow: var(--shadow-sm);
            transition: all 0.3s cubic-bezier(0.25, 0.8, 0.25, 1);
            border: 1px solid rgba(0, 0, 0, 0.03);
            display: flex;
            flex-direction: column;
            position: relative;
            overflow: hidden;
            text-decoration: none;
            color: inherit;
            cursor: pointer;
        }

        .b-card:hover {
            transform: translateY(-4px);
            box-shadow: var(--shadow-lg);
            border-color: var(--primary-light);
        }

        /* --- Typography --- */
        .b-label {
            font-size: 0.75rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: var(--text-gray);
            margin-bottom: 0.5rem;
        }

        .b-value {
            font-size: 3rem;
            font-weight: 800;
            color: var(--primary);
            line-height: 1;
            margin-bottom: 1rem;
            /* Push content down */
        }

        .b-sub {
            font-size: 0.95rem;
            color: var(--text-gray);
            margin-top: 0rem;
        }

        /* --- Specific Cards --- */

        /* Hero Card (Total Almas) */
        .card-hero {
            grid-area: total_almas;
            background: linear-gradient(135deg, var(--primary) 0%, #00509e 100%);
            color: white;
            justify-content: center;
            align-items: center;
            text-align: center;
        }

        .card-hero .b-label {
            color: rgba(255, 255, 255, 0.7);
            font-size: 1rem;
        }

        .card-hero .b-value {
            color: white;
            font-size: 5rem;
            margin-bottom: 1rem;
        }

        .card-hero .b-sub {
            color: rgba(255, 255, 255, 0.9);
            font-size: 1.1rem;
        }

        /* Mini Grid inside Hero for Ages */
        .hero-mini-grid {
            display: flex;
            gap: 10px;
            margin-top: 2rem;
            flex-wrap: wrap;
            justify-content: center;
        }

        .hero-chip {
            background: rgba(255, 255, 255, 0.15);
            padding: 8px 16px;
            border-radius: 12px;
            font-size: 0.8rem;
            font-weight: 600;
            text-decoration: none;
            color: white;
            transition: background 0.2s;
            backdrop-filter: blur(5px);
        }

        .hero-chip:hover {
            background: rgba(255, 255, 255, 0.3);
        }

        /* Stage Cards (Alcance, etc) */
        .card-alcance {
            grid-area: alcance;
        }

        .card-acompanamiento {
            grid-area: acompanamiento;
        }

        .card-formacion {
            grid-area: formacion;
        }

        /* Consolidated Obreros Card */
        .card-obreros {
            grid-area: obreros;
        }

        /* Ajuste para Obreros (3 items) */
        .card-obreros .mini-tile-grid {
            grid-template-columns: repeat(2, 1fr);
        }

        .card-obreros .mini-tile-grid>a:last-child {
            grid-column: span 2;
        }

        .card-servidores {
            grid-area: servidores;
        }

        .card-coordinaciones {
            grid-area: coordinaciones;
        }

        .card-territorios {
            grid-area: territorios;
        }

        .card-mini {
            justify-content: center;
            align-items: center;
            text-align: center;
        }

        .card-mini .b-value {
            font-size: 2.5rem;
            margin-bottom: 0.5rem;
        }

        /* Calendar Card */
        .card-calendar {
            grid-area: calendario;
            padding: 1rem;
        }

        /* --- Mini Tile Grid (The "Cuadritos") --- */
        .mini-tile-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 0.75rem;
            width: 100%;
            margin-top: 1rem;
        }

        .mini-tile {
            background: #afe0f3;
            border-radius: 8px;
            padding: 0.5rem;
            text-align: center;
            text-decoration: none;
            color: var(--text-dark);
            transition: all 0.2s;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            border: 1px solid transparent;
        }

        .mini-tile:hover {
            background: #76d7ffd9;
            border-color: var(--primary-light);
            box-shadow: var(--shadow-md);
            transform: translateY(-2px);
        }

        .mini-tile span:first-child {
            font-size: 0.65rem;
            font-weight: 700;
            color: var(--text-gray);
            margin-bottom: 4px;
            line-height: 1.2;
        }

        .mini-tile:hover span:first-child {
            color: var(--primary);
        }

        .mini-tile span:last-child {
            font-size: 1.2rem;
            font-weight: 800;
            color: var(--primary);
        }

        /* Ajuste para Formación (5 estatus) para optimizar espacio */
        .card-formacion .mini-tile-grid.grid-5-items {
            grid-template-columns: repeat(6, 1fr);
        }

        .card-formacion .mini-tile-grid.grid-5-items>a:nth-child(-n+2) {
            grid-column: span 3;
        }

        .card-formacion .mini-tile-grid.grid-5-items>a:nth-child(n+3) {
            grid-column: span 2;
        }

        /* --- Calendar Styles --- */
        .calendar-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 10px;
        }

        .calendar-header h3 {
            margin: 0;
            font-size: 0.9rem;
            color: var(--primary);
        }

        .calendar-header button {
            background: none;
            border: none;
            cursor: pointer;
            color: var(--text-gray);
            font-size: 1rem;
        }

        .calendar-days-grid {
            display: grid;
            grid-template-columns: repeat(7, 1fr);
            gap: 2px;
            font-size: 0.75rem;
        }

        .calendar-day-header {
            text-align: center;
            font-weight: 600;
            color: var(--text-gray);
            margin-bottom: 5px;
        }

        .calendar-day {
            text-align: center;
            padding: 6px;
            color: var(--text-dark);
            box-sizing: border-box;
            display: flex;
            align-items: center;
            justify-content: center;
            width: 28px;
            height: 28px;
            margin: 0 auto;
        }

        .calendar-day.today,
        .calendar-day.has-event {
            width: 28px !important;
            height: 28px !important;
            border-radius: 50% !important;
            display: inline-flex !important;
            align-items: center !important;
            justify-content: center !important;
            box-sizing: border-box !important;
        }

        .calendar-day.today {
            background: var(--primary) !important;
            color: white !important;
            font-weight: bold !important;
            border: 2px solid var(--primary) !important;
        }

        .calendar-day.has-event {
            border: 2px solid var(--primary) !important;
            background-color: transparent !important;
            color: var(--primary) !important;
            font-weight: bold !important;
            position: relative;
        }

        .calendar-day.today.has-event {
            background: var(--primary) !important;
            color: white !important;
            border: 2px solid var(--primary) !important;
        }

        .calendar-day.has-event::after {
            display: none !important;
        }

        /* --- Responsive --- */
        @media (max-width: 1250px) {
            .bento-grid {
                /* Mobile (Portrait): Una sola columna fluida */
                grid-template-columns: 1fr;
                grid-auto-rows: auto;
                gap: 15px;
                grid-template-areas:
                    "total_almas"
                    "territorios"
                    "coordinaciones"
                    "alcance"
                    "acompanamiento"
                    "formacion"
                    "obreros"
                    "servidores"
                    "calendario";
            }

            .b-card {
                min-height: 140px;
            }

            /* Reset specific areas for mobile flow if needed, but grid-template-areas handles order */
            .card-hero .b-value {
                font-size: 3.5rem;
            }
        }

        /* Estilos para las listas dentro de las tarjetas (Coordinaciones/Territorios) */
        .dashboard-list-container {
            width: 100%;
            max-height: 250px;
            overflow-y: auto;
            padding-right: 5px;
            text-align: left;
        }

        .dashboard-list-container::-webkit-scrollbar {
            width: 6px;
        }

        .dashboard-list-container::-webkit-scrollbar-track {
            background: #f1f1f1;
            border-radius: 3px;
        }

        .dashboard-list-container::-webkit-scrollbar-thumb {
            background: #ccc;
            border-radius: 3px;
        }

        .dashboard-list-container::-webkit-scrollbar-thumb:hover {
            background: #aaa;
        }

        .person-card-mini {
            display: flex;
            align-items: center;
            padding: 8px 0;
            border-bottom: 1px solid #f0f0f0;
            cursor: pointer;
        }

        .person-card-mini:last-child {
            border-bottom: none;
        }

        .person-card-mini .avatar {
            width: 32px;
            height: 32px;
            font-size: 0.8rem;
            min-width: 32px;
            margin-right: 10px;
        }

        .person-card-mini .name {
            font-size: 0.85rem;
            font-weight: 600;
            color: var(--text-dark);
        }

        .person-card-mini .subtext {
            font-size: 0.7rem;
            color: var(--text-gray);
        }

        /* Switch Styles */
        .switch {
            position: relative;
            display: inline-block;
            width: 40px;
            height: 20px;
        }

        .switch input {
            opacity: 0;
            width: 0;
            height: 0;
        }

        .slider {
            position: absolute;
            cursor: pointer;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background-color: #ccc;
            transition: .4s;
        }

        .slider:before {
            position: absolute;
            content: "";
            height: 16px;
            width: 16px;
            left: 2px;
            bottom: 2px;
            background-color: white;
            transition: .4s;
        }

        input:checked+.slider {
            background-color: var(--primary);
        }

        input:focus+.slider {
            box-shadow: 0 0 1px var(--primary);
        }

        input:checked+.slider:before {
            transform: translateX(20px);
        }

        .slider.round {
            border-radius: 20px;
        }

        .slider.round:before {
            border-radius: 50%;
        }

        .header-switch-container {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-left: 15px;
            padding-left: 15px;
            border-left: 1px solid #eee;
        }

        /* Estilos para los puntos de colores */
        .dot {
            display: inline-block;
            border-radius: 50%;
        }

        .dot-blue {
            background-color: #007bff;
        }

        .dot-green {
            background-color: #28a745;
        }

        .dot-yellow {
            background-color: #ffc107;
        }

        .dot-red {
            background-color: #dc3545;
        }

        .dot-orange {
            background-color: #fd7e14;
        }

        /* Upcoming Events in Calendar Tile */
        .upcoming-events-container {
            margin-top: 8px;
            width: 100%;
            text-align: left;
            border-top: 1px solid #eee;
            padding-top: 10px;
        }

        .upcoming-event-row {
            font-size: 0.75rem;
            color: var(--text-gray);
            margin-bottom: 10px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .upcoming-event-date {
            color: var(--primary);
            font-weight: 700;
            margin-right: 5px;
        }

        /* World Switcher Dropdown (Custom HTML) */
        .world-switcher-container {
            margin-left: 15px;
            position: relative;
            z-index: 1000;
        }

        .custom-dropdown {
            position: relative;
            font-size: 0.8rem;
            font-weight: 700;
            color: white;
            background: rgba(255, 255, 255, 0.2);
            border-radius: 8px;
            cursor: pointer;
            backdrop-filter: blur(5px);
            user-select: none;
            min-width: 140px;
        }

        .dropdown-selected {
            padding: 8px 12px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .dropdown-options {
            display: none;
            position: absolute;
            top: 100%;
            left: 0;
            margin-top: 5px;
            width: 100%;
            background: white;
            border-radius: 8px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
            overflow: hidden;
            border: 1px solid rgba(0, 0, 0, 0.05);
        }

        .dropdown-option {
            padding: 10px 12px;
            color: var(--text-dark);
            font-size: 0.8rem;
            font-weight: 600;
            border-bottom: 1px solid #f0f0f0;
            transition: background 0.2s;
        }

        .dropdown-option:last-child {
            border-bottom: none;
        }

        .dropdown-option:hover {
            background: #f8f9fa;
        }

        .dropdown-option.active {
            background: var(--primary-light);
            color: var(--primary);
        }

        .custom-dropdown.open .dropdown-options {
            display: block;
        }
    </style>
</head>

<body>
    <div class="dashboard-header">
        <div class="header-logo">
            <img src="../assets/images/banner.png" alt="Logo SV">
        </div>

        <?php if ($show_world_switcher): ?>
            <div class="world-switcher-container">
                <div class="custom-dropdown" id="worldSwitcher" onclick="toggleDropdown()">
                    <div class="dropdown-selected">
                        <?php echo $active_world === 'etapa' ? 'Coordinacion ▾' : 'Territorio ▾'; ?>
                    </div>
                    <div class="dropdown-options" id="worldOptions">
                        <div class="dropdown-option <?php echo $active_world === 'territorial' ? 'active' : ''; ?>"
                            onclick="changeWorld('territorial', event)">Territorio</div>
                        <div class="dropdown-option <?php echo $active_world === 'etapa' ? 'active' : ''; ?>"
                            onclick="changeWorld('etapa', event)">Coordinacion</div>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <div class="header-switch-container">
            <span style="font-size: 0.75rem; font-weight: 700; color: white; letter-spacing: 0.5px;">REFORMA</span>
            <label class="switch">
                <input type="checkbox" id="reforma-filter-switch" <?php echo $filter_reforma_active ? 'checked' : ''; ?>>
                <span class="slider round"></span>
            </label>
        </div>
        <div class="header-user">
            ¡Hola, <?php echo htmlspecialchars(explode(' ', trim($_SESSION['username']))[0] ?? ''); ?>!
        </div>
    </div>

    <div class="dashboard-wrapper">
        <div class="bento-grid">

            <?php if (!$is_stage_coordinator): ?>
                <!-- 1. HERO CARD: Total Almas -->
                <div class="b-card card-hero"
                    onclick="window.location.href='red.php<?php echo $url_context_params ? '?' . $url_context_params : ''; ?>'">
                    <div class="b-label">Almas en la Red</div>
                    <div class="b-value"><?php echo htmlspecialchars($total_personas_en_etapas); ?></div>
                    <div class="b-sub">Total Registrado: <?php echo htmlspecialchars($total_almas); ?></div>

                    <div class="hero-mini-grid">
                        <?php foreach ($almas_por_rango_edad as $id => $count): ?>
                            <?php
                            $rango_name = isset($rango_edad_map[$id]) ? $rango_edad_map[$id] : "Rango " . $id;
                            ?>
                            <a href="red.php?rango=<?php echo urlencode($rango_name); ?><?php echo $url_context_params ? '&' . $url_context_params : ''; ?>"
                                onclick="event.stopPropagation();" class="hero-chip">
                                <?php echo htmlspecialchars($rango_name); ?>: <?php echo htmlspecialchars($count); ?>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

            <?php if (!$is_stage_coordinator || ($is_stage_coordinator && $user_stage_strict === 'alcance')): ?>
                <!-- 2. STAGE: Alcance -->
                <div class="b-card card-stage card-alcance"
                    onclick="window.location.href='alcance.php<?php echo $url_context_params ? '?' . $url_context_params : ''; ?>'">
                    <div class="b-label" style="text-align: center; width: 100%;">En Alcance</div>
                    <div class="b-value" style="position: relative; display: inline-block; width: 100%; text-align: center;">
                        <?php echo htmlspecialchars($personas_alcance); ?>
                        <?php if ($total_911 > 0): ?>
                            <span class="badge-911" onclick="event.stopPropagation(); window.location.href='alcance.php?emergencia=1<?php echo $url_context_params ? '&' . $url_context_params : ''; ?>';" style="background-color: #e74c3c; color: white; border-radius: 50%; width: 22px; height: 22px; display: inline-flex; align-items: center; justify-content: center; font-size: 11px; font-weight: bold; line-height: 1; border: 1.5px solid white; box-shadow: 0 2px 4px rgba(0,0,0,0.2); cursor: pointer; position: absolute; margin-left: 10px; top: 50%; transform: translateY(-50%);">
                                <?php echo $total_911; ?>
                            </span>
                        <?php endif; ?>
                    </div>
                    <div class="b-sub"><?php echo htmlspecialchars($alcance_30_dias); ?> sin contacto > 30d</div>

                    <div class="mini-tile-grid">
                        <?php foreach ($alcance_estatus_map as $id => $estatus_name): ?>
                            <?php
                            $count = isset($alcance_estatus_counts[$id]) ? $alcance_estatus_counts[$id] : 0;
                            if ($id != 4 && $id != 5): ?>
                                <a href="alcance.php?estatus=<?php echo urlencode($estatus_name); ?><?php echo $url_context_params ? '&' . $url_context_params : ''; ?>"
                                    onclick="event.stopPropagation();" class="mini-tile">
                                    <span><?php echo htmlspecialchars($estatus_name); ?></span>
                                    <span><?php echo htmlspecialchars($count); ?></span>
                                </a>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

            <?php if (!$is_stage_coordinator || ($is_stage_coordinator && $user_stage_strict === 'acompanamiento')): ?>
                <!-- 3. STAGE: Acompañamiento -->
                <div class="b-card card-stage card-acompanamiento"
                    onclick="window.location.href='acompanamiento.php<?php echo $url_context_params ? '?' . $url_context_params : ''; ?>'">
                    <div class="b-label">En Acompañamiento</div>
                    <div class="b-value"><?php echo htmlspecialchars($personas_acompanamiento); ?></div>
                    <div class="b-sub"><?php echo htmlspecialchars($acompanamiento_30_dias); ?> sin contacto > 30d</div>

                    <div class="mini-tile-grid">
                        <?php foreach ($acompanamiento_estatus_map as $id => $estatus_name): ?>
                            <?php
                            $count = isset($acompanamiento_estatus_counts[$id]) ? $acompanamiento_estatus_counts[$id] : 0;
                            if ($id != 5 && $id != 6 && $id != 7): ?>
                                <a href="acompanamiento.php?estatus=<?php echo urlencode($estatus_name); ?><?php echo $url_context_params ? '&' . $url_context_params : ''; ?>"
                                    onclick="event.stopPropagation();" class="mini-tile">
                                    <span><?php echo htmlspecialchars($estatus_name); ?></span>
                                    <span><?php echo htmlspecialchars($count); ?></span>
                                </a>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

            <?php if (!$is_stage_coordinator || ($is_stage_coordinator && $user_stage_strict === 'formacion')): ?>
                <!-- 4. STAGE: Formación -->
                <div class="b-card card-stage card-formacion"
                    onclick="window.location.href='formacion.php<?php echo $url_context_params ? '?' . $url_context_params : ''; ?>'">
                    <div class="b-label">En Formación</div>
                    <div class="b-value"><?php echo htmlspecialchars($personas_formacion); ?></div>
                    <div class="b-sub"><?php echo htmlspecialchars($formacion_30_dias); ?> sin contacto > 30d</div>

                    <?php
                    // Pre-calcular estatus visibles para determinar layout
                    $visible_formacion = [];
                    foreach ($formacion_estatus_map as $id => $estatus_name) {
                        $count = isset($formacion_estatus_counts[$id]) ? $formacion_estatus_counts[$id] : 0;
                        if ($id != 6 && $count > 0) {
                            $visible_formacion[] = ['name' => $estatus_name, 'count' => $count];
                        }
                    }
                    $grid_class = (count($visible_formacion) == 5) ? 'grid-5-items' : '';
                    ?>
                    <div class="mini-tile-grid <?php echo $grid_class; ?>">
                        <?php if ($is_mayordomo_strict): ?>
                            <a href="formacion.php<?php echo $url_context_params ? '?' . $url_context_params : ''; ?>"
                                onclick="event.stopPropagation();" class="mini-tile" style="grid-column: span 3;">
                                <span>EN FORMACIÓN</span>
                                <span><?php echo htmlspecialchars($personas_formacion); ?></span>
                            </a>
                        <?php else: ?>
                            <?php foreach ($visible_formacion as $item): ?>
                                <a href="formacion.php?estatus=<?php echo urlencode($item['name']); ?><?php echo $url_context_params ? '&' . $url_context_params : ''; ?>"
                                    onclick="event.stopPropagation();" class="mini-tile">
                                    <span><?php echo htmlspecialchars($item['name']); ?></span>
                                    <span><?php echo htmlspecialchars($item['count']); ?></span>
                                </a>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>

            <?php if (!$is_territorial_leader && !$is_stage_coordinator): ?>
                <!-- 5. OBREROS CONSOLIDATED -->
                <div class="b-card card-obreros" onclick="window.location.href='gestion.php?tab=obreros'">
                    <div class="b-label">Total Obreros</div>
                    <div class="b-value"><?php echo htmlspecialchars($total_obreros); ?></div>
                    <div class="b-sub">
                        <span style="color: #007bff; font-weight: bold;"><?php echo $total_obreros_hombres; ?></span> |
                        <span style="color: #D500F9; font-weight: bold;"><?php echo $total_obreros_mujeres; ?></span>
                    </div>

                    <div class="mini-tile-grid">
                        <a href="gestionar_hacedores.php" onclick="event.stopPropagation();" class="mini-tile">
                            <span>Hacedores</span><span><?php echo htmlspecialchars($hacedores_activos); ?></span>
                        </a>
                        <a href="#" onclick="event.stopPropagation();" class="mini-tile">
                            <span>Acompañantes</span><span><?php echo htmlspecialchars($acompanantes_activos); ?></span>
                        </a>
                        <a href="gestionar_mentores.php" onclick="event.stopPropagation();" class="mini-tile">
                            <span>Mentores</span><span><?php echo htmlspecialchars($mentores_activos); ?></span>
                        </a>
                    </div>
                </div>

                <!-- 5.5 SERVIDORES -->
                <div class="b-card card-servidores"
                    style="padding: 15px; display: flex; flex-direction: column; justify-content: flex-start;"
                    onclick="window.location.href='servidores.php'">
                    <div class="b-label" style="margin-bottom: 5px; text-align: center; width: 100%;">Servidores</div>
                    <div class="b-value" style="font-size: 2rem; margin-bottom: 10px; text-align: center; width: 100%;">
                        <?php echo htmlspecialchars($total_servidores); ?></div>

                    <div class="dashboard-list-container">
                        <?php foreach ($servidores_por_area as $area):
                            $name = $area['area_servicio'];
                            ?>
                            <div class="person-card-mini">
                                <div style="flex-grow: 1; min-width: 0;">
                                    <div class="name" style="white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">
                                        <?php echo htmlspecialchars($name); ?></div>
                                </div>
                                <div
                                    style="margin-left:auto; background:#007bff; color:white; border-radius:10px; padding:2px 6px; font-size:0.7rem; font-weight:bold;">
                                    <?php echo $area['count']; ?></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

            <!-- 9. Coordinaciones (Col 4-5, Fila 3-4) -->
            <div class="b-card card-coordinaciones"
                style="padding: 15px; display: flex; flex-direction: column; justify-content: flex-start;<?php if (!$can_click_app)
                    echo ' cursor: default;'; ?>"
                <?php if ($can_click_app)
                    echo 'onclick="window.open(\'../app/seguimiento.php?view=coordinaciones&' . $url_context_params . '#app\', \'_blank\', \'width=414,height=896,resizable=yes,scrollbars=yes\')"'; ?>>
                <div class="b-label" style="margin-bottom: 10px; text-align: center; width: 100%;"><?php
                if ($is_mayordomo_strict)
                    echo 'OBREROS';
                elseif ($is_stage_coordinator)
                    echo 'COORDINACIÓN';
                else
                    echo 'Coordinaciones';
                ?></div>
                <div id="coordinaciones-list-container" class="dashboard-list-container">
                    <div style="text-align:center; color:#999;">Cargando...</div>
                </div>
            </div>

            <!-- 10. Territorios (Col 4-5, Fila 5-6) -->
            <div class="b-card card-territorios"
                style="padding: 15px; display: flex; flex-direction: column; justify-content: flex-start;<?php if (!$can_click_app)
                    echo ' cursor: default;'; ?>"
                <?php if ($can_click_app)
                    echo 'onclick="window.open(\'../app/seguimiento.php?view=mayordomos&' . $url_context_params . '#app\', \'_blank\', \'width=414,height=896,resizable=yes,scrollbars=yes\')"'; ?>>
                <div class="b-label" style="margin-bottom: 10px; text-align: center; width: 100%;"><?php
                if ($is_mayordomo_strict)
                    echo 'TERRITORIO';
                elseif ($is_stage_coordinator)
                    echo 'ENLACES';
                else
                    echo 'TERRITORIOS';
                ?></div>
                <div id="territorios-list-container" class="dashboard-list-container">
                    <div style="text-align:center; color:#999;">Cargando...</div>
                </div>
            </div>

            <?php if (!$is_territorial_leader && !$is_stage_coordinator): ?>
                <!-- 8. WIDGET: Calendar -->
                <div class="b-card card-calendar" onclick="window.location.href='calendario.php'">
                    <div class="calendar-header">
                        <button onclick="changeMonth(-1); event.stopPropagation();">&#9664;</button>
                        <h3 id="currentMonthYear"></h3>
                        <button onclick="changeMonth(1); event.stopPropagation();">&#9654;</button>
                    </div>
                    <div class="calendar-days-grid">
                        <span class="calendar-day-header">D</span>
                        <span class="calendar-day-header">L</span>
                        <span class="calendar-day-header">M</span>
                        <span class="calendar-day-header">M</span>
                        <span class="calendar-day-header">J</span>
                        <span class="calendar-day-header">V</span>
                        <span class="calendar-day-header">S</span>
                    </div>
                    <div id="calendar-days-container" class="calendar-days-grid"></div>

                    <div class="upcoming-events-container">
                        <?php foreach ($upcoming_events as $evt):
                            $d = new DateTime($evt['dia']);
                            $dateStr = $d->format('d/m');
                            $timeStr = date('h:i a', strtotime($evt['hora']));
                            ?>
                            <div class="upcoming-event-row">
                                <span class="upcoming-event-date"><?php echo $dateStr; ?></span>
                                "<?php echo htmlspecialchars($evt['nombre_actividad']); ?>" (Hora) <?php echo $timeStr; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

        </div>
    </div>
    <script>
        let today = new Date();
        let currentMonth = today.getMonth();
        let currentYear = today.getFullYear();
        const monthNames = ["Enero", "Febrero", "Marzo", "Abril", "Mayo", "Junio", "Julio", "Agosto", "Septiembre", "Octubre", "Noviembre", "Diciembre"];
        const currentUserRole = "<?php echo $user_role; ?>";

        const eventDates = <?php echo json_encode($event_dates); ?>; // PHP variable injected here

        // Evitar caché del navegador al regresar (bfcache)
        window.addEventListener('pageshow', function (event) {
            if (event.persisted) {
                window.location.reload();
            }
        });

        // Desregistrar Service Workers para evitar que muestren contenido cacheado del usuario anterior
        if ('serviceWorker' in navigator) {
            navigator.serviceWorker.getRegistrations().then(function (registrations) {
                for (let registration of registrations) { registration.unregister(); }
            });
        }

        function renderCalendar() {
            const firstDay = (new Date(currentYear, currentMonth, 1)).getDay();
            const daysInMonth = 32 - new Date(currentYear, currentMonth, 32).getDate();
            const calendarBody = document.getElementById("calendar-days-container");

            if (!calendarBody) return; // FIX: Omitir si la tarjeta de calendario está oculta

            calendarBody.innerHTML = "";
            document.getElementById("currentMonthYear").innerText = monthNames[currentMonth] + " " + currentYear;
            for (let i = 0; i < firstDay; i++) {
                let cell = document.createElement("div");
                cell.classList.add("calendar-day", "empty-day");
                calendarBody.appendChild(cell);
            }
            for (let i = 1; i <= daysInMonth; i++) {
                let cell = document.createElement("div");
                cell.classList.add("calendar-day", "current-month");
                cell.innerText = i;
                if (i === today.getDate() && currentMonth === today.getMonth() && currentYear === today.getFullYear()) {
                    cell.classList.add("today");
                }

                // Check for events on this day
                const formattedDay = `${currentYear}-${String(currentMonth + 1).padStart(2, '0')}-${String(i).padStart(2, '0')}`;
                if (eventDates.includes(formattedDay)) {
                    cell.classList.add("has-event");
                }

                calendarBody.appendChild(cell);
            }
        }
        function changeMonth(delta) {
            currentMonth += delta;
            if (currentMonth > 11) {
                currentMonth = 0;
                currentYear++;
            } else if (currentMonth < 0) {
                currentMonth = 11;
                currentYear--;
            }
            renderCalendar();
        }
        document.addEventListener('DOMContentLoaded', renderCalendar);

        // Audio for hover effect
        const hoverSound = new Audio('../assets/sounds/hover.mp3');
        hoverSound.volume = 0.5; // Adjust volume as needed

        document.querySelectorAll('.dashboard-card').forEach(card => {
            card.addEventListener('mouseenter', () => {
                hoverSound.currentTime = 0; // Rewind to start for quick successive hovers
                hoverSound.play().catch(e => console.log("Audio play prevented:", e)); // Play and catch potential errors
            });
        });

        function showToast(message, type = 'info', duration = 5000) {
            const container = document.getElementById('toast-container');
            if (!container) return;

            const toast = document.createElement('div');
            toast.className = `toast-message toast-${type}`;
            toast.textContent = message;

            container.appendChild(toast);

            setTimeout(() => {
                toast.classList.add('show');
            }, 100);

            setTimeout(() => {
                toast.classList.remove('show');
                toast.addEventListener('transitionend', () => {
                    if (toast.parentNode === container) {
                        container.removeChild(toast);
                    }
                });
            }, duration);
        }

        function toggleDropdown() {
            document.getElementById('worldSwitcher').classList.toggle('open');
        }

        function changeWorld(world, event) {
            if (event) event.stopPropagation(); // Evitar click en contenedor padre
            const url = new URL(window.location.href);
            url.searchParams.set('mundo', world);
            window.location.href = url.toString();
        }

        // Cierra el dropdown si se hace click fuera
        document.addEventListener('click', function (event) {
            const switcher = document.getElementById('worldSwitcher');
            if (switcher && !switcher.contains(event.target)) {
                switcher.classList.remove('open');
            }
        });

        document.addEventListener('DOMContentLoaded', () => {
            renderCalendar(); // It's already being called, but to be safe.
            const urlParams = new URLSearchParams(window.location.search);
            if (urlParams.has('login_success')) {
                showToast('¡Inicio de sesión exitoso!', 'success');
                // Remove the parameter from the URL without reloading the page
                const newUrl = window.location.pathname;
                window.history.replaceState({}, document.title, newUrl);
            }

            // Cargar Coordinaciones y Territorios
            loadDashboardLists();

            // Switch Listener
            document.getElementById('reforma-filter-switch').addEventListener('change', function () {
                const isChecked = this.checked;
                const url = new URL(window.location.href);
                if (isChecked) url.searchParams.set('filter_reforma', '1');
                else url.searchParams.delete('filter_reforma');
                window.location.href = url.toString();
            });
        });

        async function loadDashboardLists() {
            const isReforma = document.getElementById('reforma-filter-switch').checked;
            const isTerritorialLeader = <?php echo $is_territorial_leader ? 'true' : 'false'; ?>;
            const isStageCoordinator = <?php echo $is_stage_coordinator ? 'true' : 'false'; ?>;
            const isMayordomoStrict = <?php echo $is_mayordomo_strict ? 'true' : 'false'; ?>;
            const etapaEnlace = "<?php echo $etapa_enlace; ?>";
            const userStageStrict = "<?php echo $user_stage_strict; ?>";

            // 1. Coordinadores (Vista original o Enlaces de Mayordomo)
            try {
                let url = '../app/api/tree/pastor.php?action=get_data&level=pastor&_=' + new Date().getTime();
                let type = 'coordinador';

                if (isMayordomoStrict) {
                    url = '../app/api/tree/mayordomo.php?action=get_data&level=mayordomo&_=' + new Date().getTime();
                    type = 'mayordomo';
                } else if (isStageCoordinator) {
                    url = '../app/api/tree/pastor.php?action=get_data&level=coordinador&global=1&_=' + new Date().getTime();
                    type = 'coordinador';
                } else if (isReforma) {
                    url = '../app/api/tree/pastor.php?action=get_data&level=reforma_root&force_reforma_view=1&_=' + new Date().getTime();
                    type = 'reforma_folder';
                }

                const res = await fetch(url);
                if (!res.ok) throw new Error('Error ' + res.status);
                const data = await res.json();
                if (data.success) {
                    let itemsToRender = data.data;
                    let containerId = 'coordinaciones-list-container';

                    if (isMayordomoStrict) {
                        containerId = 'territorios-list-container';
                        document.querySelector('.card-territorios .b-label').innerText = 'TERRITORIO';
                    } else if (isStageCoordinator && type === 'coordinador') {
                        containerId = 'territorios-list-container';
                        document.querySelector('.card-territorios .b-label').innerText = 'ENLACES';
                    }

                    renderDashboardList(containerId, itemsToRender, type);
                } else {
                    const errorContainer = isMayordomoStrict ? 'territorios-list-container' : 'coordinaciones-list-container';
                    document.getElementById(errorContainer).innerHTML = '<div style="text-align:center; color:red; font-size:0.8rem;">' + (data.message || 'Error') + '</div>';
                }
            } catch (e) { console.error(e); document.getElementById('coordinaciones-list-container').innerHTML = '<div style="text-align:center; color:red; font-size:0.8rem;">Error de conexión</div>'; }

            // 2. Territorios (Obreros de Mayordomos, Enlaces o Tu Red)
            try {
                let url = '../app/api/tree/mayordomo.php?action=get_data&level=pastor&_=' + new Date().getTime();
                let listType = 'mayordomo';

                if (isMayordomoStrict) {
                    url = '../app/api/tree/mayordomo.php?action=get_data&level=all_obreros&_=' + new Date().getTime();
                } else if (isTerritorialLeader && etapaEnlace !== '') {
                    url = '../app/api/tree/mayordomo.php?action=get_data&level=enlace&etapa=' + etapaEnlace + '&_=' + new Date().getTime();
                    document.querySelector('.card-territorios .b-label').innerText = 'Tus Obreros (' + (etapaEnlace.charAt(0).toUpperCase() + etapaEnlace.slice(1)) + ')';
                } else if (isStageCoordinator) {
                    url = '../app/api/tree/pastor.php?action=get_data&level=pastor&global=1&_=' + new Date().getTime();
                    listType = 'mayordomo';
                } else if (isReforma) {
                    url += '&reforma_filter=reforma';
                }

                const res = await fetch(url);
                if (!res.ok) throw new Error('Error ' + res.status);
                const data = await res.json();
                if (data.success) {
                    let targetContainer = 'territorios-list-container';
                    const currentUserId = <?php echo $_SESSION['userid']; ?>;
                    if (isMayordomoStrict) {
                        targetContainer = 'coordinaciones-list-container';
                        document.querySelector('.card-coordinaciones .b-label').innerText = 'OBREROS';
                    } else if (isStageCoordinator) {
                        targetContainer = 'coordinaciones-list-container';
                        document.querySelector('.card-coordinaciones .b-label').innerText = 'COORDINACIÓN';
                        data.data = data.data.filter(item => item.id == currentUserId);
                        listType = 'coordinador';
                    }
                    renderDashboardList(targetContainer, data.data, listType);
                } else {
                    const errorContainer = isMayordomoStrict ? 'coordinaciones-list-container' : 'territorios-list-container';
                    document.getElementById(errorContainer).innerHTML = '<div style="text-align:center; color:red; font-size:0.8rem;">' + (data.message || 'Error') + '</div>';
                }
            } catch (e) { console.error(e); document.getElementById('territorios-list-container').innerHTML = '<div style="text-align:center; color:red; font-size:0.8rem;">Error de conexión</div>'; }
        }

        function renderDashboardList(containerId, items, type) {
            const container = document.getElementById(containerId);
            container.innerHTML = '';

            if (!items || items.length === 0) {
                container.innerHTML = '<div style="text-align:center; color:#999; font-size:0.8rem;">Sin datos</div>';
                return;
            }

            items.forEach(item => {
                const div = document.createElement('div');
                div.className = 'person-card-mini';

                // Iniciales y Color
                const name = item.nombre || 'Desconocido';
                const initials = name.split(' ').map(n => n[0]).join('').substring(0, 2).toUpperCase();
                // Simple hash for color
                let hash = 0;
                for (let i = 0; i < name.length; i++) hash = name.charCodeAt(i) + ((hash << 5) - hash);
                const colors = ['#1abc9c', '#2ecc71', '#3498db', '#9b59b6', '#34495e', '#16a085', '#27ae60', '#2980b9', '#8e44ad', '#f1c40f', '#e67e22', '#e74c3c'];
                const color = colors[Math.abs(hash) % colors.length];

                // Puntos
                let dotsHtml = '';
                if (item.counts) {
                    if (item.counts.blue > 0) dotsHtml += `<span class="dot-group" style="display:inline-flex; align-items:center; gap:2px; margin-right:4px; font-size:0.7rem; color:#666;"><span class="dot dot-blue" style="width:8px; height:8px;"></span>${item.counts.blue}</span>`;
                    if (item.counts.green > 0) dotsHtml += `<span class="dot-group" style="display:inline-flex; align-items:center; gap:2px; margin-right:4px; font-size:0.7rem; color:#666;"><span class="dot dot-green" style="width:8px; height:8px;"></span>${item.counts.green}</span>`;
                    if (item.counts.yellow > 0) dotsHtml += `<span class="dot-group" style="display:inline-flex; align-items:center; gap:2px; margin-right:4px; font-size:0.7rem; color:#666;"><span class="dot dot-yellow" style="width:8px; height:8px;"></span>${item.counts.yellow}</span>`;
                    if (item.counts.red > 0) dotsHtml += `<span class="dot-group" style="display:inline-flex; align-items:center; gap:2px; margin-right:4px; font-size:0.7rem; color:#666;"><span class="dot dot-red" style="width:8px; height:8px;"></span>${item.counts.red}</span>`;
                }

                // Total
                const totalHtml = item.counts ? `<div style="margin-left:auto; background:#007bff; color:white; border-radius:10px; padding:2px 6px; font-size:0.7rem; font-weight:bold;">${item.counts.total}</div>` : '';

                div.innerHTML = `
                    <div class="avatar" style="background-color: ${color}; color: white; display: flex; justify-content: center; align-items: center; border-radius: 50%;">${initials}</div>
                    <div style="flex-grow: 1; min-width: 0;">
                        <div class="name" style="white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">${name}</div>
                        <div class="subtext" style="white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">${item.subtext || ''}</div>
                        <div style="margin-top: 2px;">${dotsHtml}</div>
                    </div>
                    ${totalHtml}
                `;

                // Click event to navigate
                div.onclick = () => {
                    if (type === 'coordinador') {
                        // Redirigir a una vista detallada si existe, o usar la lógica de la app
                        // Por ahora, redirigir a la gestión de usuarios filtrada podría ser una opción, 
                        // pero el usuario pidió "exactamente lo que muestra el cuerpo", que es visual.
                        // La navegación en desktop es diferente.
                    }
                };

                container.appendChild(div);
            });
        }
    </script>



    <?php
    require_once '../includes/footer.php';
    ?>