<?php
require_once '../includes/auth_check.php';

// Roles permitidos
$allowed_roles_page = [
    'Admin', 'Pastor', 'Mayordomo', 'Coordinador de Auditoría',
    'Coordinador de Alcance', 'Coordinador Acompañamiento', 'Coordinador de Formación',
    'Coordinador Toma de Datos', 'Coordinador de Enlace', 'Coordinador de Evangelismo',
    'Enlace Alcance', 'Enlace Acompañamiento', 'Enlace Formación', 'Coordinador Territorial'
];

if (!isset($_SESSION['role']) || !in_array($_SESSION['role'], $allowed_roles_page)) {
    header("Location: dashboard.php");
    exit;
}

require_once '../includes/db_connection.php';

$page_title = 'ALMAS ACTIVAS EN LA RED';
$red_list = [];
$dropdown_data = [];
$error_message = '';
$back_link = 'dashboard.php';

// --- Lógica de Filtro Reforma (opcional, si se pasa por URL) ---
$filter_reforma_active = (isset($_GET['filter_reforma']) && $_GET['filter_reforma'] == '1');
$target_reforma_ids = $_GET['reforma_ids'] ?? "2, 3, 4";
$target_reforma_ids = preg_replace('/[^0-9, ]/', '', $target_reforma_ids); // Seguridad
$where_reforma = $filter_reforma_active ? " AND a.rango_edad_id IN ($target_reforma_ids) " : "";

// --- Lógica de Filtro Territorial Externo (Dashboard) ---
$ext_territorio_id = filter_input(INPUT_GET, 'territorio_id', FILTER_VALIDATE_INT);

// --- Lógica de Permisos (Filtrado de Datos) ---
$subquery_filter = "";
$params = [];
$types = "";

// Roles que tienen sus datos filtrados
$restricted_roles_filter = ['Enlace Alcance', 'Enlace Acompañamiento', 'Enlace Formación', 'Mayordomo', 'Coordinador Territorial'];

$skip_filter = false;
if (isset($_GET['bypass_territorio']) && $_GET['bypass_territorio'] == '1') {
    $skip_filter = true;
}

if (!$skip_filter && in_array($_SESSION['role'], ['Mayordomo', 'Coordinador Territorial'])) {
    $stmt_terr = $conn->prepare("SELECT territorio_id FROM USUARIOS WHERE id = ?");
    $stmt_terr->bind_param("i", $_SESSION['userid']);
    $stmt_terr->execute();
    if ($row_terr = $stmt_terr->get_result()->fetch_assoc()) {
        if ($row_terr['territorio_id'] == 6 || $row_terr['territorio_id'] == 7) {
            $skip_filter = true;
        }
    }
    $stmt_terr->close();
}

$assigned_obrero_cedulas = [];

