<?php
require_once '../includes/auth_check.php';
require_once '../includes/db_connection.php';

$page_title = 'GESTIONAR REGISTROS DE ALMAS';

// --- Lógica para el enlace de "volver" ---
$back_link = 'dashboard.php';
if (isset($_GET['tab'])) {
    $back_link .= '?tab=' . urlencode($_GET['tab']);
}

$almas_list = [];
$error_message = '';

try {
    // SQL para mostrar TODOS los registros (como se requiere para eliminar_almas.php)
    $sql = "
        SELECT
            a.alma_id,
            a.cedula AS `Cédula`,
            a.nombre AS `Nombre`,
            a.apellido AS `Apellido`,
            a.telefono AS `Teléfono`,
            CASE WHEN ea.alma_id IS NOT NULL THEN 'Sí' ELSE 'No' END AS `Alcance`,
            CASE WHEN eac.alma_id IS NOT NULL THEN 'Sí' ELSE 'No' END AS `Acompañamiento`,
            CASE WHEN ef.alma_id IS NOT NULL THEN 'Sí' ELSE 'No' END AS `Formación`
        FROM
            ALMAS a
        LEFT JOIN (SELECT DISTINCT alma_id FROM ETAPA_ALCANCE) ea ON a.alma_id = ea.alma_id
        LEFT JOIN (SELECT DISTINCT alma_id FROM ETAPA_ACOMPANAMIENTO) eac ON a.alma_id = eac.alma_id
        LEFT JOIN (SELECT DISTINCT alma_id FROM ETAPA_FORMACION) ef ON a.alma_id = ef.alma_id
        GROUP BY a.alma_id
        ORDER BY a.nombre, a.apellido;
    ";
    $result = $conn->query($sql);
    while ($row = $result->fetch_assoc()) {
        $almas_list[] = $row;
    }
} catch (Exception $e) {
    $error_message = "Error al cargar los datos: " . $e->getMessage();
}

