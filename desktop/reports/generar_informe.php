<?php
require_once '../../includes/auth_check.php';

// --- Lógica de Permisos de Acceso a la Página ---
$allowed_roles_page = [
    'Admin',
    'Pastor',
    'Coordinador de Encuentro',
    'Coordinador de Auditoría',
    'Coordinador Territorial'
];

if (!isset($_SESSION['role']) || !in_array($_SESSION['role'], $allowed_roles_page)) {
    header("Location: dashboard.php");
    exit;
}

require_once '../../includes/db_connection.php';

$page_title = 'Gestión de Encuentristas';
$encuentristas_list = [];
$dropdown_data = [];
$error_message = '';

// --- Lógica para el enlace de "volver" ---
$back_link = '../dashboard.php';

// --- Lógica de Consulta de Datos ---
// Esta consulta unifica a los encuentristas de Acompañamiento y los que repiten desde Formación.
$sql = "
    (
        SELECT
            ea.id,
            a.alma_id,
            'Acompañamiento' AS origen,
            DATE_FORMAT(ea.fecha_ingreso_acompanamiento, '%d/%m/%Y') AS `Fecha Ingreso`,
            a.cedula AS `Cedula`,
            a.nombre AS `Nombre`,
            a.apellido AS `Apellido`,
            CASE WHEN a.sexo = 'Masculino' OR a.sexo = 'M' THEN 'M' WHEN a.sexo = 'Femenino' OR a.sexo = 'F' THEN 'F' ELSE '' END AS `Sexo`,
            re.rango AS `Edad`,
            a.telefono AS `Telefono`,
            vla.nombre AS `Via de llegada`,
            CONCAT(SUBSTRING_INDEX(ao.nombre, ' ', 1), IF(LOCATE(' ', ao.nombre) > 0, CONCAT(' ', SUBSTR(TRIM(SUBSTR(ao.nombre, LOCATE(' ', ao.nombre) + 1)), 1, 1)), ''), ' ', IF(LENGTH(SUBSTRING_INDEX(ao.apellido, ' ', 1)) <= 3, SUBSTRING_INDEX(ao.apellido, ' ', 2), SUBSTRING_INDEX(ao.apellido, ' ', 1))) AS `Mentor`,
            esa.estatus AS `Estatus`,
            ea.observaciones_acompanamiento AS `Observaciones`
        FROM ETAPA_ACOMPANAMIENTO ea
        JOIN ALMAS a ON ea.alma_id = a.alma_id
        LEFT JOIN OBREROS o ON ea.cedula_acompanante = o.cedula
        LEFT JOIN ALMAS ao ON o.cedula = ao.cedula
        LEFT JOIN ESTATUS_DE_ACOMPANAMIENTO esa ON ea.estatus_acompanamiento_id = esa.id
        LEFT JOIN RANGO_EDAD re ON a.rango_edad_id = re.id
        LEFT JOIN VIA_LLEGADA_ACOMPANAMIENTO vla ON ea.via_llegada_acompanamiento_id = vla.id
        WHERE esa.estatus = 'Pre-encuentro'
    )
    UNION ALL
    (
        SELECT
            ef.id,
            a.alma_id,
            'Formación (Repite)' AS origen,
            DATE_FORMAT(ef.fecha_ingreso_formacion, '%d/%m/%Y') AS `Fecha Ingreso`,
            a.cedula AS `Cedula`,
            a.nombre AS `Nombre`,
            a.apellido AS `Apellido`,
            CASE WHEN a.sexo = 'Masculino' OR a.sexo = 'M' THEN 'M' WHEN a.sexo = 'Femenino' OR a.sexo = 'F' THEN 'F' ELSE '' END AS `Sexo`,
            re.rango AS `Edad`,
            a.telefono AS `Telefono`,
            vlf.nombre AS `Via de llegada`,
            CONCAT(SUBSTRING_INDEX(ao.nombre, ' ', 1), IF(LOCATE(' ', ao.nombre) > 0, CONCAT(' ', SUBSTR(TRIM(SUBSTR(ao.nombre, LOCATE(' ', ao.nombre) + 1)), 1, 1)), ''), ' ', IF(LENGTH(SUBSTRING_INDEX(ao.apellido, ' ', 1)) <= 3, SUBSTRING_INDEX(ao.apellido, ' ', 2), SUBSTRING_INDEX(ao.apellido, ' ', 1))) AS `Mentor`,
            'Repite Encuentro' AS `Estatus`,
            ef.observaciones_formacion AS `Observaciones`
        FROM ETAPA_FORMACION ef
        JOIN ALMAS a ON ef.alma_id = a.alma_id
        LEFT JOIN OBREROS o ON ef.cedula_mentor = o.cedula
        LEFT JOIN ALMAS ao ON o.cedula = ao.cedula
        LEFT JOIN RANGO_EDAD re ON a.rango_edad_id = re.id
        LEFT JOIN VIA_LLEGADA_FORMACION vlf ON ef.via_llegada_formacion_id = vlf.id
        WHERE ef.repite_encuentro = 1
    )
    ORDER BY `Fecha Ingreso` DESC, `Nombre` ASC;
