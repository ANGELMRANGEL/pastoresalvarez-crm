<?php
require_once '../includes/auth_check.php';

// Roles permitidos
$allowed_roles = ['Admin', 'Pastor', 'Coordinador Toma de Datos', 'Coordinador de Alcance', 'Coordinador de Enlace'];
if (!isset($_SESSION['role']) || !in_array($_SESSION['role'], $allowed_roles)) {
    header("location: dashboard.php");
    exit;
}

ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once '../includes/db_connection.php';

$page_title = 'PASAR A ALCANCE';
$back_link = 'dashboard.php';
$error_message = '';
$all_data = [];
$dropdown_data = [];

try {
    // Obtener datos para los dropdowns
    $dropdown_data['hacedores_list'] = $conn->query("SELECT DISTINCT O.cedula as value, CONCAT(SUBSTRING_INDEX(A.nombre, ' ', 1), IF(LOCATE(' ', A.nombre) > 0, CONCAT(' ', SUBSTR(TRIM(SUBSTR(A.nombre, LOCATE(' ', A.nombre) + 1)), 1, 1)), ''), ' ', IF(LENGTH(SUBSTRING_INDEX(A.apellido, ' ', 1)) <= 3, SUBSTRING_INDEX(A.apellido, ' ', 2), SUBSTRING_INDEX(A.apellido, ' ', 1))) as text 
                                                     FROM OBREROS O 
                                                     JOIN ALMAS A ON O.cedula = A.cedula 
                                                     JOIN ETAPA_FORMACION EF ON A.alma_id = EF.alma_id
                                                     WHERE O.hacedor = 1 AND O.Activo = 1 ORDER BY text")->fetch_all(MYSQLI_ASSOC);
    $dropdown_data['rangos_edades'] = $conn->query("SELECT id as value, rango as text FROM RANGO_EDAD ORDER BY id")->fetch_all(MYSQLI_ASSOC);
    $dropdown_data['sexo_posibles'] = [['value' => 'M', 'text' => 'M'], ['value' => 'F', 'text' => 'F']];
    $dropdown_data['vias_llegada'] = $conn->query("SELECT id as value, nombre as text FROM VIA_LLEGADA_ALCANCE ORDER BY nombre")->fetch_all(MYSQLI_ASSOC);
    $dropdown_data['pasa_alcance_opts'] = [
        ['value' => '0', 'text' => 'Aún no'],
        ['value' => '1', 'text' => 'Sí'],
        ['value' => '2', 'text' => 'No pasa']
    ];

    // Consulta principal
    $sql = "SELECT id, DATE_FORMAT(fecha_guardia, '%d/%m/%y') as fecha_guardia, red_guardia, captador, cedula, nombre, apellido, sexo, edad, telefono, via_de_llegada, sector, barrio_urb, av_calle, casa_apto, nombre_invito, telefono_invito, peticion_oracion, red_pastoral, pasa_alcance, rango_edad_id, hacedor_cedula FROM TOMADEDATOS WHERE (pasa_alcance = 0 OR pasa_alcance IS NULL) AND pasa_alcance != 2";
    $stmt = $conn->prepare($sql);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $all_data[] = $row;
    }
    $stmt->close();

} catch (Exception $e) {
    $error_message = "Error al cargar los datos: " . $e->getMessage();
}

