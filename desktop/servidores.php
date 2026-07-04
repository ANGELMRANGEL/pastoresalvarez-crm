<?php
// Incluye el archivo de autenticación y maneja la lógica inicial de la sesión
require_once '../includes/auth_check.php';

// Configuración para mostrar errores (útil durante el desarrollo)
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// --- Lógica de Permisos de Acceso a la Página ---
$allowed_roles_page = [
    'Admin',
    'Pastor',
    'Coordinador de Auditoría',
    'Coordinador de Servicio'
];

if (!isset($_SESSION['role']) || !in_array($_SESSION['role'], $allowed_roles_page)) {
    header("Location: dashboard.php");
    exit;
}
// --- Fin de Lógica de Permisos de Acceso ---

// Incluye la conexión a la base de datos
require_once '../includes/db_connection.php';

$page_title = 'GESTIÓN DE SERVIDORES';
$servidores_list = [];
$dropdown_data = [];
$error_message = '';

// --- Lógica para el enlace de "volver" ---
$back_link = 'dashboard.php';
if (isset($_GET['tab'])) {
    $back_link .= '?tab=' . urlencode($_GET['tab']);
}

// --- Lógica de Consulta de Datos ---
$sql = "
    SELECT
        s.id,
        a.alma_id,
        a.cedula AS `Cedula`,
        a.nombre AS `Nombre`,
        a.apellido AS `Apellido`,
        a.telefono AS `Telefono`,
        
        as_fijo.area_servicio AS `Servicio Fijo`,
        rs_fijo.rol_servidor AS `Rol Fijo`,
        
        as_f1.area_servicio AS `Servicio Flotante 1`,
        rs_f1.rol_servidor AS `Rol Flotante 1`,

        as_f2.area_servicio AS `Servicio Flotante 2`,
        rs_f2.rol_servidor AS `Rol Flotante 2`,
        
        as_f3.area_servicio AS `Servicio Flotante 3`,
        rs_f3.rol_servidor AS `Rol Flotante 3`
    FROM
        SERVIDORES s
    JOIN ALMAS a ON s.alma_id = a.alma_id
    LEFT JOIN AREAS_SERVICIO as_fijo ON s.fijo = as_fijo.id
    LEFT JOIN AREAS_SERVICIO as_f1 ON s.flotante1 = as_f1.id
    LEFT JOIN AREAS_SERVICIO as_f2 ON s.flotante2 = as_f2.id
    LEFT JOIN AREAS_SERVICIO as_f3 ON s.flotante3 = as_f3.id
    
    LEFT JOIN ROLES_SERVIDOR rs_fijo ON s.rol_fijo_id = rs_fijo.id
    LEFT JOIN ROLES_SERVIDOR rs_f1 ON s.rol_flotante1_id = rs_f1.id
    LEFT JOIN ROLES_SERVIDOR rs_f2 ON s.rol_flotante2_id = rs_f2.id
    LEFT JOIN ROLES_SERVIDOR rs_f3 ON s.rol_flotante3_id = rs_f3.id
     
    ORDER BY a.apellido ASC, a.nombre ASC;
";

try {
    // Obtener la lista de áreas de servicio
    $result_areas = $conn->query("SELECT area_servicio FROM AREAS_SERVICIO ORDER BY area_servicio");
    $dropdown_data['areas_servicio_list'] = array_column($result_areas->fetch_all(MYSQLI_ASSOC), 'area_servicio');
    
    // Obtener la lista de roles
    $result_roles = $conn->query("SELECT rol_servidor FROM ROLES_SERVIDOR ORDER BY rol_servidor");
    $dropdown_data['roles_servidor_list'] = array_column($result_roles->fetch_all(MYSQLI_ASSOC), 'rol_servidor');
    
    // Ejecutar la consulta principal
    $result = $conn->query($sql);
    if ($result === FALSE) {
        throw new Exception($conn->error);
    }
    while ($row = $result->fetch_assoc()) {
        $servidores_list[] = $row;
    }

} catch (Exception $e) {
    $error_message = "Error al cargar los datos: " . $e->getMessage();
}

require_once '../includes/sidebar.php';
?>
<link rel="stylesheet" href="../assets/css/tablas.css">
<link rel="stylesheet" href="assets/css/gestion.css">

