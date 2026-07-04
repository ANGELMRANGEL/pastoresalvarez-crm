<?php
require_once '../includes/auth_check.php';
require_once '../includes/db_connection.php';

// --- LÓGICA DE EVENTO ACTIVO ---
$evento_activo = null;
$error_message = '';
$encuentristas_list = [];
$dropdown_data = [];

try {
    // 1. Buscar un evento activo
    $evento_sql = "SELECT * FROM ENCUENTROS WHERE culminado = 0 LIMIT 1";
    $result = $conn->query($evento_sql);
    if ($result && $result->num_rows > 0) {
        $evento_activo = $result->fetch_assoc();
        $evento_id_activo = $evento_activo['id'];
    }

    // 2. Cargar datos para los menús desplegables
    $dropdown_data['bool_options'] = ['   ', 'No', 'Sí'];
    $dropdown_data['pago_options'] = ['   ','Efectivo', 'Pagomovil'];

    // 3. Si hay un evento, cargar la lista fusionada
    if ($evento_activo) {
        $fecha_evento_dt = new DateTime($evento_activo['fecha']);
        $fecha_formateada = $fecha_evento_dt->format('d/m/Y');
        $page_title = mb_strtoupper(htmlspecialchars($evento_activo['nombre_evento']) . ' DEL ' . $fecha_formateada);
        $back_link = 'dashboard.php';
 
        $sql = "
            SELECT
                a.alma_id,
                a.cedula AS `Cedula`,
                a.nombre AS `Nombre`,
                a.apellido AS `Apellido`,
                a.sexo AS `Sexo`,
                COALESCE(CONCAT(SUBSTRING_INDEX(ao_form.nombre, ' ', 1), ' ', SUBSTRING_INDEX(ao_form.apellido, ' ', 1)), CONCAT(SUBSTRING_INDEX(ao_acomp.nombre, ' ', 1), ' ', SUBSTRING_INDEX(ao_acomp.apellido, ' ', 1))) AS `Mentor`,
                COALESCE(o_form.cedula, o_acomp.cedula) AS `MentorCedula`,
                CASE
                    WHEN enc.id IS NOT NULL THEN 'Participante'
                    WHEN ef.id IS NOT NULL THEN 'Repite'
                    ELSE esa.estatus
                END AS Estatus,
                COALESCE(enc.confirma, 0) AS confirma,
                enc.pago,
                enc.referencia,
                COALESCE(enc.asistio, 0) AS asistio,
                COALESCE(enc.bautizado, 0) AS bautizado,
                (CASE WHEN enc.id IS NOT NULL THEN 1 ELSE 0 END) AS es_participante,
                COALESCE(enc.id, ef.id, ea.id) AS origen_id,
                CASE
                    WHEN enc.id IS NOT NULL THEN 'Encuentrista'
                    WHEN ef.id IS NOT NULL THEN 'Formacion'
                    ELSE 'Acompañamiento'
                END AS origen_tabla
            FROM ALMAS a
            LEFT JOIN ETAPA_ACOMPANAMIENTO ea ON a.alma_id = ea.alma_id
            LEFT JOIN ESTATUS_DE_ACOMPANAMIENTO esa ON ea.estatus_acompanamiento_id = esa.id
            LEFT JOIN OBREROS o_acomp ON ea.cedula_acompanante = o_acomp.cedula
            LEFT JOIN ALMAS ao_acomp ON o_acomp.cedula = ao_acomp.cedula
            LEFT JOIN ETAPA_FORMACION ef ON a.alma_id = ef.alma_id
            LEFT JOIN OBREROS o_form ON ef.cedula_mentor = o_form.cedula
            LEFT JOIN ALMAS ao_form ON o_form.cedula = ao_form.cedula
            LEFT JOIN ENCUENTRISTAS enc ON a.alma_id = enc.alma_id AND enc.encuentro_id = ?
            WHERE
                enc.id IS NOT NULL 
                OR (esa.estatus = 'Pre-encuentro')
                OR (ef.repite_encuentro = 1)
            ORDER BY es_participante DESC, a.nombre ASC;
        ";

        $stmt = $conn->prepare($sql);
        if ($stmt === FALSE) throw new Exception("Error al preparar la consulta: " . $conn->error);
        $stmt->bind_param("i", $evento_id_activo);
        $stmt->execute();
        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) {
            $encuentristas_list[] = $row;
        }
        $stmt->close();

    } else {
        $page_title = 'PLANIFICAR NUEVO ENCUENTRO';
        $back_link = 'dashboard.php';
    }

} catch (Exception $e) {
    $error_message = "Error al cargar los datos: " . $e->getMessage();
}