";

try {
    // Cargar datos para los menús desplegables
    $dropdown_data['sexo_posibles'] = ['F', 'M'];
    $dropdown_data['rangos_edades'] = array_column($conn->query("SELECT rango as nombre_rango FROM RANGO_EDAD ORDER BY id")->fetch_all(MYSQLI_ASSOC), 'nombre_rango');
    
    // --- ¡MODIFICACIÓN IMPORTANTE! ---
    // Ahora cargamos 'cedula' y 'nombre_completo' para el dropdown de obreros
    $mentores_query = $conn->query("SELECT O.cedula, CONCAT(SUBSTRING_INDEX(A.nombre, ' ', 1), IF(LOCATE(' ', A.nombre) > 0, CONCAT(' ', SUBSTR(TRIM(SUBSTR(A.nombre, LOCATE(' ', A.nombre) + 1)), 1, 1)), ''), ' ', IF(LENGTH(SUBSTRING_INDEX(A.apellido, ' ', 1)) <= 3, SUBSTRING_INDEX(A.apellido, ' ', 2), SUBSTRING_INDEX(A.apellido, ' ', 1))) AS nombre_completo FROM OBREROS O JOIN ALMAS A ON O.cedula = A.cedula WHERE O.acompanante = 1 OR O.mentor = 1 ORDER BY nombre_completo");
    $dropdown_data['mentores_list'] = $mentores_query->fetch_all(MYSQLI_ASSOC);
    // --- FIN DE LA MODIFICACIÓN ---

    $dropdown_data['estatus_posibles'] = array_column($conn->query("SELECT estatus FROM ESTATUS_DE_ACOMPANAMIENTO WHERE estatus IN ('Pre-encuentro', 'Encuentrista') ORDER BY id")->fetch_all(MYSQLI_ASSOC), 'estatus');
    $dropdown_data['vias_llegada'] = array_column($conn->query("SELECT nombre FROM VIA_LLEGADA_ACOMPANAMIENTO ORDER BY nombre")->fetch_all(MYSQLI_ASSOC), 'nombre');

    $result = $conn->query($sql);
    if ($result === FALSE) {
        throw new Exception("Error en la consulta SQL: " . $conn->error);
    }
    while ($row = $result->fetch_assoc()) {
        $encuentristas_list[] = $row;
    }
} catch (Exception $e) {
    $error_message = "Error al cargar los datos: " . $e->getMessage();
}

require_once '../../includes/sidebar.php';
?>
<link rel="stylesheet" href="../../assets/css/tablas.css">
<style>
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
}
.cell-not-editable {
    background-color: #f8f9fa;
    cursor: not-allowed;
}

/* --- Estilos para el nuevo modal --- */
#modal_lista_candidatos {
    max-height: 300px;
    overflow-y: auto;
    border: 1px solid #ddd;
    padding: 10px;
    margin-top: 15px;
    background-color: #fdfdfd;
}
#modal_lista_candidatos ul {
    list-style-type: none;
    padding: 0;
    margin: 0;
}
#modal_lista_candidatos li {
    padding: 8px 4px;
    border-bottom: 1px solid #eee;
}
#modal_lista_candidatos li:last-child {
    border-bottom: none;
}
#modal_lista_candidatos li label {
    display: flex;
    align-items: center;
    cursor: pointer;
    gap: 8px;
}
.modal-form-group {
    margin-bottom: 15px;
}
.modal-form-group label {
    display: block;
    font-weight: bold;
    margin-bottom: 5px;
}
.modal-form-group input,
.modal-form-group select {
    width: 100%;
    padding: 8px;
    box-sizing: border-box; /* Importante para que el padding no rompa el ancho */
}
#candidatos-contador {
    font-weight: bold;
    margin-top: 10px;
}
</style>