<div id="full-page-loader" class="full-page-loader" style="display: none;">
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
            <button id="addRecordBtn" class="btn btn-primary">Añadir</button>
            <button id="toggleColumnFiltersBtn" title="Columnas">🗂️</button>
            <button id="toggleFilterBtn" title="Filtrar">🔍</button>
        </div>
    </div>

    <?php if (!empty($error_message)): ?>
        <div class="mensaje error"><?php echo htmlspecialchars($error_message); ?></div>
    <?php endif; ?>

    <div class="column-toggle-container">
        <div class="column-toggle-labels-wrapper"></div>
    </div>
    
    <div class="table-container">
        <table class="excel-style" id="servidores-table">
            <thead>
                <tr>
                    <th class="sortable" data-column-name="id" style="display: none;">ID Servidor</th>
                    <th class="sortable" data-column-name="alma_id" style="display: none;">ID Alma</th>
                    <th class="sortable" data-column-name="Cedula">CÉDULA</th>
                    <th class="sortable" data-column-name="Nombre">NOMBRE</th>
                    <th class="sortable" data-column-name="Apellido">APELLIDO</th>
                    <th class="sortable" data-column-name="Telefono">TELÉFONO</th>
                    <th class="sortable" data-column-name="Servicio Fijo">SERVICIO FIJO</th>
                    <th class="sortable" data-column-name="Rol Fijo">ROL</th>
                    <th class="sortable" data-column-name="Servicio Flotante 1">FLOTANTE 1</th>
                    <th class="sortable" data-column-name="Rol Flotante 1">ROL</th>
                    <th class="sortable" data-column-name="Servicio Flotante 2">FLOTANTE 2</th>
                    <th class="sortable" data-column-name="Rol Flotante 2">ROL</th>
                    <th class="sortable" data-column-name="Servicio Flotante 3">FLOTANTE 3</th>
                    <th class="sortable" data-column-name="Rol Flotante 3">ROL</th>
                    
                    <th class="th-actions" data-column-name="Acciones">ELIMINAR</th>

                    </th>
                </tr>
                <tr class="filter-row">
                    <?php
                    $columns = [
                        'id', 'alma_id', 'Cedula', 'Nombre', 'Apellido', 'Telefono',
                        'Servicio Fijo', 'Rol Fijo',
                        'Servicio Flotante 1', 'Rol Flotante 1',
                        'Servicio Flotante 2', 'Rol Flotante 2',
                        'Servicio Flotante 3', 'Rol Flotante 3'
                    ];
                    $hidden_filters = ['id', 'alma_id'];
                    foreach ($columns as $col) {
                        $style = in_array($col, $hidden_filters) ? 'style="display: none;"' : '';
                        echo "<th $style data-column-name=\"{$col}\"><input type=\"text\" placeholder=\"Filtrar...\"></th>";
                    }
                    ?>
                    <th></th>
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