require_once '../includes/sidebar.php';
?>
<link rel="stylesheet" href="../assets/css/tablas.css">
<link rel="stylesheet" href="assets/css/gestion.css">
<link rel="stylesheet" href="assets/css/encuentros.css">


<div id="full-page-loader" class="full-page-loader"><div class="loader-dots"></div></div>

<?php if (!$evento_activo): ?>
<div id="crearEventoModal" class="modal-overlay" style="display: flex;">
    <div class="modal-content" style="max-width: 450px;">
        <div class="modal-header">
            <h2 style="margin:0;">Planificar Nuevo Encuentro</h2>
        </div>
        <div class="modal-body">
            <p style="text-align:center; margin-bottom: 20px;">No hay ningún encuentro activo actualmente.</p>
            <div id="crear-error-msg" class="mensaje error" style="display:none;"></div>
            <form id="crearEventoForm">
                <div class="form-group">
                    <label for="evento_nombre">Nombre del Encuentro:</label>
                    <input type="text" id="evento_nombre" class="form-control" required placeholder="Ej: Encuentro Varones 2025">
                </div>
                <div class="form-group">
                    <label for="evento_fecha">Fecha del Encuentro:</label>
                    <input type="text" id="evento_fecha" class="form-control" required placeholder="DD/MM/AAAA">
                </div>
                <div style="display:flex; justify-content: flex-end; gap: 10px; margin-top: 25px;">
                    <button type="submit" id="guardarEventoBtn" class="btn btn-primary">Planificar Encuentro</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<?php if ($evento_activo): ?>
<div class="container container--compact">
    <div class="page-header">
        <a href="<?php echo $back_link; ?>" class="btn-back">⬅</a>
        <div class="page-title-container">
            <h1><?php echo $page_title; ?></h1>
            <p id="record-count" class="record-counter"></p>
        </div>
        <div class="button-header">
            <button id="culminarEventoBtn" style="background-color: #dc3545; color: white;">Finalizado</button>
            <button id="edit-title-btn" title="Editar Nombre y Fecha">✏️</button>
            <button id="resumenBtn" title="Ver Resumen de Estadísticas">📊</button>
            <button id="toggleFilterBtn">🔍</button>
        </div>
    </div>

    <?php if (!empty($error_message)): ?>
        <div class="mensaje error"><?php echo htmlspecialchars($error_message); ?></div>
    <?php endif; ?>

    <div class="table-container">
        <table class="excel-style" id="encuentristas-table">
            <thead>
                <tr>
                    <th class="sortable" data-column-name="Cedula">Cédula</th>
                    <th class="sortable" data-column-name="Nombre">Nombre</th>
                    <th class="sortable" data-column-name="Apellido">Apellido</th>
                    <th class="sortable" data-column-name="Sexo">Sexo</th>
                    <th class="sortable" data-column-name="Mentor">Acompañante</th>
                    <th class="sortable" data-column-name="Estatus">Estatus</th>
                    <th class="sortable" data-column-name="confirma">Confirma</th>
                    <th class="sortable" data-column-name="pago">Pago</th>
                    <th class="sortable" data-column-name="referencia">Referencia</th>
                    <th class="sortable" data-column-name="asistio">Asistió</th>
                    <th class="sortable" data-column-name="bautizado">Bautizado</th>
                </tr>
                <tr class="filter-row">
                    <?php
                    $columns = ['Cedula', 'Nombre', 'Apellido', 'Sexo', 'Mentor', 'Estatus', 'confirma', 'pago', 'referencia', 'asistio', 'bautizado'];
                    foreach ($columns as $col) echo "<th><input type=\"text\" placeholder=\"Filtrar...\"></th>";
                    ?>
                </tr>
            </thead>
            <tbody></tbody>
        </table>
    </div>
</div>

