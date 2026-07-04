<?php
require_once '../includes/auth_check.php';

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Roles permitidos para ver las lámparas
$allowed_roles_page = [
    'Admin',
    'Pastor',
    'Mayordomo',
    'Coordinador Territorial'
];

if (!isset($_SESSION['role']) || !in_array($_SESSION['role'], $allowed_roles_page)) {
    header("Location: dashboard.php");
    exit;
}

$is_mayordomo_strict = in_array($_SESSION['role'], ['Mayordomo', 'Coordinador Territorial']);
$is_pastor = ($_SESSION['role'] === 'Pastor' || $_SESSION['role'] === 'Admin');

require_once '../includes/db_connection.php';

$page_title = 'GESTIÓN DE LÁMPARAS';
$lamparas_list = [];
$dropdown_data = [];
$error_message = '';

$back_link = 'dashboard.php';
if (isset($_GET['tab'])) {
    $back_link .= '?tab=' . urlencode($_GET['tab']);
}

// Filtro por territorio para Mayordomo/Coordinador Territorial
$where_clause = "";
$params = [];
$types = "";

if ($is_mayordomo_strict) {
    // Buscar el territorio asignado al Mayordomo
    $stmt_terr = $conn->prepare("SELECT territorio_id FROM USUARIOS WHERE id = ?");
    if ($stmt_terr) {
        $stmt_terr->bind_param("i", $_SESSION['userid']);
        $stmt_terr->execute();
        if ($row_terr = $stmt_terr->get_result()->fetch_assoc()) {
            $territorio_id = $row_terr['territorio_id'];
            if ($territorio_id && $territorio_id != 6 && $territorio_id != 7) { // 6 y 7 = Reforma / Kids (ven todo)
                $where_clause = "WHERE l.territorio_id = ?";
                $params[] = $territorio_id;
                $types = "i";
            }
        }
        $stmt_terr->close();
    }
}

// Cargar territorios y mayordomos para dropdown de edición y filtros
try {
    $territorios_res = $conn->query("SELECT id_territorio, territorio FROM TERRITORIOS ORDER BY territorio ASC");
    $dropdown_data['territorios'] = $territorios_res->fetch_all(MYSQLI_ASSOC);

    $mayordomos_res = $conn->query("SELECT U.cedula, CONCAT(SUBSTRING_INDEX(A.nombre, ' ', 1), IF(LOCATE(' ', A.nombre) > 0, CONCAT(' ', SUBSTR(TRIM(SUBSTR(A.nombre, LOCATE(' ', A.nombre) + 1)), 1, 1)), ''), ' ', IF(LENGTH(SUBSTRING_INDEX(A.apellido, ' ', 1)) <= 3, SUBSTRING_INDEX(A.apellido, ' ', 2), SUBSTRING_INDEX(A.apellido, ' ', 1))) AS nombre_completo FROM USUARIOS U JOIN ALMAS A ON U.cedula = A.cedula WHERE U.rol = 'Mayordomo' OR U.rol_secundario = 'Mayordomo' OR U.rol_terciario = 'Mayordomo' ORDER BY nombre_completo ASC");
    $dropdown_data['mayordomos'] = $mayordomos_res->fetch_all(MYSQLI_ASSOC);
} catch (Exception $e) {
    $error_message = "Error al cargar territorios/mayordomos: " . $e->getMessage();
}

$sql = "
    SELECT 
        l.id,
        l.apellido_familia,
        l.representante_nombre,
        l.representante_cedula,
        l.representante_telefono,
        l.latitud,
        l.longitud,
        DATE_FORMAT(l.fecha_registro, '%d/%m/%Y') AS `fecha_registro`,
        l.territorio_id,
        COALESCE(t.territorio, 'Sin Territorio') AS `territorio_nombre`,
        l.es_mayordomo,
        l.es_familiar,
        l.es_congregacional,
        l.cedula_mayordomo,
        COALESCE(
            CONCAT(SUBSTRING_INDEX(am.nombre, ' ', 1), IF(LOCATE(' ', am.nombre) > 0, CONCAT(' ', SUBSTR(TRIM(SUBSTR(am.nombre, LOCATE(' ', am.nombre) + 1)), 1, 1)), ''), ' ', IF(LENGTH(SUBSTRING_INDEX(am.apellido, ' ', 1)) <= 3, SUBSTRING_INDEX(am.apellido, ' ', 2), SUBSTRING_INDEX(am.apellido, ' ', 1))),
            'Sin Mayordomo'
        ) AS `mayordomo_nombre`,
        le.fecha_ultimo_encendido,
        le.dias_desde_ultimo_encendido,
        CASE
            WHEN le.dias_desde_ultimo_encendido IS NULL THEN 'Nunca'
            WHEN le.dias_desde_ultimo_encendido <= 15 THEN 'green'
            WHEN le.dias_desde_ultimo_encendido <= 29 THEN 'yellow'
            ELSE 'red'
        END AS status_color
    FROM LAMPARAS l
    LEFT JOIN TERRITORIOS t ON l.territorio_id = t.id_territorio
    LEFT JOIN ALMAS am ON l.cedula_mayordomo = am.cedula
    LEFT JOIN (
        SELECT 
            lampara_id, 
            MAX(fecha) AS fecha_ultimo_encendido,
            DATEDIFF(CURRENT_DATE, MAX(fecha)) AS dias_desde_ultimo_encendido
        FROM LAMPARAS_ENCENDIDOS
        GROUP BY lampara_id
    ) le ON l.id = le.lampara_id
    $where_clause
    ORDER BY l.apellido_familia ASC, l.representante_nombre ASC;