require_once '../includes/sidebar.php';
?>
<link rel="stylesheet" href="../assets/css/tablas.css">
<link rel="stylesheet" href="assets/css/gestion.css">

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
        <div class="page-title-wrapper">
            <h1><?php echo mb_strtoupper($page_title); ?></h1>
            <p id="record-count" class="record-counter"></p>
        </div>
        <div class="header-actions">
            <button id="toggleColumnFiltersBtn" title="Columnas">🗂️</button>
            <button id="toggleFilterBtn" title="Filtrar">🔍</button>
        </div>
    </div>

    <?php if (!empty($error_message)): ?>
        <div class="mensaje error"><?php echo htmlspecialchars($error_message); ?></div>
    <?php endif; ?>

    <div id="status-message"></div>

    <div class="column-toggle-container" style="display: none;"></div>

    <div class="table-container">
        <table class="excel-style" id="almas-table">
            <thead>
                <tr>
                    <th><input type="checkbox" id="select-all"></th> <?php
                    $columns = ['alma_id', 'Cédula', 'Nombre', 'Apellido', 'Teléfono', 'Alcance', 'Acompañamiento', 'Formación', 'Acción'];
                    foreach ($columns as $col) {
                        $sortable_class = ($col !== 'Acción') ? 'sortable' : '';
                        echo "<th class='$sortable_class' data-column-name='$col'>".htmlspecialchars($col)."</th>";
                    }
                    ?>
                </tr>
                <tr class="filter-row">
                    <th></th> <?php
                    foreach ($columns as $col) {
                        if ($col === 'Acción') {
                            echo "<th></th>";
                        } else {
                            echo "<th data-column-name='$col'><input type=\"text\" placeholder=\"Filtrar...\"></th>";
                        }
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
        <h3>Confirmar Acción</h3>
        <p id="modal-text">¿Está seguro de que desea eliminar este registro?</p>
        <div class="modal-buttons">
            <button id="cancelButton" class="btn-cancel">Cancelar</button>
            <button id="confirmButton">Confirmar</button>
        </div>
    </div>
</div>
<div id="toast-container"></div>

<div id="revertModal" class="modal-overlay">
    <div class="modal-content">
        <h3>CAMBIO DE ETAPA</h3>
        <p>¿DESEAS REGRESAR ESTA ALMA A LA ETAPA ANTERIOR?</p>
        <p style="font-size: 0.9em; color: #666;">Si selecciona <strong>SI</strong>, se eliminarán los datos de esta etapa y el registro volverá a aparecer como pendiente en la etapa anterior.</p>
        <div class="modal-buttons">
            <button id="btnRevertNo" class="btn-delete">ELIMINAR ETAPA</button>
            <button id="btnRevertYes" class="btn-merge" style="background-color: #0075ff;">CANCELAR</button>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    let allData = <?php echo json_encode($almas_list ?? []); ?>;
    let currentViewData = [...allData];

    const table = document.getElementById('almas-table');
    const tableBody = table.querySelector('tbody');
    const recordCountEl = document.getElementById('record-count');
    
    // 🚨 CORRECCIÓN: La definición de filterInputs se había eliminado por error.
    const filterInputs = document.querySelectorAll('#almas-table .filter-row input');
    const statusMessage = document.getElementById('status-message');

    // Elementos de Fusión y Selección
    const selectAllCheckbox = document.getElementById('select-all');

    // Elementos de la Modal de Confirmación (Delete/Final Merge)
    const confirmationModal = document.getElementById('confirmationModal');
    const modalText = document.getElementById('modal-text');
    const confirmButton = document.getElementById('confirmButton');
    const cancelButton = document.getElementById('cancelButton');
    
    let currentAction = null; // 'delete' o 'merge'
    let currentData = null;   // Datos para la acción actual

    // --- FUNCIONES DE UTILIDAD GENERAL ---
    
    function showLoader() {
        const fullPageLoader = document.getElementById('full-page-loader');
        if (fullPageLoader) { fullPageLoader.style.display = 'flex'; }
    }

    function hideLoader() {
        const fullPageLoader = document.getElementById('full-page-loader');
        if (fullPageLoader) { fullPageLoader.style.display = 'none'; }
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

    function showMessage(message, type) {
        statusMessage.textContent = message;
        statusMessage.className = `status-message ${type}`;
        statusMessage.style.display = 'block';
        setTimeout(() => {
            statusMessage.style.display = 'none';
            statusMessage.className = 'status-message';
        }, 5000);
    }
    
    // Función de ayuda para obtener valores de forma robusta (copia de limpieza_duplicados.php)
    const getValueFromRecord = (record, field) => {
        if (!record) return '';
        const capitalizedKey = field.charAt(0).toUpperCase() + field.slice(1);
        return record[field] || record[capitalizedKey] || '';
    };

    // --- LÓGICA DE MODALES Y ACCIONES ---


    // Función de la modal de confirmación unificada (Delete / Merge Final)
    function showConfirmationModal(type, ids) {
        currentAction = type;
        currentData = { selectedIds: ids };
        
        const hideModal = () => {
            confirmationModal.classList.remove('show');
            confirmButton.removeEventListener('click', confirmHandler);
            cancelButton.removeEventListener('click', cancelHandler);
            document.removeEventListener('keydown', handleEscapeKey);
            currentAction = null;
            currentData = null;
        };

        const handleEscapeKey = (e) => {
            if (e.key === 'Escape') hideModal();
        };
        
        const confirmHandler = () => {
            hideModal();
            
            let apiUrl = '';
            let successMessage = '';
            let errorMessage = '';
            let payload = {};

            if (type === 'delete') {
                const idToDelete = ids[0];
                apiUrl = 'api/eliminar_alma.php';
                payload = new FormData();
                payload.append('alma_id', idToDelete);
                successMessage = `Registro ${idToDelete} eliminado exitosamente.`;
                errorMessage = 'Error al eliminar: ';
            }

            showLoader();
            
            fetch(apiUrl, { 
                method: 'POST', 
                body: payload,
                headers: {}
            })
            .then(response => {
                if (!response.ok) {
                    return response.text().then(text => { throw new Error(text); });
                }
                return response.json();
            })
            .then(data => {
                if (data.status === 'success') {
                    if (type === 'delete') {
                        allData = allData.filter(item => item.alma_id != ids[0]);
                    }
                    
                    applyFilters();
                    showMessage(successMessage, 'success');
                } else {
                    showMessage(errorMessage + (data.message || 'Error desconocido.'), 'error');
                }
            })
            .catch(error => {
                const displayError = error.message.includes('SyntaxError') ? 
                    'Error de JSON (respuesta no válida del servidor).' : 
                    `Error: ${error.message.substring(0, 100)}`;
                showMessage(`Error crítico: ${displayError}`, 'error');
                console.error('Error de ejecución:', error);
            })
            .finally(() => {
                hideLoader();
            });
        };

        const cancelHandler = () => hideModal();

        // --- CONFIGURACIÓN DE LA MODAL (Texto y Botones) ---
        
        let headerText = 'Confirmar Acción';
        let bodyText = '¿Está seguro de que desea realizar esta acción?';
        const isSingleDelete = type === 'delete' && ids.length === 1;

        if (isSingleDelete) {
            const row = tableBody.querySelector(`tr[data-id="${ids[0]}"]`);
            const nombre = row ? row.cells[3].textContent : 'Registro';
            const apellido = row ? row.cells[4].textContent : '';
            headerText = 'Confirmar Eliminación';
            bodyText = `¿Está seguro de que desea **ELIMINAR** a <strong>"${nombre} ${apellido}"</strong> (ID: ${ids[0]})?<br><br>¡ATENCIÓN! Esta acción es **IRREVERSIBLE** y eliminará todos los registros asociados en **ALMAS** y todas las tablas **ETAPA**.`;
            confirmButton.textContent = 'Eliminar';
        } else {
             return;
        }
        
        confirmationModal.classList.add('show');
        modalText.innerHTML = bodyText;

        confirmButton.removeEventListener('click', confirmHandler);
        cancelButton.removeEventListener('click', hideModal);
        document.removeEventListener('keydown', handleEscapeKey);
        
        confirmButton.addEventListener('click', confirmHandler);
        cancelButton.addEventListener('click', cancelHandler);
        document.addEventListener('keydown', handleEscapeKey);
    }
    
    // --- LÓGICA DE LA TABLA Y FILTROS (COPIA DE LAS FUNCIONES NECESARIAS) ---

    function updateRecordCount() {
        if (!recordCountEl) return;
        const totalRows = allData.length;
        const visibleRows = currentViewData.length;
        recordCountEl.textContent = totalRows === visibleRows 
            ? `Mostrando ${totalRows} registros.`
            : `Mostrando ${visibleRows} de ${totalRows} registros.`;
    }

    const toggleColumn = (colIndex, show) => {
        const headersToToggle = table.querySelectorAll(`thead tr th:nth-child(${parseInt(colIndex) + 1})`);
        headersToToggle.forEach(cell => cell.style.display = show ? '' : 'none');
        table.querySelectorAll('tbody tr').forEach(row => {
            if (row.children[colIndex]) row.children[colIndex].style.display = show ? '' : 'none';
        });
    };

   function sortTableByColumn(header) {
        const columnName = header.dataset.columnName;
        if (!columnName) return;

        const newDirection = header.dataset.sortDirection === 'asc' ? 'desc' : 'asc';
        const directionModifier = newDirection === 'asc' ? 1 : -1;

        table.querySelectorAll('thead th.sortable').forEach(th => th.removeAttribute('data-sort-direction'));
        header.dataset.sortDirection = newDirection;

        // --- START: Custom Stage Sorting Logic ---
        const stageColumns = ['Alcance', 'Acompañamiento', 'Formación'];
        if (stageColumns.includes(columnName)) {
            
            const getStageScore = (item) => {
                const hasAlcance = item['Alcance'] === 'Sí';
                const hasAcompanamiento = item['Acompañamiento'] === 'Sí';
                const hasFormacion = item['Formación'] === 'Sí';

                let hasPrimaryStage = false;
                if (columnName === 'Alcance') hasPrimaryStage = hasAlcance;
                if (columnName === 'Acompañamiento') hasPrimaryStage = hasAcompanamiento;
                if (columnName === 'Formación') hasPrimaryStage = hasFormacion;

                if (!hasPrimaryStage) {
                    return 99; // Push to the bottom
                }

                // Score is the number of total stages the person is in
                return (hasAlcance ? 1 : 0) + (hasAcompanamiento ? 1 : 0) + (hasFormacion ? 1 : 0);
            };

            currentViewData.sort((a, b) => {
                const scoreA = getStageScore(a);
                const scoreB = getStageScore(b);

                if (scoreA !== scoreB) {
                    return (scoreA - scoreB) * directionModifier;
                }
                // If scores are equal, sort by name as a secondary criterion
                return (a['Nombre'] || '').localeCompare(b['Nombre'] || '');
            });

        } else { // --- Original Sorting Logic for other columns ---
            currentViewData.sort((a, b) => {
                const valA = a[columnName] || '';
                const valB = b[columnName] || '';
                
                if (columnName === 'alma_id') {
                    return (parseInt(valA, 10) - parseInt(valB, 10)) * directionModifier;
                }

                if (!isNaN(valA) && !isNaN(valB) && valA !== '' && valB !== '') {
                    return (parseFloat(valA) - parseFloat(valB)) * directionModifier;
                }

                return valA.toString().localeCompare(valB.toString(), 'es', { numeric: true }) * directionModifier;
            });
        }
        // --- END: Custom Stage Sorting Logic ---
        
        rebuildTableBody(currentViewData);
    }

    function setupTableSorting() {
        table.querySelectorAll('thead th.sortable').forEach((header) => {
            header.addEventListener('click', () => sortTableByColumn(header));
        });
    }

    function setupFilterToggle() {
        const toggleBtn = document.getElementById('toggleFilterBtn');
        const filterRow = document.querySelector('#almas-table .filter-row');
        if (toggleBtn && filterRow) {
            toggleBtn.addEventListener('click', () => {
                // Lógica copiada de alcance.php para un comportamiento consistente
                const isVisible = filterRow.classList.toggle('visible');
                toggleBtn.classList.toggle('active', isVisible);

                // Si la fila de filtros se está ocultando (!isVisible),
                // limpiamos los valores de los inputs y aplicamos los filtros para resetear la tabla.
                if (!isVisible) {
                    filterInputs.forEach(input => input.value = '');
                    applyFilters();
                }
            });
        }
    }
    
    function applyFilters() {
        const textFilters = Array.from(filterInputs).map((input, index) => ({
            text: input.value.toLowerCase().trim(),
            columnName: table.querySelector(`thead tr:first-child th:nth-child(${index + 2})`).dataset.columnName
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


    function rebuildTableBody(dataToRender) {
        tableBody.innerHTML = '';
        if (dataToRender.length === 0) {
            const colCount = table.querySelector('thead tr:first-child').children.length;
            tableBody.innerHTML = `<tr><td colspan="${colCount}" style="text-align: center; padding: 20px;">No se encontraron registros.</td></tr>`;
            updateRecordCount();
            return;
        }

        // Helper para generar celdas de etapa interactivas
        const getStageCell = (value, stage, almaId) => {
            if (value === 'Sí') {
                return `<td class="stage-cell-active" onclick="handleStageClick(${almaId}, '${stage}')">${value}</td>`;
            }
            return `<td>${value || 'No'}</td>`;
        };

        const rowsHtml = dataToRender.map(item => `
            <tr data-id="${item.alma_id}">
                <td><input type="checkbox" class="row-checkbox" name="selected_ids[]" value="${item.alma_id}"></td>
                <td>${item.alma_id || ''}</td>
                <td>${item['Cédula'] || ''}</td>
                <td>${item['Nombre'] || ''}</td>
                <td>${item['Apellido'] || ''}</td>
                <td>${item['Teléfono'] || ''}</td>
                ${getStageCell(item['Alcance'], 'alcance', item.alma_id)}
                ${getStageCell(item['Acompañamiento'], 'acompanamiento', item.alma_id)}
                ${getStageCell(item['Formación'], 'formacion', item.alma_id)}
                <td><button class="btn-delete" data-id="${item.alma_id}">Eliminar</button></td>
            </tr>
        `).join('');
        tableBody.innerHTML = rowsHtml;
        updateRecordCount();
        
        // Aplica el estado de las columnas ocultas
        const columnToggles = document.querySelectorAll('.column-toggle-container input[data-column-index]');
        columnToggles.forEach(checkbox => {
            if (!checkbox.checked) {
                toggleColumn(checkbox.dataset.columnIndex, false);
            }
        });
    }

    // --- LÓGICA DE REVERSIÓN DE ETAPAS ---
    let currentRevertTarget = null;

    window.handleStageClick = (almaId, stage) => {
        const record = allData.find(r => r.alma_id == almaId);
        if (!record) return;

        // Validar restricciones jerárquicas
        if (stage === 'alcance' && record['Acompañamiento'] === 'Sí') {
            showToast("⚠️ No puedes revertir Alcance porque el alma ya está en Acompañamiento. Debes revertir Acompañamiento primero.", 'error');
            return;
        }
        if (stage === 'acompanamiento' && record['Formación'] === 'Sí') {
            showToast("⚠️ No puedes revertir Acompañamiento porque el alma ya está en Formación. Debes revertir Formación primero.", 'error');
            return;
        }

        currentRevertTarget = { almaId, stage };
        revertModal.classList.add('show');
    };

    btnRevertYes.addEventListener('click', () => {
        revertModal.classList.remove('show');
        currentRevertTarget = null;
    });

    btnRevertNo.addEventListener('click', () => {
        if (!currentRevertTarget) return;
        
        showLoader();
        revertModal.classList.remove('show');

        fetch('../app/api/regresar_etapa.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ alma_id: currentRevertTarget.almaId, etapa: currentRevertTarget.stage })
        })
        .then(r => r.json())
        .then(data => {
            if (data.status === 'success') {
                showMessage(data.message, 'success');
                setTimeout(() => window.location.reload(), 1500);
            } else {
                showMessage(data.message, 'error');
            }
        })
        .catch(e => showMessage('Error de conexión', 'error'))
        .finally(() => hideLoader());
    });
    
    function setupColumnToggles() {
        const headers = table.querySelectorAll('thead tr:first-child th');
        const toggleContainer = document.querySelector('.column-toggle-container');
        if (!toggleContainer) return;

        toggleContainer.innerHTML = ''; // Clear the container

        const columnToggleLabelsWrapper = document.createElement('div');
        columnToggleLabelsWrapper.classList.add('column-toggle-labels-wrapper');

        headers.forEach((header, index) => {
            const headerText = header.textContent.trim();
            if (!headerText || headerText === 'Acción' || headerText === '') return;
            
            const checkboxId = `toggle-col-${index}`;
            const checkbox = document.createElement('input');
            checkbox.type = 'checkbox';
            checkbox.id = checkboxId;
            checkbox.checked = true;
            checkbox.dataset.columnIndex = index;

            const label = document.createElement('label');
            label.htmlFor = checkboxId;
            label.appendChild(checkbox);
            label.appendChild(document.createTextNode(` ${headerText}`));
            
            columnToggleLabelsWrapper.appendChild(label);

            checkbox.addEventListener('change', (e) => {
                toggleColumn(e.target.dataset.columnIndex, e.target.checked);
            });
        });
        toggleContainer.appendChild(columnToggleLabelsWrapper);
    }
    
    function setupMasterFilterToggle() {
        const masterBtn = document.getElementById('toggleColumnFiltersBtn');
        const toggleContainer = document.querySelector('.column-toggle-container');
        if (masterBtn && toggleContainer) {
            toggleContainer.style.display = 'none'; // Asegura que esté oculto al inicio
            masterBtn.classList.remove('active');

            masterBtn.addEventListener('click', () => {
                const isVisible = toggleContainer.style.display !== 'none';
                toggleContainer.style.display = isVisible ? 'none' : '';
                masterBtn.classList.toggle('active', !isVisible);
            });
        }
    }


    // --- Setup de Event Listeners ---
    
    // Botón de Eliminar (individual)
    tableBody.addEventListener('click', (e) => {
        if (e.target.classList.contains('btn-delete')) {
            const button = e.target;
            const almaId = button.dataset.id;
            const selectedIds = [almaId]; // Solo el ID a eliminar
            
            showConfirmationModal('delete', selectedIds);
        }
    });

    // --- INICIALIZACIÓN ---
    filterInputs.forEach((input) => {
        input.addEventListener('keyup', applyFilters);
    });
    setupFilterToggle();
    setupTableSorting();
    setupColumnToggles();
    setupMasterFilterToggle();
    rebuildTableBody(allData);
    hideLoader();
});
</script>

<?php
require_once '../includes/footer.php';
if (isset($conn)) $conn->close();
?>