<div id="editarEventoModal" class="modal-overlay" style="display: none;">
    <div class="modal-content" style="max-width: 400px;">
        <div class="modal-header">
            <h2 style="margin:0;">Editar Encuentro</h2>
        </div>
        <div class="modal-body">
            <div id="editar-error-msg" class="mensaje error" style="display:none;"></div>
            <form id="editarEventoForm">
                <div class="form-group">
                    <label>Nombre:</label>
                    <input type="text" id="edit_evento_nombre" class="form-control" required>
                </div>
                <div class="form-group">
                    <label>Fecha:</label>
                    <input type="text" id="edit_evento_fecha" class="form-control" required placeholder="DD/MM/AAAA">
                </div>
                <div style="display:flex; justify-content: flex-end; gap: 10px; margin-top: 25px;">
                    <button type="button" id="cancelarEditBtn" class="btn btn-secondary">Cancelar</button>
                    <button type="submit" id="actualizarEventoBtn" class="btn btn-primary">Actualizar</button>
                </div>
            </form>
        </div>
    </div>
</div>

<div id="resumenModal" class="modal-overlay" style="display: none;">
    <div class="modal-content" style="max-width: 400px;">
        <div class="modal-header">
            <h2 style="margin:0;">Resumen Estadístico</h2>
        </div>
        <div class="modal-body">
            <table class="user-list-table" style="width:100%; border: 1px solid var(--color-borde);">
                <thead>
                    <tr><th>Estatus</th><th>Mujeres</th><th>Hombres</th></tr>
                </thead>
                <tbody style="text-align:center;">
                    <tr><td>Candidatos</td><td id="candidatas-count">0</td><td id="candidatos-count">0</td></tr>
                    <tr><td>Confirmados</td><td id="confirmadas-count">0</td><td id="confirmados-count">0</td></tr>
                    <tr><td>Pagados</td><td id="pagadas-count">0</td><td id="pagados-count">0</td></tr>
                </tbody>
            </table>
            <div style="display:flex; justify-content: center; margin-top: 20px;">
                <button id="cerrarResumenBtn" class="btn btn-secondary">Cerrar</button>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>
<div id="toast-container"></div>

<script>
const allData = <?php echo json_encode($encuentristas_list ?? []); ?>;
const dropdownOptions = <?php echo json_encode($dropdown_data ?? []); ?>;
const eventoActivoId = <?php echo $evento_activo['id'] ?? 'null'; ?>;

let currentViewData = [];
let activeCell = null;
let selectedCell = null;