";

try {
    $stmt = $conn->prepare($sql);
    if ($stmt) {
        if (!empty($params)) {
            $stmt->bind_param($types, ...$params);
        }
        $stmt->execute();
        $res = $stmt->get_result();
        
        while ($row = $res->fetch_assoc()) {
            // Formatear tipo de lámpara
            $tipo = 'Familiar';
            if ((int)$row['es_congregacional'] === 1) {
                $tipo = 'Congregacional';
            } elseif ((int)$row['es_mayordomo'] === 1) {
                $tipo = 'Territorial';
            }
            $row['tipo_lampara'] = $tipo;

            // Formatear último encendido relativo (Hace X días / Hace X meses / Nunca)
            $dias = $row['dias_desde_ultimo_encendido'];
            if ($dias === null) {
                $relativo = 'Nunca';
            } elseif ($dias < 30) {
                $relativo = "Hace $dias día" . ($dias != 1 ? 's' : '');
            } else {
                $meses = floor($dias / 30);
                $relativo = "Hace $meses mes" . ($meses != 1 ? 'es' : '');
            }
            $row['ult_encendido_texto'] = $relativo;
            $row['fecha_ultimo_encendido_formato'] = $row['fecha_ultimo_encendido'] ? date('d/m/Y', strtotime($row['fecha_ultimo_encendido'])) : 'Nunca';

            $lamparas_list[] = $row;
        }
        $stmt->close();
    }
} catch (Exception $e) {
    $error_message = "Error al cargar lámparas: " . $e->getMessage();
}

$dropdown_data['tipo_lampara_list'] = ['Familiar', 'Congregacional', 'Territorial'];
$dropdown_data['status_color_list'] = ['Verde', 'Amarillo', 'Rojo', 'Nunca'];