<div id="addServidorModal" class="modal-overlay">
    <div class="modal-content">
        <form id="addServidorForm">
            <div class="form-group">
                <label for="search_alma">Buscar Nuevo Servidor (Cédula o Nombre):</label>
                <input type="text" id="search_alma" autocomplete="off" placeholder="Escribe Cédula o Nombre">
                <div id="alma_results" style="border: 1px solid #ccc; max-height: 150px; overflow-y: auto; display: none;"></div>
                <input type="hidden" id="alma_id_selected" name="alma_id" required>
                <p id="alma_info" style="margin-top: 5px; color: green; font-weight: bold;"></p>
            </div>
            
            <div class="form-group-pair">
                <div class="form-group">
                    <label for="fijo">Servicio Fijo:</label>
                    <select id="fijo" name="fijo">
                        <option value="">(Seleccionar)</option>
                        <?php 
                        foreach ($dropdown_data['areas_servicio_list'] as $area) {
                            echo "<option value=\"{$area}\">" . htmlspecialchars($area) . "</option>";
                        }
                        ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="rol_fijo">Rol (Fijo):</label>
                    <select id="rol_fijo" name="rol_fijo">
                        <option value="">(Seleccionar)</option>
                        <?php 
                        foreach ($dropdown_data['roles_servidor_list'] as $rol) {
                            echo "<option value=\"{$rol}\">" . htmlspecialchars($rol) . "</option>";
                        }
                        ?>
                    </select>
                </div>
            </div>

            <div class="form-group-pair">
                <div class="form-group">
                    <label for="flotante1">Servicio Flotante 1:</label>
                    <select id="flotante1" name="flotante1">
                        <option value="">(Seleccionar)</option>
                        <?php 
                        foreach ($dropdown_data['areas_servicio_list'] as $area) {
                            echo "<option value=\"{$area}\">" . htmlspecialchars($area) . "</option>";
                        }
                        ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="rol_flotante1">Rol (Flotante 1):</label>
                    <select id="rol_flotante1" name="rol_flotante1">
                        <option value="">(Seleccionar)</option>
                        <?php 
                        foreach ($dropdown_data['roles_servidor_list'] as $rol) {
                            echo "<option value=\"{$rol}\">" . htmlspecialchars($rol) . "</option>";
                        }
                        ?>
                    </select>
                </div>
            </div>

            <div class="form-group-pair">
                <div class="form-group">
                    <label for="flotante2">Servicio Flotante 2:</label>
                    <select id="flotante2" name="flotante2">
                        <option value="">(Seleccionar)</option>
                        <?php 
                        foreach ($dropdown_data['areas_servicio_list'] as $area) {
                            echo "<option value=\"{$area}\">" . htmlspecialchars($area) . "</option>";
                        }
                        ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="rol_flotante2">Rol (Flotante 2):</label>
                    <select id="rol_flotante2" name="rol_flotante2">
                        <option value="">(Seleccionar)</option>
                        <?php 
                        foreach ($dropdown_data['roles_servidor_list'] as $rol) {
                            echo "<option value=\"{$rol}\">" . htmlspecialchars($rol) . "</option>";
                        }
                        ?>
                    </select>
                </div>
            </div>

            <div class="form-group-pair">
                <div class="form-group">
                    <label for="flotante3">Servicio Flotante 3:</label>
                    <select id="flotante3" name="flotante3">
                        <option value="">(Seleccionar)</option>
                        <?php 
                        foreach ($dropdown_data['areas_servicio_list'] as $area) {
                            echo "<option value=\"{$area}\">" . htmlspecialchars($area) . "</option>";
                        }
                        ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="rol_flotante3">Rol (Flotante 3):</label>
                    <select id="rol_flotante3" name="rol_flotante3">
                        <option value="">(Seleccionar)</option>
                        <?php 
                        foreach ($dropdown_data['roles_servidor_list'] as $rol) {
                            echo "<option value=\"{$rol}\">" . htmlspecialchars($rol) . "</option>";
                        }
                        ?>
                    </select>
                </div>
            </div>

            <p id="add_error_message" style="color: red;"></p>

            <div class="modal-buttons">
                <button type="button" id="cancelAddButton" class="btn-cancel">Cancelar</button>
                <button type="submit" id="submitAddButton">Guardar Servidor</button>
            </div>
        </form>
    </div>
</div>

<div id="toast-container"></div>

<script>
let allData = <?php echo json_encode($servidores_list ?? []); ?>; 
const dropdownOptions = <?php echo json_encode($dropdown_data ?? []); ?>;
let currentViewData = [];
let sortDirection = 'asc';
let activeCell = null;
let selectedCell = null;
const undoStack = [];
let searchTimeout;