if (!$skip_filter && in_array($_SESSION['role'], $restricted_roles_filter)) {
    $userId = $_SESSION['userid'];

    if ($_SESSION['role'] === 'Enlace Alcance') {
        $stmt_obrero_ids = $conn->prepare("SELECT o.cedula FROM OBREROS o INNER JOIN TERRITORIOS t ON o.territorio_id = t.id_territorio WHERE t.enlace_alcance_id = ? AND o.cedula != '0'");
    } elseif ($_SESSION['role'] === 'Enlace Acompañamiento') {
        $stmt_obrero_ids = $conn->prepare("SELECT o.cedula FROM OBREROS o INNER JOIN TERRITORIOS t ON o.territorio_id = t.id_territorio WHERE t.enlace_acompanamiento_id = ? AND o.cedula != '0'");
    } elseif ($_SESSION['role'] === 'Enlace Formación') {
        $stmt_obrero_ids = $conn->prepare("SELECT o.cedula FROM OBREROS o INNER JOIN TERRITORIOS t ON o.territorio_id = t.id_territorio WHERE t.enlace_formacion_id = ? AND o.cedula != '0'");
    } else { // Mayordomo o Coordinador Territorial
        $stmt_obrero_ids = $conn->prepare("
            SELECT cedula FROM OBREROS 
            WHERE territorio_id = (SELECT territorio_id FROM USUARIOS WHERE id = ?)
            AND cedula != '0'
        ");
    }

    if (isset($stmt_obrero_ids)) {
        $stmt_obrero_ids->bind_param("i", $userId);
        $stmt_obrero_ids->execute();
        $result_obrero_ids = $stmt_obrero_ids->get_result();
        while ($row = $result_obrero_ids->fetch_assoc()) {
            $assigned_obrero_cedulas[] = $row['cedula'];
        }
        $stmt_obrero_ids->close();
    }

    if (!empty($assigned_obrero_cedulas)) {
        $placeholders = implode(',', array_fill(0, count($assigned_obrero_cedulas), '?'));
        $subquery_filter = " AND o.cedula IN ($placeholders) ";
    } else {
        $subquery_filter = " AND 1 = 0 "; // No tiene obreros asignados
    }
}

// Inyección de Filtro por Territorio (Dashboard)
if ($ext_territorio_id) {
    $subquery_filter .= " AND o.territorio_id = ? ";
}

// CONSTRUCCIÓN DE PARÁMETROS PARA EL UNION (3 subconsultas)
$sub_params = [];
$sub_types = "";

if (!empty($assigned_obrero_cedulas)) {
    $sub_params = array_merge($sub_params, $assigned_obrero_cedulas);
    $sub_types .= str_repeat('s', count($assigned_obrero_cedulas));
}
if ($ext_territorio_id) {
    $sub_params[] = $ext_territorio_id;
    $sub_types .= "i";
}

if (!empty($sub_params)) {
    // Replicamos los parámetros 3 veces para el UNION
    $params = array_merge($sub_params, $sub_params, $sub_params);
    $types = $sub_types . $sub_types . $sub_types;
}

// Consulta para Almas Activas (Misma lógica que Dashboard)
$sql = "
    SELECT DISTINCT
        a.alma_id,
        a.cedula AS `Cedula`,
        a.nombre AS `Nombre`,
        a.apellido AS `Apellido`,
        a.telefono AS `Telefono`,
        CASE WHEN a.sexo = 'Masculino' OR a.sexo = 'M' THEN 'M' WHEN a.sexo = 'Femenino' OR a.sexo = 'F' THEN 'F' ELSE '' END AS `Sexo`,
        re.rango AS `Edad`,
        CONCAT_WS(', ', 
            NULLIF(TRIM(a.municipio), ''), 
            NULLIF(TRIM(a.sector), ''), 
            NULLIF(TRIM(a.barrio_urb), ''), 
            NULLIF(TRIM(a.av_calle), ''), 
            NULLIF(TRIM(CONCAT_WS(' ', NULLIF(TRIM(a.casa_apto), ''), NULLIF(TRIM(a.nro_casa_apto), ''))), '')
        ) AS `Domicilio`,
        a.estado AS `Estado`,
        a.municipio AS `Municipio`,
        a.sector AS `Sector`,
        a.barrio_urb AS `Barrio/Urb`,
        a.av_calle AS `Av/Calle`,
        a.casa_apto AS `Casa/Apto`,
        a.nro_casa_apto AS `Nro Casa`,
        a.red_pastoral AS `Red Pastoral`,
        a.nivel_de_estudio AS `Nivel Estudio`,
        a.profesion AS `Profesion`,
        a.oficio_emprendimiento AS `Oficio`,
        a.sede AS `Sede`,
        a.correo AS `Correo`,
        CASE 
            WHEN EXISTS (SELECT 1 FROM ETAPA_FORMACION ef WHERE ef.alma_id = a.alma_id) THEN 'FORMACIÓN'
            WHEN EXISTS (SELECT 1 FROM ETAPA_ACOMPANAMIENTO eac WHERE eac.alma_id = a.alma_id) THEN 'ACOMPAÑAMIENTO'
            WHEN EXISTS (SELECT 1 FROM ETAPA_ALCANCE ea WHERE ea.alma_id = a.alma_id) THEN 'ALCANCE'
            ELSE 'NINGUNA'
        END AS `Etapa`,
        CASE 
            WHEN EXISTS (SELECT 1 FROM ETAPA_FORMACION ef WHERE ef.alma_id = a.alma_id) THEN (SELECT esf.estatus FROM ETAPA_FORMACION ef LEFT JOIN ESTATUS_DE_FORMACION esf ON ef.estatus_formacion_id = esf.id WHERE ef.alma_id = a.alma_id LIMIT 1)
            WHEN EXISTS (SELECT 1 FROM ETAPA_ACOMPANAMIENTO eac WHERE eac.alma_id = a.alma_id) THEN (SELECT esa.estatus FROM ETAPA_ACOMPANAMIENTO eac LEFT JOIN ESTATUS_DE_ACOMPANAMIENTO esa ON eac.estatus_acompanamiento_id = esa.id WHERE eac.alma_id = a.alma_id LIMIT 1)
            WHEN EXISTS (SELECT 1 FROM ETAPA_ALCANCE ea WHERE ea.alma_id = a.alma_id) THEN (SELECT esa.estatus FROM ETAPA_ALCANCE ea LEFT JOIN ESTATUS_DE_ALCANCE esa ON ea.estatus_alcance_id = esa.id WHERE ea.alma_id = a.alma_id LIMIT 1)
            ELSE 'Sin Estatus'
        END AS `Estatus`,
        CASE 
            WHEN EXISTS (SELECT 1 FROM ETAPA_FORMACION ef WHERE ef.alma_id = a.alma_id) THEN (SELECT CONCAT(SUBSTRING_INDEX(ao.nombre, ' ', 1), IF(LOCATE(' ', ao.nombre) > 0, CONCAT(' ', SUBSTR(TRIM(SUBSTR(ao.nombre, LOCATE(' ', ao.nombre) + 1)), 1, 1)), ''), ' ', IF(LENGTH(SUBSTRING_INDEX(ao.apellido, ' ', 1)) <= 3, SUBSTRING_INDEX(ao.apellido, ' ', 2), SUBSTRING_INDEX(ao.apellido, ' ', 1))) FROM ETAPA_FORMACION ef LEFT JOIN ALMAS ao ON ef.cedula_mentor = ao.cedula WHERE ef.alma_id = a.alma_id LIMIT 1)
            WHEN EXISTS (SELECT 1 FROM ETAPA_ACOMPANAMIENTO eac WHERE eac.alma_id = a.alma_id) THEN (SELECT CONCAT(SUBSTRING_INDEX(ao.nombre, ' ', 1), IF(LOCATE(' ', ao.nombre) > 0, CONCAT(' ', SUBSTR(TRIM(SUBSTR(ao.nombre, LOCATE(' ', ao.nombre) + 1)), 1, 1)), ''), ' ', IF(LENGTH(SUBSTRING_INDEX(ao.apellido, ' ', 1)) <= 3, SUBSTRING_INDEX(ao.apellido, ' ', 2), SUBSTRING_INDEX(ao.apellido, ' ', 1))) FROM ETAPA_ACOMPANAMIENTO eac LEFT JOIN ALMAS ao ON eac.cedula_acompanante = ao.cedula WHERE eac.alma_id = a.alma_id LIMIT 1)
            WHEN EXISTS (SELECT 1 FROM ETAPA_ALCANCE ea WHERE ea.alma_id = a.alma_id) THEN (SELECT CONCAT(SUBSTRING_INDEX(ao.nombre, ' ', 1), IF(LOCATE(' ', ao.nombre) > 0, CONCAT(' ', SUBSTR(TRIM(SUBSTR(ao.nombre, LOCATE(' ', ao.nombre) + 1)), 1, 1)), ''), ' ', IF(LENGTH(SUBSTRING_INDEX(ao.apellido, ' ', 1)) <= 3, SUBSTRING_INDEX(ao.apellido, ' ', 2), SUBSTRING_INDEX(ao.apellido, ' ', 1))) FROM ETAPA_ALCANCE ea LEFT JOIN ALMAS ao ON ea.cedula_hacedor = ao.cedula WHERE ea.alma_id = a.alma_id LIMIT 1)
            ELSE ''
        END AS `Obrero`,
        CASE 
            WHEN EXISTS (SELECT 1 FROM ETAPA_FORMACION ef WHERE ef.alma_id = a.alma_id) THEN (SELECT ao.telefono FROM ETAPA_FORMACION ef LEFT JOIN ALMAS ao ON ef.cedula_mentor = ao.cedula WHERE ef.alma_id = a.alma_id LIMIT 1)
            WHEN EXISTS (SELECT 1 FROM ETAPA_ACOMPANAMIENTO eac WHERE eac.alma_id = a.alma_id) THEN (SELECT ao.telefono FROM ETAPA_ACOMPANAMIENTO eac LEFT JOIN ALMAS ao ON eac.cedula_acompanante = ao.cedula WHERE eac.alma_id = a.alma_id LIMIT 1)
            WHEN EXISTS (SELECT 1 FROM ETAPA_ALCANCE ea WHERE ea.alma_id = a.alma_id) THEN (SELECT ao.telefono FROM ETAPA_ALCANCE ea LEFT JOIN ALMAS ao ON ea.cedula_hacedor = ao.cedula WHERE ea.alma_id = a.alma_id LIMIT 1)
            ELSE ''
        END AS `Telefono Obrero`
    FROM ALMAS a
    LEFT JOIN RANGO_EDAD re ON a.rango_edad_id = re.id
    INNER JOIN (
        SELECT ea.alma_id 
        FROM ETAPA_ALCANCE ea
        LEFT JOIN OBREROS o ON ea.cedula_hacedor = o.cedula
        WHERE 1=1
        $subquery_filter
        
        UNION
        
        SELECT ea.alma_id 
        FROM ETAPA_ACOMPANAMIENTO ea
        LEFT JOIN OBREROS o ON ea.cedula_acompanante = o.cedula
        WHERE 1=1
        $subquery_filter
        
        UNION
        
        SELECT ef.alma_id 
        FROM ETAPA_FORMACION ef
        LEFT JOIN OBREROS o ON ef.cedula_mentor = o.cedula
        WHERE 1=1
        $subquery_filter
    ) as active ON a.alma_id = active.alma_id
    WHERE 1=1 $where_reforma
    ORDER BY a.nombre ASC, a.apellido ASC
";

try {
    $dropdown_data['sexo_posibles'] = ['F', 'M'];
    $dropdown_data['rangos_edades'] = array_column($conn->query("SELECT rango as nombre_rango FROM RANGO_EDAD ORDER BY id")->fetch_all(MYSQLI_ASSOC), 'nombre_rango');

    $stmt = $conn->prepare($sql);
    if (!empty($params)) {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $red_list[] = $row;
    }
} catch (Exception $e) {
    $error_message = "Error al cargar los datos: " . $e->getMessage();
}

require_once '../includes/sidebar.php';
?>
<link rel="stylesheet" href="../assets/css/tablas.css">
<link rel="stylesheet" href="assets/css/gestion.css">

<div id="full-page-loader" class="full-page-loader">
    <div class="loader-dots">
        <div class="loader-dot"></div>
        <div class="loader-dot"></div>
        <div class="loader-dot"></div>
    </div>
</div>

<div class="container container--compact">
    <div class="page-header">
        <div style="display:flex; align-items:center; gap:10px;">
            <a href="<?php echo $back_link; ?>" class="btn-back">⬅</a>
            <?php if (isset($_GET['filter_reforma']) && $_GET['filter_reforma'] == '1'): ?>
                <span style="font-size:0.7rem; background:#003764; color:white; padding:4px 10px; border-radius:15px; font-weight:bold; letter-spacing:0.5px;">REFORMA</span>
            <?php endif; ?>
        </div>
        
        <div class="page-title-wrapper">
            <h1>ALMAS ACTIVAS EN LA RED</h1>
            <p id="record-count" class="record-counter"></p>
        </div>

        <div class="header-actions">
            <button id="visibleStatusBtn" title="Estatus Visibles" style="font-size:0.85rem; padding: 6px 12px; border-radius: 8px; font-weight: bold; background: #003764; color: white; border: 1px solid rgba(255,255,255,0.2); cursor: pointer; display: flex; align-items: center; gap: 5px;">Estatus Visibles</button>
            <button id="toggleColumnFiltersBtn" title="Columnas">🗂️</button>
            <button id="toggleFilterBtn" title="Filtrar">🔍</button>
        </div>
    </div>

    <div class="column-toggle-container"></div>

    <?php if (!empty($error_message)): ?>
        <div class="mensaje error"><?php echo htmlspecialchars($error_message); ?></div>
    <?php endif; ?>

    <div class="table-container">
        <table class="excel-style" id="red-table">
            <thead>
                <tr>
                    <th class="sortable" data-column-name="alma_id">ID Alma</th>
                    <th class="sortable" data-column-name="Cedula">CEDULA</th>
                    <th class="sortable" data-column-name="Nombre">NOMBRE</th>
                    <th class="sortable" data-column-name="Apellido">APELLIDO</th>
                    <th class="sortable" data-column-name="Telefono">TELEFONO</th>
                    <th class="sortable" data-column-name="Sexo">SEXO</th>
                    <th class="sortable" data-column-name="Edad">EDAD</th>
                    <th class="sortable" data-column-name="Fecha Nacimiento">F. NACIMIENTO</th>
                    <th class="sortable" data-column-name="Domicilio" style="display: none;">DOMICILIO</th>
                    <th class="sortable" data-column-name="Estado" style="display: none;">ESTADO</th>
                    <th class="sortable" data-column-name="Municipio" style="display: none;">MUNICIPIO</th>
                    <th class="sortable" data-column-name="Sector">SECTOR</th>
                    <th class="sortable" data-column-name="Barrio/Urb" style="display: none;">BARRIO/URB</th>
                    <th class="sortable" data-column-name="Av/Calle" style="display: none;">AV/CALLE</th>
                    <th class="sortable" data-column-name="Casa/Apto" style="display: none;">CASA/APTO</th>
                    <th class="sortable" data-column-name="Nro Casa" style="display: none;">NRO CASA</th>
                    <th class="sortable" data-column-name="Nivel Estudio">NIVEL ESTUDIO</th>
                    <th class="sortable" data-column-name="Profesion">PROFESION</th>
                    <th class="sortable" data-column-name="Oficio">OFICIO</th>
                    <th class="sortable" data-column-name="Sede">SEDE</th>
                    <th class="sortable" data-column-name="Correo">CORREO</th>
                    <th class="sortable" data-column-name="Etapa">ETAPA</th>
                    <th class="sortable" data-column-name="Estatus">ESTATUS</th>
                    <th class="sortable" data-column-name="Obrero">OBRERO</th>
                    <th class="sortable" data-column-name="Telefono Obrero">TLF OBRERO</th>
                </tr>
                <tr class="filter-row">
                    <?php
                    $columns = ['alma_id', 'Cedula', 'Nombre', 'Apellido', 'Telefono', 'Sexo', 'Edad', 'Fecha Nacimiento', 'Domicilio', 'Estado', 'Municipio', 'Sector', 'Barrio/Urb', 'Av/Calle', 'Casa/Apto', 'Nro Casa', 'Nivel Estudio', 'Profesion', 'Oficio', 'Sede', 'Correo', 'Etapa', 'Estatus', 'Obrero', 'Telefono Obrero'];
                    $dropdown_cols = ['Edad', 'Sexo', 'Etapa', 'Estatus'];

                    $hidden_by_default = ['Domicilio', 'Estado', 'Municipio', 'Barrio/Urb', 'Av/Calle', 'Casa/Apto', 'Nro Casa'];
                    foreach ($columns as $col) {
                        $style = in_array($col, $hidden_by_default) ? " style=\"display: none;\"" : "";
                        echo "<th data-column-name=\"{$col}\"{$style}>";
                        if (in_array($col, $dropdown_cols)) {
                            echo "<div class=\"header-filter-dropdown\" data-column=\"{$col}\"><div class=\"header-filter-trigger\">Todos</div><div class=\"header-filter-options\"></div><input type=\"hidden\" value=\"\"></div>";
                        } else {
                            echo "<input type=\"text\" placeholder=\"Filtrar...\">";
                        }
                        echo "</th>";
                    }
                    ?>
                </tr>
            </thead>
            <tbody></tbody>
        </table>
    </div>

    <!-- Modal de Estatus Visibles -->
    <div id="statusModal" style="display:none; position:fixed; z-index:2000; left:0; top:0; width:100%; height:100%; overflow:auto; background-color:rgba(0,0,0,0.5); align-items:center; justify-content:center;">
        <div style="background-color:#fff; padding:20px; border-radius:12px; width:90%; max-width:500px; box-shadow:0 4px 20px rgba(0,0,0,0.15); position:relative; font-family:'Inter', sans-serif;">
            <span id="closeStatusModal" style="position:absolute; right:15px; top:10px; font-size:24px; font-weight:bold; cursor:pointer; color:#aaa;">&times;</span>
            <h3 style="margin-top:0; color:#003764; font-size:1.1rem; border-bottom:2px solid #f0f0f0; padding-bottom:8px; text-transform:uppercase;">Estatus Visibles</h3>
            
            <div style="max-height:500px; overflow-y:auto; margin-bottom:20px; text-align:left;">
                <!-- ALCANCE -->
                <div style="margin-bottom:15px;">
                    <h4 style="margin:5px 0; color:#00509e; font-size:0.85rem; text-transform:uppercase; border-left:3px solid #00509e; padding-left:8px; display:flex; align-items:center; gap:8px;">Alcance <input type="checkbox" class="toggle-all-stage" data-stage="ALCANCE" style="cursor:pointer;"></h4>
                    <div style="display:grid; grid-template-columns:1fr 1fr; gap:8px; padding-left:10px; margin-top:8px;">
                        <label style="font-size:0.75rem; display:flex; align-items:center; gap:6px; cursor:pointer;"><input type="checkbox" class="status-cb" data-stage="ALCANCE" value="Por Contactar" checked> Por Contactar</label>
                        <label style="font-size:0.75rem; display:flex; align-items:center; gap:6px; cursor:pointer;"><input type="checkbox" class="status-cb" data-stage="ALCANCE" value="Contactándolo" checked> Contactándolo</label>
                        <label style="font-size:0.75rem; display:flex; align-items:center; gap:6px; cursor:pointer;"><input type="checkbox" class="status-cb" data-stage="ALCANCE" value="Contactado" checked> Contactado</label>
                        <label style="font-size:0.75rem; display:flex; align-items:center; gap:6px; cursor:pointer;"><input type="checkbox" class="status-cb" data-stage="ALCANCE" value="Atendiéndolo" checked> Atendiéndolo</label>
                        <label style="font-size:0.75rem; display:flex; align-items:center; gap:6px; cursor:pointer;"><input type="checkbox" class="status-cb" data-stage="ALCANCE" value="Alcanzado"> Alcanzado</label>
                        <label style="font-size:0.75rem; display:flex; align-items:center; gap:6px; cursor:pointer;"><input type="checkbox" class="status-cb" data-stage="ALCANCE" value="No Alcanzado"> No Alcanzado</label>
                    </div>
                </div>
                
                <!-- ACOMPAÑAMIENTO -->
                <div style="margin-bottom:15px;">
                    <h4 style="margin:5px 0; color:#00509e; font-size:0.85rem; text-transform:uppercase; border-left:3px solid #00509e; padding-left:8px; display:flex; align-items:center; gap:8px;">Acompañamiento <input type="checkbox" class="toggle-all-stage" data-stage="ACOMPAÑAMIENTO" style="cursor:pointer;"></h4>
                    <div style="display:grid; grid-template-columns:1fr 1fr; gap:8px; padding-left:10px; margin-top:8px;">
                        <label style="font-size:0.75rem; display:flex; align-items:center; gap:6px; cursor:pointer;"><input type="checkbox" class="status-cb" data-stage="ACOMPAÑAMIENTO" value="En Acompañamiento" checked> En Acompañamiento</label>
                        <label style="font-size:0.75rem; display:flex; align-items:center; gap:6px; cursor:pointer;"><input type="checkbox" class="status-cb" data-stage="ACOMPAÑAMIENTO" value="Pre-Encuentro" checked> Pre-Encuentro</label>
                        <label style="font-size:0.75rem; display:flex; align-items:center; gap:6px; cursor:pointer;"><input type="checkbox" class="status-cb" data-stage="ACOMPAÑAMIENTO" value="Encuentrista" checked> Encuentrista</label>
                        <label style="font-size:0.75rem; display:flex; align-items:center; gap:6px; cursor:pointer;"><input type="checkbox" class="status-cb" data-stage="ACOMPAÑAMIENTO" value="Bautizado" checked> Bautizado</label>
                        <label style="font-size:0.75rem; display:flex; align-items:center; gap:6px; cursor:pointer;"><input type="checkbox" class="status-cb" data-stage="ACOMPAÑAMIENTO" value="Repite Encuentro" checked> Repite Encuentro</label>
                        <label style="font-size:0.75rem; display:flex; align-items:center; gap:6px; cursor:pointer;"><input type="checkbox" class="status-cb" data-stage="ACOMPAÑAMIENTO" value="Ganado"> Ganado</label>
                        <label style="font-size:0.75rem; display:flex; align-items:center; gap:6px; cursor:pointer;"><input type="checkbox" class="status-cb" data-stage="ACOMPAÑAMIENTO" value="Desistió"> Desistió</label>
                        <label style="font-size:0.75rem; display:flex; align-items:center; gap:6px; cursor:pointer;"><input type="checkbox" class="status-cb" data-stage="ACOMPAÑAMIENTO" value="Otra Red"> Otra Red</label>
                        <label style="font-size:0.75rem; display:flex; align-items:center; gap:6px; cursor:pointer;"><input type="checkbox" class="status-cb" data-stage="ACOMPAÑAMIENTO" value="Otra Iglesia"> Otra Iglesia</label>
                    </div>
                </div>
                
                <!-- FORMACIÓN -->
                <div style="margin-bottom:15px;">
                    <h4 style="margin:5px 0; color:#00509e; font-size:0.85rem; text-transform:uppercase; border-left:3px solid #00509e; padding-left:8px; display:flex; align-items:center; gap:8px;">Formación <input type="checkbox" class="toggle-all-stage" data-stage="FORMACIÓN" style="cursor:pointer;"></h4>
                    <div style="display:grid; grid-template-columns:1fr 1fr; gap:8px; padding-left:10px; margin-top:8px;">
                        <label style="font-size:0.75rem; display:flex; align-items:center; gap:6px; cursor:pointer;"><input type="checkbox" class="status-cb" data-stage="FORMACIÓN" value="En Formación" checked> En Formación</label>
                        <label style="font-size:0.75rem; display:flex; align-items:center; gap:6px; cursor:pointer;"><input type="checkbox" class="status-cb" data-stage="FORMACIÓN" value="Rescate" checked> Rescate</label>
                        <label style="font-size:0.75rem; display:flex; align-items:center; gap:6px; cursor:pointer;"><input type="checkbox" class="status-cb" data-stage="FORMACIÓN" value="Desistió"> Desistió</label>
                        <label style="font-size:0.75rem; display:flex; align-items:center; gap:6px; cursor:pointer;"><input type="checkbox" class="status-cb" data-stage="FORMACIÓN" value="Otra Red"> Otra Red</label>
                        <label style="font-size:0.75rem; display:flex; align-items:center; gap:6px; cursor:pointer;"><input type="checkbox" class="status-cb" data-stage="FORMACIÓN" value="Otra Iglesia"> Otra Iglesia</label>
                        <label style="font-size:0.75rem; display:flex; align-items:center; gap:6px; cursor:pointer;"><input type="checkbox" class="status-cb" data-stage="FORMACIÓN" value="Repite Encuentro"> Repite Encuentro</label>
                    </div>
                </div>
            </div>
            
            <div style="display:flex; justify-content:flex-end; gap:10px;">
                <button id="applyStatusBtn" style="background:#003764; color:#fff; border:none; padding:8px 16px; border-radius:6px; font-weight:bold; cursor:pointer; font-size:0.8rem;">Aplicar</button>
            </div>
        </div>
    </div>
</div>

<script>
const allData = <?php echo json_encode($red_list ?? []); ?>;
let currentViewData = [];
let sortDirection = 'desc';
let activeCell = null;

document.addEventListener('DOMContentLoaded', () => {
    const table = document.getElementById('red-table');
    const tableBody = table.querySelector('tbody');
    const recordCountEl = document.getElementById('record-count');
    const filterInputs = document.querySelectorAll('#red-table thead .filter-row input');
    const fullPageLoader = document.getElementById('full-page-loader');

    let isRestoringPreferences = false;
    let currentSort = { column: null, direction: 'desc' };

    // --- LÓGICA DE PERSISTENCIA DE PREFERENCIAS ---
    async function saveUserPreferences() {
        if (isRestoringPreferences) return;
        const prefs = {
            columns: {},
            sort: currentSort
        };
        // Guardar estado de columnas
        document.querySelectorAll('.column-toggle-container input[data-column-index]').forEach(cb => {
            prefs.columns[cb.dataset.columnIndex] = cb.checked;
        });

        await fetch('api/user_preferences.php?action=save', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ page: 'red', prefs }),
            keepalive: true
        });
    }

    async function loadUserPreferences() {
        try {
            isRestoringPreferences = true;
            const res = await fetch(`api/user_preferences.php?action=get&page=red&t=${Date.now()}`).then(r => r.json());
            if (res.status === 'success' && res.prefs) {
                // Aplicar visibilidad de columnas
                for (const [index, checked] of Object.entries(res.prefs.columns || {})) {
                    const cb = document.querySelector(`.column-toggle-container input[data-column-index="${index}"]`);
                    if (cb) { 
                        cb.checked = checked; 
                        cb.dispatchEvent(new Event('change')); 
                    }
                }
                // Aplicar ordenamiento
                if (res.prefs.sort && res.prefs.sort.column) {
                    const colName = res.prefs.sort.column;
                    const dir = res.prefs.sort.direction;
                    const header = table.querySelector(`thead th[data-column-name="${colName}"]`);
                    if (header) {
                        header.dataset.sortDirection = (dir === 'asc' ? 'desc' : 'asc');
                        const colIndex = Array.from(header.parentNode.children).indexOf(header);
                        sortTableByColumn(colIndex);
                    }
                }
            }
        } catch (e) {
            console.error("Error al cargar preferencias:", e);
        } finally {
            isRestoringPreferences = false;
        }
    }

    // --- INICIO: Aplicar filtro desde URL (Dashboard) ---
    const urlParams = new URLSearchParams(window.location.search);
    const rangoParam = urlParams.get('rango');
    if (rangoParam) {
        const statusDropdown = document.querySelector('.header-filter-dropdown[data-column="Edad"]');
        if (statusDropdown) {
            const hiddenInput = statusDropdown.querySelector('input[type="hidden"]');
            const trigger = statusDropdown.querySelector('.header-filter-trigger');
            if (hiddenInput && trigger) {
                hiddenInput.value = rangoParam;
                trigger.textContent = rangoParam;
                trigger.classList.add('active');
            }
        }
    }
    // --- FIN: Aplicar filtro desde URL ---

    function updateRecordCount() {
        if (!recordCountEl) return;
        const totalRows = allData.length;
        const visibleRows = currentViewData.length;
        recordCountEl.textContent = totalRows === visibleRows 
            ? `Mostrando ${totalRows} registros.`
            : `Mostrando ${visibleRows} de ${totalRows} registros.`;
    }

    function hideLoader() {
        if (fullPageLoader) fullPageLoader.style.display = 'none';
    }

    function rebuildTableBody(dataToRender) {
        tableBody.innerHTML = '';
        if (dataToRender.length === 0) {
            tableBody.innerHTML = '<tr><td colspan="8" style="text-align: center; padding: 20px;">No se encontraron registros.</td></tr>';
            updateRecordCount();
            hideLoader();
            return;
        }

        const rowsHtml = dataToRender.map(item => {
            return `
                <tr>
                    <td>${item['alma_id'] || ''}</td>
                    <td>${item['Cedula'] || ''}</td>
                    <td>${item['Nombre'] || ''}</td>
                    <td>${item['Apellido'] || ''}</td>
                    <td>${item['Telefono'] || ''}</td>
                    <td>${item['Sexo'] || ''}</td>
                    <td>${item['Edad'] || ''}</td>
                    <td>${item['Fecha Nacimiento'] || ''}</td>
                    <td>${item['Domicilio'] || ''}</td>
                    <td>${item['Estado'] || ''}</td>
                    <td>${item['Municipio'] || ''}</td>
                    <td>${item['Sector'] || ''}</td>
                    <td>${item['Barrio/Urb'] || ''}</td>
                    <td>${item['Av/Calle'] || ''}</td>
                    <td>${item['Casa/Apto'] || ''}</td>
                    <td>${item['Nro Casa'] || ''}</td>
                    <td>${item['Nivel Estudio'] || ''}</td>
                    <td>${item['Profesion'] || ''}</td>
                    <td>${item['Oficio'] || ''}</td>
                    <td>${item['Sede'] || ''}</td>
                    <td>${item['Correo'] || ''}</td>
                    <td>${item['Etapa'] || ''}</td>
                    <td>${item['Estatus'] || ''}</td>
                    <td>${item['Obrero'] || ''}</td>
                    <td>${item['Telefono Obrero'] || ''}</td>
                </tr>
            `;
        }).join('');
        tableBody.innerHTML = rowsHtml;
        updateRecordCount();
        hideLoader();
        
        // Re-aplicar visibilidad de columnas
        const columnToggles = document.querySelectorAll('.column-toggle-container input[data-column-index]');
        columnToggles.forEach(checkbox => {
            if (!checkbox.checked) {
                const colIndex = checkbox.dataset.columnIndex;
                tableBody.querySelectorAll('tr').forEach(row => {
                    if (row.children[colIndex]) {
                        row.children[colIndex].style.display = 'none';
                    }
                });
            }
        });
    }

    // Configuración de Dropdowns de Filtro
    function setupHeaderFilters() {
        const dropdowns = document.querySelectorAll('.header-filter-dropdown');
        dropdowns.forEach(dd => {
            const column = dd.dataset.column;
            const trigger = dd.querySelector('.header-filter-trigger');
            const optionsContainer = dd.querySelector('.header-filter-options');
            const hiddenInput = dd.querySelector('input[type="hidden"]');

            const counts = {};
            allData.forEach(item => {
                const val = item[column];
                if (val) {
                    counts[val] = (counts[val] || 0) + 1;
                }
            });

            let uniqueValues = Array.from(new Set(allData.map(item => item[column]))).filter(v => v).sort();

            if (column === 'Edad') {
                let reformaKidCount = 0, reformaCount = 0, adultosCount = 0, adultoMayorCount = 0;
                const reformaKidRanges = ['Reforma Kids (3 a 12)'];
                const reformaRanges = ['Reforma 3.0 (13 a 16)', 'Reforma (17 a 21)', 'Reforma (22 a 28)'];
                const adultosRanges = ['Adulto (22 a 28)', 'Adulto (29 a 59)', 'Adulto (60 a 79)'];
                const adultoMayorRanges = ['Adulto (Mayor a 80)'];
                
                allData.forEach(item => {
                    const c = item[column];
                    if (reformaKidRanges.includes(c)) reformaKidCount++;
                    if (reformaRanges.includes(c)) reformaCount++;
                    if (adultosRanges.includes(c)) adultosCount++;
                    if (adultoMayorRanges.includes(c)) adultoMayorCount++;
                });

                counts['Reforma Kid'] = reformaKidCount;
                counts['Reforma'] = reformaCount;
                counts['Adultos'] = adultosCount;
                counts['Adulto Mayor'] = adultoMayorCount;

                uniqueValues = ['Reforma Kid', 'Reforma', 'Adultos', 'Adulto Mayor', ...uniqueValues];
            }

            let html = '<div class="header-filter-option" data-value="">Todos</div>';
            uniqueValues.forEach(val => {
                const count = counts[val] || 0;
                html += `<div class="header-filter-option" data-value="${val}"><span>${val}</span> <span style="color:#999; font-size:0.85em;">(${count})</span></div>`;
            });
            optionsContainer.innerHTML = html;

            trigger.addEventListener('click', (e) => {
                e.stopPropagation();
                document.querySelectorAll('.header-filter-options').forEach(el => { if(el !== optionsContainer) el.classList.remove('show'); });
                optionsContainer.classList.toggle('show');
            });

            optionsContainer.addEventListener('click', (e) => {
                const option = e.target.closest('.header-filter-option');
                if (option) {
                    const val = option.dataset.value;
                    hiddenInput.value = val;
                    trigger.textContent = val || 'Todos';
                    trigger.classList.toggle('active', val !== '');
                    optionsContainer.classList.remove('show');
                    applyFilters();
                }
            });
        });

        document.addEventListener('click', () => {
            document.querySelectorAll('.header-filter-options').forEach(el => el.classList.remove('show'));
        });
    }

    function applyFilters() {
        const textFilters = Array.from(filterInputs).map((input, index) => ({
            text: input.value.toLowerCase().trim(),
            columnName: table.querySelector(`thead tr:first-child th:nth-child(${index + 1})`).dataset.columnName
        }));

        const dropdownFilters = Array.from(document.querySelectorAll('.header-filter-dropdown input[type="hidden"]')).map(input => ({
            column: input.closest('.header-filter-dropdown').dataset.column,
            value: input.value
        }));

        currentViewData = allData.filter(item => {
            const textMatch = textFilters.every(filter => {
                if (!filter.text) return true;
                const cellValue = (item[filter.columnName] || '').toString().toLowerCase().trim();
                return cellValue.includes(filter.text);
            });
            if (!textMatch) return false;

            const dropdownMatch = dropdownFilters.every(filter => {
                if (!filter.value) return true;
                const cellValue = (item[filter.column] || '').toString();
                if (filter.column === 'Edad') {
                    if (filter.value === 'Reforma Kid') return ['Reforma Kids (3 a 12)'].includes(cellValue);
                    if (filter.value === 'Reforma') return ['Reforma 3.0 (13 a 16)', 'Reforma (17 a 21)', 'Reforma (22 a 28)'].includes(cellValue);
                    if (filter.value === 'Adultos') return ['Adulto (22 a 28)', 'Adulto (29 a 59)', 'Adulto (60 a 79)'].includes(cellValue);
                    if (filter.value === 'Adulto Mayor') return ['Adulto (Mayor a 80)'].includes(cellValue);
                }
                return cellValue === filter.value;
            });
            if (!dropdownMatch) return false;

            // Filtro por checkboxes de Estatus Modal
            const itemEtapa = (item['Etapa'] || '').toUpperCase().trim();
            const itemEstatus = (item['Estatus'] || '').toLowerCase().trim();
            
            const matchingCheckbox = Array.from(document.querySelectorAll('.status-cb')).find(cb => {
                const cbStage = cb.dataset.stage.toUpperCase().trim();
                const cbVal = cb.value.toLowerCase().trim();
                return cbStage === itemEtapa && cbVal === itemEstatus;
            });
            
            if (matchingCheckbox && !matchingCheckbox.checked) {
                return false;
            }

            return true;
        });

        rebuildTableBody(currentViewData);
    }

    function sortTableByColumn(colIndex) {
        const header = table.querySelector(`thead th:nth-child(${colIndex + 1})`);
        const columnName = header.dataset.columnName;
        if (!columnName) return;

        const newDirection = header.dataset.sortDirection === 'asc' ? 'desc' : 'asc';
        const directionModifier = newDirection === 'asc' ? 1 : -1;

        table.querySelectorAll('thead th.sortable').forEach(th => th.removeAttribute('data-sort-direction'));
        header.dataset.sortDirection = newDirection;

        currentSort = { column: columnName, direction: newDirection };
        saveUserPreferences();

        const sortedData = [...currentViewData].sort((a, b) => {
            const valA = a[columnName] || '';
            const valB = b[columnName] || '';

            if (!isNaN(valA) && !isNaN(valB) && valA !== '' && valB !== '') {
                return (parseFloat(valA) - parseFloat(valB)) * directionModifier;
            }

            return valA.toString().toLocaleLowerCase().localeCompare(valB.toString().toLocaleLowerCase(), 'es', { numeric: true }) * directionModifier;
        });

        currentViewData = sortedData;
        rebuildTableBody(currentViewData);
    }
    
    function setupTableSorting() {
        const headers = table.querySelectorAll('thead th.sortable');
        headers.forEach((header, colIndex) => {
            header.addEventListener('click', () => {
                sortTableByColumn(colIndex);
            });
        });
    }

    function setupColumnToggles() {
        const headers = table.querySelectorAll('thead th.sortable');
        const toggleContainer = document.querySelector('.column-toggle-container');
        if (!toggleContainer) return;
        
        toggleContainer.innerHTML = ''; // Limpiar contenido previo

        const columnToggleLabelsWrapper = document.createElement('div');
        columnToggleLabelsWrapper.classList.add('column-toggle-labels-wrapper');

        // Definir grupos de columnas para ocultar/mostrar en bloque
        const addressColumns = ['ESTADO', 'MUNICIPIO', 'BARRIO/URB', 'AV/CALLE', 'CASA/APTO', 'NRO CASA'];
        const addressCheckboxes = [];

        // Crear Checkbox Maestro para Dirección
        const masterAddressCheckboxId = 'toggle-col-direccion-master';
        const masterAddressCheckbox = document.createElement('input');
        masterAddressCheckbox.type = 'checkbox';
        masterAddressCheckbox.id = masterAddressCheckboxId;
        masterAddressCheckbox.checked = false; // Por defecto oculto
        masterAddressCheckbox.dataset.masterToggle = 'true';

        const masterAddressLabel = document.createElement('label');
        masterAddressLabel.htmlFor = masterAddressCheckboxId;
        masterAddressLabel.appendChild(masterAddressCheckbox);
        masterAddressLabel.appendChild(document.createTextNode(' DIRECCIÓN'));
        masterAddressLabel.classList.add('green-checkbox-label');
        
        // Función auxiliar para alternar visibilidad
        const toggleColumn = (colIndex, show) => {
            const index = parseInt(colIndex) + 1; // nth-child es base 1
            const headerCell = table.querySelector(`thead tr:first-child th:nth-child(${index})`);
            const filterCell = table.querySelector(`thead .filter-row th:nth-child(${index})`);
            
            if (headerCell) headerCell.style.display = show ? '' : 'none';
            if (filterCell) filterCell.style.display = show ? '' : 'none';
            
            table.querySelectorAll('tbody tr').forEach(row => {
                if (row.children[colIndex]) {
                    row.children[colIndex].style.display = show ? '' : 'none';
                }
            });
        };

        headers.forEach((header, index) => {
            const headerText = header.textContent.trim();
            if (!headerText) return;

            const checkboxId = `toggle-col-${index}`;
            const checkbox = document.createElement('input');
            checkbox.type = 'checkbox';
            checkbox.id = checkboxId;
            checkbox.dataset.columnIndex = index;
            
            // Lógica de visibilidad por defecto
            let isVisible = true;
            if (addressColumns.includes(headerText)) {
                isVisible = false;
                addressCheckboxes.push(checkbox);
            }
            // Ocultar otras columnas por defecto si se desea
            if (['SEXO', 'TELEFONO', 'CORREO', 'F. NACIMIENTO', 'DOMICILIO'].includes(headerText)) isVisible = false;

            checkbox.checked = isVisible;
            toggleColumn(index, isVisible);

            const label = document.createElement('label');
            label.htmlFor = checkboxId;
            label.appendChild(checkbox);
            label.appendChild(document.createTextNode(` ${headerText}`));

            if (addressColumns.includes(headerText)) {
                label.style.display = 'none'; // Ocultar toggles individuales de dirección
            }

            checkbox.addEventListener('change', (e) => {
                toggleColumn(e.target.dataset.columnIndex, e.target.checked);
                if (addressColumns.includes(headerText)) {
                     masterAddressCheckbox.checked = addressCheckboxes.every(cb => cb.checked);
                }
                saveUserPreferences();
            });

            columnToggleLabelsWrapper.appendChild(label);
        });

        // Añadir el checkbox maestro de dirección al final o donde prefieras
        columnToggleLabelsWrapper.appendChild(masterAddressLabel);

        masterAddressCheckbox.addEventListener('change', (e) => {
            const isChecked = e.target.checked;
            addressCheckboxes.forEach(cb => {
                cb.checked = isChecked;
                toggleColumn(cb.dataset.columnIndex, isChecked);
            });
            saveUserPreferences();
        });

        toggleContainer.appendChild(columnToggleLabelsWrapper);
    }

    function setupMasterFilterToggle() {
        const masterBtn = document.getElementById('toggleColumnFiltersBtn');
        const toggleContainer = document.querySelector('.column-toggle-container');

        if (masterBtn && toggleContainer) {
            // Inicialmente oculto
            toggleContainer.style.display = 'none';
            masterBtn.classList.remove('active');

            masterBtn.addEventListener('click', () => {
                const isVisible = toggleContainer.style.display !== 'none';
                toggleContainer.style.display = isVisible ? 'none' : '';
                masterBtn.classList.toggle('active', !isVisible);
            });
        }
    }

    function setupFilterToggle() {
        const toggleBtn = document.getElementById('toggleFilterBtn');
        const filterRow = document.querySelector('#red-table .filter-row');
        if (toggleBtn && filterRow) {
            toggleBtn.addEventListener('click', () => {
                const isVisible = filterRow.classList.toggle('visible');
                toggleBtn.classList.toggle('active', isVisible);
                if (!isVisible) {
                    const filterInputs = filterRow.querySelectorAll('input');
                    filterInputs.forEach(input => input.value = '');
                    applyFilters();
                }
            });
        }
    }

    function setupStatusModal() {
        const visibleStatusBtn = document.getElementById('visibleStatusBtn');
        const statusModal = document.getElementById('statusModal');
        const closeStatusModal = document.getElementById('closeStatusModal');
        const applyStatusBtn = document.getElementById('applyStatusBtn');

        if (visibleStatusBtn && statusModal && closeStatusModal && applyStatusBtn) {
            visibleStatusBtn.addEventListener('click', () => {
                statusModal.style.display = 'flex';
            });

            closeStatusModal.addEventListener('click', () => {
                statusModal.style.display = 'none';
            });

            window.addEventListener('click', (e) => {
                if (e.target === statusModal) {
                    statusModal.style.display = 'none';
                }
            });

            applyStatusBtn.addEventListener('click', () => {
                applyFilters();
                statusModal.style.display = 'none';
            });

            // Lógica de activar/desactivar todos los estatus de una etapa
            document.querySelectorAll('.toggle-all-stage').forEach(masterCb => {
                const stage = masterCb.dataset.stage;
                const allCbs = document.querySelectorAll(`.status-cb[data-stage="${stage}"]`);
                
                // Inicializar estado del master checkbox
                masterCb.checked = Array.from(allCbs).every(c => c.checked);

                masterCb.addEventListener('change', (e) => {
                    const isChecked = e.target.checked;
                    allCbs.forEach(cb => {
                        cb.checked = isChecked;
                    });
                });
            });

            // Actualizar master checkbox al cambiar los hijos individuales
            document.querySelectorAll('.status-cb').forEach(cb => {
                cb.addEventListener('change', (e) => {
                    const stage = e.target.dataset.stage;
                    const masterCb = document.querySelector(`.toggle-all-stage[data-stage="${stage}"]`);
                    if (masterCb) {
                        const allCbs = document.querySelectorAll(`.status-cb[data-stage="${stage}"]`);
                        masterCb.checked = Array.from(allCbs).every(c => c.checked);
                    }
                });
            });
        }
    }

    setupFilterToggle();
    filterInputs.forEach(input => input.addEventListener('keyup', applyFilters));
    setupHeaderFilters();
    setupTableSorting();
    setupColumnToggles();
    setupMasterFilterToggle();
    setupStatusModal();
    applyFilters();
    loadUserPreferences();
});
</script>

<?php
require_once '../includes/footer.php';
if (isset($conn)) $conn->close();
?>