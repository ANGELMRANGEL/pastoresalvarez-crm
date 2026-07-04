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

$page_title = 'LISTA DE TALLERES (MARTES)';
$red_list = [];
$dropdown_data = [];
$error_message = '';
$back_link = 'dashboard.php';

// Consulta para Almas en la lista de Martes
$sql = "
    SELECT DISTINCT
        a.alma_id,
        a.cedula AS `Cedula`,
        a.nombre AS `Nombre`,
        a.apellido AS `Apellido`,
        a.telefono AS `Telefono`,
        CASE WHEN a.sexo = 'Masculino' OR a.sexo = 'M' THEN 'M' WHEN a.sexo = 'Femenino' OR a.sexo = 'F' THEN 'F' ELSE '' END AS `Sexo`,
        re.rango AS `Edad`,
        a.fecha_nacimiento AS `Fecha Nacimiento`,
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
    WHERE a.martes = 1
    ORDER BY a.nombre ASC, a.apellido ASC
";

try {
    $dropdown_data['sexo_posibles'] = ['F', 'M'];
    $dropdown_data['rangos_edades'] = array_column($conn->query("SELECT rango as nombre_rango FROM RANGO_EDAD ORDER BY id")->fetch_all(MYSQLI_ASSOC), 'nombre_rango');

    $stmt = $conn->prepare($sql);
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
<link rel="stylesheet" href="assets/css/gestion.css">
<style>
/* Estilos específicos para la página de lista de talleres */
.actions .btn-remove { 
    background: none; 
    border: none; 
    cursor: pointer; 
    font-size: 1.2rem; 
    color: #dc3545; 
    padding: 2px 5px; 
}
.actions .btn-remove:hover { 
    color: #a71d2a; 
    transform: scale(1.1); 
}

/* Action buttons in table */
.actions .btn-remove { background: none; border: none; cursor: pointer; font-size: 1.2rem; color: #dc3545; padding: 2px 5px; }
.actions .btn-remove:hover { color: #a71d2a; transform: scale(1.1); }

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
        <a href="<?php echo $back_link; ?>" class="btn-back">⬅</a>
        <div class="page-title-wrapper">
            <h1><?php echo mb_strtoupper($page_title); ?></h1>
            <p id="record-count" class="record-counter"></p>
        </div>
        <div class="header-actions">
            <button id="add-attendee-btn" class="btn" title="Añadir Asistente">+</button>
            <button id="toggleColumnFiltersBtn" class="btn">🗂️</button>
            <button id="toggleFilterBtn" class="btn">🔍</button>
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
                    <?php
                    $columns = ['alma_id', 'Cedula', 'Nombre', 'Apellido', 'Telefono', 'Sexo', 'Edad', 'Fecha Nacimiento', 'Domicilio', 'Estado', 'Municipio', 'Sector', 'Barrio/Urb', 'Av/Calle', 'Casa/Apto', 'Nro Casa', 'Nivel Estudio', 'Profesion', 'Oficio', 'Sede', 'Correo', 'Etapa', 'Estatus', 'Obrero', 'Telefono Obrero'];
                    $hidden_by_default = ['Domicilio', 'Estado', 'Municipio', 'Barrio/Urb', 'Av/Calle', 'Casa/Apto', 'Nro Casa'];
                    foreach ($columns as $col) {
                        $style = in_array($col, $hidden_by_default) ? " style=\"display: none;\"" : "";
                        echo "<th class=\"sortable\" data-column-name=\"{$col}\"{$style}>{$col}</th>";
                    }
                    echo "<th>Acciones</th>";
                    ?>
                </tr>
                <tr class="filter-row">
                    <?php
                    $dropdown_cols = ['Edad', 'Sexo', 'Etapa', 'Estatus'];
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
                    echo "<th></th>";
                    ?>
                </tr>
            </thead>
            <tbody></tbody>
        </table>
    </div>
</div>

<!-- Modal para añadir asistente -->
<div id="addAttendeeModal" class="modal-overlay">
    <div class="modal-content">
        <h3>Añadir persona a la lista</h3>
        <div class="form-group autocomplete-container">
            <label for="attendee-search">Buscar por Nombre, Apellido o Cédula:</label>
            <input type="text" id="attendee-search" class="form-control" placeholder="Escriba para buscar...">
            <div class="autocomplete-results" id="attendee-results"></div>
        </div>
        <div id="selected-attendee-info" style="margin-top: 15px; display: none; padding: 10px; background-color: #eef5ff; border-radius: 6px;">
            <p><strong>Seleccionado:</strong> <span id="selected-attendee-name"></span></p>
            <button id="confirm-add-btn" class="btn btn-primary">Añadir a la Lista</button>
        </div>
        <div class="modal-buttons">
            <button id="cancel-add-btn" class="btn btn-secondary">Cerrar</button>
        </div>
    </div>
</div>

<!-- Modal de Confirmación -->
<div id="confirmModal" class="modal-overlay">
    <div class="modal-content-confirm">
        <h3>Confirmar Acción</h3>
        <p id="confirmMessage"></p>
        <div class="modal-buttons-confirm">
            <button class="btn-modal btn-modal-cancel" onclick="closeConfirmModal()">Cancelar</button>
            <button class="btn-modal btn-modal-confirm" id="confirmActionBtn">Confirmar</button>
        </div>
    </div>
</div>

<div id="toast-container"></div>

<script>
const allData = <?php echo json_encode($red_list ?? []); ?>;
const dropdownOptions = <?php echo json_encode($dropdown_data ?? []); ?>;
let currentViewData = [];
let sortDirection = 'desc';

document.addEventListener('DOMContentLoaded', () => {
    const table = document.getElementById('red-table');
    const tableBody = table.querySelector('tbody');
    const recordCountEl = document.getElementById('record-count');
    const filterInputs = document.querySelectorAll('#red-table thead .filter-row input');
    const fullPageLoader = document.getElementById('full-page-loader');

    let isRestoringPreferences = false;
    let currentSort = { column: null, direction: 'desc' };

    // --- LÓGICA DE PERSISTENCIA DE PREFERENCIAS (copiada de red.php) ---
    async function saveUserPreferences() {
        if (isRestoringPreferences) return;
        const prefs = { columns: {}, sort: currentSort };
        document.querySelectorAll('.column-toggle-container input[data-column-index]').forEach(cb => {
            prefs.columns[cb.dataset.columnIndex] = cb.checked;
        });
        await fetch('api/user_preferences.php?action=save', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ page: 'lista_martes', prefs }),
            keepalive: true
        });
    }

    async function loadUserPreferences() {
        try {
            isRestoringPreferences = true;
            const res = await fetch(`api/user_preferences.php?action=get&page=lista_martes&t=${Date.now()}`).then(r => r.json());
            if (res.status === 'success' && res.prefs) {
                for (const [index, checked] of Object.entries(res.prefs.columns || {})) {
                    const cb = document.querySelector(`.column-toggle-container input[data-column-index="${index}"]`);
                    if (cb) { cb.checked = checked; cb.dispatchEvent(new Event('change')); }
                }
                if (res.prefs.sort && res.prefs.sort.column) {
                    const { column, direction } = res.prefs.sort;
                    const header = table.querySelector(`thead th[data-column-name="${column}"]`);
                    if (header) {
                        header.dataset.sortDirection = (direction === 'asc' ? 'desc' : 'asc');
                        const colIndex = Array.from(header.parentNode.children).indexOf(header);
                        sortTableByColumn(colIndex);
                    }
                }
            }
        } catch (e) { console.error("Error al cargar preferencias:", e); }
        finally { isRestoringPreferences = false; }
    }

    // --- FUNCIONES DE RENDERIZADO Y FILTRADO (adaptadas de red.php) ---
    function updateRecordCount() {
        if (!recordCountEl) return;
        const totalRows = allData.length;
        const visibleRows = currentViewData.length;
        recordCountEl.textContent = totalRows === visibleRows 
            ? `Mostrando ${totalRows} registros.`
            : `Mostrando ${visibleRows} de ${totalRows} registros.`;
    }

    function hideLoader() { if (fullPageLoader) fullPageLoader.style.display = 'none'; }

    function rebuildTableBody(dataToRender) {
        tableBody.innerHTML = '';
        if (dataToRender.length === 0) {
            tableBody.innerHTML = '<tr><td colspan="27" style="text-align: center; padding: 20px;">No se encontraron registros.</td></tr>';
            updateRecordCount();
            hideLoader();
            return;
        }
        const rowsHtml = dataToRender.map(item => `<tr data-alma-id="${item['alma_id']}"><td>${item['alma_id'] || ''}</td><td>${item['Cedula'] || ''}</td><td>${item['Nombre'] || ''}</td><td>${item['Apellido'] || ''}</td><td>${item['Telefono'] || ''}</td><td>${item['Sexo'] || ''}</td><td>${item['Edad'] || ''}</td><td>${item['Fecha Nacimiento'] || ''}</td><td>${item['Domicilio'] || ''}</td><td>${item['Estado'] || ''}</td><td>${item['Municipio'] || ''}</td><td>${item['Sector'] || ''}</td><td>${item['Barrio/Urb'] || ''}</td><td>${item['Av/Calle'] || ''}</td><td>${item['Casa/Apto'] || ''}</td><td>${item['Nro Casa'] || ''}</td><td>${item['Nivel Estudio'] || ''}</td><td>${item['Profesion'] || ''}</td><td>${item['Oficio'] || ''}</td><td>${item['Sede'] || ''}</td><td>${item['Correo'] || ''}</td><td>${item['Etapa'] || ''}</td><td>${item['Estatus'] || ''}</td><td>${item['Obrero'] || ''}</td><td>${item['Telefono Obrero'] || ''}</td><td class="actions"><button class="btn-remove" title="Quitar de la lista">✖️</button></td>
            </tr>
        `).join('');
        tableBody.innerHTML = rowsHtml;
        updateRecordCount();
        hideLoader();
        const columnToggles = document.querySelectorAll('.column-toggle-container input[data-column-index]');
        columnToggles.forEach(checkbox => {
            if (!checkbox.checked) {
                const colIndex = checkbox.dataset.columnIndex;
                tableBody.querySelectorAll('tr').forEach(row => {
                    if (row.children[colIndex]) row.children[colIndex].style.display = 'none';
                });
            }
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
                return (item[filter.columnName] || '').toString().toLowerCase().trim().includes(filter.text);
            });
            if (!textMatch) return false;
            const dropdownMatch = dropdownFilters.every(filter => {
                if (!filter.value) return true;
                return (item[filter.column] || '').toString() === filter.value;
            });
            return dropdownMatch;
        });
        rebuildTableBody(currentViewData);
    }

    // --- LÓGICA DE MODAL Y AUTOCOMPLETE ---
    const addAttendeeModal = document.getElementById('addAttendeeModal');
    const searchInput = document.getElementById('attendee-search');
    const resultsContainer = document.getElementById('attendee-results');
    const selectedInfo = document.getElementById('selected-attendee-info');
    const selectedName = document.getElementById('selected-attendee-name');
    const confirmAddBtn = document.getElementById('confirm-add-btn');
    let selectedAlmaId = null;

    function showToast(message, type = 'info') {
        const container = document.getElementById('toast-container');
        const toast = document.createElement('div');
        toast.className = `toast ${type} show`;
        toast.textContent = message;
        container.appendChild(toast);
        setTimeout(() => { toast.classList.remove('show'); toast.addEventListener('transitionend', () => toast.remove()); }, 3000);
    }

    document.getElementById('add-attendee-btn').addEventListener('click', () => {
        addAttendeeModal.classList.add('show');
        searchInput.value = '';
        resultsContainer.style.display = 'none';
        selectedInfo.style.display = 'none';
        selectedAlmaId = null;
    });

    document.getElementById('cancel-add-btn').addEventListener('click', () => {
        addAttendeeModal.classList.remove('show');
    });

    searchInput.addEventListener('input', async () => {
        const term = searchInput.value;
        selectedInfo.style.display = 'none';
        selectedAlmaId = null;
        if (term.length < 2) {
            resultsContainer.style.display = 'none';
            return;
        }
        try {
            const res = await fetch(`api/search_almas_for_taller.php?term=${encodeURIComponent(term)}`);
            const result = await res.json();
            resultsContainer.innerHTML = '';
            if (result.status === 'success' && result.data.length > 0) {
                result.data.forEach(user => {
                    const div = document.createElement('div');
                    div.className = 'autocomplete-item';
                    div.innerHTML = `<strong>${user.nombre_completo}</strong> <small>(C.I: ${user.cedula})</small>`;
                    div.onclick = () => {
                        searchInput.value = user.nombre_completo;
                        selectedName.textContent = `${user.nombre_completo} (C.I: ${user.cedula})`;
                        selectedAlmaId = user.alma_id;
                        resultsContainer.style.display = 'none';
                        selectedInfo.style.display = 'block';
                    };
                    resultsContainer.appendChild(div);
                });
                resultsContainer.style.display = 'block';
            } else {
                resultsContainer.style.display = 'none';
            }
        } catch (err) { console.error(err); resultsContainer.style.display = 'none'; }
    });

    confirmAddBtn.addEventListener('click', async () => {
        if (!selectedAlmaId) {
            showToast('Por favor, seleccione una persona de la lista.', 'error');
            return;
        }
        confirmAddBtn.disabled = true;
        confirmAddBtn.textContent = 'Añadiendo...';
        try {
            const res = await fetch('api/update_martes_flag.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({ alma_id: selectedAlmaId, value: 1 })
            });
            const result = await res.json();
            if (result.status === 'success') {
                showToast('Asistente añadido con éxito. La página se recargará.', 'exito');
                setTimeout(() => location.reload(), 1500);
            } else {
                showToast(result.message || 'Ocurrió un error.', 'error');
            }
        } catch (err) {
            showToast('Error de conexión.', 'error');
        } finally {
            confirmAddBtn.disabled = false;
            confirmAddBtn.textContent = 'Añadir a la Lista';
        }
    });

    // --- LÓGICA DE ELIMINACIÓN Y CONFIRMACIÓN ---
    let confirmCallback = null;
    function showConfirm(message, callback) {
        document.getElementById('confirmMessage').textContent = message;
        document.getElementById('confirmModal').classList.add('show');
        confirmCallback = callback;
    }
    function closeConfirmModal() {
        document.getElementById('confirmModal').classList.remove('show');
        confirmCallback = null;
    }
    document.getElementById('confirmActionBtn').onclick = function() {
        if (confirmCallback) confirmCallback();
        closeConfirmModal();
    };

    tableBody.addEventListener('click', e => {
        if (e.target.classList.contains('btn-remove')) {
            const row = e.target.closest('tr');
            const almaId = row.dataset.almaId;
            const nombre = row.cells[2].textContent;
            const apellido = row.cells[3].textContent;
            showConfirm(`¿Estás seguro de que quieres quitar a ${nombre} ${apellido} de la lista?`, () => {
                removeAttendee(almaId);
            });
        }
    });

    async function removeAttendee(almaId) {
        try {
            const res = await fetch('api/update_martes_flag.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({ alma_id: almaId, value: 0 })
            });
            const result = await res.json();
            if (result.status === 'success') {
                showToast('Asistente quitado con éxito. La página se recargará.', 'exito');
                setTimeout(() => location.reload(), 1500);
            } else {
                showToast(result.message || 'Ocurrió un error.', 'error');
            }
        } catch (err) {
            showToast('Error de conexión.', 'error');
        }
    }

    // --- INICIALIZACIÓN (Funciones copiadas de red.php) ---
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
                if (val) counts[val] = (counts[val] || 0) + 1;
            });
            let uniqueValues = Array.from(new Set(allData.map(item => item[column]))).filter(v => v).sort();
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
                    hiddenInput.value = option.dataset.value;
                    trigger.textContent = option.dataset.value || 'Todos';
                    trigger.classList.toggle('active', option.dataset.value !== '');
                    optionsContainer.classList.remove('show');
                    applyFilters();
                }
            });
        });
        document.addEventListener('click', () => document.querySelectorAll('.header-filter-options').forEach(el => el.classList.remove('show')));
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
            if (!isNaN(valA) && !isNaN(valB) && valA !== '' && valB !== '') return (parseFloat(valA) - parseFloat(valB)) * directionModifier;
            return valA.toString().toLocaleLowerCase().localeCompare(valB.toString().toLocaleLowerCase(), 'es', { numeric: true }) * directionModifier;
        });
        currentViewData = sortedData;
        rebuildTableBody(currentViewData);
    }
    
    function setupTableSorting() {
        table.querySelectorAll('thead th.sortable').forEach((header, colIndex) => {
            header.addEventListener('click', () => sortTableByColumn(colIndex));
        });
    }

    function updateMasterAddressCheckboxState() {
        const addressColumnIndices = [8, 9, 10, 11, 12, 13, 14, 15];
        const checkboxes = addressColumnIndices.map(index => document.querySelector(`.column-toggle-container input[data-column-index="${index}"]`)).filter(cb => cb);
        const master = document.getElementById('toggle-col-direccion-master');
        if (master && checkboxes.length > 0) {
            master.checked = checkboxes.every(cb => cb.checked);
        }
    }

    function setupColumnToggles() {
        const headers = table.querySelectorAll('thead th.sortable');
        const toggleContainer = document.querySelector('.column-toggle-container');
        if (!toggleContainer) return;
        toggleContainer.innerHTML = '';
        const wrapper = document.createElement('div');
        wrapper.classList.add('column-toggle-labels-wrapper');

        const addressColumnIndices = [9, 10, 12, 13, 14, 15]; // Estado, Municipio, Barrio/Urb, Av/Calle, Casa/Apto, Nro Casa (Excluye Domicilio y Sector)
        const addressColumnCheckboxes = [];

        headers.forEach((header, index) => {
            const headerText = header.textContent.trim();
            if (!headerText) return;
            const checkboxId = `toggle-col-${index}`;
            const checkbox = document.createElement('input');
            checkbox.type = 'checkbox'; checkbox.id = checkboxId; checkbox.checked = (window.getComputedStyle(header).display !== 'none'); checkbox.dataset.columnIndex = index;
            const label = document.createElement('label');
            label.htmlFor = checkboxId; label.appendChild(checkbox); label.appendChild(document.createTextNode(` ${headerText}`));
            
            if (addressColumnIndices.includes(index)) {
                label.style.display = 'none';
                addressColumnCheckboxes.push(checkbox);
            }

            wrapper.appendChild(label);

            checkbox.addEventListener('change', (e) => {
                const show = e.target.checked;
                const colIndex = e.target.dataset.columnIndex;
                table.querySelectorAll(`thead tr th:nth-child(${parseInt(colIndex) + 1})`).forEach(cell => cell.style.display = show ? '' : 'none');
                table.querySelectorAll(`tbody tr`).forEach(row => { if (row.children[colIndex]) row.children[colIndex].style.display = show ? '' : 'none'; });
                updateMasterAddressCheckboxState();
                saveUserPreferences();
            });
        });

        // Master Direction Toggle
        const masterAddressCheckboxId = 'toggle-col-direccion-master';
        const masterAddressCheckbox = document.createElement('input');
        masterAddressCheckbox.type = 'checkbox';
        masterAddressCheckbox.id = masterAddressCheckboxId;
        masterAddressCheckbox.checked = addressColumnCheckboxes.every(cb => cb.checked);
        masterAddressCheckbox.dataset.masterToggle = 'true';
        const masterAddressLabel = document.createElement('label');
        masterAddressLabel.htmlFor = masterAddressCheckboxId;
        masterAddressLabel.appendChild(masterAddressCheckbox);
        masterAddressLabel.appendChild(document.createTextNode(' DIRECCIÓN'));
        masterAddressLabel.classList.add('green-checkbox-label');

        masterAddressCheckbox.addEventListener('change', (e) => {
            const isChecked = e.target.checked;
            addressColumnCheckboxes.forEach(cb => {
                cb.checked = isChecked;
                const colIndex = cb.dataset.columnIndex;
                table.querySelectorAll(`thead tr th:nth-child(${parseInt(colIndex) + 1})`).forEach(cell => cell.style.display = isChecked ? '' : 'none');
                table.querySelectorAll(`tbody tr`).forEach(row => { if (row.children[colIndex]) row.children[colIndex].style.display = isChecked ? '' : 'none'; });
            });
            saveUserPreferences();
        });

        // Insert before the first grouped address column (index 9, Estado)
        wrapper.insertBefore(masterAddressLabel, wrapper.querySelector(`label[for="toggle-col-9"]`));

        toggleContainer.appendChild(wrapper);
        updateMasterAddressCheckboxState();
    }

    function setupMasterFilterToggle() {
        const masterBtn = document.getElementById('toggleColumnFiltersBtn');
        const toggleContainer = document.querySelector('.column-toggle-container');
        if (masterBtn && toggleContainer) {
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
                    filterRow.querySelectorAll('input').forEach(input => input.value = '');
                    applyFilters();
                }
            });
        }
    }

    // Llamadas iniciales
    setupFilterToggle();
    filterInputs.forEach(input => input.addEventListener('keyup', applyFilters));
    setupHeaderFilters();
    setupTableSorting();
    setupColumnToggles();
    setupMasterFilterToggle();
    applyFilters();
    loadUserPreferences();
});
</script>

<?php
require_once '../includes/footer.php';
if (isset($conn)) $conn->close();
?>