require_once '../includes/sidebar.php';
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
        display: inline-flex;
        align-items: center;
        cursor: pointer;
        font-size: 0.65em;
        color: var(--color-texto);
        margin-bottom: 0px;
        font-weight: 600;
        gap: 4px;
    }

    .header-filter-dropdown {
        position: relative;
        width: 100%;
        font-weight: normal;
    }

    .header-filter-trigger {
        background: #html-color;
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

    /* Estilos semáforos */
    .status-dot {
        display: inline-block;
        width: 8px;
        height: 8px;
        border-radius: 50%;
        margin-right: 6px;
    }
    .status-dot.green { background-color: #28a745; box-shadow: 0 0 6px #28a745; }
    .status-dot.yellow { background-color: #ffc107; box-shadow: 0 0 6px #ffc107; }
    .status-dot.red { background-color: #dc3545; box-shadow: 0 0 6px #dc3545; }
    .status-dot.Never, .status-dot.Nunca { background-color: #6c757d; }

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

    .toast.exito { background-color: #28a745; }
    .toast.error { background-color: #dc3545; }
    .toast.info { background-color: #17a2b8; }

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
        </div>

        <div class="page-title-wrapper">
            <h1><?php echo mb_strtoupper($page_title); ?></h1>
            <p id="record-count" class="record-counter"></p>
        </div>

        <div class="header-actions">
            <div class="status-filter-group">
                <label for="filter-never"><input type="checkbox" id="filter-never" class="custom-filter" data-column="status_color" data-value="Nunca">Ocultar 'Nunca'</label>
                <label for="filter-sin-coordenadas"><input type="checkbox" id="filter-sin-coordenadas" class="custom-filter">Sin coordenadas</label>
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
        <table class="excel-style" id="lamparas-table">
            <thead>
                <tr>
                    <th style="width: 50px; text-align: center;">ACCIONES</th>
                    <th class="sortable" data-column-name="id">ID</th>
                    <th class="sortable" data-column-name="FAMILIA / APELLIDO">FAMILIA / APELLIDO</th>
                    <th class="sortable" data-column-name="REPRESENTANTE">REPRESENTANTE</th>
                    <th class="sortable" data-column-name="CÉDULA">CÉDULA</th>
                    <th class="sortable" data-column-name="TELEFONO">TELEFONO</th>
                    <th class="sortable" data-column-name="TERRITORIO">TERRITORIO</th>
                    <th class="sortable" data-column-name="Tipo de Lámpara">TIPO DE LÁMPARA</th>
                    <th class="sortable" data-column-name="MAYORDOMO">MAYORDOMO</th>
                    <th class="sortable" data-column-name="ULT ENCENDIDO">ULT ENCENDIDO</th>
                    <th class="sortable" data-column-name="FECHA ÚLTIMO ENCENDIDO">F. ÚLT ENCENDIDO</th>
                    <th class="sortable" data-column-name="LATITUD">LATITUD</th>
                    <th class="sortable" data-column-name="LONGITUD">LONGITUD</th>
                </tr>
                <tr class="filter-row">
                    <th style="text-align: center;"></th>
                    <?php
                    $columns = [
                        'id',
                        'FAMILIA / APELLIDO',
                        'REPRESENTANTE',
                        'CÉDULA',
                        'TELEFONO',
                        'TERRITORIO',
                        'Tipo de Lámpara',
                        'MAYORDOMO',
                        'ULT ENCENDIDO',
                        'FECHA ÚLTIMO ENCENDIDO',
                        'LATITUD',
                        'LONGITUD'
                    ];

                    $dropdown_cols = ['TERRITORIO', 'Tipo de Lámpara', 'ULT ENCENDIDO'];

                    foreach ($columns as $col) {
                        $style_col_name = str_replace(' ', '_', $col);
                        echo "<th data-column-name=\"{$col}\">";
                        if (in_array($col, $dropdown_cols)) {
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
        <p>¿Deseas guardar los cambios realizados en esta lámpara?</p>
        <div class="modal-buttons">
            <button id="cancelButton" class="btn-cancel">Cancelar</button>
            <button id="confirmButton">Guardar</button>
        </div>
    </div>
</div>
<div id="toast-container"></div>

<script>
    const allData = <?php echo json_encode($lamparas_list ?? []); ?>;
    const dropdownOptions = <?php echo json_encode($dropdown_data ?? []); ?>;
    let currentViewData = [];
    let sortDirection = 'asc';
    let activeCell = null;
    let selectedCell = null;
    const undoStack = [];

    document.addEventListener('DOMContentLoaded', () => {
        const table = document.getElementById('lamparas-table');
        const tableBody = table.querySelector('tbody');
        const recordCountEl = document.getElementById('record-count');
        const filterInputs = document.querySelectorAll('#lamparas-table thead .filter-row input[type="text"]');
        const customFilterCheckboxes = document.querySelectorAll('.custom-filter');
        const modal = document.getElementById('confirmationModal');
        const confirmButton = document.getElementById('confirmButton');
        const cancelButton = document.getElementById('cancelButton');
        const fullPageLoader = document.getElementById('full-page-loader');

        let isRestoringPreferences = false;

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
                body: JSON.stringify({ page: 'lamparas', prefs }),
                keepalive: true
            });
        }

        async function loadUserPreferences() {
            try {
                isRestoringPreferences = true;
                const res = await fetch(`api/user_preferences.php?action=get&page=lamparas&t=${Date.now()}`).then(r => r.json());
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
                ? `Mostrando ${totalRows} lámparas.`
                : `Mostrando ${visibleRows} de ${totalRows} lámparas.`;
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
                tableBody.innerHTML = '<tr><td colspan="12" style="text-align: center; padding: 20px;">No se encontraron lámparas.</td></tr>';
                updateRecordCount();
                hideLoader();
                return;
            }

            const rowsHtml = dataToRender.map(item => {
                const statusDot = `<span class="status-dot ${item.status_color || 'red'}"></span>`;
                return `
                <tr data-id="${item.id}">
                    <td style="text-align: center;">
                        <button class="btn-delete btn-delete-row" data-id="${item.id}" title="Eliminar Lámpara">Eliminar</button>
                    </td>
                    <td>${item.id}</td>
                    <td data-editable="true" data-table="LAMPARAS" data-column="FAMILIA / APELLIDO">${item.apellido_familia || ''}</td>
                    <td data-editable="true" data-table="LAMPARAS" data-column="REPRESENTANTE">${item.representante_nombre || ''}</td>
                    <td data-editable="true" data-table="LAMPARAS" data-column="CÉDULA">${item.representante_cedula || ''}</td>
                    <td data-editable="true" data-table="LAMPARAS" data-column="TELEFONO">${item.representante_telefono || ''}</td>
                    <td data-editable="true" data-type="select" data-options="territorios" data-table="LAMPARAS" data-column="TERRITORIO" data-value="${item.territorio_id || ''}">${item.territorio_nombre || ''}</td>
                    <td data-editable="true" data-type="select" data-options="tipo_lampara_list" data-table="LAMPARAS" data-column="Tipo de Lámpara">${item.tipo_lampara || 'Familiar'}</td>
                    <td data-editable="true" data-type="select" data-options="mayordomos" data-table="LAMPARAS" data-column="MAYORDOMO" data-value="${item.cedula_mayordomo || ''}">${item.mayordomo_nombre || 'Sin Mayordomo'}</td>
                    <td>${statusDot} ${item.ult_encendido_texto || 'Nunca'}</td>
                    <td data-editable="true" data-table="LAMPARAS_ENCENDIDOS" data-column="FECHA ÚLTIMO ENCENDIDO">${item.fecha_ultimo_encendido_formato || 'Nunca'}</td>
                    <td data-editable="true" data-table="LAMPARAS" data-column="LATITUD">${item.latitud || ''}</td>
                    <td data-editable="true" data-table="LAMPARAS" data-column="LONGITUD">${item.longitud || ''}</td>
                </tr>
                `;
            });
            tableBody.innerHTML = rowsHtml.join('');
            updateRecordCount();

            // Re-apply column visibility
            document.querySelectorAll('.column-toggle-container input[data-column-index]').forEach(checkbox => {
                if (!checkbox.checked) {
                    const colIndex = parseInt(checkbox.dataset.columnIndex);
                    tableBody.querySelectorAll('tr').forEach(row => {
                        if (row.children[colIndex]) row.children[colIndex].style.display = 'none';
                    });
                }
            });
            hideLoader();
        }

        function setupHeaderFilters() {
            const dropdowns = document.querySelectorAll('.header-filter-dropdown');
            dropdowns.forEach(dd => {
                const column = dd.dataset.column;
                const trigger = dd.querySelector('.header-filter-trigger');
                const optionsContainer = dd.querySelector('.header-filter-options');
                const hiddenInput = dd.querySelector('input[type="hidden"]');

                const counts = {};
                allData.forEach(item => {
                    let val = item[column];
                    if (column === 'TERRITORIO') val = item.territorio_nombre;
                    else if (column === 'Tipo de Lámpara') val = item.tipo_lampara;
                    else if (column === 'ULT ENCENDIDO') val = item.ult_encendido_texto;

                    if (val) counts[val] = (counts[val] || 0) + 1;
                });

                let uniqueValues = [];
                if (column === 'TERRITORIO') {
                    uniqueValues = Array.from(new Set(allData.map(item => item.territorio_nombre))).filter(v => v);
                } else if (column === 'Tipo de Lámpara') {
                    uniqueValues = ['Familiar', 'Congregacional', 'Territorial'];
                }
                uniqueValues.sort();

                let html = '<div class="header-filter-option" data-value="">Todos</div>';
                if (column === 'ULT ENCENDIDO') {
                    const groupCounts = {
                        'Menos de 15 días': 0,
                        'Entre 15 y 30 días': 0,
                        'Más de 30 días': 0,
                        'Nunca': 0
                    };
                    allData.forEach(item => {
                        const dias = item.dias_desde_ultimo_encendido;
                        if (dias === null) {
                            groupCounts['Nunca']++;
                        } else if (dias <= 15) {
                            groupCounts['Menos de 15 días']++;
                        } else if (dias <= 30) {
                            groupCounts['Entre 15 y 30 días']++;
                        } else {
                            groupCounts['Más de 30 días']++;
                        }
                    });
                    for (const [val, count] of Object.entries(groupCounts)) {
                        html += `<div class="header-filter-option" data-value="${val}"><span>${val}</span> <span style="color:#999; font-size:0.85em;">(${count})</span></div>`;
                    }
                } else {
                    uniqueValues.forEach(val => {
                        const count = counts[val] || 0;
                        html += `<div class="header-filter-option" data-value="${val}"><span>${val}</span> <span style="color:#999; font-size:0.85em;">(${count})</span></div>`;
                    });
                }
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
            const textFilters = Array.from(filterInputs).map((input, index) => {
                // Shift index by +2 because index is 0-based for filterInputs (which starts at the 2nd column)
                const actualTh = table.querySelector(`thead tr:first-child th:nth-child(${index + 2})`);
                return {
                    text: input.value.toLowerCase().trim(),
                    columnName: actualTh ? actualTh.dataset.columnName : ''
                };
            });

            const dropdownFilters = Array.from(document.querySelectorAll('.header-filter-dropdown input[type="hidden"]')).map(input => ({
                column: input.closest('.header-filter-dropdown').dataset.column,
                value: input.value
            }));

            const neverChecked = document.getElementById('filter-never')?.checked;
            const sinCoordenadasChecked = document.getElementById('filter-sin-coordenadas')?.checked;

            currentViewData = allData.filter(item => {
                // Filtro de texto
                const textMatch = textFilters.every(filter => {
                    if (!filter.text || !filter.columnName) return true;
                    let val = '';
                    if (filter.columnName === 'FAMILIA / APELLIDO') val = item.apellido_familia;
                    else if (filter.columnName === 'REPRESENTANTE') val = item.representante_nombre;
                    else if (filter.columnName === 'CÉDULA') val = item.representante_cedula;
                    else if (filter.columnName === 'TELEFONO') val = item.representante_telefono;
                    else if (filter.columnName === 'MAYORDOMO') val = item.mayordomo_nombre;
                    else if (filter.columnName === 'LATITUD') val = item.latitud;
                    else if (filter.columnName === 'LONGITUD') val = item.longitud;
                    else if (filter.columnName === 'id') val = item.id;

                    return (val || '').toString().toLowerCase().includes(filter.text);
                });
                if (!textMatch) return false;

                // Filtro dropdown
                const dropdownMatch = dropdownFilters.every(filter => {
                    if (!filter.value) return true;
                    if (filter.column === 'TERRITORIO') return item.territorio_nombre === filter.value;
                    if (filter.column === 'Tipo de Lámpara') return item.tipo_lampara === filter.value;
                    if (filter.column === 'ULT ENCENDIDO') {
                        const dias = item.dias_desde_ultimo_encendido;
                        if (filter.value === 'Nunca') return dias === null;
                        if (filter.value === 'Menos de 15 días') return dias !== null && dias <= 15;
                        if (filter.value === 'Entre 15 y 30 días') return dias !== null && dias > 15 && dias <= 30;
                        if (filter.value === 'Más de 30 días') return dias !== null && dias > 30;
                        return true;
                    }
                    return true;
                });
                if (!dropdownMatch) return false;

                // Filtro "Nunca"
                if (neverChecked && item.ult_encendido_texto === 'Nunca') return false;

                // Filtro "Sin coordenadas"
                if (sinCoordenadasChecked) {
                    const lat = parseFloat(item.latitud);
                    const lon = parseFloat(item.longitud);
                    const sinCoord = (!lat && !lon) || (lat === 0 && lon === 0);
                    if (!sinCoord) return false;
                }

                return true;
            });

            rebuildTableBody(currentViewData);
        }

        function sortTableByColumn(colIndex) {
            const header = table.querySelector(`thead tr:first-child th:nth-child(${colIndex + 1})`);
            const columnName = header.dataset.columnName;
            if (!columnName) return;

            const newDirection = header.dataset.sortDirection === 'asc' ? 'desc' : 'asc';
            const modifier = newDirection === 'asc' ? 1 : -1;

            table.querySelectorAll('thead th.sortable').forEach(th => th.removeAttribute('data-sort-direction'));
            header.dataset.sortDirection = newDirection;

            currentViewData.sort((a, b) => {
                let valA = a[columnName];
                let valB = b[columnName];

                if (columnName === 'FAMILIA / APELLIDO') { valA = a.apellido_familia; valB = b.apellido_familia; }
                else if (columnName === 'REPRESENTANTE') { valA = a.representante_nombre; valB = b.representante_nombre; }
                else if (columnName === 'CÉDULA') { valA = a.representante_cedula; valB = b.representante_cedula; }
                else if (columnName === 'TELEFONO') { valA = a.representante_telefono; valB = b.representante_telefono; }
                else if (columnName === 'TERRITORIO') { valA = a.territorio_nombre; valB = b.territorio_nombre; }
                else if (columnName === 'Tipo de Lámpara') { valA = a.tipo_lampara; valB = b.tipo_lampara; }
                else if (columnName === 'MAYORDOMO') { valA = a.mayordomo_nombre; valB = b.mayordomo_nombre; }
                else if (columnName === 'ULT ENCENDIDO') { valA = a.dias_desde_ultimo_encendido ?? 9999; valB = b.dias_desde_ultimo_encendido ?? 9999; }
                else if (columnName === 'FECHA ÚLTIMO ENCENDIDO') { valA = a.fecha_ultimo_encendido ?? ''; valB = b.fecha_ultimo_encendido ?? ''; }

                valA = valA || '';
                valB = valB || '';

                if (!isNaN(valA) && !isNaN(valB) && valA !== '' && valB !== '') {
                    return (parseFloat(valA) - parseFloat(valB)) * modifier;
                }

                return valA.toString().toLowerCase().localeCompare(valB.toString().toLowerCase(), 'es', { numeric: true }) * modifier;
            });

            rebuildTableBody(currentViewData);
        }

        function setupFilterToggle() {
            const toggleBtn = document.getElementById('toggleFilterBtn');
            const filterRow = document.querySelector('#lamparas-table .filter-row');
            if (toggleBtn && filterRow) {
                toggleBtn.addEventListener('click', () => {
                    const isVisible = filterRow.classList.toggle('visible');
                    toggleBtn.classList.toggle('active', isVisible);
                    if (!isVisible) {
                        filterInputs.forEach(i => i.value = '');
                        applyFilters();
                    }
                });
            }
        }

        function setupTableSorting() {
            table.querySelectorAll('thead tr:first-child th.sortable').forEach((header) => {
                header.addEventListener('click', () => {
                    if (activeCell) return;
                    // Find the exact visual column index of this header within its parent row
                    const children = Array.from(header.parentNode.children);
                    const index = children.indexOf(header);
                    sortTableByColumn(index);
                });
            });
        }

        function setupColumnToggles() {
            const headers = table.querySelectorAll('thead tr:first-child th');
            const toggleContainer = document.querySelector('.column-toggle-container');
            if (!toggleContainer) return;

            const toggleColumn = (colIndex, show) => {
                table.querySelectorAll('thead tr').forEach(r => {
                    if (r.children[colIndex]) r.children[colIndex].style.display = show ? '' : 'none';
                });
                table.querySelectorAll('tbody tr').forEach(r => {
                    if (r.children[colIndex]) r.children[colIndex].style.display = show ? '' : 'none';
                });
            };

            const columnToggleWrapper = document.createElement('div');
            columnToggleWrapper.classList.add('column-toggle-labels-wrapper');

            headers.forEach((header, index) => {
                const headerText = header.textContent.trim();
                if (!headerText) return;

                const checkboxId = `toggle-col-${index}`;
                const checkbox = document.createElement('input');
                checkbox.type = 'checkbox';
                checkbox.id = checkboxId;
                checkbox.checked = true;
                checkbox.dataset.columnIndex = index;

                // Ocultar ID, lat y long por defecto
                if (headerText === 'ID' || headerText === 'LATITUD' || headerText === 'LONGITUD') {
                    checkbox.checked = false;
                }

                const label = document.createElement('label');
                label.htmlFor = checkboxId;
                label.appendChild(checkbox);
                label.appendChild(document.createTextNode(` ${headerText}`));

                columnToggleWrapper.appendChild(label);

                checkbox.addEventListener('change', (e) => {
                    toggleColumn(e.target.dataset.columnIndex, e.target.checked);
                    saveUserPreferences();
                });

                toggleColumn(index, checkbox.checked);
            });

            const statusFilters = toggleContainer.querySelector('.status-filter-group');
            if (statusFilters) toggleContainer.removeChild(statusFilters);

            toggleContainer.innerHTML = '';
            toggleContainer.appendChild(columnToggleWrapper);
            if (statusFilters) toggleContainer.appendChild(statusFilters);
        }

        function setupMasterFilterToggle() {
            const masterBtn = document.getElementById('toggleColumnFiltersBtn');
            const toggleContainer = document.querySelector('.column-toggle-container');
            if (masterBtn && toggleContainer) {
                toggleContainer.style.display = 'none';
                masterBtn.addEventListener('click', () => {
                    const isVisible = toggleContainer.style.display !== 'none';
                    toggleContainer.style.display = isVisible ? 'none' : '';
                    masterBtn.classList.toggle('active', !isVisible);
                });
            }
        }

        // Selección y Edición de Celdas
        table.addEventListener('click', (e) => {
            if (activeCell) return;
            const clicked = e.target.closest('td[data-editable="true"]');
            if (clicked) {
                if (clicked === selectedCell) {
                    makeCellEditable(clicked);
                } else {
                    if (selectedCell) selectedCell.classList.remove('cell-selected');
                    selectedCell = clicked;
                    selectedCell.classList.add('cell-selected');
                }
            }
        });

        function makeCellEditable(cell) {
            activeCell = cell;
            selectedCell = null;
            cell.classList.remove('cell-selected');
            table.classList.add('table-is-editing');
            cell.classList.add('cell-editing');

            const originalText = cell.textContent.trim();
            const originalValue = cell.dataset.value || originalText;
            cell.dataset.originalValue = originalValue;
            cell.dataset.originalText = originalText;
            cell.dataset.id = cell.closest('tr').dataset.id;

            const endEdit = (newValue, newText = null) => {
                if (newValue !== originalValue) {
                    showConfirmationModal(cell, newValue, originalValue, newText);
                } else {
                    revertCellToText(cell, originalText);
                }
            };

            if (cell.dataset.type === 'select') {
                let handled = false;
                createGlobalDropdown(cell, originalValue, (newVal, newTxt) => {
                    if (handled) return;
                    handled = true;
                    endEdit(newVal, newTxt);
                });
            } else {
                cell.setAttribute('contenteditable', 'true');
                cell.focus();
                const range = document.createRange();
                range.selectNodeContents(cell);
                const sel = window.getSelection();
                sel.removeAllRanges();
                sel.addRange(range);

                const onBlur = () => endEdit(cell.textContent.trim());
                cell.addEventListener('blur', onBlur);
                cell.addEventListener('keydown', (e) => {
                    if (e.key === 'Enter') {
                        e.preventDefault();
                        cell.removeEventListener('blur', onBlur);
                        endEdit(cell.textContent.trim());
                    } else if (e.key === 'Escape') {
                        cell.removeEventListener('blur', onBlur);
                        revertCellToText(cell, originalText);
                    }
                });
            }
        }

        function createGlobalDropdown(cell, selectedVal, onSelect) {
            const key = cell.dataset.options;
            const options = dropdownOptions[key] || [];

            const panel = document.createElement('div');
            panel.className = 'custom-dropdown-options open';

            const emptyOpt = document.createElement('div');
            emptyOpt.className = 'custom-dropdown-option';
            emptyOpt.dataset.value = '';
            emptyOpt.textContent = '(Vaciar)';
            panel.appendChild(emptyOpt);

            options.forEach(opt => {
                if (!opt) return;
                let text = opt;
                let val = opt;
                if (typeof opt === 'object') {
                    if (opt.territorio !== undefined) {
                        text = opt.territorio;
                        val = opt.id_territorio;
                    } else if (opt.nombre_completo !== undefined) {
                        text = opt.nombre_completo;
                        val = opt.cedula;
                    }
                }

                const optEl = document.createElement('div');
                optEl.className = 'custom-dropdown-option';
                optEl.textContent = text;
                optEl.dataset.value = val;
                if (String(val) === String(selectedVal)) optEl.classList.add('selected');
                panel.appendChild(optEl);
            });

            document.body.appendChild(panel);

            const rect = cell.getBoundingClientRect();
            panel.style.position = 'fixed';
            panel.style.left = `${rect.left}px`;
            panel.style.minWidth = `${rect.width}px`;
            panel.style.top = `${rect.bottom}px`;
            panel.style.zIndex = '10000';

            const closePanel = () => {
                document.removeEventListener('click', clickOut, true);
                if (panel.parentNode) panel.parentNode.removeChild(panel);
                onSelect(selectedVal);
            };

            const clickOut = (e) => {
                if (!panel.contains(e.target) && e.target !== cell) closePanel();
            };

            panel.addEventListener('click', (e) => {
                e.stopPropagation();
                const opt = e.target.closest('.custom-dropdown-option');
                if (opt) {
                    document.removeEventListener('click', clickOut, true);
                    if (panel.parentNode) panel.parentNode.removeChild(panel);
                    onSelect(opt.dataset.value, opt.textContent);
                }
            });

            setTimeout(() => document.addEventListener('click', clickOut, true), 0);
        }

        function showConfirmationModal(cell, newVal, oldVal, newTxt = null) {
            modal.classList.add('show');
            const confirm = () => {
                saveCell(cell, newVal, false, newTxt);
                revertCellToText(cell, newTxt || newVal);
                hide();
            };
            const cancel = () => {
                revertCellToText(cell, cell.dataset.originalText);
                hide();
            };
            const hide = () => {
                modal.classList.remove('show');
                confirmButton.removeEventListener('click', confirm);
                cancelButton.removeEventListener('click', cancel);
            };
            confirmButton.addEventListener('click', confirm);
            cancelButton.addEventListener('click', cancel);
        }

        function revertCellToText(cell, txt) {
            table.classList.remove('table-is-editing');
            cell.removeAttribute('contenteditable');
            cell.classList.remove('cell-editing');
            cell.textContent = txt;
            activeCell = null;
            selectedCell = cell;
            selectedCell.classList.add('cell-selected');
        }

        function saveCell(cell, newVal, isUndo = false, newTxt = null) {
            const { id, table: tabName, column } = cell.dataset;
            cell.classList.add('cell-saving');
            cell.classList.remove('cell-saved', 'cell-error');

            const fd = new FormData();
            fd.append('id', id);
            fd.append('table', tabName);
            fd.append('column', column);
            fd.append('value', newVal);

            fetch('api/update_cell_lampara.php', { method: 'POST', body: fd })
                .then(r => r.ok ? r.json() : Promise.reject('Error'))
                .then(data => {
                    if (data.status === 'success' || data.status === 'no-change') {
                        cell.classList.add('cell-saved');
                        if (!isUndo && data.status === 'success') {
                            undoStack.push({ cell, oldValue: cell.dataset.originalValue, oldText: cell.dataset.originalText });

                            const index = allData.findIndex(item => item.id == id);
                            if (index > -1) {
                                if ((column === 'TERRITORIO' || column === 'MAYORDOMO') && data.new_territorio_id !== undefined) {
                                    allData[index].territorio_id = data.new_territorio_id;
                                    allData[index].territorio_nombre = data.new_territorio_name;
                                    allData[index].cedula_mayordomo = data.new_mayordomo_cedula;
                                    allData[index].mayordomo_nombre = data.new_mayordomo_name;
                                } else if (column === 'Tipo de Lámpara') {
                                    allData[index].tipo_lampara = newVal;
                                } else if (column === 'FECHA ÚLTIMO ENCENDIDO' && data.new_date) {
                                    allData[index].fecha_ultimo_encendido_formato = data.new_date;
                                    allData[index].ult_encendido_texto = data.new_relative;
                                    allData[index].status_color = data.new_status_color;
                                    cell.textContent = data.new_date;
                                } else {
                                    let prop = '';
                                    if (column === 'FAMILIA / APELLIDO') prop = 'apellido_familia';
                                    else if (column === 'REPRESENTANTE') prop = 'representante_nombre';
                                    else if (column === 'CÉDULA') prop = 'representante_cedula';
                                    else if (column === 'TELEFONO') prop = 'representante_telefono';
                                    else if (column === 'MAYORDOMO') prop = 'cedula_mayordomo';
                                    else if (column === 'LATITUD') prop = 'latitud';
                                    else if (column === 'LONGITUD') prop = 'longitud';
                                    if (prop) allData[index][prop] = newVal;
                                }
                            }
                            applyFilters();
                        }
                    } else {
                        throw new Error(data.message);
                    }
                })
                .catch(err => {
                    cell.classList.add('cell-error');
                    revertCellToText(cell, cell.dataset.originalText);
                    showToast('Error al guardar: ' + (err.message || 'Error del servidor'), 'error');
                })
                .finally(() => {
                    cell.classList.remove('cell-saving');
                    setTimeout(() => cell.classList.remove('cell-saved', 'cell-error'), 2000);
                });
        }

        // Undo setup
        document.addEventListener('keydown', (e) => {
            if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'z') {
                e.preventDefault();
                if (undoStack.length > 0) {
                    const last = undoStack.pop();
                    revertCellToText(last.cell, last.oldText);
                    saveCell(last.cell, last.oldValue, true);
                }
            }
        });

        // Initialize application
        setupFilterToggle();
        filterInputs.forEach(i => i.addEventListener('keyup', applyFilters));
        setupHeaderFilters();
        customFilterCheckboxes.forEach(cb => cb.addEventListener('change', () => { applyFilters(); saveUserPreferences(); }));
        setupTableSorting();
        setupColumnToggles();
        setupMasterFilterToggle();
        loadUserPreferences();

        // Evento para eliminar lámpara
        table.addEventListener('click', (e) => {
            const deleteBtn = e.target.closest('.btn-delete-row');
            if (deleteBtn) {
                e.stopPropagation();
                const lamparaId = deleteBtn.dataset.id;
                const row = deleteBtn.closest('tr');
                const familia = row.querySelector('[data-column="FAMILIA / APELLIDO"]')?.textContent.trim() || '';

                if (confirm(`¿Estás seguro de que deseas eliminar la lámpara de la familia "${familia}" (ID: ${lamparaId})? Esta acción no se puede deshacer y borrará también su historial de encendido.`)) {
                    if (fullPageLoader) fullPageLoader.style.display = 'flex';

                    const fd = new FormData();
                    fd.append('action', 'delete');
                    fd.append('id', lamparaId);

                    fetch('api/update_cell_lampara.php', { method: 'POST', body: fd })
                        .then(r => r.ok ? r.json() : Promise.reject('Error de red'))
                        .then(data => {
                            if (data.status === 'success') {
                                showToast('Lámpara eliminada correctamente.', 'exito');
                                
                                // Eliminar del set de datos local
                                const index = allData.findIndex(item => item.id == lamparaId);
                                if (index > -1) {
                                    allData.splice(index, 1);
                                }
                                
                                // Animación de borrado
                                row.style.transition = 'all 0.4s ease';
                                row.style.opacity = '0';
                                row.style.transform = 'scale(0.9)';
                                setTimeout(() => {
                                    applyFilters();
                                    if (fullPageLoader) fullPageLoader.style.display = 'none';
                                }, 4000); // 400ms transition
                            } else {
                                throw new Error(data.message || 'Error al eliminar');
                            }
                        })
                        .catch(err => {
                            if (fullPageLoader) fullPageLoader.style.display = 'none';
                            showToast('Error al eliminar: ' + err, 'error');
                        });
                }
            }
        });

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
require_once '../includes/footer.php';
if (isset($conn)) $conn->close();
?>
