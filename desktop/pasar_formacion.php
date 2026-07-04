<?php
require_once '../includes/auth_check.php';

// Roles permitidos para esta página
$allowed_roles = ['Admin', 'Coordinador Acompañamiento', 'Pastor'];
if (!isset($_SESSION['role']) || !in_array($_SESSION['role'], $allowed_roles)) {
    header("location: dashboard.php");
    exit;
}

ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once '../includes/db_connection.php';

$page_title = 'Pasar a Formación';
$mensaje = '';
$error = '';
$back_link = 'dashboard.php';

$etapa_acompanamiento_list = [];
$lideres_list = [];
$estatus_list = [];

try {
    // Obtener los líderes para el dropdown. Usamos los obreros con rol de líder.
    $stmt_obreros = $conn->prepare("SELECT O.cedula, CONCAT(SUBSTRING_INDEX(A.nombre, ' ', 1), IF(LOCATE(' ', A.nombre) > 0, CONCAT(' ', SUBSTR(TRIM(SUBSTR(A.nombre, LOCATE(' ', A.nombre) + 1)), 1, 1)), ''), ' ', IF(LENGTH(SUBSTRING_INDEX(A.apellido, ' ', 1)) <= 3, SUBSTRING_INDEX(A.apellido, ' ', 2), SUBSTRING_INDEX(A.apellido, ' ', 1))) AS nombre_completo 
                                    FROM OBREROS O JOIN ALMAS A ON O.cedula = A.cedula 
                                    WHERE O.mentor = 1 AND O.Activo = 1 ORDER BY nombre_completo");
    $stmt_obreros->execute();
    $result_obreros = $stmt_obreros->get_result();
    $lideres_list = $result_obreros->fetch_all(MYSQLI_ASSOC);
    $stmt_obreros->close();
    
    // Obtener la lista de estatus para el mapeo en JS
    $stmt_estatus = $conn->prepare("SELECT id, estatus FROM ESTATUS_DE_ACOMPANAMIENTO");
    $stmt_estatus->execute();
    $result_estatus = $stmt_estatus->get_result();
    while ($row = $result_estatus->fetch_assoc()) {
        $estatus_list[$row['id']] = $row['estatus'];
    }
    $stmt_estatus->close();

    // Consulta para obtener registros de ETAPA_ACOMPANAMIENTO sin pasar a Formación
    $sql_acompanamiento = "SELECT 
            ea.id,
            ea.alma_id,
            ea.fecha_ultimo_estatus_acompanamiento,
            a.nombre,
            a.apellido,
            ea.nombre_acompanante,
            ea.cedula_acompanante,
            ea.estatus_acompanamiento_id,
            vla.nombre AS via_de_llegada_acompanamiento_nombre, 
            ea.via_llegada_acompanamiento_id AS via_de_llegada_acompanamiento_id,
            ea.observaciones_acompanamiento
        FROM ETAPA_ACOMPANAMIENTO ea
        JOIN ALMAS a ON ea.alma_id = a.alma_id
        LEFT JOIN VIA_LLEGADA_ACOMPANAMIENTO vla ON ea.via_llegada_acompanamiento_id = vla.id
        LEFT JOIN ESTATUS_DE_ACOMPANAMIENTO esa ON ea.estatus_acompanamiento_id = esa.id
        LEFT JOIN ETAPA_FORMACION ef ON ea.alma_id = ef.alma_id
        WHERE (ea.pasa_formacion = 0 OR ea.pasa_formacion IS NULL)
        AND esa.estatus = 'Ganado'
        AND ef.alma_id IS NULL
        ORDER BY ea.fecha_ultimo_estatus_acompanamiento DESC";
    
    $stmt_acompanamiento = $conn->prepare($sql_acompanamiento);
    $stmt_acompanamiento->execute();
    $result_acompanamiento = $stmt_acompanamiento->get_result();
    while ($row = $result_acompanamiento->fetch_assoc()) {
        $etapa_acompanamiento_list[] = $row;
    }
    $stmt_acompanamiento->close();

} catch (Exception $e) {
    $error = "Error al cargar los datos: " . $e->getMessage();
}

require_once '../includes/sidebar.php';
?>
<style>
    /* Estilos generales de la tabla y filtros */
    .container--compact {
        margin: auto;
        padding: 0px 21px;
        width: 100%;
        box-sizing: border-box;
        height: 95vh;
        min-height: 85vh;
        display: flex;
        flex-direction: column;
    }
    .page-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 0rem;
        width: 99%;
    }
    .table-container {
        flex-grow: 1;
        overflow-x: auto;
        max-height: none;
        margin-top: 10px;
    }
    table.excel-style {
        width: 100%;
        table-layout: auto;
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
    .filter-row {
        display: none;
    }
    .filter-row.visible {
        display: table-row;
    }
    .btn-action-container {
        display: flex;
        justify-content: flex-end;
        align-items: center;
        padding: 10px;
        background-color: #f8f9fa;
        border-radius: 6px;
        border: 1px solid #e9ecef;
        margin-bottom: 10px;
    }
    .btn-action-container button {
        margin-left: 10px;
    }
    .cell-editable-select {
        border: 1px solid #ced4da;
        padding: 2px;
        border-radius: 4px;
    }
    .cell-edited { background-color: #ffc107; }
    .cell-saved { background-color: #d4edda; }
    .cell-saving { background-color: #fff3cd; }
    .cell-error { background-color: #f8d7da; }
    
    .modal-overlay {
        display: none;
        position: fixed;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        background-color: rgba(0, 0, 0, 0.5);
        justify-content: center;
        align-items: center;
        z-index: 1000;
    }

    .modal-overlay.show {
        display: flex;
    }

    .modal-content {
        background-color: #fff;
        padding: 30px;
        border-radius: 8px;
        box-shadow: 0 4px 15px rgba(0, 0, 0, 0.2);
        text-align: center;
        width: 90%;
        max-width: 400px;
        transform: translateY(-20px);
        opacity: 0;
        transition: opacity 0.3s ease, transform 0.3s ease;
    }

    .modal-overlay.show .modal-content {
        transform: translateY(0);
        opacity: 1;
    }

    .modal-content h3 {
        margin-top: 0;
        color: #333;
        font-size: 1.5em;
    }

    .modal-content p {
        margin-bottom: 20px;
        color: #555;
    }

    .modal-buttons {
        display: flex;
        justify-content: center;
        gap: 15px;
        margin-top: 20px;
    }

    .modal-buttons button {
        padding: 10px 20px;
        border: none;
        border-radius: 5px;
        cursor: pointer;
        font-size: 1em;
        transition: background-color 0.2s ease;
    }

    .modal-buttons button#confirmBtn {
        background-color: rgba(0, 185, 43, 1);
        color: white;
    }

    .modal-buttons button#confirmBtn:hover {
        background-color: #0056b3;
    }

    .modal-buttons button.btn-cancel {
        background-color: #d30000ff;
        color: white;
    }

    .modal-buttons button.btn-cancel:hover {
        background-color: #5a6268;
    }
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
        box-shadow: 0 2px 10px rgba(0,0,0,0.2);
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
    .content-area { padding: 0px; }
    
    table.excel-style thead th.sortable {
        cursor: pointer;
        position: relative;
        padding-right: 25px;
        background-color: #2665ae;
        color: #f8f9fa;
    }

    table.excel-style thead th.sortable:after {
        content: '';
        position: absolute;
        right: 8px;
        font-size: 10px;
        top: 50%;
        transform: translateY(-50%);
        opacity: 0.4;
    }

    .btn.active {
        background-color: #28a745;
        color: white;
    }
    
    .red-select .lider-select {
        color: #dc3545;
    }
    .red-select .lider-select option {
        color: black;
    }
    .red-select .lider-select option[value=""] {
        color: #dc3545;
    }

    /* --- Custom Dropdown (para celdas editables) --- */
    .custom-dropdown {
        position: relative;
        width: 100%;
        height: 100%;
        font-size: 1em;
    }

    .custom-dropdown-trigger {
        width: 100%;
        height: 100%;
        padding: 8px 10px;
        background-color: transparent;
        color: inherit;
        cursor: pointer;
        display: flex;
        align-items: center;
        justify-content: space-between;
        box-sizing: border-box;
    }

    .custom-dropdown-trigger::after {
        display: none;
    }

    .custom-dropdown-options {
        position: absolute;
        top: 100%;
        left: 0;
        width: max-content;
        min-width: 100%;
        background-color: #d4e1ef;
        border: 1px solid #ced4da;
        border-radius: 0px;
        box-shadow: 0 5px 15px rgba(0,0,0,0.1);
        z-index: 1001;
        max-height: 250px;
        overflow-y: auto;
        display: none;
    }

    .custom-dropdown-options.open {
        display: block;
    }

    .custom-dropdown-option {
        padding: 5px 12px;
        cursor: pointer;
        transition: background-color 0.3s ease;
    }

    .custom-dropdown-option:hover {
        background-color: #85b0e2;
        color: #0a2540;
    }

    .custom-dropdown-option.selected {
        background-color: #2665ae;
        color: #ffffff;
    }

    .table-is-editing {
        /* Add styles for when the table is in editing mode */
    }

    .cell-selected {
        background-color: #e0e0e0; /* Light grey background for selected cell */
        border: 1px solid #007bff; /* Blue border for selected cell */
    }

    .cell-editing {
        background-color: #fff; /* White background for editing cell */
        border: 1px solid #007bff; /* Blue border for editing cell */
        padding: 0; /* Remove padding to allow input to fill the cell */
    }

    .cell-editing input[type="text"] {
        width: 100%;
        height: 100%;
        border: none;
        padding: 8px 10px;
        box-sizing: border-box;
        font-size: 1em;
        background-color: transparent;
    }

    .cell-selected {
        background-color: #e0e0e0 !important;
        border: 1px solid #007bff !important;
    }

    /* Alineación específica */
    table.excel-style td:nth-child(1), /* Checkbox */
    table.excel-style td:nth-child(2), /* Fecha */
    table.excel-style td:nth-child(8) /* Select Pasar */ {
        text-align: center;
    }
    table.excel-style td:nth-child(6) { /* Observaciones */
        min-width: 360px;
        max-width: 360px;
        white-space: normal;
        word-wrap: break-word;
        text-align: left;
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

    <?php if ($error): ?><div class="mensaje error"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>

    <div class="btn-action-container">
        <button id="update-button" class="btn btn-primary" disabled>Actualizar Seleccionados ⮕</button>
    </div>

    <div class="table-container">
        <table class="excel-style" id="pasar-formacion-table">
            <thead>
                <tr>
                    <th style="width: 1%;"></th>
                    <th class="sortable" data-column-name="fecha_ultimo_estatus_acompanamiento" data-sort-direction="desc">ULTIMO ESTATUS</th>
                    <th class="sortable" data-column-name="nombre">NOMBRE</th>
                    <th class="sortable" data-column-name="apellido">APELLIDO</th>
                    <th class="sortable" data-column-name="nombre_acompanante">NOMBRE ACOMPAÑANTE</th>
                    <th class="sortable" data-column-name="observaciones_acompanamiento">OBSERVACIONES</th>
                    <th class="sortable" data-column-name="cedula_mentor">ASIGNAR MENTOR</th>
                    <th>PASAR A FORMACIÓN</th>
                    <th class="sortable" data-column-name="estatus_acompanamiento_id" style="display: none;">ESTATUS ACOMPAÑAMIENTO</th>
                    <th style="display: none;">VÍA DE LLEGADA</th>
                </tr>
                <tr class="filter-row">
                    <th></th>
                    <th><input type="text" placeholder="Filtrar..." data-column-name="fecha_ultimo_estatus_acompanamiento"></th>
                    <th><input type="text" placeholder="Filtrar..." data-column-name="nombre"></th>
                    <th><input type="text" placeholder="Filtrar..." data-column-name="apellido"></th>
                    <th><input type="text" placeholder="Filtrar..." data-column-name="nombre_acompanante"></th>
                    <th><input type="text" placeholder="Filtrar..." data-column-name="observaciones_acompanamiento"></th>
                    <th><input type="text" placeholder="Filtrar..." data-column-name="cedula_mentor"></th>
                    <th></th>
                    <th style="display: none;"><input type="text" placeholder="Filtrar..." data-column-name="estatus_acompanamiento_id"></th>
                    <th style="display: none;"></th>
                </tr>
            </thead>
            <tbody id="table-body">
                <?php if (empty($etapa_acompanamiento_list)): ?>
                    <tr><td colspan="10" style="text-align: center;">No hay registros para pasar a formación.</td></tr>
                <?php endif; ?>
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
    const allData = <?php echo json_encode($etapa_acompanamiento_list ?? []); ?>;
    const lideresList = <?php echo json_encode($lideres_list ?? []); ?>;
    const estatusMapping = <?php echo json_encode($estatus_list ?? []); ?>;
    const redirectUrl = '<?php echo $back_link; ?>';
    let currentViewData = [...allData];
    let sortState = {
        column: 'fecha_ultimo_estatus_acompanamiento',
        direction: 'desc'
    };
    let selectedCell = null;
    let editingCell = null;

    document.addEventListener('DOMContentLoaded', () => {
        const tableBody = document.getElementById('table-body');
        const recordCountEl = document.getElementById('record-count');
        const filterInputs = document.querySelectorAll('#pasar-formacion-table .filter-row input');
        const updateButton = document.getElementById('update-button');
        const modal = document.getElementById('confirmationModal');
        const confirmBtn = document.getElementById('confirmBtn');
        const cancelBtn = document.getElementById('cancelBtn');

        // Pre-procesar datos para asignar mentores por defecto si aplica
        allData.forEach(item => {
            const acompananteEsMentor = lideresList.find(lider => lider.cedula == item.cedula_acompanante);
            if (!item.cedula_mentor && acompananteEsMentor) {
                item.cedula_mentor = item.cedula_acompanante;
            }
        });

        tableBody.addEventListener('click', (event) => {
            const targetCell = event.target.closest('td');
            if (!targetCell || !targetCell.dataset.editable) return;

            if (editingCell && editingCell !== targetCell) {
                finishEditing(editingCell, true);
            }

            if (targetCell === selectedCell) {
                if (editingCell !== targetCell) {
                    enterEditingMode(targetCell);
                }
            } else {
                selectCell(targetCell);
            }
        });

        function selectCell(cell) {
            if (selectedCell) {
                selectedCell.classList.remove('cell-selected');
            }
            selectedCell = cell;
            selectedCell.classList.add('cell-selected');
        }

        function enterEditingMode(cell) {
            if (!cell || editingCell === cell) return;

            editingCell = cell;
            cell.classList.add('cell-editing');
            const id = cell.parentElement.dataset.id;
            const column = cell.dataset.column;
            const initialValue = cell.dataset.value || cell.textContent.trim();
            cell.dataset.originalValue = initialValue;

            let options = lideresList.map(l => ({ value: l.cedula, text: l.nombre_completo }));
            createGlobalDropdown(cell, options, initialValue, id, column);
        }

        function createGlobalDropdown(cell, options, selectedValue, id, column) {
            cell.innerHTML = '';
            // Mostrar valor actual o placeholder
            const currentOption = options.find(opt => opt.value == selectedValue);
            cell.textContent = currentOption ? currentOption.text : 'Seleccionar...';

            const optionsPanel = document.createElement('div');
            optionsPanel.className = 'custom-dropdown-options open';
            
            // Opción vacía
            const emptyEl = document.createElement('div');
            emptyEl.className = 'custom-dropdown-option';
            emptyEl.textContent = '(Vaciar selección)';
            emptyEl.dataset.value = '';
            optionsPanel.appendChild(emptyEl);

            options.forEach(optionData => {
                const optionEl = document.createElement('div');
                optionEl.className = 'custom-dropdown-option';
                optionEl.textContent = optionData.text;
                optionEl.dataset.value = optionData.value;
                if (optionData.value == selectedValue) optionEl.classList.add('selected');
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

            const closeAndSave = (newValue) => {
                const dataItem = allData.find(item => item.id == id);
                if (dataItem) {
                    dataItem[column] = newValue;
                }
                if (optionsPanel.parentNode) optionsPanel.parentNode.removeChild(optionsPanel);
                document.removeEventListener('click', clickOutsideHandler, true);
                finishEditing(cell, false, newValue);
            };

            optionsPanel.addEventListener('click', (e) => {
                if (e.target.classList.contains('custom-dropdown-option')) {
                    const newValue = e.target.dataset.value;
                    closeAndSave(newValue);
                }
            });

            const clickOutsideHandler = (e) => {
                if (!optionsPanel.contains(e.target) && e.target !== cell) {
                    if (optionsPanel.parentNode) optionsPanel.parentNode.removeChild(optionsPanel);
                    document.removeEventListener('click', clickOutsideHandler, true);
                    finishEditing(cell, false);
                }
            };
            setTimeout(() => document.addEventListener('click', clickOutsideHandler, true), 0);
        }

        function finishEditing(cell, save = false, forceNewValue = null) {
            if (!cell || !editingCell) return;

            const id = cell.parentElement.dataset.id;
            const column = cell.dataset.column;
            const originalValue = cell.dataset.originalValue;
            let newValue = originalValue;

            if (forceNewValue !== null) {
                newValue = forceNewValue;
            }

            const dataItem = allData.find(item => item.id == id);
            if (dataItem) dataItem[column] = newValue;

            let displayValue = '';
            const foundOption = lideresList.find(opt => opt.cedula == newValue);
            displayValue = foundOption ? foundOption.nombre_completo : 'Seleccionar...';

            cell.innerHTML = displayValue;
            cell.dataset.value = newValue;

            cell.classList.remove('cell-editing');
            editingCell = null;
        }

        function updateRecordCount() {
            if (!recordCountEl) return;
            const totalRows = allData.length;
            const visibleRows = currentViewData.length;
            recordCountEl.textContent = totalRows === visibleRows ? `Mostrando ${totalRows} registros.` : `Mostrando ${visibleRows} de ${totalRows} registros.`;
        }
        
        function formatDate(dateString) {
            if (!dateString) return '';
            const parts = dateString.split('-');
            if (parts.length === 3) {
                return `${parts[2]}/${parts[1]}/${parts[0].slice(-2)}`;
            }
            return dateString;
        }

        function rebuildTableBody(dataToRender) {
            tableBody.innerHTML = '';
            if (dataToRender.length === 0) {
                const colspan = document.querySelectorAll('#pasar-formacion-table thead th').length;
                tableBody.innerHTML = `<tr><td colspan="${colspan}" style="text-align: center; padding: 20px;">No se encontraron registros.</td></tr>`;
                updateButton.disabled = true;
                return;
            }

            dataToRender.forEach(item => {
                const row = document.createElement('tr');
                row.dataset.id = item.id;
                row.dataset.almaId = item.alma_id;
                row.dataset.pasaFormacion = item.pasa_formacion;
                row.dataset.viaDeLlegadaAcompanamientoId = item.via_de_llegada_acompanamiento_id;

                const estatusText = estatusMapping[item.estatus_acompanamiento_id] || 'Desconocido';
                let mentorText = '';
                
                // Si no hay mentor asignado (y no se asignó en pre-proceso), mostramos "Por asignar".
                if (!item.cedula_mentor) {
                    mentorText = `<span style="color: #dc3545;">Por asignar</span>`;
                }

                if (!mentorText) {
                    mentorText = (lideresList.find(l => l.cedula == item.cedula_mentor) || {}).nombre_completo || 'Seleccionar...';
                }

                row.innerHTML = `
                    <td><input type="checkbox" class="row-selector" data-id="${item.id}"></td>
                    <td>${formatDate(item.fecha_ultimo_estatus_acompanamiento)}</td>
                    <td>${item.nombre || ''}</td>
                    <td>${item.apellido || ''}</td>
                    <td>${item.nombre_acompanante || ''}</td>
                    <td>${item.observaciones_acompanamiento || ''}</td>
                    <td data-editable="true" data-column="cedula_mentor" data-value="${item.cedula_mentor}">${mentorText}</td>
                    <td>
                        <select class="pasa-formacion-select">
                            <option value="0" ${item.pasa_formacion != 1 && item.pasa_formacion != 2 ? 'selected' : ''}>Aún no</option>
                            <option value="1" ${item.pasa_formacion == 1 ? 'selected' : ''}>Sí</option>
                            <option value="2" ${item.pasa_formacion == 2 ? 'selected' : ''}>No pasa</option>
                        </select>
                    </td>
                    <td style="display: none;">${estatusText}</td>
                    <td style="display: none;">${item.via_de_llegada_acompanamiento_nombre || ''}</td>
                `;
                tableBody.appendChild(row);
            });

            updateButton.disabled = true;
            updateRecordCount();
            setupEventListenersForNewRows();
        }

        function setupEventListenersForNewRows() {
            const rowSelectors = document.querySelectorAll('.row-selector');
            rowSelectors.forEach(checkbox => {
                checkbox.addEventListener('change', () => {
                    const selectedCount = document.querySelectorAll('.row-selector:checked').length;
                    updateButton.disabled = selectedCount === 0;
                });
            });

            const selects = document.querySelectorAll('.pasa-formacion-select');
            selects.forEach(select => {
                select.addEventListener('change', (e) => {
                    const row = e.target.closest('tr');
                    const newValue = e.target.value;
                    row.dataset.pasaFormacion = newValue;
                    const checkbox = row.querySelector('.row-selector');
                    checkbox.checked = (newValue === '1' || newValue === '2');
                    const selectedCount = document.querySelectorAll('.row-selector:checked').length;
                    updateButton.disabled = selectedCount === 0;
                });
            });
        }

        updateButton.addEventListener('click', () => {
            const selectedRows = Array.from(document.querySelectorAll('.row-selector:checked')).map(checkbox => checkbox.closest('tr'));

            if (selectedRows.length > 0) {
                const hasDeletions = selectedRows.some(r => r.dataset.pasaFormacion === '2');
                const hasTransfers = selectedRows.some(r => r.dataset.pasaFormacion === '1');

                const modalTitle = modal.querySelector('#confirmationModalTitle');
                const modalText = modal.querySelector('#confirmationModalText');
                const confirmBtn = modal.querySelector('#confirmBtn');

            let title = 'Confirmar Acción', text = '¿Estás seguro?', confirmText = 'Sí';
                if (hasDeletions && !hasTransfers) {
                    modalTitle.textContent = 'Confirmar Eliminación';
                    modalText.textContent = '¿Estás seguro de que deseas eliminar los registros seleccionados?';
                    confirmBtn.textContent = 'Sí, Eliminar';
                title = 'Confirmar Eliminación';
                text = '¿Estás seguro de que deseas eliminar los registros seleccionados?';
                confirmText = 'Sí, Eliminar';
                } else if (hasTransfers && !hasDeletions) {
                    modalTitle.textContent = 'Confirmar Transferencia';
                    modalText.textContent = '¿Deseas transferir los registros seleccionados a Formación?';
                    confirmBtn.textContent = 'Sí, Transferir';
                title = 'Confirmar Transferencia';
                text = '¿Deseas transferir los registros seleccionados a Formación?';
                confirmText = 'Sí, Transferir';
                } else if (hasTransfers && hasDeletions) {
                    modalTitle.textContent = 'Confirmar Procesamiento';
                    modalText.textContent = 'Se procesarán transferencias y eliminaciones. ¿Continuar?';
                    confirmBtn.textContent = 'Sí, Procesar';
                title = 'Confirmar Procesamiento';
                text = 'Se procesarán transferencias y eliminaciones. ¿Continuar?';
                confirmText = 'Sí, Procesar';
                } else {
                    showToast('info', 'Seleccione una acción (Sí o Eliminar) para los registros.');
                    return;
                }
                modal.classList.add('show');
            
            showBulkConfirmation(title, text, confirmText).then(confirmed => {
                if (confirmed) {
                    const rowsToProcess = Array.from(document.querySelectorAll('.row-selector:checked')).map(checkbox => {
                        const row = checkbox.closest('tr');
                        const dataItem = allData.find(item => item.id == row.dataset.id);
                        return {
                            id: row.dataset.id,
                            alma_id: row.dataset.almaId,
                            cedula_mentor: dataItem ? dataItem.cedula_mentor : '',
                            pasa_formacion_value: row.dataset.pasaFormacion
                        };
                    });
                    executeTransfer(rowsToProcess);
                }
            });
            } else {
                showToast('info', 'No hay registros seleccionados.');
            }
        });

        confirmBtn.addEventListener('click', () => {
            modal.classList.remove('show');
            const rowsToProcess = Array.from(document.querySelectorAll('.row-selector:checked')).map(checkbox => {
                const row = checkbox.closest('tr');
                const dataItem = allData.find(item => item.id == row.dataset.id);
                return {
                    id: row.dataset.id,
                    alma_id: row.dataset.almaId,
                    cedula_mentor: dataItem ? dataItem.cedula_mentor : '',
                    pasa_formacion_value: row.dataset.pasaFormacion
                };
            });
            executeTransfer(rowsToProcess);
        });

        cancelBtn.addEventListener('click', () => {
            modal.classList.remove('show');
        });

        async function executeTransfer(rowsToProcess) {
            let successCount = 0;
            let errorCount = 0;
            let errorMessages = [];

            for (const rowData of rowsToProcess) {
                const rowElement = document.querySelector(`tr[data-id="${rowData.id}"]`);
                rowElement.classList.add('row-saving');

                try {
                    const formData = new FormData();
                    formData.append('id', rowData.id);
                    formData.append('alma_id', rowData.alma_id);
                    formData.append('cedula_mentor', rowData.cedula_mentor);
                    formData.append('pasa_formacion_value', rowData.pasa_formacion_value);

                    const response = await fetch('api/api_pasar_formacion.php', {
                        method: 'POST',
                        body: formData,
                    });
                    const result = await response.json();

                    if (result.status === 'success') {
                        rowElement.classList.remove('row-saving');
                        rowElement.classList.add('row-saved');
                        successCount++;
                    } else {
                        rowElement.classList.remove('row-saving');
                        rowElement.classList.add('row-error');
                        errorCount++;
                        errorMessages.push(result.message);
                        console.error(`Error al procesar ${rowData.id}:`, result.message);
                    }
                } catch (e) {
                    rowElement.classList.remove('row-saving');
                    rowElement.classList.add('row-error');
                    errorCount++;
                    const errorMessage = 'Error de conexión al procesar el registro.';
                    errorMessages.push(errorMessage);
                    console.error(`Error de red al procesar ${rowData.id}:`, e);
                }
            }

            if (errorCount > 0) {
                if (errorCount === 1) {
                    showToast('error', errorMessages[0]);
                } else {
                    showToast('error', `Ocurrieron ${errorCount} errores. Revisa la consola para más detalles.`);
                }
            }
            if (successCount > 0) {
                showToast('exito', `${successCount} registro(s) procesado(s) correctamente.`);
            }

            if (successCount > 0 && errorCount === 0) {
                setTimeout(() => window.location.reload(), 1500);
            }
        }

        function showToast(type, message) {
            let container = document.getElementById('toast-container');
            if (!container) {
                container = document.createElement('div');
                container.id = 'toast-container';
                container.className = 'toast-container';
                document.body.appendChild(container);
            }

            const toast = document.createElement('div');
            toast.className = `toast ${type}`;
            toast.textContent = message;
            container.appendChild(toast);
            
            setTimeout(() => toast.classList.add('show'), 100);
            setTimeout(() => {
                toast.classList.remove('show');
                toast.addEventListener('transitionend', () => toast.remove());
            }, 5000);
        }

        function applyFilters() {
            const filters = Array.from(filterInputs).map(input => ({
                text: input.value.toLowerCase().trim(),
                columnName: input.dataset.columnName
            }));

            currentViewData = allData.filter(item => {
                return filters.every(filter => {
                    if (!filter.text) return true;
                    let cellValue = item[filter.columnName] || '';
                    if (filter.columnName === 'estatus_acompanamiento_id') {
                        cellValue = estatusMapping[cellValue] || 'Desconocido';
                    }
                    return String(cellValue).toLowerCase().includes(filter.text);
                });
            });
            sortAndRebuildTable();
        }

        function setupFilterToggle() {
            const toggleBtn = document.getElementById('toggleFilterBtn');
            const filterRow = document.querySelector('#pasar-formacion-table .filter-row');
            if (toggleBtn && filterRow) {
                toggleBtn.addEventListener('click', () => {
                    filterRow.classList.toggle('visible');
                    toggleBtn.classList.toggle('active', filterRow.classList.contains('visible'));
                });
            }
        }
        
        function setupTableSorting() {
            const headers = document.querySelectorAll('th.sortable');
            headers.forEach(header => {
                header.addEventListener('click', () => {
                    const column = header.dataset.columnName;
                    const direction = header.dataset.sortDirection === 'asc' ? 'desc' : 'asc';

                    headers.forEach(h => delete h.dataset.sortDirection);
                    header.dataset.sortDirection = direction;
                    sortState = { column, direction };
                    sortAndRebuildTable();
                });
            });
        }
        
        function sortAndRebuildTable() {
            const { column, direction } = sortState;

            currentViewData.sort((a, b) => {
                let aValue = a[column] || '';
                let bValue = b[column] || '';

                // Ordenar por nombre del mentor en lugar de cédula
                if (column === 'cedula_mentor') {
                    const mentorA = lideresList.find(l => l.cedula == aValue);
                    const mentorB = lideresList.find(l => l.cedula == bValue);
                    aValue = mentorA ? mentorA.nombre_completo : '';
                    bValue = mentorB ? mentorB.nombre_completo : '';
                }

                if (column === 'fecha_ultimo_estatus_acompanamiento') {
                    const tA = aValue ? new Date(aValue).getTime() : -Infinity;
                    const tB = bValue ? new Date(bValue).getTime() : -Infinity;
                    return direction === 'asc' ? tA - tB : tB - tA;
                }

                return direction === 'asc' 
                    ? String(aValue).localeCompare(String(bValue), undefined, { numeric: true, sensitivity: 'base' }) 
                    : String(bValue).localeCompare(String(aValue), undefined, { numeric: true, sensitivity: 'base' });
            });
            rebuildTableBody(currentViewData);
        }

        setupFilterToggle();
        filterInputs.forEach(input => input.addEventListener('keyup', () => applyFilters()));
        setupTableSorting();
        sortAndRebuildTable();
    });
</script>
<?php
require_once '../includes/footer.php';
?>