document.addEventListener('DOMContentLoaded', () => {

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

    // --- CREAR EVENTO ---
    if (!eventoActivoId) {
        const form = document.getElementById('crearEventoForm');
        document.getElementById('full-page-loader').style.display = 'none';
        
        const modalCrear = document.getElementById('crearEventoModal');
        setTimeout(() => modalCrear.classList.add('show'), 10);
        
        form.addEventListener('submit', (e) => {
            e.preventDefault();
            const btn = document.getElementById('guardarEventoBtn');
            btn.disabled = true; btn.textContent = 'Guardando...';
            
            const nombre = document.getElementById('evento_nombre').value;
            const fecha = document.getElementById('evento_fecha').value;

            if (!/^\d{2}\/\d{2}\/\d{4}$/.test(fecha)) {
                showToast('Formato de fecha inválido (DD/MM/AAAA)', 'error');
                btn.disabled = false; btn.textContent = 'Planificar Encuentro';
                return;
            }

            fetch('api/api_encuentros.php', {
                method: 'POST', headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'crear', nombre_evento: nombre, fecha: fecha })
            })
            .then(r => r.json())
            .then(data => {
                if (data.status === 'success') {
                    modalCrear.classList.remove('show');
                    location.reload();
                }
                else showToast(data.message, 'error');
            })
            .catch(e => showToast(e.message, 'error'))
            .finally(() => { 
                btn.disabled = false; 
                btn.textContent = 'Planificar Encuentro';
            });
        });
        return;
    }

    // --- GESTIÓN DE TABLA ---
    const table = document.getElementById('encuentristas-table');
    const tableBody = table.querySelector('tbody');
    const fullPageLoader = document.getElementById('full-page-loader');

    function rebuildTableBody(dataToRender) {
        tableBody.innerHTML = '';
        if (dataToRender.length === 0) {
            tableBody.innerHTML = '<tr><td colspan="11" style="text-align: center; padding: 20px;">No se encontraron registros.</td></tr>';
            updateRecordCount();
            fullPageLoader.style.display = 'none';
            return;
        }

        const rowsHtml = dataToRender.map(item => {
            const isParticipante = parseInt(item.es_participante, 10) === 1;
            const rowClass = isParticipante ? 'participante-row' : 'candidato-row';
            const confirmaTxt = parseInt(item.confirma, 10) === 1 ? 'Sí' : 'No';
            const pagoVal = item.pago;
            const asistioTxt = parseInt(item.asistio, 10) === 1 ? 'Sí' : 'No';
            const bautizadoTxt = parseInt(item.bautizado, 10) === 1 ? 'Sí' : 'No';
            
            // Lógica de celdas bloqueadas (EXCEPTO CONFIRMA que siempre es editable)
            const cellDisabledClass = !isParticipante ? 'cell-disabled' : '';
            const cellDisabledData = !isParticipante ? 'data-editable="false"' : 'data-editable="true"';

            return `
                <tr class="${rowClass}" 
                    data-alma-id="${item.alma_id}" 
                    data-es-participante="${item.es_participante}" 
                    data-mentor-cedula="${item.MentorCedula || ''}"
                    data-origen-tabla="${item.origen_tabla}"
                    data-origen-id="${item.origen_id}">
                    
                    <td data-column="Cedula" data-editable="false">${item['Cedula'] || ''}</td>
                    <td data-column="Nombre" data-editable="false">${item['Nombre'] || ''}</td>
                    <td data-column="Apellido" data-editable="false">${item['Apellido'] || ''}</td>
                    <td data-column="Sexo" data-editable="false">${item['Sexo'] || ''}</td>
                    <td data-column="Mentor" data-editable="false">${item['Mentor'] || ''}</td>
                    <td data-column="Estatus" data-editable="false">${item['Estatus'] || ''}</td>
                    
                    <td data-column="confirma" data-editable="true" data-type="select" data-options="bool_options">${confirmaTxt}</td>
                    
                    <td data-column="pago" ${cellDisabledData} data-type="select" data-options="pago_options" class="${cellDisabledClass}">${pagoVal || ''}</td>
                    <td data-column="referencia" ${cellDisabledData} class="${cellDisabledClass}">${item['referencia'] || ''}</td>
                    <td data-column="asistio" ${cellDisabledData} data-type="select" data-options="bool_options" class="${cellDisabledClass}">${asistioTxt}</td>
                    <td data-column="bautizado" ${cellDisabledData} data-type="select" data-options="bool_options" class="${cellDisabledClass}">${bautizadoTxt}</td>
                </tr>
            `;
        }).join('');
        tableBody.innerHTML = rowsHtml;
        updateRecordCount();
        fullPageLoader.style.display = 'none';
    }

    // --- EDICIÓN Y GUARDADO AUTOMÁTICO ---
    table.addEventListener('click', (e) => {
        if (e.target.closest('.custom-dropdown-options--global')) return;

        const clickedCell = e.target.closest('td');
        if (!clickedCell || clickedCell === activeCell) return;

        // Si hay una celda activa, ciérrala
        if (activeCell) {
            revertCellToText(activeCell, activeCell.dataset.originalValue || activeCell.textContent.trim(), false);
        }
        
        if (selectedCell) {
            selectedCell.classList.remove('cell-selected');
            selectedCell = null;
        }

        // Verificar si es editable
        if (clickedCell.dataset.editable === 'true') {
            makeCellEditable(clickedCell); 
        } else if (clickedCell.classList.contains('cell-disabled')) {
            // Ya no bloqueamos la interfaz, pero visualmente se ve gris
            // Si el usuario insiste en dar clic, le recordamos:
            // alert('Confirma asistencia primero.'); // Opcional, o simplemente no hacer nada.
        }
    });

    function makeCellEditable(cell) {
        activeCell = cell;
        selectedCell = null;
        cell.classList.remove('cell-selected');
        cell.classList.add('cell-editing');
        const originalText = cell.textContent.trim();
        cell.dataset.originalValue = originalText;

        // Función de guardado directo (SIN CONFIRMACIÓN)
        const handleEditEnd = (newValue) => {
            if (activeCell) {
                if (newValue !== originalText) {
                    saveCellData(activeCell, newValue); // Guardar cambios
                    revertCellToText(activeCell, newValue, true); // Actualizar visualmente
                } else {
                    revertCellToText(activeCell, originalText, true); // Restaurar si no hubo cambios
                }
            }
        };

        if (cell.dataset.type === 'select') {
            createGlobalDropdown(cell, originalText, handleEditEnd);
        } else {
            cell.setAttribute('contenteditable', 'true');
            setTimeout(() => {
                cell.focus();
                // Seleccionar todo el texto
                const range = document.createRange();
                range.selectNodeContents(cell);
                const sel = window.getSelection();
                sel.removeAllRanges();
                sel.addRange(range);
            }, 0);

            const onBlur = () => {
                if (activeCell === cell) handleEditEnd(cell.textContent.trim());
            };

            const onKeyDown = (e) => {
                if (e.key === 'Enter') { 
                    e.preventDefault();
                    cleanupListeners(cell);
                    cell.blur(); 
                    handleEditEnd(cell.textContent.trim());
                } else if (e.key === 'Escape') { 
                    cleanupListeners(cell);
                    revertCellToText(cell, originalText, true);
                    cell.blur(); 
                }
            };
            
            // Guardar referencias para limpieza segura
            cell._blurListener = onBlur;
            cell._keyDownListener = onKeyDown;
            
            cell.addEventListener('blur', onBlur, { once: true });
            cell.addEventListener('keydown', onKeyDown);
        }
    }

    function cleanupListeners(cell) {
        if (cell._blurListener) {
            cell.removeEventListener('blur', cell._blurListener);
            delete cell._blurListener;
        }
        if (cell._keyDownListener) {
            cell.removeEventListener('keydown', cell._keyDownListener);
            delete cell._keyDownListener;
        }
    }

    function revertCellToText(cell, text, andSelect = false) {
        cell.removeAttribute('contenteditable');
        cell.classList.remove('cell-editing');
        cell.innerHTML = text;
        cleanupListeners(cell);
        
        // Limpiar dataset residual si existe
        if (cell.dataset.blurListener) delete cell.dataset.blurListener;

        activeCell = null;
        if (andSelect) {
            selectedCell = cell;
            selectedCell.classList.add('cell-selected');
        }
    }

    function saveCellData(cell, newValue) {
        const row = cell.closest('tr');
        const alma_id = row.dataset.almaId;
        // IMPORTANTE: Leemos el atributo actualizado del DOM
        const es_participante = row.dataset.esParticipante; 
        const mentor_cedula = row.dataset.mentorCedula;
        const origen_tabla = row.dataset.origenTabla;
        const origen_id = row.dataset.origenId;
        const columnName = cell.dataset.column;

        // Si ya es participante, siempre es update. Si no, es insert.
        const action = (es_participante === '1') ? 'update' : 'insert';

        let valueToSave = newValue;
        if (newValue === 'Sí') valueToSave = 1;
        if (newValue === 'No') valueToSave = 0;

        cell.classList.add('cell-saving');
        
        const formData = new FormData();
        formData.append('action', action);
        formData.append('evento_id', eventoActivoId);
        formData.append('alma_id', alma_id);
        formData.append('column', columnName);
        formData.append('value', valueToSave);
        formData.append('mentor_cedula', mentor_cedula);
        formData.append('origen_tabla', origen_tabla);
        formData.append('origen_id', origen_id);

        fetch('api/gestionar_participante.php', { method: 'POST', body: formData })
            .then(response => response.json())
            .then(data => {
                if (data.status === 'success') {
                    cell.classList.remove('cell-saving');
                    cell.classList.add('cell-saved');
                    
                    const recordIndex = allData.findIndex(item => item.alma_id == alma_id);
                    if (recordIndex > -1) {
                        allData[recordIndex][columnName] = valueToSave;
                        
                        // --- LÓGICA CRÍTICA PARA DESBLOQUEAR INMEDIATAMENTE ---
                        if (action === 'insert') {
                            // 1. Actualizar datos en memoria
                            allData[recordIndex].es_participante = 1;
                            allData[recordIndex].Estatus = 'Participante';
                            
                            // 2. Actualizar atributos DOM de la fila INMEDIATAMENTE
                            row.dataset.esParticipante = '1'; 
                            row.classList.remove('candidato-row');
                            row.classList.add('participante-row');
                            
                            // 3. Actualizar celda Estatus visualmente
                            const statusCell = row.querySelector('td[data-column="Estatus"]');
                            if(statusCell) statusCell.textContent = 'Participante';

                            // 4. DESBLOQUEAR TODAS LAS CELDAS DE LA FILA
                            row.querySelectorAll('.cell-disabled').forEach(c => {
                                c.classList.remove('cell-disabled');
                                c.dataset.editable = 'true';
                            });
                        }
                    }
                    setTimeout(() => cell.classList.remove('cell-saved'), 1500);
                } else {
                    throw new Error(data.message || 'Error desconocido');
                }
            })
            .catch(error => {
                console.error('Error al guardar:', error);
                cell.classList.remove('cell-saving');
                cell.classList.add('cell-error');
                // Revertir valor visual si falló
                cell.textContent = cell.dataset.originalValue; 
                showToast('No se pudo guardar: ' + error.message, 'error');
            });
    }

    // --- Dropdown Global ---
    function createGlobalDropdown(cell, selectedValue, onValueSelect) {
        const optionsKey = cell.dataset.options;
        const options = dropdownOptions[optionsKey] || [];
        const optionsPanel = document.createElement('div');
        optionsPanel.className = 'custom-dropdown-options--global';
        
        options.forEach(optionText => {
            const optionEl = document.createElement('div');
            optionEl.className = 'custom-dropdown-option';
            optionEl.textContent = optionText;
            optionEl.dataset.value = optionText;
            if (optionText === selectedValue) optionEl.classList.add('selected');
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

        const clickOutsideHandler = (e) => {
            if (!optionsPanel.contains(e.target) && e.target !== cell) {
                optionsPanel.remove();
                document.removeEventListener('click', clickOutsideHandler, true);
                onValueSelect(selectedValue);
            }
        };
        
        optionsPanel.addEventListener('click', (e) => {
            if (e.target.classList.contains('custom-dropdown-option')) {
                optionsPanel.remove();
                document.removeEventListener('click', clickOutsideHandler, true);
                onValueSelect(e.target.dataset.value);
            }
        });
        
        setTimeout(() => document.addEventListener('click', clickOutsideHandler, true), 0);
    }

    // --- Funciones Auxiliares (Filtro, Ordenar, Counts) ---
    function updateRecordCount() {
        const total = allData.length; const visible = currentViewData.length;
        document.getElementById('record-count').textContent = total === visible 
            ? `Mostrando ${total} registros.` : `Mostrando ${visible} de ${total} registros.`;
    }

    function applyFilters() {
        const inputs = document.querySelectorAll('.filter-row input');
        const textFilters = Array.from(inputs).map((input, index) => ({
            text: input.value.toLowerCase().trim(),
            columnName: table.querySelector(`thead tr:first-child th:nth-child(${index + 1})`).dataset.columnName
        }));

        currentViewData = allData.filter(item => {
            return textFilters.every(filter => {
                if (!filter.text) return true;
                let cellValue;
                switch(filter.columnName) {
                    case 'confirma': cellValue = parseInt(item.confirma, 10) === 1 ? 'sí' : 'no'; break;
                    case 'asistio': 
                    case 'bautizado': cellValue = parseInt(item[filter.columnName], 10) === 1 ? 'sí' : 'no'; break;
                    default: cellValue = (item[filter.columnName] || '').toString().toLowerCase().trim();
                }
                return cellValue.includes(filter.text);
            });
        });
        rebuildTableBody(currentViewData);
    }
    
    document.querySelectorAll('.filter-row input').forEach(inp => inp.addEventListener('keyup', applyFilters));
    document.getElementById('toggleFilterBtn').addEventListener('click', () => {
        document.querySelector('.filter-row').classList.toggle('visible');
    });

    table.querySelectorAll('thead th.sortable').forEach((th, i) => {
        th.addEventListener('click', () => {
            const col = th.dataset.columnName;
            const dir = th.dataset.sortDirection === 'asc' ? 'desc' : 'asc';
            th.dataset.sortDirection = dir;
            currentViewData.sort((a, b) => {
                let valA = a[col] || '', valB = b[col] || '';
                if (['confirma','asistio','bautizado','es_participante'].includes(col)) {
                    valA = parseInt(valA,10); valB = parseInt(valB,10);
                }
                if (typeof valA==='number' && typeof valB==='number') return (valA-valB)*(dir==='asc'?1:-1);
                return valA.toString().localeCompare(valB.toString())*(dir==='asc'?1:-1);
            });
            rebuildTableBody(currentViewData);
        });
    });

    // --- Modal Resumen ---
    const resumenModal = document.getElementById('resumenModal');
    document.getElementById('resumenBtn').addEventListener('click', () => {
        // Recalcular conteos
        const cands = allData.filter(i => parseInt(i.confirma,10)===0);
        const confs = allData.filter(i => parseInt(i.confirma,10)===1);
        const pags = confs.filter(i => i.pago && i.pago.trim()!=='');
        
        const count = (arr, sex) => arr.filter(p => p.Sexo && p.Sexo.toUpperCase().startsWith(sex)).length;
        
        document.getElementById('candidatas-count').textContent = count(cands, 'F');
        document.getElementById('candidatos-count').textContent = count(cands, 'M');
        document.getElementById('confirmadas-count').textContent = count(confs, 'F');
        document.getElementById('confirmados-count').textContent = count(confs, 'M');
        document.getElementById('pagadas-count').textContent = count(pags, 'F');
        document.getElementById('pagados-count').textContent = count(pags, 'M');
        
        resumenModal.style.display = 'flex';
        setTimeout(() => resumenModal.classList.add('show'), 10);
    });
    document.getElementById('cerrarResumenBtn').addEventListener('click', () => {
        resumenModal.classList.remove('show');
        setTimeout(() => resumenModal.style.display = 'none', 300);
    });

    // --- Lógica Editar Título/Culminar ---
    const editarEventoModal = document.getElementById('editarEventoModal');
    
    document.getElementById('edit-title-btn').addEventListener('click', () => {
        // Cargar datos actuales (puedes sacarlos de variables PHP o del título)
        document.getElementById('edit_evento_nombre').value = "<?php echo $evento_activo['nombre_evento'] ?? ''; ?>";
        document.getElementById('edit_evento_fecha').value = "<?php echo $fecha_formateada ?? ''; ?>";
        
        editarEventoModal.style.display = 'flex';
        setTimeout(() => editarEventoModal.classList.add('show'), 10);
    });

    document.getElementById('cancelarEditBtn').addEventListener('click', () => {
        editarEventoModal.classList.remove('show');
        setTimeout(() => editarEventoModal.style.display = 'none', 300);
    });

    document.getElementById('editarEventoForm').addEventListener('submit', (e) => {
        e.preventDefault();
        const btn = document.getElementById('actualizarEventoBtn');
        btn.disabled = true; btn.textContent = 'Guardando...';

        const nombre = document.getElementById('edit_evento_nombre').value;
        const fecha = document.getElementById('edit_evento_fecha').value;

        fetch('api/api_encuentros.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ 
                action: 'actualizar_evento', 
                evento_id: eventoActivoId, 
                nombre_evento: nombre, 
                fecha: fecha 
            })
        })
        .then(r => r.json())
        .then(data => {
            if (data.status === 'success') location.reload();
            else alert(data.message);
        })
        .finally(() => { 
            btn.disabled = false; 
            btn.textContent = 'Actualizar';
        });
    });

    document.getElementById('culminarEventoBtn').addEventListener('click', () => {
        if (confirm('¿Estás seguro de finalizar este encuentro? Todos los participantes pasarán a la siguiente etapa.')) {
            fetch('api/api_encuentros.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'culminar', evento_id: eventoActivoId })
            })
            .then(r => r.json())
            .then(data => {
                if (data.status === 'success') {
                    alert('Encuentro finalizado.');
                    location.reload();
                } else {
                    alert('Error: ' + data.message);
                }
            });
        }
    });
    
    // Inicialización
    currentViewData = [...allData];
    rebuildTableBody(currentViewData);
});
</script>

<?php
require_once '../includes/footer.php';
if (isset($conn)) $conn->close();
?>