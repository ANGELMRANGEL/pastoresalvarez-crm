<?php
require_once '../includes/auth_check.php'; // Maneja la autenticación inicial

ini_set('display_errors', 1); //
ini_set('display_startup_errors', 1); //
error_reporting(E_ALL); //

// --- Lógica de Permisos de Acceso a la Página ---
$allowed_roles_page = [
    'Admin',
    'Pastor',
    'Mayordomo',
    'Enlace Formación',
    'Coordinador Formación',
    'Coordinador de Auditoría',
    'Coordinador Toma de Datos',
    'Coordinador de Enlace',
    'Coordinador Territorial'
];

if (!isset($_SESSION['role']) || !in_array($_SESSION['role'], $allowed_roles_page)) {
    header("Location: dashboard.php");
    exit;
}
$is_mayordomo_strict = in_array($_SESSION['role'], ['Mayordomo', 'Coordinador Territorial']);
$is_pastor = ($_SESSION['role'] === 'Pastor');
// --- Fin de Lógica de Permisos de Acceso ---

require_once '../includes/db_connection.php'; //

// Auto-sincronizar territorios según el mentor asignado
$conn->query("
    UPDATE ETAPA_FORMACION t
    JOIN ALMAS a ON t.alma_id = a.alma_id
    LEFT JOIN OBREROS self_o ON a.cedula = self_o.cedula
    LEFT JOIN OBREROS assigned_o ON t.cedula_mentor = assigned_o.cedula
    SET t.territorio_id = COALESCE(assigned_o.territorio_id, self_o.territorio_id)
    WHERE COALESCE(assigned_o.territorio_id, self_o.territorio_id) IS NOT NULL
      AND (t.territorio_id IS NULL OR t.territorio_id != COALESCE(assigned_o.territorio_id, self_o.territorio_id))
");

$page_title = 'GESTIÓN DE FORMACIÓN'; //
$formacion_list = []; //
$dropdown_data = []; //
$error_message = ''; //

// --- Lógica para el enlace de "volver" ---
$back_link = 'dashboard.php'; //
if (isset($_GET['tab'])) { //
    $back_link .= '?tab=' . urlencode($_GET['tab']); //
}

// --- Lógica de Permisos (Filtrado de Datos) ---
$where_clause = ""; //
$params = []; //
$types = ""; //

// Roles que tienen sus datos filtrados
$restricted_roles_filter = ['Enlace Formación', 'Mayordomo', 'Coordinador Territorial'];

$skip_filter = false;
if (isset($_GET['bypass_territorio']) && $_GET['bypass_territorio'] == '1') {
    $skip_filter = true;
}

if (!$skip_filter && in_array($_SESSION['role'], ['Mayordomo', 'Coordinador Territorial'])) {
    $stmt_terr = $conn->prepare("SELECT territorio_id FROM USUARIOS WHERE id = ?");
    $stmt_terr->bind_param("i", $_SESSION['userid']);
    $stmt_terr->execute();
    if ($row_terr = $stmt_terr->get_result()->fetch_assoc()) {
        if ($row_terr['territorio_id'] == 6 || $row_terr['territorio_id'] == 7) { // IDs para Reforma y Reforma Kids
            $skip_filter = true;
        }
    }
    $stmt_terr->close();
}

if (!$skip_filter && in_array($_SESSION['role'], $restricted_roles_filter)) {
    $userId = $_SESSION['userid'];
    $assigned_obrero_cedulas = [];

    if ($_SESSION['role'] === 'Enlace Formación') {
        // Busca en OBREROS por 'enlace_formacion_id'
        $stmt_obrero_ids = $conn->prepare("SELECT cedula FROM OBREROS WHERE enlace_formacion_id = ?");
    } else { // Mayordomo o Coordinador Territorial
        // Busca en OBREROS por el territorio
        $stmt_obrero_ids = $conn->prepare("
            SELECT cedula FROM OBREROS 
            WHERE territorio_id = (SELECT territorio_id FROM USUARIOS WHERE id = ?)
        ");
    }
    $stmt_obrero_ids->bind_param("i", $userId);
    $stmt_obrero_ids->execute();
    $result_obrero_ids = $stmt_obrero_ids->get_result();
    while ($row = $result_obrero_ids->fetch_assoc()) {
        $assigned_obrero_cedulas[] = $row['cedula'];
    }
    $stmt_obrero_ids->close();

    if (!empty($assigned_obrero_cedulas)) {
        $placeholders = implode(',', array_fill(0, count($assigned_obrero_cedulas), '?'));
        // Filtra ETAPA_FORMACION por las cédulas encontradas
        $where_clause = "WHERE ef.cedula_mentor IN ($placeholders)";
        $params = $assigned_obrero_cedulas;
        $types = str_repeat('s', count($assigned_obrero_cedulas)); // Cédulas son strings
    } else {
        $where_clause = "WHERE 1 = 0"; // No tiene obreros asignados
    }
}
// Para 'Admin', 'Pastor', 'Coordinador Formación', 'Auditor', $where_clause queda vacío y ven todo.

// --- Lógica de Filtro Reforma ---
if (isset($_GET['filter_reforma']) && $_GET['filter_reforma'] == '1') {
    $target_reforma_ids = $_GET['reforma_ids'] ?? "2, 3, 4";
    $target_reforma_ids = preg_replace('/[^0-9, ]/', '', $target_reforma_ids); // Seguridad
    if (empty($where_clause)) {
        $where_clause = "WHERE a.rango_edad_id IN ($target_reforma_ids)";
    } else {
        $where_clause .= " AND a.rango_edad_id IN ($target_reforma_ids)";
    }
}

// --- Lógica de Filtro Territorial Externo (Dashboard) ---
$ext_territorio_id = filter_input(INPUT_GET, 'territorio_id', FILTER_VALIDATE_INT);
if ($ext_territorio_id) {
    if (empty($where_clause)) {
        $where_clause = "WHERE o.territorio_id = ?";
    } else {
        $where_clause .= " AND o.territorio_id = ?";
    }
    $params[] = $ext_territorio_id;
    $types .= "i";
}

$sql = "
    SELECT
        a.alma_id,
        a.latitud,
        a.longitud,
        ef.id as id,
        ef.estatus_formacion_id,
        ef.cedula_mentor,
        DATE_FORMAT(ef.fecha_ingreso_formacion, '%d/%m/%Y') AS `Fecha Ingreso`,
        a.cedula AS `Cedula`,
        a.nombre AS `Nombre`,
        a.apellido AS `Apellido`,
        a.sexo AS `Sexo`,
        re.rango AS `Edad`,
        a.telefono AS `Telefono`,
        vlf.nombre AS `Via de llegada`,
        a.red_pastoral AS `Red Pastoral`,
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
        a.nro_casa_apto AS `Nro Casa/Apto`,
        CONCAT(SUBSTRING_INDEX(ao.nombre, ' ', 1), IF(LOCATE(' ', ao.nombre) > 0, CONCAT(' ', SUBSTR(TRIM(SUBSTR(ao.nombre, LOCATE(' ', ao.nombre) + 1)), 1, 1)), ''), ' ', IF(LENGTH(SUBSTRING_INDEX(ao.apellido, ' ', 1)) <= 3, SUBSTRING_INDEX(ao.apellido, ' ', 2), SUBSTRING_INDEX(ao.apellido, ' ', 1))) AS `Nombre y Apellido del Mentor`,
        ao.telefono AS `Telefono del Mentor`,
        DATE_FORMAT(a.fecha_nacimiento, '%d/%m/%Y') AS `Fecha de Nacimiento`,
        a.correo AS `Correo`,
        a.nivel_de_estudio AS `Nivel de estudio`,
        a.oficio_emprendimiento AS `Profesion`,
        a.sede AS `Donde se congrega`,
        CASE WHEN ef.repite_encuentro = 1 THEN 'SI' ELSE 'NO' END AS `Repite Encuentro`,
        ef.presta_servicio AS `Mentorea`,
        ef.area_de_servicio AS `Area de servicio`,
        ef.tipo_servicio AS `Tipo de servicio`,
        ef.tabernaculo_que_realiza AS `Tabernaculo que realiza`,
        esf.estatus AS `Valoracion Apostolica`,
        v.valoracion AS `Valoracion Rostro`,
        DATE_FORMAT(ef.fecha_ultimo_estatus_formacion, '%d/%m/%Y') AS `Fecha de la ultima valoracion`,
        ef.observaciones_formacion AS `Observaciones`,
        terr.territorio AS `Territorio`
    FROM
        ETAPA_FORMACION ef
    JOIN V_ALMAS_CON_COORDENADAS a ON ef.alma_id = a.alma_id
    LEFT JOIN OBREROS o ON ef.cedula_mentor = o.cedula
    LEFT JOIN ALMAS ao ON o.cedula = ao.cedula
    LEFT JOIN ESTATUS_DE_FORMACION esf ON ef.estatus_formacion_id = esf.id
    LEFT JOIN VALORACION v ON ef.valoracion_id = v.id
    LEFT JOIN RANGO_EDAD re ON a.rango_edad_id = re.id
    LEFT JOIN VIA_LLEGADA_FORMACION vlf ON ef.via_llegada_formacion_id = vlf.id
    LEFT JOIN TERRITORIOS terr ON ef.territorio_id = terr.id_territorio
    $where_clause
    ORDER BY ef.fecha_ingreso_formacion DESC, a.alma_id DESC;
"; //

try {
    // Cargar datos para los menús desplegables
    $dropdown_data['sexo_posibles'] = ['F', 'M']; //
    $dropdown_data['rangos_edades'] = array_column($conn->query("SELECT rango as nombre_rango FROM RANGO_EDAD ORDER BY id")->fetch_all(MYSQLI_ASSOC), 'nombre_rango'); //
    $dropdown_data['mentores_list'] = $conn->query("SELECT O.cedula, CONCAT(SUBSTRING_INDEX(A.nombre, ' ', 1), IF(LOCATE(' ', A.nombre) > 0, CONCAT(' ', SUBSTR(TRIM(SUBSTR(A.nombre, LOCATE(' ', A.nombre) + 1)), 1, 1)), ''), ' ', IF(LENGTH(SUBSTRING_INDEX(A.apellido, ' ', 1)) <= 3, SUBSTRING_INDEX(A.apellido, ' ', 2), SUBSTRING_INDEX(A.apellido, ' ', 1))) AS nombre_completo FROM OBREROS O JOIN ALMAS A ON O.cedula = A.cedula ORDER BY nombre_completo")->fetch_all(MYSQLI_ASSOC); //
    $raw_formacion = array_column($conn->query("SELECT estatus FROM ESTATUS_DE_FORMACION ORDER BY id")->fetch_all(MYSQLI_ASSOC), 'estatus');
    $all_roles = ['Admin', 'Pastor', 'Pastora', 'Mayordomo', 'Coordinador', 'Enlace', 'Obrero'];
    $formacion_rules = [
        'en formación' => $all_roles,
        'repite encuentro' => $all_roles,
        'rescate' => ['Admin', 'Pastor', 'Pastora', 'Mayordomo', 'Coordinador', 'Enlace'],
        'desistió' => ['Pastor', 'Pastora', 'Admin'],
        'otra red' => ['Pastor', 'Pastora', 'Admin'],
        'otra iglesia' => ['Pastor', 'Pastora', 'Admin']
    ];
    $dropdown_data['valoracion_apostolica'] = filter_statuses_by_role($raw_formacion, $formacion_rules, $_SESSION['role'] ?? ''); //
    $dropdown_data['valoracion_rostro'] = ['Oveja', 'Buey', 'Águila', 'León']; //
    $dropdown_data['mentorea_list'] = ['SI', 'NO']; //
    $dropdown_data['repite_encuentro_list'] = ['SI', 'NO']; //
    $dropdown_data['vias_llegada'] = array_column($conn->query("SELECT nombre FROM VIA_LLEGADA_FORMACION ORDER BY nombre")->fetch_all(MYSQLI_ASSOC), 'nombre'); //


    $stmt = $conn->prepare($sql); //
    if (!empty($params)) { //
        $stmt->bind_param($types, ...$params); //
    }
    $stmt->execute(); //
    $result = $stmt->get_result(); //
    while ($row = $result->fetch_assoc()) { //
        $formacion_list[] = $row; //
    }
} catch (Exception $e) { //
    $error_message = "Error al cargar los datos: " . $e->getMessage(); //
}

require_once '../includes/sidebar.php'; //
?>
<link rel="stylesheet" href="../assets/css/tablas.css">
<link rel="stylesheet" href="assets/css/gestion.css">
<style>
    .header-actions {
        display: flex;
        align-items: center;
        gap: 15px;
        z-index: 2;
    }

    .status-filter-group {
        display: flex;
        flex-direction: column;
        gap: 2px;
    }

    .status-filter-group label {
        font-size: 0.65rem;
        font-weight: 600;
        color: #444;
        display: flex;
        align-items: center;
        gap: 4px;
        cursor: pointer;
    }

    .status-filter-group label {
        display: inline-flex;
        align-items: center;
        cursor: pointer;
        font-size: 0.65em;
        color: var(--color-texto);
        margin-bottom: 0px;
    }

    /* Estilos Dropdowns Filtro */
    .header-filter-dropdown {
        position: relative;
        width: 100%;
        font-weight: normal;
    }

    .header-filter-trigger {
        background: #fff;
        border: 1px solid #ccc;
        border-radius: 4px;
        padding: 6px 8px;
        font-size: 0.9em;
        color: #555;
        cursor: pointer;
        display: flex;
        justify-content: space-between;
        align-items: center;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    .header-filter-trigger::after {
        content: '▼';
        font-size: 0.7em;
        margin-left: 5px;
        color: #999;
    }

    .header-filter-trigger.active {
        color: var(--color-primario);
        border-color: var(--color-primario);
        font-weight: 600;
        background-color: #f0f8ff;
    }

    .header-filter-options {
        display: none;
        position: absolute;
        top: 100%;
        left: 0;
        width: 100%;
        min-width: 160px;
        max-height: 250px;
        overflow-y: auto;
        background: #fff;
        border: 1px solid #ccc;
        border-radius: 4px;
        box-shadow: 0 4px 10px rgba(0, 0, 0, 0.15);
        z-index: 1000;
        margin-top: 2px;
    }

    .header-filter-options.show {
        display: block;
    }

    .header-filter-option {
        padding: 8px 12px;
        cursor: pointer;
        color: #333;
        font-size: 0.9em;
        border-bottom: 1px solid #f5f5f5;
        display: flex;
        justify-content: space-between;
        align-items: center;
    }

    .header-filter-option:hover {
        background-color: #f0f4f8;
        color: var(--color-primario);
    }

    .header-filter-option:last-child {
        border-bottom: none;
    }

    .header-filter-options::-webkit-scrollbar {
        width: 6px;
    }

    .header-filter-options::-webkit-scrollbar-track {
        background: #f1f1f1;
    }

    .header-filter-options::-webkit-scrollbar-thumb {
        background: #ccc;
        border-radius: 3px;
    }

    .header-filter-options::-webkit-scrollbar-thumb:hover {
        background: #aaa;
    }

    /* Toast Styles */
    .toast-container {
        position: fixed;
        top: 20px;
        right: 20px;
        z-index: 1055;
        display: flex;
        flex-direction: column;
        gap: 10px;
    }

    .toast {
        background-color: #333;
        color: #fff;
        padding: 15px 20px;
        border-radius: 5px;
        box-shadow: 0 2px 10px rgba(0, 0, 0, 0.2);
        opacity: 0;
        transition: opacity 0.3s, transform 0.3s;
        transform: translateY(-20px);
    }

    .toast.show {
        opacity: 1;
        transform: translateY(0);
    }

    .toast.exito {
        background-color: #28a745;
    }

    .toast.error {
        background-color: #dc3545;
    }

    .toast.info {
        background-color: #17a2b8;
    }

    /* Modal Animation */
    .modal-overlay.show {
        display: flex;
    }
</style>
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
                <span
                    style="font-size:0.7rem; background:#003764; color:white; padding:4px 10px; border-radius:15px; font-weight:bold; letter-spacing:0.5px;">REFORMA</span>
            <?php endif; ?>
        </div>

        <div class="page-title-wrapper">
            <h1><?php echo mb_strtoupper($page_title); ?></h1>
            <p id="record-count" class="record-counter"></p>
        </div>

        <div class="header-actions">
            <div class="status-filter-group">
                <label for="filter-desistio"><input type="checkbox" id="filter-desistio" class="custom-filter"
                        data-column="estatus_formacion_id" data-value="3">Ocultar 'Desistió'</label>
                <label for="filter-otra-red"><input type="checkbox" id="filter-otra-red" class="custom-filter"
                        data-column="estatus_formacion_id" data-value="4">Ocultar 'Otra red'</label>
                <label for="filter-otra-iglesia"><input type="checkbox" id="filter-otra-iglesia" class="custom-filter"
                        data-column="estatus_formacion_id" data-value="5">Ocultar 'Otra Iglesia'</label>
                <label for="filter-sin-coordenadas"><input type="checkbox" id="filter-sin-coordenadas"
                        class="custom-filter">Sin datos Sion</label>
            </div>
            <button id="toggleColumnFiltersBtn" title="Columnas">🗂️</button>
            <button id="toggleFilterBtn" title="Filtrar">🔍</button>
        </div>
    </div>

    <div class="column-toggle-container"></div>

    <?php if (!empty($error_message)): ?>
        <div class="mensaje error"><?php echo htmlspecialchars($error_message); ?></div>
    <?php endif; ?>

    <div class="table-container">
        <table class="excel-style" id="formacion-table">
            <thead>
                <tr>
                    <th class="sortable" data-column-name="alma_id">ID Alma</th>
                    <th class="sortable" data-column-name="Fecha Ingreso">INGRESO</th>
                    <th class="sortable" data-column-name="Cedula" style="display: none;">CEDULA</th>
                    <th class="sortable" data-column-name="Nombre">NOMBRE</th>
                    <th class="sortable" data-column-name="Apellido">APELLIDO</th>
                    <th class="sortable" data-column-name="Sexo">SEXO</th>
                    <th class="sortable" data-column-name="Edad">EDAD</th>
                    <th class="sortable" data-column-name="Telefono">TELEFONO</th>
                    <th class="sortable" data-column-name="Via de llegada">VÍA DE LLEGADA</th>
                    <th class="sortable" data-column-name="Domicilio" style="display: none;">DOMICILIO</th>
                    <th class="sortable" data-column-name="Estado" style="display: none;">ESTADO</th>
                    <th class="sortable" data-column-name="Municipio" style="display: none;">MUNICIPIO</th>
                    <th class="sortable" data-column-name="Sector">SECTOR</th>
                    <th class="sortable" data-column-name="Barrio/Urb" style="display: none;">BARRIO/URB</th>
                    <th class="sortable" data-column-name="Av/Calle" style="display: none;">AV/CALLE</th>
                    <th class="sortable" data-column-name="Casa/Apto" style="display: none;">CASA/APTO</th>
                    <th class="sortable" data-column-name="Nro Casa/Apto" style="display: none;">NRO CASA/APTO</th>
                    <th class="sortable" data-column-name="Nombre y Apellido del Mentor">MENTOR</th>
                    <th class="sortable" data-column-name="Telefono del Mentor">TLF MENTOR</th>
                    <th class="sortable" data-column-name="Territorio">TERRITORIO</th>
                    <th class="sortable" data-column-name="Fecha de Nacimiento">F. NACIMIENTO</th>
                    <th class="sortable" data-column-name="Correo">CORREO</th>
                    <th class="sortable" data-column-name="Nivel de estudio">NIVEL DE ESTUDIO</th>
                    <th class="sortable" data-column-name="Profesion">PROFESIÓN</th>
                    <th class="sortable" data-column-name="Donde se congrega">DONDE SE CONGREGA</th>
                    <th class="sortable" data-column-name="Repite Encuentro">REP ENC</th>
                    <th class="sortable" data-column-name="Mentorea">MENTOREA</th>
                    <th class="sortable" data-column-name="Area de servicio">AREA DE SERVICIO</th>
                    <th class="sortable" data-column-name="Tipo de servicio">TIPO DE SERVICIO</th>
                    <th class="sortable" data-column-name="Tabernaculo que realiza">TABERNACULO QUE REALIZA</th>
                    <th class="sortable" data-column-name="Valoracion Apostolica">ESTATUS</th>
                    <?php if ($is_pastor): ?>
                        <th class="sortable" data-column-name="Valoracion Rostro">VALORACIÓN</th>
                    <?php endif; ?>
                    <th class="sortable" data-column-name="Fecha de la ultima valoracion">ÚLTIMO ESTATUS</th>
                    <th class="sortable" data-column-name="Observaciones">OBSERVACIONES</th>
                    <th class="sortable" data-column-name="latitud">LATITUD</th>
                    <th class="sortable" data-column-name="longitud">LONGITUD</th>
                </tr>
                <tr class="filter-row">
                    <?php
                    $columns = [
                        'alma_id',
                        'Fecha Ingreso',
                        'Cedula',
                        'Nombre',
                        'Apellido',
                        'Sexo',
                        'Edad',
                        'Telefono',
                        'Via de llegada',
                        'Domicilio',
                        'Estado',
                        'Municipio',
                        'Sector',
                        'Barrio/Urb',
                        'Av/Calle',
                        'Casa/Apto',
                        'Nro Casa/Apto',
                        'Nombre y Apellido del Mentor',
                        'Telefono del Mentor',
                        'Territorio',
                        'Fecha de Nacimiento',
                        'Correo',
                        'Nivel de estudio',
                        'Profesion',
                        'Donde se congrega',
                        'Repite Encuentro',
                        'Mentorea',
                        'Area de servicio',
                        'Tipo de servicio',
                        'Tabernaculo que realiza',
                        'Valoracion Apostolica',
                        'Valoracion Rostro',
                        'Fecha de la ultima valoracion',
                        'Observaciones',
                        'latitud',
                        'longitud'
                    ]; //
                    
                    // Si no es pastor, removemos 'Valoracion Rostro' de las columnas
                    if (!$is_pastor) {
                        $columns = array_filter($columns, function ($col) {
                            return $col !== 'Valoracion Rostro'; });
                    }

                    $hidden_filters = ['Estado', 'Municipio', 'Domicilio', 'Barrio/Urb', 'Av/Calle', 'Casa/Apto', 'Nro Casa/Apto']; //
                    $dropdown_cols = ['Edad', 'Via de llegada', 'Valoracion Apostolica', 'Valoracion Rostro'];

                    foreach ($columns as $col) { //
                        $style_col_name = str_replace(' ', '_', $col); //
                        $style = in_array($col, $hidden_filters) ? 'style="display: none;"' : ''; //
                        echo "<th $style data-column-name=\"{$col}\">"; // Añadido data-column-name para consistencia JS
                        if (in_array($col, $dropdown_cols)) {
                            $optKey = ($col === 'Valoracion Rostro') ? 'valoracion_rostro' : (($col === 'Valoracion Apostolica') ? 'valoracion_apostolica' : (($col === 'Edad') ? 'rangos_edades' : 'vias_llegada'));
                            echo "<div class=\"header-filter-dropdown\" data-column=\"{$col}\"><div class=\"header-filter-trigger\">Todos</div><div class=\"header-filter-options\"></div><input type=\"hidden\" value=\"\"></div>";
                        } else {
                            echo "<input type=\"text\" placeholder=\"Filtrar...\" data-filter-column=\"$style_col_name\">";
                        }
                        echo "</th>";
                    }
                    ?>
                </tr>
            </thead>
            <tbody>
            </tbody>
        </table>
    </div>
</div>

<div id="confirmationModal" class="modal-overlay">
    <div class="modal-content">
        <h3>Confirmar Cambios</h3>
        <p>¿Deseas guardar los cambios realizados?</p>
        <div class="modal-buttons">
            <button id="cancelButton" class="btn-cancel">Cancelar</button>
            <button id="confirmButton">Guardar</button>
        </div>
    </div>
</div>
<div id="toast-container"></div>

<script>
    const estadosVenezuela = {
        "Aragua": ["Girardot", "Santiago Mariño", "José Félix Ribas", "San Casimiro", "San Sebastián", "Sucre", "Urdaneta", "Zamora", "Libertador", "José Ángel Lamas", "Bolívar", "Santos Michelena", "Mario Briceño Iragorry", "Tovar", "Camatagua", "José Rafael Revenga", "Francisco Linares Alcántara", "Ocumare de la Costa de Oro"],
        "Carabobo": ["Valencia", "Puerto Cabello", "Juan José Mora", "Guacara", "San Diego", "Naguanagua", "Carlos Arvelo", "San Joaquín", "Libertador", "Diego Ibarra", "Montalbán", "Miranda", "Bejuma", "Los Guayos"],
        "Distrito Capital": ["Libertador"],
        "Miranda": ["Acevedo", "Andrés Bello", "Baruta", "Brión", "Buroz", "Carrizal", "Chacao", "Cristóbal Rojas", "El Hatillo", "Guaicaipuro", "Independencia", "Lander", "Los Salias", "Páez", "Paz Castillo", "Pedro Gual", "Plaza", "Simón Bolívar", "Sucre", "Urdaneta", "Zamora"],
        "Guárico": ["Juan Germán Roscio", "Francisco de Miranda", "Camaguán", "Chaguaramas", "El Socorro", "José Félix Ribas", "José Tadeo Monagas", "Juan José Rondón", "Julián Mellado", "Leonardo Infante", "Ortiz", "Pedro Zaraza", "San Gerónimo de Guayabal", "San José de Guaribe", "Santa María de Ipire"]
    };

    function saveCellDataSilent(id, tableName, column, value) {
        const formData = new FormData();
        formData.append('id', id);
        formData.append('table', tableName);
        formData.append('column', column);
        formData.append('value', value);
        fetch('api/update_cell_formacion.php', { method: 'POST', body: formData })
            .then(r => r.json())
            .catch(e => console.error('Error silent save:', e));
    }

    const allData = <?php echo json_encode($formacion_list ?? []); ?>;
    const dropdownOptions = <?php echo json_encode($dropdown_data ?? []); ?>;
    const isPastor = <?php echo json_encode($is_pastor); ?>;
    let currentViewData = [];
    let sortDirection = 'desc';
    let activeCell = null;
    let selectedCell = null;
    const undoStack = [];

    document.addEventListener('DOMContentLoaded', () => {
        const table = document.getElementById('formacion-table');
        const tableBody = table.querySelector('tbody');
        const recordCountEl = document.getElementById('record-count');
        const filterInputs = document.querySelectorAll('#formacion-table thead .filter-row input');
        const customFilterCheckboxes = document.querySelectorAll('.custom-filter');
        const modal = document.getElementById('confirmationModal');
        const confirmButton = document.getElementById('confirmButton');
        const cancelButton = document.getElementById('cancelButton');
        const fullPageLoader = document.getElementById('full-page-loader');

        let isRestoringPreferences = false;

        // --- INICIO: Aplicar filtro desde URL (Dashboard) ---
        const urlParams = new URLSearchParams(window.location.search);
        const estatusParam = urlParams.get('estatus');
        if (estatusParam) {
            const statusDropdown = document.querySelector('.header-filter-dropdown[data-column="Valoracion Apostolica"]');
            if (statusDropdown) {
                const hiddenInput = statusDropdown.querySelector('input[type="hidden"]');
                const trigger = statusDropdown.querySelector('.header-filter-trigger');
                if (hiddenInput && trigger) {
                    hiddenInput.value = estatusParam;
                    trigger.textContent = estatusParam;
                    trigger.classList.add('active');
                }
            }
            // Marcar el checkbox custom si corresponde
            const relatedCheckbox = Array.from(document.querySelectorAll('.custom-filter')).find(cb => cb.dataset.value && cb.dataset.value.toLowerCase().trim() === estatusParam.toLowerCase().trim());
            if (relatedCheckbox) relatedCheckbox.checked = true;
        }
        // --- FIN: Aplicar filtro desde URL ---

        // --- LÓGICA DE PERSISTENCIA DE PREFERENCIAS ---
        async function saveUserPreferences() {
            if (isRestoringPreferences) return;
            const prefs = {
                columns: {},
                statusFilters: {}
            };
            document.querySelectorAll('.column-toggle-container input[data-column-index]').forEach(cb => {
                prefs.columns[cb.dataset.columnIndex] = cb.checked;
            });
            document.querySelectorAll('.custom-filter').forEach(cb => {
                prefs.statusFilters[cb.id] = cb.checked;
            });

            await fetch('api/user_preferences.php?action=save', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ page: 'formacion', prefs }),
                keepalive: true
            });
        }

        async function loadUserPreferences() {
            try {
                isRestoringPreferences = true;
                const res = await fetch(`api/user_preferences.php?action=get&page=formacion&t=${Date.now()}`).then(r => r.json());
                if (res.status === 'success' && res.prefs) {
                    for (const [id, checked] of Object.entries(res.prefs.statusFilters || {})) {
                        const cb = document.getElementById(id);
                        if (cb) { cb.checked = checked; }
                    }
                    for (const [index, checked] of Object.entries(res.prefs.columns || {})) {
                        const cb = document.querySelector(`.column-toggle-container input[data-column-index="${index}"]`);
                        if (cb) { cb.checked = checked; cb.dispatchEvent(new Event('change')); }
                    }
                }
            } catch (e) {
                console.error("Error al cargar preferencias:", e);
            } finally {
                isRestoringPreferences = false;
                applyFilters();
            }
        }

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

        function showToast(message, type = 'info') {
            let container = document.getElementById('toast-container');
            if (!container) {
                container = document.createElement('div');
                container.id = 'toast-container';
                container.className = 'toast-container';
                document.body.appendChild(container);
            }
            const toast = document.createElement('div');
            toast.className = `toast ${type} show`;
            toast.textContent = message;
            container.appendChild(toast);
            setTimeout(() => { toast.classList.remove('show'); toast.addEventListener('transitionend', () => toast.remove()); }, 3000);
        }

        function rebuildTableBody(dataToRender) {
            tableBody.innerHTML = '';
            if (dataToRender.length === 0) {
                tableBody.innerHTML = '<tr><td colspan="37" style="text-align: center; padding: 20px;">No se encontraron registros.</td></tr>'; //
                updateRecordCount();
                hideLoader();
                return;
            }

            const rowsHtml = dataToRender.map(item => {
                const sexTxt = (item['Sexo'] || '').toString().trim().toUpperCase().startsWith('M') ? 'M' : (((item['Sexo'] || '').toString().trim().toUpperCase().startsWith('F')) ? 'F' : '');
                return `
                <tr data-id="${item.id}"> <!--  Data ID -->
                    <td>${item['alma_id'] || ''}</td>
                    <td data-editable="true" data-table="ETAPA_FORMACION" data-column="Fecha Ingreso">${item['Fecha Ingreso'] || ''}</td>
                    <td data-editable="true" data-table="ETAPA_FORMACION" data-column="Cedula">${item['Cedula'] || ''}</td>
                    <td data-editable="true" data-table="ETAPA_FORMACION" data-column="Nombre">${item['Nombre'] || ''}</td>
                    <td data-editable="true" data-table="ETAPA_FORMACION" data-column="Apellido">${item['Apellido'] || ''}</td>
                    <td data-editable="true" data-type="select" data-options="sexo_posibles" data-table="ETAPA_FORMACION" data-column="Sexo">${sexTxt}</td>
                    <td data-editable="true" data-type="select" data-options="rangos_edades" data-table="ALMAS" data-column="Edad">${item['Edad'] || ''}</td>
                    <td data-editable="true" data-table="ETAPA_FORMACION" data-column="Telefono">${item['Telefono'] || ''}</td>
                    <td data-editable="true" data-type="select" data-options="vias_llegada" data-table="ETAPA_FORMACION" data-column="Via de llegada">${item['Via de llegada'] || ''}</td>
                    <td data-editable="false" data-table="ETAPA_FORMACION" data-column="Domicilio">${item['Domicilio'] || ''}</td>
                    <td data-editable="true" data-type="select" data-table="ETAPA_FORMACION" data-column="Estado" data-value="${item['Estado'] || ''}">${item['Estado'] ? item['Estado'] : '<span style="color: gray; font-style: italic;">Estado...</span>'}</td>
                    <td data-editable="true" data-type="select" data-table="ETAPA_FORMACION" data-column="Municipio" data-value="${item['Municipio'] || ''}">${item['Municipio'] || ''}</td>
                    <td data-editable="true" data-table="ETAPA_FORMACION" data-column="Sector">${item['Sector'] || ''}</td>
                    <td data-editable="true" data-table="ETAPA_FORMACION" data-column="Barrio/Urb">${item['Barrio/Urb'] || ''}</td>
                    <td data-editable="true" data-table="ETAPA_FORMACION" data-column="Av/Calle">${item['Av/Calle'] || ''}</td>
                    <td data-editable="true" data-type="select" data-table="ETAPA_FORMACION" data-column="Casa/Apto" data-value="${item['Casa/Apto'] || ''}">${item['Casa/Apto'] || ''}</td>
                    <td data-editable="true" data-table="ETAPA_FORMACION" data-column="Nro Casa/Apto">${item['Nro Casa/Apto'] || ''}</td>
                    <td data-editable="true" data-type="select" data-options="mentores_list" data-table="ETAPA_FORMACION" data-column="cedula_mentor" data-value="${item['cedula_mentor'] || ''}">${item['Nombre y Apellido del Mentor'] || ''}</td>
                    <td data-editable="true" data-table="ETAPA_FORMACION" data-column="Telefono del Mentor">${item['Telefono del Mentor'] || ''}</td>
                    <td data-column="Territorio">${item['Territorio'] || '<span style="color: gray;">Sin Territorio</span>'}</td>
                    <td data-editable="true" data-table="ETAPA_FORMACION" data-column="Fecha de Nacimiento">${item['Fecha de Nacimiento'] || ''}</td>
                    <td data-editable="true" data-table="ETAPA_FORMACION" data-column="Correo">${item['Correo'] || ''}</td>
                    <td data-editable="true" data-type="select" data-options="nivel_estudio_list" data-table="ETAPA_FORMACION" data-column="Nivel de estudio">${item['Nivel de estudio'] || ''}</td>
                    <td data-editable="true" data-table="ETAPA_FORMACION" data-column="Profesion">${item['Profesion'] || ''}</td>
                    <td data-editable="true" data-type="select" data-options="donde_se_congrega_list" data-table="ETAPA_FORMACION" data-column="Donde se congrega">${item['Donde se congrega'] || ''}</td>
                    <td data-editable="true" data-type="select" data-options="repite_encuentro_list" data-table="ETAPA_FORMACION" data-column="Repite Encuentro">${item['Repite Encuentro'] || ''}</td>
                    <td data-editable="true" data-type="select" data-options="mentorea_list" data-table="ETAPA_FORMACION" data-column="Mentorea">${item['Mentorea'] || ''}</td>
                    <td data-editable="true" data-table="ETAPA_FORMACION" data-column="Area de servicio">${item['Area de servicio'] || ''}</td>
                    <td data-editable="true" data-table="ETAPA_FORMACION" data-column="Tipo de servicio">${item['Tipo de servicio'] || ''}</td>
                    <td data-editable="true" data-table="ETAPA_FORMACION" data-column="Tabernaculo que realiza">${item['Tabernaculo que realiza'] || ''}</td>
                    <td data-editable="true" data-type="select" data-options="valoracion_apostolica" data-table="ETAPA_FORMACION" data-column="Valoracion Apostolica">${item['Valoracion Apostolica'] || ''}</td>
                    ${isPastor ? `<td data-editable="true" data-type="select" data-options="valoracion_rostro" data-table="ETAPA_FORMACION" data-column="Valoracion Rostro">${item['Valoracion Rostro'] || ''}</td>` : ''}
                    <td data-editable="true" data-table="ETAPA_FORMACION" data-column="Fecha de la ultima valoracion">${item['Fecha de la ultima valoracion'] || ''}</td>
                    <td data-editable="true" data-table="ETAPA_FORMACION" data-column="Observaciones">${item['Observaciones'] || ''}</td>
                    <td data-editable="true" data-table="V_ALMAS_CON_COORDENADAS" data-column="latitud">${item['latitud'] || ''}</td>
                    <td data-editable="true" data-table="V_ALMAS_CON_COORDENADAS" data-column="longitud">${item['longitud'] || ''}</td>
                </tr>
            `;
            });
            tableBody.innerHTML = rowsHtml.join('');
            updateRecordCount();

            // Re-apply column visibility to the newly created rows in the body
            const columnToggles = document.querySelectorAll('.column-toggle-container input[data-column-index]');
            columnToggles.forEach(checkbox => {
                if (!checkbox.checked) { // If a column is meant to be hidden
                    const colIndex = checkbox.dataset.columnIndex;
                    tableBody.querySelectorAll('tr').forEach(row => {
                        if (row.children[colIndex]) {
                            row.children[colIndex].style.display = 'none';
                        }
                    });
                }
            });
            hideLoader();
        }

        // Configuración de Dropdowns de Filtro
        function setupHeaderFilters() {
            const dropdowns = document.querySelectorAll('.header-filter-dropdown');
            dropdowns.forEach(dd => {
                const column = dd.dataset.column;
                const trigger = dd.querySelector('.header-filter-trigger');
                const optionsContainer = dd.querySelector('.header-filter-options');
                const hiddenInput = dd.querySelector('input[type="hidden"]');

                // Calcular conteos
                const counts = {};
                allData.forEach(item => {
                    const val = item[column];
                    if (val) {
                        counts[val] = (counts[val] || 0) + 1;
                    }
                });

                let uniqueValues = Array.from(new Set(allData.map(item => item[column]))).filter(v => v);

                if (column === 'Valoracion Rostro' && dropdownOptions.valoracion_rostro) {
                    uniqueValues.sort((a, b) => {
                        const idxA = dropdownOptions.valoracion_rostro.indexOf(a);
                        const idxB = dropdownOptions.valoracion_rostro.indexOf(b);
                        return (idxA === -1 ? 999 : idxA) - (idxB === -1 ? 999 : idxB);
                    });
                } else if (column === 'Valoracion Apostolica' && dropdownOptions.valoracion_apostolica) {
                    uniqueValues.sort((a, b) => {
                        const idxA = dropdownOptions.valoracion_apostolica.indexOf(a);
                        const idxB = dropdownOptions.valoracion_apostolica.indexOf(b);
                        return (idxA === -1 ? 999 : idxA) - (idxB === -1 ? 999 : idxB);
                    });
                } else {
                    uniqueValues.sort();
                }

                // Lógica especial para Edad: Agregar "Reforma"
                if (column === 'Edad') {
                    let reformaCount = 0;
                    const reformaRanges = ['Reforma 3.0 (13 a 16)', 'Reforma (17 a 21)', 'Reforma (22 a 28)'];
                    allData.forEach(item => { if (reformaRanges.includes(item[column])) reformaCount++; });
                    counts['Reforma'] = reformaCount;
                    uniqueValues = ['Reforma', ...uniqueValues];
                }

                let html = '<div class="header-filter-option" data-value="">Todos</div>';
                uniqueValues.forEach(val => {
                    const count = counts[val] || 0;
                    html += `<div class="header-filter-option" data-value="${val}"><span>${val}</span> <span style="color:#999; font-size:0.85em;">(${count})</span></div>`;
                });
                optionsContainer.innerHTML = html;

                trigger.addEventListener('click', (e) => {
                    e.stopPropagation();
                    document.querySelectorAll('.header-filter-options').forEach(el => { if (el !== optionsContainer) el.classList.remove('show'); });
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
                columnName: table.querySelector(`thead th:nth-child(${index + 1})`).dataset.columnName
            }));

            const dropdownFilters = Array.from(document.querySelectorAll('.header-filter-dropdown input[type="hidden"]')).map(input => ({
                column: input.closest('.header-filter-dropdown').dataset.column,
                value: input.value
            }));

            const customFilters = Array.from(customFilterCheckboxes)
                .filter(cb => cb.checked && cb.dataset.column) // Filtrar solo los que tienen data-column (filtros genéricos)
                .map(cb => ({
                    column: cb.dataset.column,
                    value: cb.dataset.value.toLowerCase().trim()
                }));

            const sinCoordenadasChecked = document.getElementById('filter-sin-coordenadas')?.checked;

            currentViewData = allData.filter(item => {
                // 1. Text filter logic
                const textMatch = textFilters.every(filter => {
                    if (!filter.text) return true;
                    const cellValue = (item[filter.columnName] || '').toString().toLowerCase().trim();
                    return cellValue.includes(filter.text);
                });

                if (!textMatch) return false;

                // 1.5 Filtros Dropdown
                const dropdownMatch = dropdownFilters.every(filter => {
                    if (!filter.value) return true;
                    const cellValue = (item[filter.column] || '').toString();
                    if (filter.column === 'Edad' && filter.value === 'Reforma') {
                        return ['Reforma 3.0 (13 a 16)', 'Reforma (17 a 21)', 'Reforma (22 a 28)'].includes(cellValue);
                    }
                    return cellValue === filter.value;
                });
                if (!dropdownMatch) return false;

                // 1.8 Filtro Sin Coordenadas
                if (sinCoordenadasChecked) {
                    const lat = item.latitud;
                    const lon = item.longitud;
                    const isSinCoord = (lat === null || lat === '' || lat === 0 || lat === '0') &&
                        (lon === null || lon === '' || lon === 0 || lon === '0');
                    if (!isSinCoord) return false; // Si tiene coordenadas, lo ocultamos
                }

                // 2. Custom checkbox filter logic
                for (const filter of customFilters) { // Custom Checkbox
                    const cellValue = (item[filter.column] || '').toString().toLowerCase().trim();
                    if (cellValue === filter.value) return false; // Exclude row if it matches a checked "hide" filter
                }

                return true; // Include row if it passes all filters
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

            const sortedData = [...currentViewData].sort((a, b) => {
                const valA = a[columnName] || '';
                const valB = b[columnName] || '';

                const dateRegex = /^(\d{2})\/(\d{2})\/(\d{4})/;
                const isDateA = dateRegex.test(valA);
                const isDateB = dateRegex.test(valB);

                if (isDateA && isDateB) {
                    const dateA = new Date(valA.replace(dateRegex, '$3-$2-$1'));
                    const dateB = new Date(valB.replace(dateRegex, '$3-$2-$1'));
                    return (dateA - dateB) * directionModifier;
                }

                if (!isNaN(valA) && !isNaN(valB) && valA !== '' && valB !== '') {
                    return (parseFloat(valA) - parseFloat(valB)) * directionModifier;
                }

                return valA.toString().toLocaleLowerCase().localeCompare(valB.toString().toLocaleLowerCase(), 'es', { numeric: true }) * directionModifier;
            });

            currentViewData = sortedData;
            rebuildTableBody(currentViewData);
        }

        function setupFilterToggle() {
            const toggleBtn = document.getElementById('toggleFilterBtn');
            const filterRow = document.querySelector('#formacion-table .filter-row');
            if (toggleBtn && filterRow) {
                toggleBtn.addEventListener('click', () => {
                    const isVisible = filterRow.classList.toggle('visible');
                    toggleBtn.classList.toggle('active', isVisible);

                    if (!isVisible) {
                        // If the filter row is being hidden, clear all filter inputs
                        const filterInputs = filterRow.querySelectorAll('input[type="text"]');
                        filterInputs.forEach(input => {
                            input.value = '';
                        });
                        // Re-apply filters to show all data
                        applyFilters();
                    }
                });
            }
        }

        function setupTableSorting() {
            const headers = table.querySelectorAll('thead th.sortable');
            headers.forEach((header, colIndex) => {
                header.addEventListener('click', () => {
                    if (activeCell) return;
                    sortTableByColumn(colIndex);
                });
            });
        }

        const addressColumnCheckboxes = [];
        const formacionDataCheckboxes = [];

        function updateMasterAddressCheckboxState() {
            const master = document.getElementById('toggle-col-direccion-master');
            if (master && addressColumnCheckboxes.length > 0) {
                master.checked = addressColumnCheckboxes.every(cb => cb.checked);
            }
        }

        function updateMasterFormacionDataCheckboxState() {
            const master = document.getElementById('toggle-col-formacion-data');
            if (master && formacionDataCheckboxes.length > 0) {
                master.checked = formacionDataCheckboxes.every(cb => cb.checked);
            }
        }

        function setupColumnToggles() {
            const headers = table.querySelectorAll('thead th.sortable');
            const toggleContainer = document.querySelector('.column-toggle-container');
            if (!toggleContainer) return;
            const excludedHeaders = <?php echo $is_mayordomo_strict ? "['VALORACION']" : "[]"; ?>;

            const toggleColumn = (colIndex, show) => {
                // Select the header cell (th)
                const headerCell = table.querySelector(`thead tr:first-child th:nth-child(${parseInt(colIndex) + 1})`);
                if (headerCell) {
                    headerCell.style.display = show ? '' : 'none';
                }

                // Select the filter cell (th)
                const filterCell = table.querySelector(`thead .filter-row th:nth-child(${parseInt(colIndex) + 1})`);
                if (filterCell) {
                    filterCell.style.display = show ? '' : 'none';
                }

                // Select all data cells (td) for the given column index
                table.querySelectorAll('tbody tr').forEach(row => {
                    if (row.children[colIndex]) {
                        row.children[colIndex].style.display = show ? '' : 'none';
                    }
                });
            };

            const addressHeaders = ['ESTADO', 'MUNICIPIO', 'BARRIO/URB', 'AV/CALLE', 'CASA/APTO', 'NRO CASA/APTO'];
            const formacionDataHeaders = [
                'TERRITORIO', 'F. NACIMIENTO', 'CORREO', 'NIVEL DE ESTUDIO', 'PROFESIÓN', 'DONDE SE CONGREGA',
                'MENTOREA', 'AREA DE SERVICIO', 'TIPO DE SERVICIO', 'TABERNACULO QUE REALIZA', 'OBSERVACIONES'
            ];

            const allColumnLabels = [];
            let repiteEncuentroLabel = null;

            let sectorIndex = 9;
            let mentorTlfIndex = 20;
            let ultValIndex = 32;

            headers.forEach((header, index) => {
                const headerText = header.textContent.trim();
                if (!headerText || excludedHeaders.includes(headerText)) return;
                const isVisibleByDefault = window.getComputedStyle(header).display !== 'none';
                const checkboxId = `toggle-col-${index}`;
                const checkbox = document.createElement('input');
                checkbox.type = 'checkbox';
                checkbox.id = checkboxId;
                checkbox.checked = isVisibleByDefault;
                checkbox.dataset.columnIndex = index;

                if (headerText === 'SECTOR') {
                    checkbox.checked = false;
                    sectorIndex = index;
                }
                if (headerText === 'SEXO') {
                    checkbox.checked = false;
                }
                if (headerText === 'TELEFONO') {
                    checkbox.checked = false;
                }
                if (headerText === 'TLF MENTOR') {
                    checkbox.checked = false;
                    mentorTlfIndex = index;
                }
                if (headerText === 'MENTOR') {
                    checkbox.checked = true;
                }
                if (headerText === 'REP ENC') {
                    checkbox.checked = false;
                }
                if (headerText === 'ÚLTIMO ESTATUS') {
                    ultValIndex = index;
                }

                if (formacionDataHeaders.includes(headerText)) {
                    checkbox.checked = false;
                }

                const label = document.createElement('label');
                label.htmlFor = checkboxId;
                label.appendChild(checkbox);
                label.appendChild(document.createTextNode(` ${headerText}`));

                if (addressHeaders.includes(headerText)) {
                    label.style.display = 'none';
                    addressColumnCheckboxes.push(checkbox);
                }

                if (formacionDataHeaders.includes(headerText)) {
                    label.style.display = 'none';
                    formacionDataCheckboxes.push(checkbox);
                }

                if (headerText === 'REP ENC') {
                    repiteEncuentroLabel = label;
                } else {
                    allColumnLabels.push({ index: index, label: label });
                }

                checkbox.addEventListener('change', (e) => {
                    toggleColumn(e.target.dataset.columnIndex, e.target.checked);
                    updateMasterAddressCheckboxState();
                    updateMasterFormacionDataCheckboxState();
                    saveUserPreferences();
                });
                toggleColumn(index, checkbox.checked);
            });

            // Create "DIRECCIÓN" master checkbox
            const masterAddressCheckboxId = 'toggle-col-direccion-master';
            const masterAddressCheckbox = document.createElement('input');
            masterAddressCheckbox.type = 'checkbox';
            masterAddressCheckbox.id = masterAddressCheckboxId;
            masterAddressCheckbox.checked = false; // Initially unchecked
            masterAddressCheckbox.dataset.masterToggle = 'true';

            const masterAddressLabel = document.createElement('label');
            masterAddressLabel.htmlFor = masterAddressCheckboxId;
            masterAddressLabel.appendChild(masterAddressCheckbox);
            masterAddressLabel.appendChild(document.createTextNode(' DIRECCIÓN')); // Uppercase label
            masterAddressLabel.classList.add('green-checkbox-label');

            // Create "Datos Formación" master checkbox
            const masterFormacionDataCheckboxId = 'toggle-col-formacion-data';
            const masterFormacionDataCheckbox = document.createElement('input');
            masterFormacionDataCheckbox.type = 'checkbox';
            masterFormacionDataCheckbox.id = masterFormacionDataCheckboxId;
            masterFormacionDataCheckbox.checked = false; // Initially unchecked
            masterFormacionDataCheckbox.dataset.masterToggle = 'true';

            const masterFormacionDataLabel = document.createElement('label');
            masterFormacionDataLabel.htmlFor = masterFormacionDataCheckboxId;
            masterFormacionDataLabel.appendChild(masterFormacionDataCheckbox);
            masterFormacionDataLabel.appendChild(document.createTextNode(' DATOS FORMACIÓN')); // Uppercase label
            masterFormacionDataLabel.classList.add('green-checkbox-label');

            // Create a new div to hold the column toggle labels and master checkboxes
            const columnToggleLabelsWrapper = document.createElement('div');
            columnToggleLabelsWrapper.classList.add('column-toggle-labels-wrapper'); // Add a class for potential styling

            // Append all column labels in order, inserting masterAddressLabel and masterFormacionDataLabel at the correct positions
            allColumnLabels.forEach(entry => {
                columnToggleLabelsWrapper.appendChild(entry.label);

                if (entry.index === sectorIndex) {
                    columnToggleLabelsWrapper.appendChild(masterAddressLabel);
                }
                if (entry.index === mentorTlfIndex) {
                    columnToggleLabelsWrapper.appendChild(masterFormacionDataLabel);
                }

                // Insert 'Repite Encuentro' (REP ENC) right after 'Última Valoración' (ÚLT VAL)
                if (entry.index === ultValIndex && repiteEncuentroLabel) {
                    columnToggleLabelsWrapper.appendChild(repiteEncuentroLabel);
                }
            });

            // Get the existing status filter group
            const statusFilters = toggleContainer.querySelector('.status-filter-group');

            // Remove the status filter group temporarily if it exists, to re-insert it at the end
            if (statusFilters) {
                toggleContainer.removeChild(statusFilters);
            }

            // Clear existing content in toggleContainer (this will only clear elements *not* statusFilters if it was removed)
            toggleContainer.innerHTML = '';

            // Append the new column toggle labels wrapper
            toggleContainer.appendChild(columnToggleLabelsWrapper);

            // Re-append the status filter group at the end
            if (statusFilters) {
                toggleContainer.appendChild(statusFilters);
            }

            // Function to update the state of the master "DIRECCIÓN" checkbox
            const updateMasterAddressCheckboxState = () => {
                const allAddressChecked = addressColumnCheckboxes.every(cb => cb.checked);
                masterAddressCheckbox.checked = allAddressChecked;
            };

            // Function to update the state of the master "Datos Formación" checkbox
            const updateMasterFormacionDataCheckboxState = () => {
                const allFormacionDataChecked = formacionDataCheckboxes.every(cb => cb.checked);
                masterFormacionDataCheckbox.checked = allFormacionDataChecked;
            };

            // Event listener for the master "DIRECCIÓN" checkbox
            masterAddressCheckbox.addEventListener('change', (e) => {
                const isChecked = e.target.checked;
                addressColumnCheckboxes.forEach(cb => {
                    cb.checked = isChecked;
                    toggleColumn(cb.dataset.columnIndex, isChecked);
                });
                saveUserPreferences();
            });

            // Event listener for the master "Datos Formación" checkbox
            masterFormacionDataCheckbox.addEventListener('change', (e) => {
                const isChecked = e.target.checked;
                formacionDataCheckboxes.forEach(cb => {
                    cb.checked = isChecked;
                    toggleColumn(cb.dataset.columnIndex, isChecked);
                });
                saveUserPreferences();
            });

            // Initial update of master checkbox state based on individual address columns and formacion data columns
            updateMasterAddressCheckboxState();
            updateMasterFormacionDataCheckboxState();
        }

        function setupMasterFilterToggle() {
            const masterBtn = document.getElementById('toggleColumnFiltersBtn');
            const toggleContainer = document.querySelector('.column-toggle-container');

            if (masterBtn && toggleContainer) {
                // Initially hide the container
                toggleContainer.style.display = 'none';
                masterBtn.classList.remove('active');

                masterBtn.addEventListener('click', () => {
                    const isVisible = toggleContainer.style.display !== 'none';
                    toggleContainer.style.display = isVisible ? 'none' : '';
                    masterBtn.classList.toggle('active', !isVisible);
                });
            }
        }

        // --- Lógica de Selección y Edición de Celdas ---

        table.addEventListener('click', (e) => {
            if (activeCell) return; // Si ya se está editando, no hacer nada

            const clickedCell = e.target.closest('td[data-editable="true"]');

            if (clickedCell) {
                if (clickedCell === selectedCell) {
                    // Segundo clic en la misma celda: entrar en modo edición
                    makeCellEditable(clickedCell);
                } else {
                    // Primer clic en una celda nueva: seleccionarla
                    if (selectedCell) {
                        selectedCell.classList.remove('cell-selected');
                    }
                    selectedCell = clickedCell;
                    selectedCell.classList.add('cell-selected');
                }
            }
        });

        function makeCellEditable(cell) {
            activeCell = cell;
            selectedCell = null; // La celda ahora está activa, no solo seleccionada
            cell.classList.remove('cell-selected');
            table.classList.add('table-is-editing');
            cell.classList.add('cell-editing');
            const originalText = cell.textContent.trim();
            const originalValue = cell.dataset.value !== undefined && cell.dataset.value !== null ? cell.dataset.value : originalText;
            cell.dataset.originalValue = originalValue;
            cell.dataset.originalText = originalText;
            const rowId = cell.closest('tr').dataset.id;
            cell.dataset.id = rowId;

            const handleEditEnd = (newValue, newText = null) => {
                if (newValue !== originalValue) {
                    showConfirmationModal(cell, newValue, originalValue, newText);
                } else {
                    revertCellToText(cell, originalText);
                }
            };

            if (cell.dataset.type === 'select') {
                let handled = false;
                const onValueSelect = (newValue, newText) => {
                    if (handled) return;
                    handled = true;
                    const dropdownInBody = document.querySelector('.custom-dropdown-options.open');
                    if (dropdownInBody) document.body.removeChild(dropdownInBody);
                    handleEditEnd(newValue, newText);
                };

                cell.innerHTML = '...';
                createGlobalDropdown(cell, originalValue, onValueSelect);
            } else {
                cell.setAttribute('contenteditable', 'true');
                cell.focus();
                const range = document.createRange();
                range.selectNodeContents(cell);
                const selection = window.getSelection();
                selection.removeAllRanges();
                selection.addRange(range);

                const onBlur = () => handleEditEnd(cell.textContent.trim());
                cell.addEventListener('blur', onBlur);
                cell.addEventListener('keydown', (e) => {
                    if (e.key === 'Enter') {
                        e.preventDefault();
                        cell.removeEventListener('blur', onBlur);
                        handleEditEnd(cell.textContent.trim());
                    } else if (e.key === 'Escape') {
                        cell.removeEventListener('blur', onBlur);
                        revertCellToText(cell, originalText);
                    }
                });
            }
        }

        function createGlobalDropdown(cell, selectedValue, onValueSelect) {
            const optionsKey = cell.dataset.options;
            const colName = cell.dataset.column;
            let options = [];

            if (colName === 'Estado') {
                options = [...Object.keys(estadosVenezuela), "Otro País"];
            } else if (colName === 'Municipio') {
                const row = cell.closest('tr');
                const estadoCell = row.querySelector('td[data-column="Estado"]') || row.querySelector('td[data-column="Estado/Provincia"]');
                const estadoVal = estadoCell ? (estadoCell.dataset.value || estadoCell.textContent.trim()) : '';
                if (estadoVal && estadosVenezuela[estadoVal]) {
                    options = estadosVenezuela[estadoVal];
                } else if (estadoVal === 'Otro País') {
                    options = ['Otro'];
                } else {
                    options = [];
                }
            } else if (colName === 'Casa/Apto' || colName === 'Casa/Apto ') {
                options = ['Casa', 'Apto'];
            } else {
                options = dropdownOptions[optionsKey] || [];
            }

            const optionsPanel = document.createElement('div');
            optionsPanel.className = 'custom-dropdown-options open';

            // Add a "Seleccionar..." option
            const emptyOptionEl = document.createElement('div');
            emptyOptionEl.className = 'custom-dropdown-option';
            emptyOptionEl.dataset.value = '';
            if (colName === 'Estado') {
                emptyOptionEl.innerHTML = '<span style="color: gray; font-style: italic;">Estado...</span>';
            } else {
                emptyOptionEl.textContent = '(Vaciar selección)';
            }
            optionsPanel.appendChild(emptyOptionEl);

            if (options.length === 0) {
                const helperOpt = document.createElement('div');
                helperOpt.className = 'custom-dropdown-option';
                helperOpt.style.color = '#999';
                helperOpt.style.fontStyle = 'italic';
                if (colName === 'Municipio') {
                    helperOpt.textContent = '(Debe seleccionar un Estado primero)';
                } else {
                    helperOpt.textContent = '(Sin opciones disponibles)';
                }
                helperOpt.dataset.value = '';
                optionsPanel.appendChild(helperOpt);
            }

            options.forEach(option => {
                if (!option) return;

                let optionText = option;
                let optionValue = option;
                if (typeof option === 'object') {
                    optionText = option.nombre_completo;
                    optionValue = option.cedula;
                }

                const optionEl = document.createElement('div');
                optionEl.className = 'custom-dropdown-option';
                optionEl.textContent = optionText;
                optionEl.dataset.value = optionValue;
                if (String(optionValue) === String(selectedValue)) {
                    optionEl.classList.add('selected');
                }
                optionsPanel.appendChild(optionEl);
            });

            document.body.appendChild(optionsPanel);

            // Intelligent Positioning
            const cellRect = cell.getBoundingClientRect();
            const panelHeight = Math.min(options.length * 36 + 40, 250);
            const spaceBelow = window.innerHeight - cellRect.bottom;

            optionsPanel.style.position = 'fixed';
            optionsPanel.style.left = `${cellRect.left}px`;
            optionsPanel.style.minWidth = `${cellRect.width}px`;
            optionsPanel.style.zIndex = '10000';

            if (spaceBelow < panelHeight && cellRect.top > panelHeight) {
                optionsPanel.style.bottom = `${window.innerHeight - cellRect.top}px`;
                optionsPanel.style.top = 'auto';
                optionsPanel.style.marginBottom = '2px';
            } else {
                optionsPanel.style.top = `${cellRect.bottom}px`;
                optionsPanel.style.bottom = 'auto';
                optionsPanel.style.marginTop = '2px';
            }

            // --- Event Listeners ---
            const closeDropdown = () => {
                document.removeEventListener('click', clickOutsideHandler, true);
                document.removeEventListener('keydown', escapeHandler);
                if (optionsPanel.parentNode) optionsPanel.parentNode.removeChild(optionsPanel);
                onValueSelect(selectedValue);
            };

            const clickOutsideHandler = (e) => {
                if (!optionsPanel.contains(e.target) && e.target !== cell) {
                    closeDropdown();
                }
            };

            const escapeHandler = (e) => {
                if (e.key === 'Escape') {
                    closeDropdown();
                }
            };

            optionsPanel.addEventListener('click', (e) => {
                e.stopPropagation();
                const option = e.target.closest('.custom-dropdown-option');
                if (option) {
                    document.removeEventListener('click', clickOutsideHandler, true);
                    document.removeEventListener('keydown', escapeHandler);
                    if (optionsPanel.parentNode) optionsPanel.parentNode.removeChild(optionsPanel);
                    onValueSelect(option.dataset.value, option.textContent);
                }
            });

            setTimeout(() => {
                document.addEventListener('click', clickOutsideHandler, true);
                document.addEventListener('keydown', escapeHandler);
            }, 0);
        }

        function showConfirmationModal(cell, newValue, originalValue, newText = null) {
            modal.classList.add('show');

            const confirmHandler = () => {
                saveCellData(cell, newValue, false, newText);
                revertCellToText(cell, newText || newValue);
                hideModal();
            };



            const cancelHandler = () => {
                revertCellToText(cell, cell.dataset.originalText);
                hideModal();
            };

            const escapeHandler = (e) => {
                if (e.key === 'Escape') cancelHandler();
            };

            const hideModal = () => {
                modal.classList.remove('show');
                confirmButton.removeEventListener('click', confirmHandler);
                cancelButton.removeEventListener('click', cancelHandler);
                document.removeEventListener('keydown', escapeHandler);
            };

            confirmButton.addEventListener('click', confirmHandler);
            cancelButton.addEventListener('click', cancelHandler);
            document.addEventListener('keydown', escapeHandler);
        }

        function revertCellToText(cell, text) {
            table.classList.remove('table-is-editing');
            cell.removeAttribute('contenteditable');
            cell.classList.remove('cell-editing');
            cell.innerHTML = '';
            if (cell.dataset.column === 'Estado' && (!text || text === 'Estado...' || text.includes('Estado...'))) {
                cell.innerHTML = '<span style="color: gray; font-style: italic;">Estado...</span>';
                cell.dataset.value = '';
            } else {
                cell.textContent = text;
                cell.dataset.value = text;
            }
            activeCell = null;

            selectedCell = cell;
            selectedCell.classList.add('cell-selected');
        }

        function saveCellData(cell, newValue, isUndo = false, newText = null) {
            const { id, table: tableName, column } = cell.dataset;
            cell.classList.add('cell-saving');
            cell.classList.remove('cell-saved', 'cell-error');

            // --- INICIO: Lógica para animar la celda de fecha ---
            const dateCell = (column === 'Valoracion Apostolica')
                ? cell.closest('tr').querySelector('td[data-column="Fecha de la ultima valoracion"]')
                : null;
            if (dateCell) dateCell.classList.add('cell-saving');
            if (dateCell) dateCell.classList.remove('cell-saved', 'cell-error');
            // --- FIN: Lógica para animar la celda de fecha ---

            // --- INICIO: Lógica para animar la celda de territorio ---
            const territorioCell = (column === 'cedula_mentor')
                ? cell.closest('tr').querySelector('td[data-column="Territorio"]')
                : null;
            if (territorioCell) territorioCell.classList.add('cell-saving');
            if (territorioCell) territorioCell.classList.remove('cell-saved', 'cell-error');
            // --- FIN: Lógica para animar la celda de territorio ---

            const formData = new FormData();
            formData.append('id', id);
            formData.append('table', tableName);
            formData.append('column', column);
            formData.append('value', newValue);

            fetch('api/update_cell_formacion.php', { method: 'POST', body: formData })
                .then(response => response.ok ? response.json() : Promise.reject('Error de red'))
                .then(data => {
                    if (data.status === 'success' || data.status === 'no-change') {
                        cell.classList.add('cell-saved');
                        if (dateCell) {
                            dateCell.classList.add('cell-saved');
                            // Actualizar el contenido de la celda de fecha si la API lo devuelve
                            if (data.new_date) dateCell.textContent = data.new_date;
                        }
                        if (territorioCell) {
                            territorioCell.classList.add('cell-saved');
                            if (data.new_territorio) {
                                territorioCell.textContent = data.new_territorio;
                            } else {
                                territorioCell.innerHTML = '<span style="color: gray;">Sin Territorio</span>';
                            }
                        }
                        if (!isUndo && data.status === 'success') {
                            undoStack.push({
                                cell: cell,
                                oldValue: cell.dataset.originalValue,
                                oldText: cell.dataset.originalText
                            });

                            // Sincronizar el cambio en el array de datos en memoria
                            const recordIndex = allData.findIndex(item => item.id == id);
                            if (recordIndex > -1) {
                                // Convertir 'newValue' si es 'Repite Encuentro' para que coincida con el formato de 'allData'
                                let displayValue = newValue;
                                if (column === 'Repite Encuentro') {
                                    displayValue = (newValue === 1 || newValue.toString().toUpperCase() === 'SI') ? 'SI' : 'NO';
                                }

                                allData[recordIndex][column] = displayValue;

                                if (column === 'Estado') {
                                    const muniCell = cell.closest('tr').querySelector('td[data-column="Municipio"]');
                                    if (muniCell) {
                                        muniCell.textContent = '';
                                        muniCell.dataset.value = '';
                                        const rIdx = allData.findIndex(item => item.id == id);
                                        if (rIdx > -1) {
                                            allData[rIdx]['Municipio'] = '';
                                        }
                                        saveCellDataSilent(id, tableName, 'Municipio', '');
                                    }
                                }

                                if (column === 'cedula_mentor' && newText) {
                                    allData[recordIndex]['Nombre y Apellido del Mentor'] = newText;
                                }
                                if (data.new_territorio !== undefined) {
                                    allData[recordIndex]['Territorio'] = data.new_territorio;
                                }

                                // Actualizar también el valor en currentViewData
                                const viewIndex = currentViewData.findIndex(item => item.id == id);
                                if (viewIndex > -1) {
                                    currentViewData[viewIndex][column] = displayValue;
                                    // Actualizar la fecha en la data local también
                                    if (data.new_date) {
                                        currentViewData[viewIndex]['Fecha de la ultima valoracion'] = data.new_date;
                                    }
                                    if (data.new_territorio !== undefined) {
                                        currentViewData[viewIndex]['Territorio'] = data.new_territorio;
                                    }
                                }
                            }
                        }
                    } else {
                        throw new Error(data.message || 'Error desconocido del servidor');
                    }
                })
                .catch(error => {
                    console.error('Error al guardar:', error);
                    cell.classList.add('cell-error');
                    if (dateCell) dateCell.classList.add('cell-error');
                    if (territorioCell) territorioCell.classList.add('cell-error');
                    revertCellToText(cell, cell.dataset.originalText);
                    showToast('Error al guardar: ' + (error.message || 'Error desconocido'), 'error');
                })
                .finally(() => {
                    cell.classList.remove('cell-saving');
                    if (dateCell) dateCell.classList.remove('cell-saving');
                    if (territorioCell) territorioCell.classList.remove('cell-saving');
                    setTimeout(() => { 
                        cell.classList.remove('cell-saved', 'cell-error'); 
                        if (dateCell) dateCell.classList.remove('cell-saved', 'cell-error'); 
                        if (territorioCell) territorioCell.classList.remove('cell-saved', 'cell-error');
                    }, 2000);
                });
        }

        document.addEventListener('keydown', (e) => {
            if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'z') {
                e.preventDefault();
                undoLastChange();
            }
        });

        function undoLastChange() {
            if (activeCell) return;
            if (undoStack.length === 0) return;

            const lastChange = undoStack.pop();
            const { cell, oldValue, oldText } = lastChange;

            revertCellToText(cell, oldText);
            saveCellData(cell, oldValue, true);
        }

        // Function to extract unique values for dropdowns
        function getUniqueValues(data, columnName) {
            const uniqueValues = new Set();
            data.forEach(item => {
                if (item[columnName]) {
                    uniqueValues.add(item[columnName]);
                }
            });
            return Array.from(uniqueValues).sort();
        }

        // Populate dynamic dropdowns
        dropdownOptions.nivel_estudio_list = getUniqueValues(allData, 'Nivel de estudio');
        dropdownOptions.donde_se_congrega_list = getUniqueValues(allData, 'Donde se congrega');

        // --- INICIO DE LA APLICACIÓN ---
        setupFilterToggle();
        filterInputs.forEach(input => input.addEventListener('keyup', applyFilters));
        setupHeaderFilters();
        customFilterCheckboxes.forEach(cb => cb.addEventListener('change', () => {
            applyFilters();
            saveUserPreferences();
        }));

        const filterSinCoord = document.getElementById('filter-sin-coordenadas');
        if (filterSinCoord) {
            filterSinCoord.addEventListener('change', () => {
                applyFilters();
                saveUserPreferences();
            });
        }
        setupTableSorting();
        setupColumnToggles();
        setupMasterFilterToggle();
        loadUserPreferences();

        document.addEventListener('click', (e) => {
            if (activeCell || modal.classList.contains('show')) return;
            if (!table.contains(e.target) && selectedCell) {
                selectedCell.classList.remove('cell-selected');
                selectedCell = null;
            }
        });


    });
</script>

<?php
require_once '../includes/footer.php'; //
if (isset($conn))
    $conn->close(); //
?>