document.addEventListener('DOMContentLoaded', () => {
    const table = document.getElementById('servidores-table');
    const tableBody = table.querySelector('tbody');
    const filterRow = document.querySelector('#servidores-table .filter-row');
    const recordCountEl = document.getElementById('record-count');
    const filterInputs = document.querySelectorAll('#servidores-table thead .filter-row input');
    const modal = document.getElementById('confirmationModal');
    const modalTitle = modal.querySelector('h3');
    const modalText = modal.querySelector('p');
    const confirmButton = document.getElementById('confirmButton');
    const cancelButton = document.getElementById('cancelButton');
    const fullPageLoader = document.getElementById('full-page-loader');
    
    // Elementos de la nueva Modal
    const addRecordBtn = document.getElementById('addRecordBtn');
    const addServidorModal = document.getElementById('addServidorModal');
    const addServidorForm = document.getElementById('addServidorForm');
    const cancelAddButton = document.getElementById('cancelAddButton');
    const searchAlmaInput = document.getElementById('search_alma');
    const almaResultsDiv = document.getElementById('alma_results');
    const almaIdSelectedInput = document.getElementById('alma_id_selected');
    const almaInfoP = document.getElementById('alma_info');
    const addErrorMessageP = document.getElementById('add_error_message');

    const serviceColumns = [
        'Servicio Fijo', 'Rol Fijo',
        'Servicio Flotante 1', 'Rol Flotante 1',
        'Servicio Flotante 2', 'Rol Flotante 2',
        'Servicio Flotante 3', 'Rol Flotante 3'
    ];
    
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
    
    // --- [REBUILDTABLE ACTUALIZADA CON SVG EN BOTÓN] ---
    function rebuildTableBody(dataToRender) {
        tableBody.innerHTML = '';
        if (dataToRender.length === 0) {
            tableBody.innerHTML = '<tr><td colspan="15" style="text-align: center; padding: 20px;">No se encontraron registros.</td></tr>';
            updateRecordCount();
            hideLoader();
            return;
        }

        const rowsHtml = dataToRender.map(item => {
            const isEditable = (colName) => serviceColumns.includes(colName);
            const dataType = (colName) => isEditable(colName) ? 'select' : 'text';
            
            const orderedKeys = [
                "id", "alma_id", "Cedula", "Nombre", "Apellido", "Telefono", 
                "Servicio Fijo", "Rol Fijo",
                "Servicio Flotante 1", "Rol Flotante 1",
                "Servicio Flotante 2", "Rol Flotante 2",
                "Servicio Flotante 3", "Rol Flotante 3"
            ];
            
            const cellsHtml = orderedKeys.map(key => {
                let cellContent = item[key] || '';
                let cellHtml = `<td`;
                
                if (isEditable(key)) {
                    let optionsKey = '';
                    if (key.startsWith('Rol')) {
                        optionsKey = 'roles_servidor_list';
                    } else if (key.startsWith('Servicio')) {
                        optionsKey = 'areas_servicio_list';
                    }
                    cellHtml += ` data-editable="true" data-type="${dataType(key)}" data-options="${optionsKey}" data-table="SERVIDORES"`;
                } else if (key === 'Cedula' || key === 'Nombre' || key === 'Apellido' || key === 'Telefono') {
                    cellHtml += ` data-editable="true" data-type="text" data-table="SERVIDORES"`;
                }

                const isHidden = ['id', 'alma_id'].includes(key) ? 'style="display: none;"' : '';
                cellHtml += ` data-id="${item.id}" ${isHidden}>${cellContent}</td>`;
                return cellHtml;
            }).join('');

            // --- BOTÓN CON SVG ---
            const actionCell = `
                <td style="text-align: center;">
                    <button type="button" class="btn-delete" onclick="deleteServidor(${item.id}, '${item.Nombre} ${item.Apellido}')" title="Eliminar Servidor">Eliminar</button>
                </td>`;

            return `<tr data-id="${item.id}">${cellsHtml}${actionCell}</tr>`;
        }).join('');
        
        tableBody.innerHTML = rowsHtml;
        updateRecordCount();
        setupColumnVisibility();
        hideLoader();
    }
    
    function applyFilters() {
        const textFilters = Array.from(filterInputs).map((input, index) => ({
            text: input.value.toLowerCase().trim(),
            columnName: table.querySelector(`thead tr:first-child th:nth-child(${index + 1})`).dataset.columnName
        }));

        currentViewData = allData.filter(item => {
            return textFilters.every(filter => {
                if (!filter.text) return true;
                const cellValue = (item[filter.columnName] || '').toString().toLowerCase().trim();
                return cellValue.includes(filter.text);
            });
        });

        rebuildTableBody(currentViewData);
    }
    
    function setupColumnVisibility() {
        const columnToggles = document.querySelectorAll('.column-toggle-container input[data-column-index]');
        columnToggles.forEach(checkbox => {
            const colIndex = parseInt(checkbox.dataset.columnIndex);
            const isChecked = checkbox.checked;
            
            const headerCells = table.querySelectorAll(`thead tr th:nth-child(${colIndex + 1})`);
            headerCells.forEach(cell => {
                if (cell) cell.style.display = isChecked ? '' : 'none';
            });
            tableBody.querySelectorAll('tr').forEach(row => {
                if (row.children[colIndex]) {
                    row.children[colIndex].style.display = isChecked ? '' : 'none';
                }
            });
        });
    }

    function setupColumnToggles() {
        const headers = table.querySelectorAll('thead th.sortable');
        const toggleContainerWrapper = document.querySelector('.column-toggle-labels-wrapper');
        if (!toggleContainerWrapper) return;
        toggleContainerWrapper.innerHTML = '';
        
        const excludedHeaders = ['ID Servidor', 'ID Alma'];

        headers.forEach((header, index) => {
            const headerText = header.textContent.trim();
            if (!headerText || excludedHeaders.includes(headerText)) return;
            
            const columnName = header.dataset.columnName; 
            const isVisibleByDefault = true; 

            const checkboxId = `toggle-col-${index}`;
            const checkbox = document.createElement('input');
            checkbox.type = 'checkbox';
            checkbox.id = checkboxId;
            checkbox.checked = isVisibleByDefault;
            checkbox.dataset.columnIndex = index;

            const label = document.createElement('label');
            label.htmlFor = checkboxId;
            label.appendChild(checkbox);
            label.appendChild(document.createTextNode(` ${header.dataset.columnName}`)); 

            checkbox.addEventListener('change', (e) => {
                setupColumnVisibility();
            });
            
            toggleContainerWrapper.appendChild(label);
        });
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
    
    function sortTableByColumn(colIndex) {
        const header = table.querySelector(`thead th:nth-child(${colIndex + 1})`);
        const columnName = header.dataset.columnName;
        if (!columnName) return;

        const currentDirection = header.dataset.sortDirection || 'asc';
        const newDirection = currentDirection === 'asc' ? 'desc' : 'asc';
        const directionModifier = newDirection === 'asc' ? 1 : -1;

        table.querySelectorAll('thead th.sortable').forEach(th => th.removeAttribute('data-sort-direction'));
        header.dataset.sortDirection = newDirection;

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
                if (activeCell) return;
                sortTableByColumn(colIndex);
            });
        });
    }
    
    function setupFilterToggle() {
        const toggleBtn = document.getElementById('toggleFilterBtn');
        if (toggleBtn && filterRow) {
            filterRow.classList.remove('visible'); 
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

    function createGlobalDropdown(cell, selectedText, onValueSelect) {
        const optionsKey = cell.dataset.options;
        const options = dropdownOptions[optionsKey] || [];

        const optionsPanel = document.createElement('div');
        optionsPanel.className = 'custom-dropdown-options open';

        const emptyOptionEl = document.createElement('div');
        emptyOptionEl.className = 'custom-dropdown-option';
        emptyOptionEl.textContent = '(Vaciar selección)';
        emptyOptionEl.dataset.value = '';
        optionsPanel.appendChild(emptyOptionEl);

        options.forEach(optionText => {
            if (!optionText) return;
            const optionEl = document.createElement('div');
            optionEl.className = 'custom-dropdown-option';
            optionEl.textContent = optionText;
            optionEl.dataset.value = optionText;
            if (optionText === selectedText) {
                optionEl.classList.add('selected');
            }
            optionsPanel.appendChild(optionEl);
        });

        document.body.appendChild(optionsPanel);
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

        const closeDropdown = () => {
            document.removeEventListener('click', clickOutsideHandler, true);
            document.removeEventListener('keydown', escapeHandler);
            onValueSelect(selectedText);
        };

        const clickOutsideHandler = (e) => {
            if (!optionsPanel.contains(e.target) && e.target !== cell) {
                closeDropdown();
                optionsPanel.remove();
            }
        };
        
        const escapeHandler = (e) => {
            if (e.key === 'Escape') {
                closeDropdown();
                optionsPanel.remove();
            }
        };

        optionsPanel.addEventListener('click', (e) => {
            e.stopPropagation();
            if (e.target.classList.contains('custom-dropdown-option')) {
                document.removeEventListener('click', clickOutsideHandler, true);
                document.removeEventListener('keydown', escapeHandler);
                optionsPanel.remove();
                onValueSelect(e.target.dataset.value);
            }
        });

        setTimeout(() => {
            document.addEventListener('click', clickOutsideHandler, true);
            document.addEventListener('keydown', escapeHandler);
        }, 0);
    }
    
    table.addEventListener('click', (e) => {
        if (activeCell) return;
        const clickedCell = e.target.closest('td[data-editable="true"]');
        if (clickedCell) {
            if (clickedCell === selectedCell) {
                makeCellEditable(clickedCell);
            } else {
                if (selectedCell) {
                    selectedCell.classList.remove('cell-selected');
                }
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
        activeCell = cell;
        selectedCell = null;
        cell.classList.remove('cell-selected');
        table.classList.add('table-is-editing');
        cell.classList.add('cell-editing');
        const originalText = cell.textContent.trim();
        const originalValue = originalText;
        cell.dataset.originalValue = originalValue;
        cell.dataset.originalText = originalText;
        const rowId = cell.closest('tr').dataset.id;
        cell.dataset.id = rowId;

        const handleEditEnd = (newValue) => {
            if (newValue !== originalValue) {
                showConfirmationModal(cell, newValue, originalValue);
            } else {
                revertCellToText(cell, originalText);
            }
        };

        if (cell.dataset.type === 'select') {
            let handled = false;
            const onValueSelect = (newValue) => {
                if (handled) return;
                handled = true;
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

    function showConfirmationModal(cell, newValue, originalValue) {
        modal.classList.add('show');
        const confirmHandler = () => {
            saveCellData(cell, newValue);
            revertCellToText(cell, newValue);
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
        cell.textContent = text;
        activeCell = null;
        selectedCell = cell;
        selectedCell.classList.add('cell-selected');
    }

    function saveCellData(cell, newValue, isUndo = false) {
        const { id } = cell.dataset;
        cell.classList.add('cell-saving');
        cell.classList.remove('cell-saved', 'cell-error');
        
        const apiUrl = 'api/update_cell_servidores.php'; 

        const formData = new FormData();
        formData.append('id', id);
        formData.append('source_table', 'SERVIDORES');
        formData.append('column_display', table.querySelector(`thead tr:first-child th:nth-child(${cell.cellIndex + 1})`).dataset.columnName); 
        formData.append('value_text', newValue); 

        fetch(apiUrl, { method: 'POST', body: formData })
            .then(response => response.json())
            .then(data => {
                if (data.status === 'success' || data.status === 'no-change') {
                    cell.classList.add('cell-saved');
                    if (!isUndo && data.status === 'success') {
                        undoStack.push({
                            cell: cell,
                            oldValue: cell.dataset.originalValue,
                            oldText: cell.dataset.originalText
                        });
                        
                        const allDataColName = table.querySelector(`thead th:nth-child(${cell.cellIndex + 1})`).dataset.columnName;
                        const recordIndex = allData.findIndex(item => item.id == id);
                        if (recordIndex > -1) {
                            allData[recordIndex][allDataColName] = newValue;
                        }
                    }
                } else {
                    throw new Error(data.message || 'Error desconocido del servidor');
                }
            })
            .catch(error => {
                console.error('Error al guardar:', error);
                cell.classList.add('cell-error');
                revertCellToText(cell, cell.dataset.originalText);
                showToast('Error al guardar: ' + (error.message || 'Error desconocido'), 'error');
            })
            .finally(() => {
                cell.classList.remove('cell-saving');
                setTimeout(() => cell.classList.remove('cell-saved', 'cell-error'), 2000);
            });
    }
    
    const debounce = (func, delay) => {
        let timeout;
        return function(...args) {
            const context = this;
            clearTimeout(timeout);
            timeout = setTimeout(() => func.apply(context, args), delay);
        };
    };
    
    const debouncedApplyFilters = debounce(applyFilters, 300);
    filterInputs.forEach(input => input.addEventListener('keyup', debouncedApplyFilters));

    // --- Lógica del Modal de Creación ---
    addRecordBtn.addEventListener('click', () => {
        addServidorModal.classList.add('show');
    });

    cancelAddButton.addEventListener('click', () => {
        addServidorModal.classList.remove('show');
        addServidorForm.reset();
        almaIdSelectedInput.value = '';
        almaInfoP.textContent = '';
        addErrorMessageP.textContent = '';
        almaResultsDiv.style.display = 'none';
    });

    searchAlmaInput.addEventListener('input', () => {
        clearTimeout(searchTimeout);
        const query = searchAlmaInput.value.trim();

        if (query.length < 3) {
            almaResultsDiv.innerHTML = '';
            almaResultsDiv.style.display = 'none';
            almaIdSelectedInput.value = '';
            almaInfoP.textContent = '';
            return;
        }

        searchTimeout = setTimeout(() => {
            fetch(`api/servidor_management.php?q=${encodeURIComponent(query)}`)
                .then(response => {
                    if (!response.ok) {
                        throw new Error(`HTTP Error: ${response.statusText}`);
                    }
                    return response.json();
                })
                .then(data => {
                    almaResultsDiv.innerHTML = '';
                    if (data.status === 'success' && data.results.length > 0) {
                        data.results.forEach(alma => {
                            const resultItem = document.createElement('div');
                            resultItem.textContent = `${alma.nombre_completo} (C.I.: ${alma.cedula})`;
                            resultItem.dataset.almaId = alma.alma_id;
                            resultItem.style.padding = '5px';
                            resultItem.style.cursor = 'pointer';
                            resultItem.addEventListener('click', () => {
                                almaIdSelectedInput.value = alma.alma_id;
                                almaInfoP.textContent = `Seleccionado: ${alma.nombre_completo} (C.I.: ${alma.cedula})`;
                                almaResultsDiv.style.display = 'none';
                                searchAlmaInput.value = alma.nombre_completo;
                            });
                            almaResultsDiv.appendChild(resultItem);
                        });
                        almaResultsDiv.style.display = 'block';
                    } else {
                        almaResultsDiv.innerHTML = '<div style="padding:5px;">No se encontraron almas disponibles.</div>';
                        almaResultsDiv.style.display = 'block';
                        almaIdSelectedInput.value = '';
                        almaInfoP.textContent = '';
                    }
                })
                .catch(error => {
                    console.error('Error en la búsqueda de almas:', error);
                    almaResultsDiv.innerHTML = '<div style="padding:5px; color: red;">Error de búsqueda.</div>';
                    almaResultsDiv.style.display = 'block';
                });

        }, 300);
    });
    
    addServidorForm.addEventListener('submit', (e) => {
        e.preventDefault();
        
        if (!almaIdSelectedInput.value) {
            addErrorMessageP.textContent = 'Debe seleccionar un Alma de la lista.';
            return;
        }

        addErrorMessageP.textContent = '';
        const formData = new FormData(addServidorForm);
        
        document.getElementById('submitAddButton').disabled = true;

        fetch('api/servidor_management.php', { method: 'POST', body: formData })
            .then(response => response.json())
            .then(data => {
                document.getElementById('submitAddButton').disabled = false;
                if (data.status === 'success') {
                    showToast('Servidor añadido con éxito!', 'exito');
                    addServidorModal.classList.remove('show');
                    window.location.reload(); 
                } else {
                    addErrorMessageP.textContent = data.message || 'Error al añadir el servidor.';
                }
            })
            .catch(error => {
                document.getElementById('submitAddButton').disabled = false;
                console.error('Error de red al crear servidor:', error);
                showToast('Error de conexión. Intente de nuevo.', 'error');
            });
    });

    window.deleteServidor = function(id, nombre) {
        modalTitle.textContent = 'Eliminar Servidor';
        modalText.innerHTML = `¿Estás seguro que deseas quitar a <b>${nombre}</b> de la lista de servidores?<br><br><small>Esta acción NO borra sus datos personales (Alma), solo su estatus de servidor.</small>`;
        
        // Setup confirm button for deletion
        const handleDelete = () => {
            document.body.style.cursor = 'wait';
            fetch(`api/servidor_management.php?id=${id}`, { method: 'DELETE' })
            .then(response => response.json())
            .then(data => {
                document.body.style.cursor = 'default';
                if (data.status === 'success') {
                    allData = allData.filter(item => item.id != id);
                    applyFilters(); 
                    showToast('Servidor eliminado correctamente.', 'exito');
                } else {
                    showToast('Error: ' + data.message, 'error');
                }
            })
            .catch(error => {
                document.body.style.cursor = 'default';
                console.error('Error:', error);
                showToast('Error de conexión al intentar eliminar.', 'error');
            })
            .finally(() => {
                modal.classList.remove('show');
                // Restore default modal behavior (save cell)
                confirmButton.onclick = null; 
                // Reload page to reset listeners properly or just keep it simple
            });
        };

        confirmButton.onclick = handleDelete;
        cancelButton.onclick = () => {
            modal.classList.remove('show');
            confirmButton.onclick = null; // Cleanup
        };
        
        modal.classList.add('show');
    };

    // --- Inicialización ---
    setupFilterToggle();
    setupTableSorting();
    setupColumnToggles();
    setupMasterFilterToggle();
    applyFilters(); 
});
</script>

<?php
require_once '../includes/footer.php';
if (isset($conn)) $conn->close();
?>