<div id="full-page-loader" class="full-page-loader">
    <div class="loader-dots"></div>
</div>

<div class="container container--compact">
    <div class="page-header">
        <a href="<?php echo $back_link; ?>" class="btn-back">⬅</a>
        <div class="page-title-container">
            <h1><?php echo $page_title; ?></h1>
            <p id="record-count" class="record-counter"></p>
        </div>
        <div class="button-header">
            <button id="prepararEncuentroBtn" title="Preparar Nuevo Encuentro">➕ Preparar</button>
            <button id="toggleColumnFiltersBtn">🗂️</button>
            <button id="toggleFilterBtn">🔍</button>
        </div>
    </div>

    <?php if (!empty($error_message)): ?>
        <div class="mensaje error"><?php echo htmlspecialchars($error_message); ?></div>
    <?php endif; ?>

    <div class="column-toggle-container"></div>

    <div class="table-container">
        <table class="excel-style" id="encuentristas-table">
            <thead>
                <tr>
                    <th class="sortable" data-column-name="Nombre">Nombre</th>
                    <th class="sortable" data-column-name="Apellido">Apellido</th>
                    <th class="sortable" data-column-name="Sexo">Sexo</th>
                    <th class="sortable" data-column-name="Edad">Edad</th>
                    <th class="sortable" data-column-name="Telefono">Teléfono</th>
                    <th class="sortable" data-column-name="Mentor">Mentor</th>
                    <th class="sortable" data-column-name="Estatus">Estatus</th>
                </tr>
                <tr class="filter-row">
                    <?php
                    // Array modificado para coincidir con las cabeceras visibles
                    $columns = ['Nombre', 'Apellido', 'Sexo', 'Edad', 'Telefono', 'Mentor', 'Estatus'];
                    foreach ($columns as $col) {
                        echo "<th><input type=\"text\" placeholder=\"Filtrar...\"></th>";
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
            <button id="confirmButton">Guardar Cambios</button>
        </div>
    </div>
</div>

<div id="prepararEncuentroModal" class="modal-overlay">
    <div class="modal-content">
        <h3>Preparar Nuevo Encuentro</h3>
        <p>Selecciona los encuentristas que participarán en este evento.</p>

        <div class="modal-form-group">
            <label for="modal_fecha_encuentro">Fecha del Encuentro:</label>
            <input type="date" id="modal_fecha_encuentro">
        </div>

        <div class="modal-form-group">
            <label for="modal_obrero_cedula">Obrero Responsable:</label>
            <select id="modal_obrero_cedula">
                <option value="">-- Seleccione un obrero --</option>
                </select>
        </div>

        <div class="modal-form-group">
            <label>Candidatos Disponibles (de Pre-Encuentro):</label>
            <div id="modal_lista_candidatos">
                <ul></ul>
            </div>
            <div id="candidatos-contador">Seleccionados: 0</div>
        </div>

        <div class="modal-buttons">
            <button id="cancelPrepararBtn" class="btn-cancel">Cancelar</button>
            <button id="confirmPrepararBtn">Confirmar Participantes</button>
        </div>
    </div>
</div>
<script>
// --- Constantes y variables existentes ---
const allData = <?php echo json_encode($encuentristas_list ?? []); ?>;
const dropdownOptions = <?php echo json_encode($dropdown_data ?? []); ?>;
let currentViewData = [];
let activeCell = null;
let selectedCell = null;

document.addEventListener('DOMContentLoaded', () => {
    // --- Selectores de elementos existentes ---
    const table = document.getElementById('encuentristas-table');
    const tableBody = table.querySelector('tbody');
    const recordCountEl = document.getElementById('record-count');
    const filterInputs = document.querySelectorAll('#encuentristas-table thead .filter-row input');
    const modal = document.getElementById('confirmationModal');
    const confirmButton = document.getElementById('confirmButton');
    const cancelButton = document.getElementById('cancelButton');
    const fullPageLoader = document.getElementById('full-page-loader');

    // --- Funciones de la tabla principal (sin cambios) ---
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

    function isCellEditable(cell) {
        const rowData = allData.find(item => item.id == cell.closest('tr').dataset.id);
        if (!rowData) return false;

        const columnName = cell.dataset.column;
        if (rowData.origen === 'Formación (Repite)') {
            return ['Mentor', 'Observaciones'].includes(columnName);
        }
        return true;
    }

    function rebuildTableBody(dataToRender) {
        tableBody.innerHTML = '';
        if (dataToRender.length === 0) {
            tableBody.innerHTML = '<tr><td colspan="7" style="text-align: center; padding: 20px;">No se encontraron registros.</td></tr>';
            updateRecordCount();
            hideLoader();
            return;
        }

        const rowsHtml = dataToRender.map(item => {
            return `
                <tr data-id="${item.id}" data-origen="${item.origen}">
                    <td data-column="Nombre" data-editable="true">${item['Nombre'] || ''}</td>
                    <td data-column="Apellido" data-editable="true">${item['Apellido'] || ''}</td>
                    <td data-column="Sexo" data-editable="true" data-type="select" data-options="sexo_posibles">${item['Sexo'] || ''}</td>
                    <td data-column="Edad" data-editable="true" data-type="select" data-options="rangos_edades">${item['Edad'] || ''}</td>
                    <td data-column="Telefono" data-editable="true">${item['Telefono'] || ''}</td>
                    <td data-column="Mentor" data-editable="true" data-type="select-object" data-options="mentores_list">${item['Mentor'] || ''}</td>
                    <td data-column="Estatus" data-editable="true" data-type="select" data-options="estatus_posibles">${item['Estatus'] || ''}</td>
                </tr>
            `;
        }).join('');
        tableBody.innerHTML = rowsHtml;
        
        tableBody.querySelectorAll('td[data-editable="true"]').forEach(cell => {
            if (!isCellEditable(cell)) {
                cell.dataset.editable = 'false';
                cell.classList.add('cell-not-editable');
            }
        });

        updateRecordCount();
        hideLoader();
    }

    function applyFilters() {
        const textFilters = Array.from(filterInputs).map((input, index) => ({
            text: input.value.toLowerCase().trim(),
            columnName: table.querySelector(`thead tr:first-child th.sortable:not([style*="display: none"]):nth-child(${index + 1})`).dataset.columnName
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

    function sortTableByColumn(colIndex) {
        const header = table.querySelector(`thead th:nth-child(${colIndex + 1})`);
        const columnName = header.dataset.columnName;
        if (!columnName) return;

        const newDirection = header.dataset.sortDirection === 'asc' ? 'desc' : 'asc';
        const directionModifier = newDirection === 'asc' ? 1 : -1;

        table.querySelectorAll('thead th.sortable').forEach(th => th.removeAttribute('data-sort-direction'));
        header.dataset.sortDirection = newDirection;

        currentViewData.sort((a, b) => {
            const valA = a[columnName] || '';
            const valB = b[columnName] || '';
            const dateRegex = /^(\d{2})\/(\d{2})\/(\d{4})/;
            if (dateRegex.test(valA) && dateRegex.test(valB)) {
                const dateA = new Date(valA.replace(dateRegex, '$3-$2-$1'));
                const dateB = new Date(valB.replace(dateRegex, '$3-$2-$1'));
                return (dateA - dateB) * directionModifier;
            }
            return valA.toString().localeCompare(valB.toString(), 'es', { numeric: true }) * directionModifier;
        });

        rebuildTableBody(currentViewData);
    }
    
    table.addEventListener('click', (e) => {
        if (activeCell) return;
        const clickedCell = e.target.closest('td');
        
        if (clickedCell && clickedCell.dataset.editable === 'true') {
            if (clickedCell === selectedCell) {
                makeCellEditable(clickedCell);
            } else {
                if (selectedCell) selectedCell.classList.remove('cell-selected');
                selectedCell = clickedCell;
                selectedCell.classList.add('cell-selected');
            }
        }
    });

    function makeCellEditable(cell) {
        if (!isCellEditable(cell)) return;

        activeCell = cell;
        selectedCell = null;
        cell.classList.remove('cell-selected');
        cell.classList.add('cell-editing');
        const originalText = cell.textContent.trim();
        cell.dataset.originalValue = originalText;

        const handleEditEnd = (newValue) => {
            if (newValue !== originalText) {
                // Si el valor cambió, mostramos el modal de confirmación
                // Para los <select>, el 'newValue' es el texto. Necesitamos encontrar el ID/valor real si es un select-object
                
                // Nota: Esta lógica de guardado puede necesitar ajuste para 'Mentor'
                // ya que ahora es un objeto. El 'saveCellData' debe enviar la 'cedula'.
                // Por simplicidad, este ejemplo asume que 'newValue' es el texto.
                // La lógica de 'createGlobalDropdown' debería manejar esto.
                
                showConfirmationModal(cell, newValue, originalText);
            } else {
                revertCellToText(cell, originalText);
            }
        };
        
        // MODIFICACIÓN: Distinguir entre select de string y select de objeto
        if (cell.dataset.type === 'select-object') {
            // Caso especial para Mentores (array de objetos)
            createGlobalDropdown(cell, originalText, handleEditEnd, true);
        } else if (cell.dataset.type === 'select') {
            // Caso para Sexo, Edad, etc (array de strings)
            createGlobalDropdown(cell, originalText, handleEditEnd, false);
        } else {
            cell.setAttribute('contenteditable', 'true');
            cell.focus();
            const onBlur = () => handleEditEnd(cell.textContent.trim());
            cell.addEventListener('blur', onBlur, { once: true });
            cell.addEventListener('keydown', (e) => {
                if (e.key === 'Enter') { e.preventDefault(); cell.blur(); }
                else if (e.key === 'Escape') { revertCellToText(cell, originalText); cell.blur(); }
            });
        }
    }

    function createGlobalDropdown(cell, selectedValue, onValueSelect, isObject) {
        const optionsKey = cell.dataset.options;
        const options = dropdownOptions[optionsKey] || [];
        const optionsPanel = document.createElement('div');
        optionsPanel.className = 'custom-dropdown-options--global';
        
        options.forEach(option => {
            const optionText = isObject ? option.nombre_completo : option;
            const optionValue = isObject ? option.cedula : option; // Usaremos 'cedula' para guardar, pero el texto para comparar

            const optionEl = document.createElement('div');
            optionEl.className = 'custom-dropdown-option';
            optionEl.textContent = optionText;
            optionEl.dataset.value = optionText; // El 'value' que ve el usuario es el texto
            
            // Guardamos el valor real (ej. cedula) para la función de guardado
            cell.dataset.realValueToSave = optionValue; 

            if (optionText === selectedValue) optionEl.classList.add('selected');
            optionsPanel.appendChild(optionEl);
        });

        document.body.appendChild(optionsPanel);
        const cellRect = cell.getBoundingClientRect();
        optionsPanel.style.top = `${cellRect.bottom}px`;
        optionsPanel.style.left = `${cellRect.left}px`;
        optionsPanel.style.minWidth = `${cellRect.width}px`;

        const clickOutsideHandler = (e) => {
            if (!optionsPanel.contains(e.target) && e.target !== cell) {
                optionsPanel.remove();
                document.removeEventListener('click', clickOutsideHandler, true);
                onValueSelect(selectedValue); // Revert
            }
        };
        
        optionsPanel.addEventListener('click', (e) => {
            if (e.target.classList.contains('custom-dropdown-option')) {
                optionsPanel.remove();
                document.removeEventListener('click', clickOutsideHandler, true);
                onValueSelect(e.target.dataset.value); // Pasamos el texto
            }
        });
        
        setTimeout(() => document.addEventListener('click', clickOutsideHandler, true), 0);
    }

    function showConfirmationModal(cell, newValue, originalValue) {
        modal.style.display = 'flex';
        const confirmHandler = () => {
            // Ajuste: si es un mentor, el 'newValue' es el texto, pero necesitamos la cédula.
            // La lógica de guardado debe ser más inteligente.
            // Por ahora, 'saveCellData' recibirá el texto 'newValue'.
            saveCellData(cell, newValue);
            revertCellToText(cell, newValue);
            hideModal();
        };
        const cancelHandler = () => {
            revertCellToText(cell, originalValue);
            hideModal();
        };
        const hideModal = () => {
            modal.style.display = 'none';
            confirmButton.removeEventListener('click', confirmHandler);
            cancelButton.removeEventListener('click', cancelHandler);
        };
        confirmButton.addEventListener('click', confirmHandler);
        cancelButton.addEventListener('click', cancelHandler);
    }

    function revertCellToText(cell, text) {
        cell.removeAttribute('contenteditable');
        cell.classList.remove('cell-editing');
        cell.innerHTML = text;
        activeCell = null;
        selectedCell = cell;
        selectedCell.classList.add('cell-selected');
    }

    function saveCellData(cell, newValue) {
        const row = cell.closest('tr');
        const id = row.dataset.id;
        const origen = row.dataset.origen;
        const columnName = cell.dataset.column;
        
        let valueToSave = newValue;

        // --- ¡LÓGICA MEJORADA PARA GUARDAR! ---
        // Si la columna es 'Mentor', buscamos la cédula correspondiente al nombre.
        if (columnName === 'Mentor') {
            const mentorObj = dropdownOptions.mentores_list.find(m => m.nombre_completo === newValue);
            if (mentorObj) {
                valueToSave = mentorObj.cedula; // ¡Enviamos la cédula!
            } else {
                console.error("No se encontró la cédula para el mentor:", newValue);
                // Opcional: revertir y mostrar error
                revertCellToText(cell, cell.dataset.originalValue);
                alert('Error: No se pudo encontrar el mentor seleccionado.');
                return;
            }
        }
        // ... (Aquí iría lógica similar para 'Edad', 'Sexo', etc. si guardas IDs)
        // ...

        cell.classList.add('cell-saving');
        const formData = new FormData();
        formData.append('id', id);
        formData.append('origen', origen);
        formData.append('column', columnName);
        formData.append('value', valueToSave); // Enviamos el valor correcto

        fetch('/desktop/api/update_cell_encuentro.php', { method: 'POST', body: formData })
            .then(response => response.json())
            .then(data => {
                if (data.status === 'success') {
                    cell.classList.add('cell-saved');
                    const recordIndex = allData.findIndex(item => item.id == id);
                    if (recordIndex > -1) {
                        allData[recordIndex][columnName] = newValue; // Guardamos el texto en la data local
                    }
                } else {
                    throw new Error(data.message || 'Error desconocido');
                }
            })
            .catch(error => {
                console.error('Error al guardar:', error);
                cell.classList.add('cell-error');
                revertCellToText(cell, cell.dataset.originalValue);
                alert('Error al guardar: ' + error.message);
            })
            .finally(() => {
                cell.classList.remove('cell-saving');
                setTimeout(() => cell.classList.remove('cell-saved', 'cell-error'), 2000);
            });
    }

    // --- Inicialización ---
    filterInputs.forEach(input => input.addEventListener('keyup', applyFilters));
    
    table.querySelectorAll('thead th.sortable').forEach((th, i) => {
        th.addEventListener('click', () => sortTableByColumn(i))
    });

    document.getElementById('toggleFilterBtn').addEventListener('click', () => {
        document.querySelector('.filter-row').classList.toggle('visible');
    });
    
    applyFilters(); // Esto inicializa currentViewData y construye la tabla


    // --- 🚀 INICIO: LÓGICA DEL NUEVO MODAL "PREPARAR ENCUENTRO" ---
    
    const prepararModal = document.getElementById('prepararEncuentroModal');
    const prepararBtn = document.getElementById('prepararEncuentroBtn');
    const cancelPrepararBtn = document.getElementById('cancelPrepararBtn');
    const confirmPrepararBtn = document.getElementById('confirmPrepararBtn');
    const listaCandidatosEl = document.getElementById('modal_lista_candidatos').querySelector('ul');
    const fechaEncuentroInput = document.getElementById('modal_fecha_encuentro');
    const obreroSelect = document.getElementById('modal_obrero_cedula');
    const contadorEl = document.getElementById('candidatos-contador');

    // Cargar Opciones de Obreros (Mentores)
    function cargarObrerosDropdown() {
        obreroSelect.innerHTML = '<option value="">-- Seleccione un obrero --</option>'; // Limpiar
        dropdownOptions.mentores_list.forEach(mentor => {
            const option = document.createElement('option');
            option.value = mentor.cedula; // El valor es la cédula
            option.textContent = mentor.nombre_completo; // El texto es el nombre
            obreroSelect.appendChild(option);
        });
    }

    // Poblar la lista de candidatos en el modal
    function poblarListaModal() {
        listaCandidatosEl.innerHTML = ''; // Limpiar lista
        if (allData.length === 0) {
             listaCandidatosEl.innerHTML = '<li>No hay candidatos en "Pre-encuentro".</li>';
             return;
        }

        allData.forEach(item => {
            const li = document.createElement('li');
            li.innerHTML = `
                <label>
                    <input type="checkbox" class="modal-candidato-check" 
                           data-alma-id="${item.alma_id}" 
                           data-id="${item.id}" 
                           data-origen="${item.origen}">
                    ${item.Nombre} ${item.Apellido} 
                    <small>(${item.Mentor || 'Sin mentor'})</small>
                </label>
            `;
            listaCandidatosEl.appendChild(li);
        });
        actualizarContador();
    }

    // Actualizar contador de seleccionados
    function actualizarContador() {
        const seleccionados = listaCandidatosEl.querySelectorAll('.modal-candidato-check:checked').length;
        contadorEl.textContent = `Seleccionados: ${seleccionados}`;
    }

    // Abrir el modal
    prepararBtn.addEventListener('click', () => {
        // Cargar fecha guardada (si existe)
        const fechaGuardada = localStorage.getItem('ultimaFechaEncuentro');
        if (fechaGuardada) {
            fechaEncuentroInput.value = fechaGuardada;
        }

        // Cargar obreros y candidatos
        cargarObrerosDropdown();
        poblarListaModal();
        
        prepararModal.style.display = 'flex';
    });

    // Cerrar el modal
    cancelPrepararBtn.addEventListener('click', () => {
        prepararModal.style.display = 'none';
    });

    // Escuchar cambios en los checkboxes para actualizar contador
    listaCandidatosEl.addEventListener('change', (e) => {
        if (e.target.classList.contains('modal-candidato-check')) {
            actualizarContador();
        }
    });

    // Confirmar y enviar
    confirmPrepararBtn.addEventListener('click', () => {
        const fecha_encuentro = fechaEncuentroInput.value;
        const obrero_cedula = obreroSelect.value;
        const checksSeleccionados = listaCandidatosEl.querySelectorAll('.modal-candidato-check:checked');
        
        // Validaciones
        if (!fecha_encuentro) {
            alert('Por favor, seleccione una fecha para el encuentro.');
            return;
        }
        if (!obrero_cedula) {
            alert('Por favor, seleccione un obrero responsable.');
            return;
        }
        if (checksSeleccionados.length === 0) {
            alert('Por favor, seleccione al menos un participante.');
            return;
        }

        // Guardar la fecha para la próxima vez
        localStorage.setItem('ultimaFechaEncuentro', fecha_encuentro);

        // Construir la lista de participantes
        const participantes = [];
        checksSeleccionados.forEach(check => {
            participantes.push({
                alma_id: check.dataset.almaId,
                id: check.dataset.id,         // ID de la fila (ej. en ETAPA_ACOMPANAMIENTO)
                origen: check.dataset.origen   // 'Acompañamiento' o 'Formación (Repite)'
            });
        });

        const data = {
            fecha_encuentro,
            obrero_cedula,
            participantes
        };

        // Mostrar feedback de carga
        confirmPrepararBtn.disabled = true;
        confirmPrepararBtn.textContent = 'Guardando...';

        // Enviar al API
        fetch('/desktop/api/crear_encuentro.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json'
            },
            body: JSON.stringify(data)
        })
        .then(response => response.json())
        .then(result => {
            if (result.status === 'success') {
                alert('¡Encuentro creado con éxito! La página se recargará.');
                location.reload(); // Recargar la página para ver la lista actualizada
            } else {
                throw new Error(result.message || 'Error desconocido al crear el encuentro.');
            }
        })
        .catch(error => {
            console.error('Error:', error);
            alert('Error al guardar: ' + error.message);
            confirmPrepararBtn.disabled = false;
            confirmPrepararBtn.textContent = 'Confirmar Participantes';
        });
    });

    // --- FIN: LÓGICA DEL NUEVO MODAL ---

});
</script>

<?php
require_once '../../includes/footer.php';
if (isset($conn) && $conn instanceof mysqli) {
    try {
        @$conn->close();
    } catch (Throwable $e) {}
}
?>