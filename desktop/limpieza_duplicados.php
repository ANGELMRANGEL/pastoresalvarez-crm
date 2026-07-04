<?php
require_once '../includes/auth_check.php';
require_once '../includes/db_connection.php';

$page_title = 'LIMPIEZA DE REGISTROS DUPLICADOS';

// --- Lógica para el enlace de "volver" ---
$back_link = 'dashboard.php';
if (isset($_GET['tab'])) {
    $back_link .= '?tab=' . urlencode($_GET['tab']);
}

// Los datos se cargarán vía AJAX
$almas_list = [];
$error_message = '';

require_once '../includes/sidebar.php';
?>
<link rel="stylesheet" href="../assets/css/tablas.css">
<style>
    /* Estilos CSS (sin cambios respecto a la versión anterior con el nuevo grupo de filtros) */
    .page-header {
        position: relative;
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 1rem;
    }
    .page-title-container {
        position: absolute;
        left: 50%;
        transform: translateX(-50%);
        text-align: center;
        width: 100%;
        z-index: 1;
    }
    .btn-back, .button-header {
        z-index: 2;
    }
    .button-header {
        display: flex;
        gap: 5px;
        align-items: center;
    }
    #btn-merge-header {
        background-color: #003764;
        color: var(--color-blanco);
        padding: 8px 15px;
        border: none;
        border-radius: 6px;
        font-size: 0.8em;
        font-weight: 600;
        transition: background-color 0.2s ease, transform 0.2s ease;
    }
    #btn-merge-header:hover {
        background-color: #0056b3;
    }
    #btn-merge-header:disabled {
        background-color: #6c757d;
        cursor: not-allowed;
    }
    .duplicate-filter-group { /* Nombre cambiado */
        display: flex;
        flex-wrap: wrap;
        gap: 15px;
        padding: 10px;
        border: 1px solid #ccc;
        border-radius: 5px;
        margin-bottom: 10px;
        background-color: #f9f9f9;
        justify-content: center;
    }
    .duplicate-filter-group label {
        cursor: pointer;
        display: flex;
        align-items: center;
    }
    .duplicate-filter-group input[type="checkbox"] { /* Tipo cambiado */
        margin-right: 5px;
    }
    .toast-container {
        position: fixed;
        bottom: 20px;
        right: 20px;
        z-index: 1002;
    }
    .toast {
        background-color: #333;
        color: white;
        padding: 10px 20px;
        border-radius: 4px;
        margin-top: 10px;
        opacity: 0;
        transition: opacity 0.5s, transform 0.5s;
        transform: translateY(100%);
    }
    .toast.show {
        opacity: 1;
        transform: translateY(0);
    }
    .toast.exito { background-color: #28a745; }
    .toast.error { background-color: #dc3545; }
    .modal-overlay {
        display: none;
        position: fixed;
        z-index: 1000;
        left: 0;
        top: 0;
        width: 100%;
        height: 100%;
        overflow: auto;
        background-color: rgba(0,0,0,0.5);
        justify-content: center;
        align-items: center;
    }
    .modal-overlay.show { display: flex; }
    .modal-content {
        background-color: #fefefe;
        margin: auto;
        padding: 20px;
        border: 1px solid #888;
        width: 80%;
        max-width: 400px;
        border-radius: 8px;
        text-align: center;
    }
    #fusionPreviewModal .modal-content {
        max-width: 800px;
        text-align: left;
    }
    .preview-table {
        width: 100%;
        border-collapse: collapse;
        margin-top: 15px;
        font-size: 0.9em;
    }
    .preview-table th, .preview-table td {
        border: 1px solid #ddd;
        padding: 8px;
        text-align: left;
        color: #495057;
    }
    .preview-table th {
        background-color: #f2f2f2;
        color: #495057;
    }
    #fusionPreviewContent {
        max-height: 60vh;
        overflow-y: auto;
        margin-bottom: 20px;
        padding: 10px;
        border: 1px solid #eee;
        border-radius: 5px;
    }
    .modal-buttons {
        display: flex;
        justify-content: space-evenly;
        margin-top: 20px;
    }
    .modal-buttons button {
        padding: 10px 20px;
        border-radius: 5px;
        border: none;
        cursor: pointer;
    }
    h4 { color: #495057; }
    .filter-row { display: none; }
    .filter-row.visible { display: table-row; }
    .column-toggle-labels-wrapper {
        display: flex;
        flex-wrap: wrap;
        gap: 10px 20px; /* Vertical gap, Horizontal gap */
        justify-content: center;
        padding: 10px;
        border: 1px solid #ccc;
        border-radius: 5px;
        margin-bottom: 10px;
        background-color: #f9f9f9;
    }
    .column-toggle-labels-wrapper label {
        cursor: pointer;
        display: flex;
        align-items: center;
    }
    .column-toggle-labels-wrapper input[type="checkbox"] {
        margin-right: 5px;
    }

</style>

<div id="full-page-loader" class="full-page-loader" style="display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(255, 255, 255, 0.8); z-index: 1001; justify-content: center; align-items: center;">
    <div class="loader-dots">
        <div class="loader-dot"></div>
        <div class="loader-dot"></div>
        <div class="loader-dot"></div>
    </div>
</div>

<div class="container container--compact">
    <div class="page-header">
        <a href="<?php echo $back_link; ?>" class="btn-back">⬅</a>
        <div class="page-title-container">
            <h1><?php echo $page_title; ?></h1>
            <p id="record-count" class="record-counter">Selecciona criterios para buscar duplicados.</p>
        </div>
        <div class="button-header">
            <button id="btn-merge-header" disabled>FUSIONAR (0)</button>
            <button id="toggleColumnFiltersBtn">🗂️️</button>
            <button id="toggleFilterBtn">🔍</button>
        </div>
    </div>

    <?php if (!empty($error_message)): ?>
        <div class="mensaje error" id="php-error-display">
            <p><strong>ERROR DE CARGA DE DATOS (PHP):</strong></p>
            <p><?php echo htmlspecialchars($error_message); ?></p>
        </div>
    <?php endif; ?>

    <div class="column-toggle-container" style="display: none;"> 
        <div class="duplicate-filter-group" id="duplicate-filters">
            <p style="width: 100%; text-align: center; margin-bottom: 10px;">Buscar registros duplicados por la combinación de:</p>
            <label>
                <input type="checkbox" name="duplicate-filter" class="duplicate-filter-checkbox" data-filter-value="cedula"> <span class="filter-label-text">🆔 Cédula</span>
            </label>
            <label>
                <input type="checkbox" name="duplicate-filter" class="duplicate-filter-checkbox" data-filter-value="nombre"> <span class="filter-label-text">👤 Primer Nombre</span>
            </label>
            <label>
                <input type="checkbox" name="duplicate-filter" class="duplicate-filter-checkbox" data-filter-value="apellido"> <span class="filter-label-text">👥 Primer Apellido</span>
            </label>
            <label>
                <input type="checkbox" name="duplicate-filter" class="duplicate-filter-checkbox" data-filter-value="telefono"> <span class="filter-label-text">📞 Teléfono</span>
            </label>
        </div>
    </div>

    <div class="table-container">
        <table class="excel-style" id="almas-table">
            <thead>
                <tr>
                    <th><input type="checkbox" id="select-all-checkbox"></th>
                    <?php
                    // MODIFICACIÓN 1: Añadir 'Hacedor'
                    $columns = ['alma_id', 'Cédula', 'Nombre', 'Apellido', 'Teléfono', 'Hacedor', 'Alcance', 'Acompañamiento', 'Formación'];
                    foreach ($columns as $col) {
                        $sortable_class = ($col !== 'Acción') ? 'sortable' : '';
                        echo "<th class='$sortable_class' data-column-name='$col'>".htmlspecialchars($col)."</th>";
                    }
                    ?>
                </tr>
                <tr class="filter-row"> <th></th> <?php
                    foreach ($columns as $col) {
                        echo "<th data-column-name='$col'><input type=\"text\" placeholder=\"Filtrar...\"></th>";
                    }
                    ?>
                </tr>
            </thead>
            <tbody>
                <tr><td colspan="<?php echo count($columns) + 1; ?>" style="text-align: center; padding: 20px;">Selecciona criterios de filtro para cargar datos.</td></tr>
            </tbody>
        </table>
    </div>
</div>

<div id="confirmationModal" class="modal-overlay">
    <div class="modal-content">
        <h3>Confirmar Acción</h3>
        <p id="modal-text">¿Está seguro de que desea realizar esta acción?</p>
        <div class="modal-buttons">
            <button id="cancelButton" class="btn-cancel">Cancelar</button>
            <button id="confirmButton">Confirmar</button>
        </div>
    </div>
</div>

<div id="fusionPreviewModal" class="modal-overlay">
    <div class="modal-content">
        <h3>Previsualización de Fusión</h3>
        <div id="fusionPreviewContent">
            </div>
        <div class="modal-buttons">
            <button id="cancelFusionPreviewButton" class="btn-cancel">Cancelar</button>
            <button id="confirmFusionPreviewButton" class="btn-merge">Confirmar Fusión</button>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    let allData = [];
    let currentViewData = [];

    const table = document.getElementById('almas-table');
    const tableBody = table.querySelector('tbody');
    const recordCountEl = document.getElementById('record-count');
    const filterRow = document.querySelector('#almas-table .filter-row');
    const filterInputs = document.querySelectorAll('#almas-table .filter-row input');
    const duplicateFilterCheckboxes = document.querySelectorAll('.duplicate-filter-checkbox');
    const selectAllCheckbox = document.getElementById('select-all-checkbox');
    const mergeHeaderButton = document.getElementById('btn-merge-header');
    const modal = document.getElementById('confirmationModal');
    const modalText = document.getElementById('modal-text');
    const confirmButton = document.getElementById('confirmButton');
    const cancelButton = document.getElementById('cancelButton');
    const fusionPreviewModal = document.getElementById('fusionPreviewModal');
    const fusionPreviewContent = document.getElementById('fusionPreviewContent');
    const confirmFusionPreviewButton = document.getElementById('confirmFusionPreviewButton');
    const cancelFusionPreviewButton = document.getElementById('cancelFusionPreviewButton');

    let currentAction = { type: null, ids: [] };
    let checkedState = {};

    // --- FUNCIONES DE UTILIDAD GENERAL ---
    function showLoader() { document.getElementById('full-page-loader').style.display = 'flex'; }
    function hideLoader() { document.getElementById('full-page-loader').style.display = 'none'; }
    function showToast(type, message) {
        let container = document.querySelector('.toast-container');
        if (!container) { container = document.createElement('div'); container.className = 'toast-container'; document.body.appendChild(container); }
        const toast = document.createElement('div');
        const toastType = type === 'success' ? 'exito' : type;
        toast.className = `toast ${toastType} show`;
        toast.textContent = message;
        container.appendChild(toast);
        setTimeout(() => { toast.classList.remove('show'); toast.addEventListener('transitionend', () => toast.remove()); }, 3000);
    }
    const getValueFromRecord = (record, field) => {
        if (!record) return '';
        const capitalizedKey = field.charAt(0).toUpperCase() + field.slice(1);
        return record[field] || record[capitalizedKey] || '';
    };

    // --- LÓGICA DE TABLA Y DIBUJO ---
    function updateRecordCount() {
        if (!recordCountEl) return;
        const totalRows = allData.length;
        const visibleRows = currentViewData.length;
        const hasActiveFilters = Array.from(duplicateFilterCheckboxes).some(cb => cb.checked);

        if (!hasActiveFilters) {
             recordCountEl.textContent = `Selecciona criterios para buscar duplicados.`;
        } else if (totalRows === 0) {
             recordCountEl.textContent = `No se encontraron duplicados para los criterios seleccionados.`;
        } else if (totalRows === visibleRows) {
            recordCountEl.textContent = `Mostrando ${totalRows} registros duplicados encontrados.`;
        } else {
            recordCountEl.textContent = `Mostrando ${visibleRows} de ${totalRows} registros duplicados encontrados.`;
        }
    }

    function updateMergeHeaderButton() {
        const selectedCount = Object.keys(checkedState).length;
        mergeHeaderButton.textContent = `FUSIONAR (${selectedCount})`;
        mergeHeaderButton.disabled = selectedCount < 2;

        const visibleCheckboxes = tableBody.querySelectorAll('.row-checkbox');
        const visibleSelectedCount = Array.from(visibleCheckboxes).filter(cb => cb.checked).length;

        if (visibleCheckboxes.length > 0) {
             if (visibleSelectedCount === 0) {
                 selectAllCheckbox.checked = false;
                 selectAllCheckbox.indeterminate = false;
             } else if (visibleSelectedCount === visibleCheckboxes.length) {
                 selectAllCheckbox.checked = true;
                 selectAllCheckbox.indeterminate = false;
             } else {
                 selectAllCheckbox.checked = false;
                 selectAllCheckbox.indeterminate = true;
             }
        } else {
             selectAllCheckbox.checked = false;
             selectAllCheckbox.indeterminate = false;
        }
    }

    function rebuildTableBody(dataToRender) {
        tableBody.innerHTML = '';
        const colCount = table.querySelector('thead tr:first-child').children.length;
        const hasActiveFilters = Array.from(duplicateFilterCheckboxes).some(cb => cb.checked);

        if (!hasActiveFilters) {
            tableBody.innerHTML = `<tr><td colspan="${colCount}" style="text-align: center; padding: 20px;">Selecciona criterios de filtro para cargar datos.</td></tr>`;
        } else if (dataToRender.length === 0) {
            tableBody.innerHTML = `<tr><td colspan="${colCount}" style="text-align: center; padding: 20px;">No se encontraron registros duplicados para los criterios seleccionados.</td></tr>`;
        } else {
            const rowsHtml = dataToRender.map(item => `
                <tr data-id="${item.alma_id}">
                    <td><input type="checkbox" class="row-checkbox" value="${item.alma_id}" ${checkedState[item.alma_id] ? 'checked' : ''}></td>
                    <td>${item.alma_id || ''}</td>
                    <td>${item['Cédula'] || ''}</td>
                    <td>${item['Nombre'] || ''}</td>
                    <td>${item['Apellido'] || ''}</td>
                    <td>${item['Teléfono'] || ''}</td>
                    <td>${item['Hacedor'] || ''}</td> <td>${item['Alcance'] || 'No'}</td>
                    <td>${item['Acompañamiento'] || 'No'}</td>
                    <td>${item['Formación'] || 'No'}</td>
                </tr>
            `).join('');
            tableBody.innerHTML = rowsHtml;
        }
        updateRecordCount();
        updateMergeHeaderButton();
    }

    // --- LÓGICA DE FILTROS Y SORTING ---
    function applyFilters() {
        const textFilters = Array.from(filterInputs).map((input) => ({
            text: input.value.toLowerCase().trim(),
            columnName: input.closest('th').dataset.columnName // Obtener columnName del th padre
        }));

        currentViewData = allData.filter(item => {
            return textFilters.every((filter) => {
                if (!filter.text || !filter.columnName) return true;
                const cellValue = (item[filter.columnName] || '').toString().toLowerCase().trim();
                return cellValue.includes(filter.text);
            });
        });
        rebuildTableBody(currentViewData);
    }

    const toggleColumn = (colIndex, show) => {
        // Asegurarse que el índice sea numérico
        const index = parseInt(colIndex);
        if (isNaN(index)) return;

        // +1 porque nth-child es 1-based
        const cellsToToggle = table.querySelectorAll(`thead tr th:nth-child(${index + 1}), tbody tr td:nth-child(${index + 1})`);
        cellsToToggle.forEach(cell => cell.style.display = show ? '' : 'none');

        // Toggle para la fila de filtros también
        const filterHeader = filterRow.querySelector(`th:nth-child(${index + 1})`);
        if(filterHeader) filterHeader.style.display = show ? '' : 'none';
    };

    function sortTableByColumn(header) {
        const columnName = header.dataset.columnName;
        if (!columnName) return;

        const newDirection = header.dataset.sortDirection === 'asc' ? 'desc' : 'asc';
        const directionModifier = newDirection === 'asc' ? 1 : -1;

        table.querySelectorAll('thead th.sortable').forEach(th => th.removeAttribute('data-sort-direction'));
        header.dataset.sortDirection = newDirection;

        currentViewData.sort((a, b) => {
            const valA = a[columnName] || '';
            const valB = b[columnName] || '';
            return valA.toString().localeCompare(valB.toString(), 'es', { numeric: true }) * directionModifier;
        });
        rebuildTableBody(currentViewData);
    }

    function setupTableSorting() {
        table.querySelectorAll('thead th.sortable').forEach((header) => {
            header.addEventListener('click', () => sortTableByColumn(header));
        });
    }

    // --- LÓGICA DE FILTROS DINÁMICA (AJAX) ---
    function fetchAndRenderData(filterArray) {
        if (!filterArray || filterArray.length === 0) {
            allData = [];
            currentViewData = [];
            checkedState = {};
            rebuildTableBody([]);
            hideLoader();
            return;
        }

        showLoader();
        const params = new URLSearchParams();
        filterArray.forEach(filter => params.append('filters[]', filter));

        fetch('../api/api_fetch_duplicates.php', { method: 'POST', body: params })
        .then(response => {
            if (!response.ok) {
                 return response.text().then(text => {
                    let errorMsg = `Error HTTP ${response.status}.`;
                    try { const errorData = JSON.parse(text); errorMsg += ` ${errorData.message || text.substring(0,100)}`; }
                    catch (e) { errorMsg += ` Respuesta no JSON: ${text.substring(0, 100)}`; }
                     throw new Error(errorMsg);
                 });
            }
            return response.json();
        })
        .then(data => {
            if (data.status === 'success') {
                allData = data.data;
                currentViewData = [...allData];
                filterInputs.forEach(input => input.value = '');
                checkedState = {};
                rebuildTableBody(currentViewData);
            } else {
                showToast('error', data.message || 'Error desconocido.');
                allData = []; currentViewData = []; checkedState = {}; rebuildTableBody([]);
            }
        })
        .catch(error => {
            showToast('error', 'Error al cargar datos: ' + error.message);
            allData = []; currentViewData = []; checkedState = {}; rebuildTableBody([]);
        })
        .finally(() => { hideLoader(); });
    }

    function setupDuplicateFilters() {
        duplicateFilterCheckboxes.forEach(checkbox => {
            checkbox.addEventListener('change', () => {
                const selectedFilters = Array.from(duplicateFilterCheckboxes)
                                           .filter(cb => cb.checked)
                                           .map(cb => cb.dataset.filterValue);
                // Resetear ordenamiento al cambiar filtros
                table.querySelectorAll('thead th.sortable').forEach(th => th.removeAttribute('data-sort-direction'));
                fetchAndRenderData(selectedFilters);
            });
        });
    }

    // --- LÓGICA DE MODALES Y ACCIONES ---
    function showConfirmationModal(type, ids) {
        currentAction = { type, ids };

        const hideModal = () => {
            modal.classList.remove('show');
            confirmButton.removeEventListener('click', confirmHandler);
            cancelButton.removeEventListener('click', cancelHandler);
            document.removeEventListener('keydown', handleEscapeKey);
            currentAction = { type: null, ids: [] };
        };
        const handleEscapeKey = (e) => { if (e.key === 'Escape') hideModal(); };

        const confirmHandler = () => {
            let apiUrl = '';
            let payload = {};
            const activeFilters = Array.from(duplicateFilterCheckboxes).filter(cb => cb.checked).map(cb => cb.dataset.filterValue);

            if (type === 'merge') {
                // CORREGIR la API a usar si tienes la versión -3
                apiUrl = '../api/api_limpieza_duplicados.php'; 
                payload = JSON.stringify({ alma_ids: ids.join(',') });
            } else { return; } // Salir si no es merge

            hideModal();
            showLoader();

            fetch(apiUrl, { method: 'POST', body: payload, headers: { 'Content-Type': 'application/json' } })
            .then(response => response.ok ? response.json() : response.text().then(text => { throw new Error(text); }))
            .then(data => showToast(data.status === 'success' ? 'success' : 'error', data.message || 'Error.'))
            .catch(error => showToast('error', `Error crítico: ${error.message.substring(0, 100)}`))
            .finally(() => {
                setTimeout(() => fetchAndRenderData(activeFilters), 1500); // Recargar datos con filtros actuales
            });
        };

        const cancelHandler = () => hideModal();

        if (type === 'merge') {
            const targetAlmaId = ids.sort((a, b) => parseInt(a) - parseInt(b))[0];
            modalText.innerHTML = `Va a iniciar el proceso de **FUSIÓN** para los IDs: ${ids.join(', ')}. El ID Maestro será **${targetAlmaId}**.<br><br>Confirme para procesar.`;
            confirmButton.textContent = 'Confirmar Fusión';
        } else { return; } // Solo merge por ahora

        modal.classList.add('show');
        confirmButton.addEventListener('click', confirmHandler);
        cancelButton.addEventListener('click', cancelHandler);
        document.addEventListener('keydown', handleEscapeKey);
    }

    function showFusionPreviewModal(previewData, selectedIds) {
        fusionPreviewContent.innerHTML = ''; // Limpiar contenido previo
        const targetAlmaId = previewData.target_alma_id;
        const consolidatedAlmaData = previewData.consolidated_alma_data;
        const sourceAlmaRecords = previewData.source_alma_records;
        const etapaPreviews = previewData.etapa_previews;
        const allIdsForHeader = selectedIds.map(id => parseInt(id)).sort((a, b) => a - b); // Asegurar que sean números y estén ordenados

        let html = `<h4>Alma Objetivo (ID: ${targetAlmaId})</h4>
            <p>Los datos se consolidarán en el ID **${targetAlmaId}**. Los siguientes registros (${allIdsForHeader.filter(id => id != targetAlmaId).join(', ')}) serán eliminados.</p>
            <table class="preview-table"><thead><tr><th>Campo</th>`;

        allIdsForHeader.forEach(id => html += `<th>ID ${id}</th>`);
        html += `<th>ID ${targetAlmaId} (Consolidado)</th></tr></thead><tbody>`;

        // MODIFICACIÓN 3: Añadir 'hacedor' a la lista de campos de previsualización
        const displayFields = ['cedula', 'nombre', 'apellido', 'telefono', 'hacedor', 'sexo', 'fecha_nacimiento', 'correo', 'nivel_de_estudio', 'profesion', 'oficio_emprendimiento', 'sede', 'red_pastoral', 'pais', 'estado', 'municipio', 'domicilio', 'sector', 'barrio_urb', 'av_calle', 'casa_apto', 'nro_casa_apto']; 

        for (const field of displayFields) {
            const consolidatedValue = getValueFromRecord(consolidatedAlmaData, field);
            html += `<tr><td><strong>${field.replace(/_/g, ' ')}</strong></td>`;

            allIdsForHeader.forEach(id => {
                // Buscar registro fuente por ID (convertido a string para coincidir con las claves del objeto)
                let record = sourceAlmaRecords[String(id)];
                // Si es el target ID y no se encontró como fuente, usar el consolidado como referencia original
                if (!record && id == targetAlmaId) {
                    record = consolidatedAlmaData;
                }
                const value = getValueFromRecord(record, field);
                 // Resaltar si el valor original es diferente del consolidado final (y no estaba vacío)
                html += `<td ${record && value && value !== consolidatedValue ? 'style="background-color: #ffeeba;"' : ''}>${value || ''}</td>`;
            });

            html += `<td><strong>${consolidatedValue || ''}</strong></td></tr>`;
        }
        html += `</tbody></table>`;

        // Previsualización de etapas
        for (const tableName in etapaPreviews) {
            const stages = etapaPreviews[tableName];
            if (stages.length > 0 && !stages[0]?.ERROR) {
                html += `<h4 style="margin-top: 20px;">Registros en ${tableName} (serán reasignados a ID: ${targetAlmaId})</h4>
                    <table class="preview-table"><thead><tr><th>Origen ID</th>`;
                const sampleStage = stages[0];
                const etapaColNames = Object.keys(sampleStage).filter(col => col !== 'id' && col !== 'alma_id' && col !== 'source_id');
                etapaColNames.forEach(col => html += `<th>${col.replace(/_/g, ' ')}</th>`);
                html += `</tr></thead><tbody>`;
                stages.forEach(stage => {
                    html += `<tr><td>${stage.source_id ?? '?'}</td>`;
                    etapaColNames.forEach(col => html += `<td>${stage[col] ?? ''}</td>`);
                    html += `</tr>`;
                });
                html += `</tbody></table>`;
            } else if (stages.length > 0 && stages[0]?.ERROR) {
                 html += `<h4 style="margin-top: 20px;">Error de etapa en ${tableName}</h4><p class="error">${stages[0].ERROR}</p>`;
            }
        }

        fusionPreviewContent.innerHTML = html;
        fusionPreviewModal.classList.add('show');

        // Manejadores de eventos específicos para esta modal
        const hideFusionPreviewModal = () => {
            fusionPreviewModal.classList.remove('show');
            confirmFusionPreviewButton.removeEventListener('click', confirmPreviewHandler);
            cancelFusionPreviewButton.removeEventListener('click', cancelPreviewHandler);
            document.removeEventListener('keydown', escapePreviewHandler);
        };
        const confirmPreviewHandler = () => { hideFusionPreviewModal(); showConfirmationModal('merge', allIdsForHeader.map(String)); }; // Pasar IDs como string
        const cancelPreviewHandler = () => { hideFusionPreviewModal(); };
        const escapePreviewHandler = (e) => { if (e.key === 'Escape') cancelPreviewHandler(); };

        // Añadir listeners (limpiando previos si acaso)
        confirmFusionPreviewButton.removeEventListener('click', confirmPreviewHandler);
        cancelFusionPreviewButton.removeEventListener('click', cancelPreviewHandler);
        document.removeEventListener('keydown', escapePreviewHandler);
        confirmFusionPreviewButton.addEventListener('click', confirmPreviewHandler);
        cancelFusionPreviewButton.addEventListener('click', cancelPreviewHandler);
        document.addEventListener('keydown', escapePreviewHandler);
    }

    // --- SETUP DE COMPONENTES Y LISTENERS ---
    function setupMasterFilterToggle() {
        const masterBtn = document.getElementById('toggleColumnFiltersBtn');
        const toggleContainer = document.querySelector('.column-toggle-container');
        if (masterBtn && toggleContainer) {
            // CORRECCIÓN 1: Asegurar el correcto toggle del contenedor
             masterBtn.addEventListener('click', () => {
                const isVisible = toggleContainer.style.display !== 'none';
                toggleContainer.style.display = isVisible ? 'none' : 'block'; 
                masterBtn.classList.toggle('active', !isVisible);
            });
        }
    }

    function setupFilterToggle() {
        const toggleBtn = document.getElementById('toggleFilterBtn');
         if (toggleBtn && filterRow) {
            toggleBtn.addEventListener('click', () => {
                const isVisible = filterRow.classList.toggle('visible');
                toggleBtn.classList.toggle('active', isVisible); 
                if (!isVisible) {
                    filterInputs.forEach(input => input.value = '');
                    applyFilters(); 
                }
            });
        }
    }

    function setupColumnToggles() {
        const headers = table.querySelectorAll('thead tr:first-child th');
        const toggleContainer = document.querySelector('.column-toggle-container');
        const duplicateFiltersGroup = document.getElementById('duplicate-filters'); 
        if (!toggleContainer || !duplicateFiltersGroup) return;

        // Crear contenedor para toggles si no existe
        let columnToggleWrapper = toggleContainer.querySelector('.column-toggle-labels-wrapper');
        if (!columnToggleWrapper) {
             columnToggleWrapper = document.createElement('div');
             columnToggleWrapper.className = 'column-toggle-labels-wrapper';
             // CORRECCIÓN 2: Insertar el wrapper de toggles de columna antes del grupo de filtros de duplicados
             toggleContainer.insertBefore(columnToggleWrapper, duplicateFiltersGroup);
        }
        columnToggleWrapper.innerHTML = ''; 

         headers.forEach((header) => {
            const headerText = header.textContent.trim();
            const colIndex = Array.from(header.parentNode.children).indexOf(header); 

            // Omitir checkbox principal y columnas sin texto
            if (colIndex === 0 || !headerText) return;

            const checkboxId = `toggle-col-${colIndex}`;
            const checkbox = document.createElement('input');
            checkbox.type = 'checkbox';
            checkbox.id = checkboxId;
            checkbox.checked = header.style.display !== 'none'; 
            checkbox.dataset.columnIndex = colIndex;

            const label = document.createElement('label');
            label.htmlFor = checkboxId;
            label.appendChild(checkbox);
            label.appendChild(document.createTextNode(` ${headerText}`));

            columnToggleWrapper.appendChild(label);

            checkbox.addEventListener('change', (e) => {
                toggleColumn(e.target.dataset.columnIndex, e.target.checked);
            });
        });
    }

    // --- SETUP DE EVENT LISTENERS PRINCIPALES ---
    tableBody.addEventListener('change', e => {
        if (e.target.classList.contains('row-checkbox')) {
            const id = e.target.value;
            if (e.target.checked) checkedState[id] = true;
            else delete checkedState[id];
            updateMergeHeaderButton();
        }
    });

    selectAllCheckbox.addEventListener('change', (event) => {
        tableBody.querySelectorAll('.row-checkbox').forEach(checkbox => {
            checkbox.checked = event.target.checked;
            const id = checkbox.value;
            if (event.target.checked) checkedState[id] = true;
            else delete checkedState[id];
        });
        updateMergeHeaderButton();
    });

    mergeHeaderButton.addEventListener('click', () => {
        const selectedIds = Object.keys(checkedState);
        if (selectedIds.length < 2) { showToast('error', 'Selecciona al menos dos registros.'); return; }

        showLoader();
        // Usar la API de previsualización que ya tienes: preview_fusion-2.php
        fetch('../api/preview_fusion.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ alma_ids: selectedIds }) })
        .then(response => response.ok ? response.json() : response.text().then(text => { throw new Error(`HTTP ${response.status}: ${text.substring(0, 150)}`); }))
        .then(data => { hideLoader(); if (data.status === 'success') showFusionPreviewModal(data.preview_data, selectedIds); else showToast('error', data.message); })
        .catch(error => { hideLoader(); showToast('error', `Error previsualización: ${error.message}`); });
    });

    filterInputs.forEach((input) => input.addEventListener('keyup', applyFilters));

    // --- FUNCIÓN INIT Y LLAMADA FINAL ---
    function init() {
        setupColumnToggles();
        setupMasterFilterToggle();
        setupFilterToggle();
        setupDuplicateFilters();
        setupTableSorting();
        updateRecordCount(); // Actualizar contador al inicio
        hideLoader(); // Asegurarse que esté oculto al inicio
    }

    init();
});
</script>

<?php
require_once '../includes/footer.php';
if (isset($conn)) $conn->close();
?>