require_once '../includes/sidebar.php';
?>
<link rel="stylesheet" href="../assets/css/tablas.css">
<style>
    .page-header { position: relative; display: flex; justify-content: space-between; align-items: center; margin-bottom: 1rem; }
    .page-title-container { position: absolute; left: 50%; transform: translateX(-50%); text-align: center; width: 100%; z-index: 1; }
    .btn-back, .button-header { z-index: 2; }
    .button-header { display: flex; gap: 5px; }
    .container--compact { height: 95vh; display: flex; flex-direction: column; }
    .table-container { flex-grow: 1; overflow: auto; }
    .filter-row.visible { display: table-row; }
    .filter-row { display: none; }
    .cell-saved { background-color: #d4edda; }
    .cell-saving { background-color: #fff3cd; }
    .cell-error { background-color: #f8d7da; }
    .modal-overlay { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.6); justify-content: center; align-items: center; z-index: 1050; }
    .modal-overlay.show { display: flex; }
    .modal-content { background: #fff; padding: 25px; border-radius: 8px; box-shadow: 0 5px 15px rgba(0,0,0,0.3); text-align: center; max-width: 450px; }
    .modal-buttons { display: flex; justify-content: center; gap: 15px; margin-top: 20px; }
    .toast-container { position: fixed; top: 20px; right: 20px; z-index: 1055; }
    .toast { background: #333; color: #fff; padding: 15px; border-radius: 5px; margin-bottom: 10px; opacity: 0; transition: all 0.3s ease; transform: translateY(-20px); }
    .toast.show { opacity: 1; transform: translateY(0); }
    .toast.exito { background-color: #28a745; }
    .toast.error { background-color: #dc3545; }
    .btn-action-container { display: flex; justify-content: flex-end; align-items: center; padding: 10px; background-color: #f8f9fa; border-radius: 6px; border: 1px solid #e9ecef; margin-bottom: 10px; }
    .row-saving { background-color: #fff3cd; }
    .row-saved { background-color: #d4edda; }
    .row-error { background-color: #f8d7da; }

    /* Estilos de alcance.php para edición */
    .table-is-editing { /* Estilos para la tabla en modo edición */ }
    .cell-selected { background-color: #fff !important; border: 1px solid #007bff !important; }
    .cell-editing { background-color: #fff !important; border: 1px solid #007bff !important; padding: 0 !important; }
    .cell-editing:focus { outline: none; }

    .custom-dropdown-options {
        position: absolute;
        width: max-content;
        min-width: 100%;
        background-color: #d4e1ef;
        border: 1px solid #ced4da;
        box-shadow: 0 5px 15px rgba(0,0,0,0.1);
        z-index: 1001;
        max-height: 250px;
        overflow-y: auto;
        display: none;
    }
    .custom-dropdown-options.open { display: block; }
    .custom-dropdown-options--global { position: fixed; }
    .custom-dropdown-option { padding: 5px 12px; cursor: pointer; transition: background-color 0.3s ease; }
    .custom-dropdown-option:hover { background-color: #85b0e2; color: #0a2540; }
    .custom-dropdown-option.selected { background-color: #2665ae; color: #ffffff; }

    /* Mejoras estéticas para la tabla */
    table.excel-style {
        width: 100%;
        border-collapse: collapse;
        font-size: 0.75rem;
        background-color: #fff;
    }
    table.excel-style th {
        background-color: #f1f3f5;
        color: #495057;
        font-weight: 600;
        text-align: center;
        padding: 10px;
        border: 1px solid #dee2e6;
        white-space: nowrap;
        position: sticky;
        top: 0;
        z-index: 10;
    }
    table.excel-style td {
        white-space: nowrap;
        padding: 8px 10px;
        border: 1px solid #dee2e6;
        vertical-align: middle;
    }
    table.excel-style tbody tr:hover {
        background-color: #f8f9fa;
    }
    /* Alineación centrada para columnas específicas */
    table.excel-style td:nth-child(1), /* Checkbox */
    table.excel-style td:nth-child(2), /* Fecha */
    table.excel-style td:nth-child(3), /* Cédula */
    table.excel-style td:nth-child(6), /* Teléfono */
    table.excel-style td:nth-child(9), /* Sexo */
    table.excel-style td:nth-child(10), /* Rango Edad */
    table.excel-style td:nth-child(12) /* Select Pasar */ {
        text-align: center;
    }
</style>

<div class="container container--compact">
    <div class="page-header">
        <a href="<?php echo $back_link; ?>" class="btn-back">⬅</a>
        <div class="page-title-container">
            <h1><?php echo $page_title; ?></h1>
            <p id="record-count" class="record-counter"></p>
        </div>
        <button id="toggleFilterBtn" type="button" class="btn">🔍 Filtrar</button>
    </div>

    <?php if ($error_message): ?><div class="mensaje error"><?php echo htmlspecialchars($error_message); ?></div><?php endif; ?>

    <div class="btn-action-container">
        <button id="update-button" class="btn btn-primary" disabled>Actualizar Seleccionados ⮕</button>
    </div>

    <div class="table-container">
        <table class="excel-style" id="pasar-alcance-table">
            <thead>
                <tr>
                    <th><input type="checkbox" id="select-all-checkbox"></th>
                    <th class="sortable" data-column-name="fecha_guardia">ULTIMO ESTATUS</th>
                    <th class="sortable" data-column-name="cedula">CÉDULA</th>
                    <th class="sortable" data-column-name="nombre">NOMBRE</th>
                    <th class="sortable" data-column-name="apellido">APELLIDO</th>
                    <th class="sortable" data-column-name="telefono">TELÉFONO</th>
                    <th class="sortable" data-column-name="sector">DOMICILIO</th>
                    <th class="sortable" data-column-name="via_de_llegada">VÍA DE LLEGADA</th>
                    <th class="sortable" data-column-name="sexo">SEXO</th>
                    <th class="sortable" data-column-name="rango_edad_id">RANGO DE EDAD</th>
                    <th class="sortable" data-column-name="hacedor_cedula">ASIGNAR HACEDOR</th>
                    <th class="sortable" data-column-name="pasa_alcance">PASAR A ALCANCE</th>
                </tr>
                <tr class="filter-row">
                    <th></th>
                    <th><input type="text" placeholder="Filtrar..." data-column-name="fecha_guardia"></th>
                    <th><input type="text" placeholder="Filtrar..." data-column-name="cedula"></th>
                    <th><input type="text" placeholder="Filtrar..." data-column-name="nombre"></th>
                    <th><input type="text" placeholder="Filtrar..." data-column-name="apellido"></th>
                    <th><input type="text" placeholder="Filtrar..." data-column-name="telefono"></th>
                    <th><input type="text" placeholder="Filtrar..." data-column-name="sector"></th>
                    <th><input type="text" placeholder="Filtrar..." data-column-name="via_de_llegada"></th>
                    <th><input type="text" placeholder="Filtrar..." data-column-name="sexo"></th>
                    <th><input type="text" placeholder="Filtrar..." data-column-name="rango_edad_id"></th>
                    <th><input type="text" placeholder="Filtrar..." data-column-name="hacedor_cedula"></th>
                    <th><input type="text" placeholder="Filtrar..." data-column-name="pasa_alcance"></th>
                </tr>
            </thead>
            <tbody id="table-body">
            </tbody>
        </table>
    </div>
</div>

<div id="confirmationModal" class="modal-overlay">
    <div class="modal-content">
        <h3 id="confirmationModalTitle"></h3>
        <p id="confirmationModalText"></p>
        <div class="modal-buttons">
            <button id="cancelBtn" class="btn-cancel">Cancelar</button>
            <button id="confirmBtn"></button>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const allData = <?php echo json_encode($all_data); ?>;
    const dropdownOptions = <?php echo json_encode($dropdown_data); ?>;
    
    const rangosMap = Object.fromEntries(dropdownOptions.rangos_edades.map(r => [r.value, r.text]));
    const viasMap = Object.fromEntries(dropdownOptions.vias_llegada.map(v => [v.value, v.text]));
    const hacedoresMap = Object.fromEntries(dropdownOptions.hacedores_list.map(h => [h.value, h.text]));
    const hacedoresList = dropdownOptions.hacedores_list;

    let currentViewData = [...allData];
    let activeCell = null;
    let selectedCell = null;

    const table = document.getElementById('pasar-alcance-table');
    const tableBody = document.getElementById('table-body');
    const recordCountEl = document.getElementById('record-count');
    const filterInputs = document.querySelectorAll('#pasar-alcance-table .filter-row input');
    const updateButton = document.getElementById('update-button');
    const selectAllCheckbox = document.getElementById('select-all-checkbox');
    const modal = document.getElementById('confirmationModal');
    const confirmBtn = document.getElementById('confirmBtn');
    const cancelBtn = document.getElementById('cancelBtn');
    const toggleColumnFiltersBtn = document.getElementById('toggleColumnFiltersBtn');

    function updateRecordCount() {
        recordCountEl.textContent = `Mostrando ${currentViewData.length} de ${allData.length} registros.`;
    }

    function rebuildTableBody(data) {
        tableBody.innerHTML = '';
        if (data.length === 0) {
            tableBody.innerHTML = `<tr><td colspan="12" style="text-align: center;">No hay registros.</td></tr>`;
            updateRecordCount();
            return;
        }

        data.forEach(item => {
            const row = document.createElement('tr');
            row.dataset.id = item.id;
            
            const viaText = viasMap[item.via_de_llegada] || item.via_de_llegada || '';
            const rangoText = rangosMap[item.rango_edad_id] || '';
            let hacedorText = hacedoresMap[item.hacedor_cedula] || ''; // CORREGIDO: let en lugar de const

            if (!hacedorText) {
                hacedorText = `<span style="color: #dc3545;">Por asignar</span>`;
            }
            
            const pasaAlcanceSelect = document.createElement('select');
            pasaAlcanceSelect.className = 'pasa-alcance-select';
            dropdownOptions.pasa_alcance_opts.forEach(opt => {
                const option = document.createElement('option');
                option.value = opt.value;
                option.textContent = opt.text;
                if (opt.value == (item.pasa_alcance || '0')) {
                    option.selected = true;
                }
                pasaAlcanceSelect.appendChild(option);
            });

            row.innerHTML = `
                <td><input type="checkbox" class="row-selector"></td>
                <td data-editable="false" data-column="fecha_guardia">${item.fecha_guardia || ''}</td>
                <td data-editable="true" data-column="cedula" data-value="${item.cedula || ''}">${item.cedula || ''}</td>
                <td data-editable="true" data-column="nombre" data-value="${item.nombre || ''}">${item.nombre || ''}</td>
                <td data-editable="true" data-column="apellido" data-value="${item.apellido || ''}">${item.apellido || ''}</td>
                <td data-editable="true" data-column="telefono" data-value="${item.telefono || ''}">${item.telefono || ''}</td>
                <td data-editable="true" data-column="sector" data-value="${item.sector || ''}">${item.sector || ''}</td>
                <td data-editable="true" data-column="via_de_llegada" data-type="select" data-options-type="vias_llegada" data-value="${item.via_de_llegada || ''}">${viaText}</td>
                <td data-editable="true" data-column="sexo" data-type="select" data-options-type="sexo_posibles" data-value="${item.sexo || ''}">${item.sexo || ''}</td>
                <td data-editable="true" data-column="rango_edad_id" data-type="select" data-options-type="rangos_edades" data-value="${item.rango_edad_id || ''}">${rangoText}</td>
                <td data-editable="true" data-column="hacedor_cedula" data-type="select" data-options-type="hacedores_list" data-value="${item.hacedor_cedula || ''}">${hacedorText}</td>
                <td></td>
            `;
            // Insertar el select en la última celda (índice 11 ahora por la fecha)
            row.cells[11].appendChild(pasaAlcanceSelect);
            tableBody.appendChild(row);
        });
        updateRecordCount();
        updateButtonState();
        
        // Re-aplicar visibilidad de columnas
        const columnToggles = document.querySelectorAll('.column-toggle-container input[data-column-index]');
        columnToggles.forEach(checkbox => {
            if (!checkbox.checked) {
                const colIndex = checkbox.dataset.columnIndex;
                toggleColumn(colIndex, false);
            }
        });
    }

    function applyFilters() {
        const filters = Array.from(filterInputs).map(input => ({ text: input.value.toLowerCase().trim(), columnName: input.dataset.columnName }));
        currentViewData = allData.filter(item => {
            return filters.every(filter => {
                if (!filter.text) return true;
                let cellValue = String(item[filter.columnName] || '').toLowerCase();
                if (filter.columnName === 'via_de_llegada') cellValue = String(viasMap[item.via_de_llegada] || '').toLowerCase();
                else if (filter.columnName === 'rango_edad_id') cellValue = String(rangosMap[item.rango_edad_id] || '').toLowerCase();
                else if (filter.columnName === 'hacedor_cedula') cellValue = String(hacedoresMap[item.hacedor_cedula] || '').toLowerCase();
                return cellValue.includes(filter.text);
            });
        });
        rebuildTableBody(currentViewData);
    }

    table.addEventListener('click', (e) => {
        if (activeCell) return;
        if (e.target.matches('input[type="checkbox"], select')) {
             updateButtonState();
             return;
        }
        const clickedCell = e.target.closest('td[data-editable="true"]');
        if (clickedCell) {
            if (clickedCell === selectedCell) {
                makeCellEditable(clickedCell);
            } else {
                if (selectedCell) selectedCell.classList.remove('cell-selected');
                selectedCell = clickedCell;
                selectedCell.classList.add('cell-selected');
            }
        }
    });

    document.addEventListener('click', (e) => {
        if (activeCell || modal.style.display === 'flex') return;
        if (!table.contains(e.target) && selectedCell) {
            selectedCell.classList.remove('cell-selected');
            selectedCell = null;
        }
    });

    function makeCellEditable(cell) {
        if (activeCell) return;
        activeCell = cell;
        selectedCell = null;
        cell.classList.remove('cell-selected');
        table.classList.add('table-is-editing');
        cell.classList.add('cell-editing');
        const originalValue = cell.dataset.value || cell.textContent.trim();
        const originalText = cell.textContent.trim();
        cell.dataset.originalValue = originalValue;
        cell.dataset.originalText = originalText;

        const handleEditEnd = (newValue) => {
            if (newValue !== originalValue) {
                showCellConfirmation(cell, newValue, originalValue);
            } else {
                revertCellToText(cell, originalText);
            }
        };

        if (cell.dataset.type === 'select') {
            let handled = false;
            const onValueSelect = (newValue) => {
                if (handled) return;
                handled = true;
                const dropdownInBody = document.querySelector('.custom-dropdown-options--global');
                if (dropdownInBody) document.body.removeChild(dropdownInBody);
                handleEditEnd(newValue);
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
                if (e.key === 'Enter') { e.preventDefault(); cell.removeEventListener('blur', onBlur); handleEditEnd(cell.textContent.trim()); }
                else if (e.key === 'Escape') { cell.removeEventListener('blur', onBlur); revertCellToText(cell, originalText); }
            });
        }
    }

    function createGlobalDropdown(cell, selectedValue, onValueSelect) {
        const optionsType = cell.dataset.optionsType;
        const options = dropdownOptions[optionsType] || [];

        const optionsPanel = document.createElement('div');
        optionsPanel.className = 'custom-dropdown-options custom-dropdown-options--global open';

        options.forEach(opt => {
            const optionEl = document.createElement('div');
            optionEl.className = 'custom-dropdown-option';
            optionEl.textContent = opt.text;
            optionEl.dataset.value = opt.value;
            if (opt.value == selectedValue) optionEl.classList.add('selected');
            optionsPanel.appendChild(optionEl);
        });

        document.body.appendChild(optionsPanel);
        const cellRect = cell.getBoundingClientRect();
        optionsPanel.style.top = `${cellRect.bottom}px`;
        optionsPanel.style.left = `${cellRect.left}px`;
        optionsPanel.style.minWidth = `${cellRect.width}px`;

        const closeDropdown = () => { document.removeEventListener('click', clickOutsideHandler, true); document.removeEventListener('keydown', escapeHandler); onValueSelect(selectedValue); };
        const clickOutsideHandler = (e) => { if (!optionsPanel.contains(e.target) && e.target !== cell) closeDropdown(); };
        const escapeHandler = (e) => { if (e.key === 'Escape') closeDropdown(); };

        optionsPanel.addEventListener('click', (e) => {
            e.stopPropagation();
            if (e.target.classList.contains('custom-dropdown-option')) {
                document.removeEventListener('click', clickOutsideHandler, true);
                document.removeEventListener('keydown', escapeHandler);
                onValueSelect(e.target.dataset.value);
            }
        });

        setTimeout(() => { document.addEventListener('click', clickOutsideHandler, true); document.addEventListener('keydown', escapeHandler); }, 0);
    }

    function showCellConfirmation(cell, newValue, originalValue) {
        showBulkConfirmation('Confirmar Cambio', '¿Deseas guardar los cambios?', 'Guardar').then(confirmed => {
            if (confirmed) {
                saveCellData(cell, newValue);
                let newText = newValue;
                if (cell.dataset.type === 'select') {
                    const optionsType = cell.dataset.optionsType;
                    const option = dropdownOptions[optionsType].find(o => o.value == newValue);
                    newText = option ? option.text : newValue;
                }
                revertCellToText(cell, newText);
            } else {
                revertCellToText(cell, cell.dataset.originalText);
            }
        });
    }

    // --- FUNCIONES DE ORDENAMIENTO Y VISIBILIDAD FALTANTES ---
    function revertCellToText(cell, text) {
        table.classList.remove('table-is-editing');
        cell.removeAttribute('contenteditable');
        cell.classList.remove('cell-editing');
        cell.innerHTML = text;
        activeCell = null;
        selectedCell = cell;
        if (selectedCell) selectedCell.classList.add('cell-selected');
    }

    async function saveCellData(cell, newValue) {
        const id = cell.parentElement.dataset.id;
        const columnName = cell.dataset.column;
        cell.classList.add('cell-saving');
        try {
            const formData = new FormData();
            formData.append('id', id);
            formData.append('column', columnName);
            formData.append('value', newValue);
            
            const response = await fetch('api/update_cell_pasar_alcance.php', { method: 'POST', body: formData });
            const result = await response.json();

            if (result.status === 'success') {
                showToast('exito', 'Campo actualizado.');
                cell.classList.add('cell-saved');
                const dataItem = allData.find(item => item.id == id);
                if (dataItem) dataItem[columnName] = newValue;
                cell.dataset.value = newValue;
            } else {
                showToast('error', `Error: ${result.message}`);
                cell.classList.add('cell-error');
            }
        } catch (e) {
            showToast('error', 'Error de red.');
            cell.classList.add('cell-error');
        } finally {
            cell.classList.remove('cell-saving');
            setTimeout(() => cell.classList.remove('cell-saved', 'cell-error'), 2000);
        }
    }

    function updateButtonState() {
        const selectedCount = document.querySelectorAll('.row-selector:checked').length;
        updateButton.disabled = selectedCount === 0;
    }

    selectAllCheckbox.addEventListener('change', (e) => {
        document.querySelectorAll('.row-selector').forEach(checkbox => { checkbox.checked = e.target.checked; });
        updateButtonState();
    });

    updateButton.addEventListener('click', () => {
        const selectedRows = Array.from(document.querySelectorAll('.row-selector:checked')).map(cb => cb.closest('tr'));
        if (selectedRows.length === 0) { showToast('info', 'No hay registros seleccionados.'); return; }

        const hasDeletions = selectedRows.some(r => r.querySelector('.pasa-alcance-select').value === '2');
        const hasTransfers = selectedRows.some(r => r.querySelector('.pasa-alcance-select').value === '1');

        let title = 'Confirmar Acción', text = '¿Estás seguro?', confirmText = 'Sí';
        if (hasTransfers && hasDeletions) { title = 'Confirmar Procesamiento'; text = 'Se procesarán transferencias y eliminaciones. ¿Continuar?'; confirmText = 'Sí, Procesar'; }
        else if (hasTransfers) { title = 'Confirmar Transferencia'; text = `¿Deseas transferir ${selectedRows.length} registro(s) a Alcance?`; confirmText = 'Sí, Transferir'; }
        else if (hasDeletions) { title = 'Confirmar Eliminación'; text = `¿Estás seguro de que deseas eliminar ${selectedRows.length} registro(s)?`; confirmText = 'Sí, Eliminar'; }
        else { showToast('info', 'Seleccione una acción (Sí o Eliminar) para los registros marcados.'); return; }
        
        showBulkConfirmation(title, text, confirmText).then(confirmed => { if (confirmed) processBulkUpdate(selectedRows); });
    });

    // --- NUEVO: Configuración de Ordenamiento ---
    function setupTableSorting() {
        const headers = table.querySelectorAll('thead th.sortable');
        headers.forEach((header, colIndex) => {
            header.addEventListener('click', () => {
                if (activeCell) return;
                sortTableByColumn(colIndex);
            });
        });
    }

    // --- NUEVO: Configuración de Toggle de Columnas ---
    function setupColumnToggles() {
        const headers = table.querySelectorAll('thead th.sortable');
        const toggleContainer = document.querySelector('.column-toggle-container');
        if (!toggleContainer) return;
        
        toggleContainer.innerHTML = '';
        const wrapper = document.createElement('div');
        wrapper.className = 'column-toggle-labels-wrapper';

        headers.forEach((header, index) => {
            const headerText = header.textContent.trim();
            if (!headerText) return;
            
            // +1 porque la primera columna es el checkbox
            const realIndex = index + 1; 

            const checkboxId = `toggle-col-${realIndex}`;
            const checkbox = document.createElement('input');
            checkbox.type = 'checkbox';
            checkbox.id = checkboxId;
            checkbox.checked = true;
            checkbox.dataset.columnIndex = realIndex;

            const label = document.createElement('label');
            label.htmlFor = checkboxId;
            label.appendChild(checkbox);
            label.appendChild(document.createTextNode(` ${headerText}`));
            
            wrapper.appendChild(label);

            checkbox.addEventListener('change', (e) => {
                toggleColumn(e.target.dataset.columnIndex, e.target.checked);
            });
        });
        toggleContainer.appendChild(wrapper);
    }

    function toggleColumn(colIndex, show) {
        // +1 en nth-child porque CSS cuenta desde 1
        const index = parseInt(colIndex) + 1;
        
        const headerCell = table.querySelector(`thead tr:first-child th:nth-child(${index})`);
        const filterCell = table.querySelector(`thead .filter-row th:nth-child(${index})`);
        
        if (headerCell) headerCell.style.display = show ? '' : 'none';
        if (filterCell) filterCell.style.display = show ? '' : 'none';
        
        table.querySelectorAll('tbody tr').forEach(row => {
            if (row.children[colIndex]) {
                row.children[colIndex].style.display = show ? '' : 'none';
            }
        });
    }

    function showBulkConfirmation(title, text, confirmButtonText) {
        return new Promise(resolve => {
            modal.querySelector('#confirmationModalTitle').textContent = title;
            modal.querySelector('#confirmationModalText').innerHTML = text;
            confirmBtn.textContent = confirmButtonText;
            modal.classList.add('show');
            confirmBtn.onclick = () => { modal.classList.remove('show'); resolve(true); };
            cancelBtn.onclick = () => { modal.classList.remove('show'); resolve(false); };
        });
    }

    async function processBulkUpdate(rows) {
        let successCount = 0, errorCount = 0;
        for (const row of rows) {
            const id = row.dataset.id;
            const pasa_alcance_value = row.querySelector('.pasa-alcance-select').value;
            if (pasa_alcance_value === '0') continue;

            row.classList.add('row-saving');
            try {
                const formData = new FormData();
                formData.append('id', id);
                formData.append('pasa_alcance_value', pasa_alcance_value);

                const dataItem = allData.find(item => item.id == id);
                if (pasa_alcance_value === '1' && dataItem) {
                    formData.append('hacedor_cedula', dataItem.hacedor_cedula);
                    formData.append('rango_edad_id', dataItem.rango_edad_id);
                }

                const response = await fetch('api/api_pasar_alcance.php', { method: 'POST', body: formData });
                const result = await response.json();

                if (result.status === 'success') { row.classList.remove('row-saving'); row.classList.add('row-saved'); successCount++; }
                else { row.classList.remove('row-saving'); row.classList.add('row-error'); errorCount++; }
            } catch (e) { row.classList.remove('row-saving'); row.classList.add('row-error'); errorCount++; }
        }

        if (errorCount > 0) showToast('error', `Error en ${errorCount} registro(s).`);
        if (successCount > 0) showToast('exito', `${successCount} registro(s) procesado(s) correctamente.`);
        if (successCount > 0) setTimeout(() => window.location.reload(), 1500);
    }
    
    function showToast(type, message) {
        let container = document.querySelector('.toast-container');
        if (!container) { container = document.createElement('div'); container.className = 'toast-container'; document.body.appendChild(container); }
        const toast = document.createElement('div');
        toast.className = `toast ${type} show`;
        toast.textContent = message;
        container.appendChild(toast);
        setTimeout(() => { toast.classList.remove('show'); toast.addEventListener('transitionend', () => toast.remove()); }, 3000);
    }

    document.getElementById('toggleFilterBtn').addEventListener('click', () => {
        const filterRow = document.querySelector('.filter-row');
        const isVisible = filterRow.classList.toggle('visible');
        if (!isVisible) { filterInputs.forEach(input => input.value = ''); applyFilters(); }
    });
    
    if (toggleColumnFiltersBtn) {
        toggleColumnFiltersBtn.addEventListener('click', () => {
            const container = document.querySelector('.column-toggle-container');
            if (container) {
                const isVisible = container.style.display !== 'none';
                container.style.display = isVisible ? 'none' : 'block';
                toggleColumnFiltersBtn.classList.toggle('active', !isVisible);
            }
        });
    }

    filterInputs.forEach(input => input.addEventListener('keyup', applyFilters));
    
    // Inicializar componentes faltantes
    setupTableSorting();
    setupColumnToggles();
    rebuildTableBody(currentViewData);
});
</script>
<?php
require_once '../includes/footer.php';
?>