<?php
require_once '../../includes/auth_check.php';

// --- Lógica de Permisos ---
$allowed_roles = ['Coordinador Toma de Datos', 'Admin', 'Pastor', 'Coordinador de Auditoría'];
if (!isset($_SESSION['role']) || !in_array($_SESSION['role'], $allowed_roles)) {
    header("Location: ../../error/403.php");
    exit;
}

// Incluir el archivo de conexión a la base de datos
require_once '../../includes/db_connection.php';

// Cargar la biblioteca PhpSpreadsheet
require '../../vendor/autoload.php';

// Usar las clases necesarias de la biblioteca
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

// --- LÓGICA DE EXPORTACIÓN A EXCEL (SE EJECUTA ANTES DE CUALQUIER HTML) ---
if (isset($_GET['action']) && $_GET['action'] === 'export' && !empty($_GET['fecha_reporte'])) {
    $fecha_seleccionada = $_GET['fecha_reporte'];

    // Consulta para obtener los datos a exportar
    $sql_export = "SELECT
                td.fecha_guardia, td.red_guardia, td.nombre, td.apellido,
                re.rango AS rango_edad, CASE WHEN td.sexo = 'Masculino' OR td.sexo = 'M' THEN 'M' WHEN td.sexo = 'Femenino' OR td.sexo = 'F' THEN 'F' ELSE '' END AS sexo, td.cedula, td.telefono, td.nombre_invito,
                td.telefono_invito, td.sector, td.peticion_oracion, td.captador,
                td.red_pastoral, vla.nombre AS via_de_llegada_nombre
            FROM TOMADEDATOS AS td
            LEFT JOIN VIA_LLEGADA_ALCANCE vla ON td.via_de_llegada = vla.id
            LEFT JOIN RANGO_EDAD re ON td.rango_edad_id = re.id
            WHERE td.fecha_guardia = ? AND td.eliminado = 0";

    $stmt_export = $conn->prepare($sql_export);
    $stmt_export->bind_param("s", $fecha_seleccionada);
    $stmt_export->execute();
    $resultado_export = $stmt_export->get_result();
    $datos_reporte_export = $resultado_export->fetch_all(MYSQLI_ASSOC);

    // --- Cargar plantilla y escribir datos ---
    try {
        // Construir la ruta relativa al directorio actual (__DIR__) para mayor portabilidad.
        $plantilla_path = __DIR__ . '/../../assets/excel/plantilla_tdd.xlsx';
        $spreadsheet = IOFactory::load($plantilla_path);
        $sheet = $spreadsheet->getActiveSheet();

        // Encabezados dinámicos
        $fecha_guardia_reporte = !empty($datos_reporte_export) ? $datos_reporte_export[0]['fecha_guardia'] : $fecha_seleccionada;
        $red_guardia_reporte   = !empty($datos_reporte_export) ? $datos_reporte_export[0]['red_guardia'] : 'N/A';

        // Escribir en las celdas específicas de la plantilla
        $sheet->setCellValue('D7', $fecha_guardia_reporte);
        $sheet->setCellValue('H7', $red_guardia_reporte);

        // Escribir datos en la tabla (desde fila 11)
        $fila_excel = 11;
        $num = 1;
        foreach ($datos_reporte_export as $datos) {
            $sheet->setCellValue('B' . $fila_excel, $num++);
            $sheet->setCellValue('C' . $fila_excel, trim($datos['nombre'] . ' ' . $datos['apellido']));
            $sheet->setCellValue('D' . $fila_excel, $datos['rango_edad']);
            $sheet->setCellValue('E' . $fila_excel, $datos['sexo']);
            $sheet->setCellValue('F' . $fila_excel, $datos['cedula']);
            $sheet->setCellValue('G' . $fila_excel, $datos['telefono']);
            $sheet->setCellValue('H' . $fila_excel, trim($datos['nombre_invito'] . ' ' . $datos['telefono_invito'])); // Combinar invitado y su teléfono
            $sheet->setCellValue('I' . $fila_excel, $datos['sector']); // Dirección
            $sheet->setCellValue('J' . $fila_excel, $datos['peticion_oracion']); // Petición
            $sheet->setCellValue('K' . $fila_excel, $datos['captador']); // Captador
            $sheet->setCellValue('L' . $fila_excel, $datos['red_pastoral']); // Observaciones
            $sheet->setCellValue('M' . $fila_excel, $datos['via_de_llegada_nombre']); // Vía de llegada
            $fila_excel++;
        }

        // Exportar archivo
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment;filename="Reporte_TD_' . $fecha_seleccionada . '.xlsx"');
        header('Cache-Control: max-age=0');
        $writer = new Xlsx($spreadsheet);
        $writer->save('php://output');

    } catch (Exception $e) {
        die('Error al cargar la plantilla de Excel: ' . $e->getMessage());
    }

    $stmt_export->close();
    $conn->close();
    exit;
}

// --- AJAX HANDLER PARA ELIMINACIONES (POST) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax_action'])) {
    header('Content-Type: application/json');
    
    if ($_POST['ajax_action'] === 'delete_report') {
        $fecha = $_POST['fecha'];
        $stmt = $conn->prepare("UPDATE TOMADEDATOS SET eliminado = 1 WHERE fecha_guardia = ?");
        $stmt->bind_param("s", $fecha);
        echo json_encode(['status' => $stmt->execute() ? 'success' : 'error']);
        exit;
    }

    if ($_POST['ajax_action'] === 'delete_record') {
        $id = $_POST['id'];
        $stmt = $conn->prepare("UPDATE TOMADEDATOS SET eliminado = 1 WHERE id = ?");
        $stmt->bind_param("i", $id);
        echo json_encode(['status' => $stmt->execute() ? 'success' : 'error']);
        exit;
    }
}


// --- AJAX HANDLER PARA DETALLES ---
if (isset($_GET['ajax_action']) && $_GET['ajax_action'] === 'get_details') {
    $fecha = $_GET['fecha'];
    $sql = "SELECT
                td.id, td.fecha_guardia, td.red_guardia, td.nombre, td.apellido,
                re.rango AS rango_edad, CASE WHEN td.sexo = 'Masculino' OR td.sexo = 'M' THEN 'M' WHEN td.sexo = 'Femenino' OR td.sexo = 'F' THEN 'F' ELSE '' END AS sexo, td.cedula, td.telefono, td.nombre_invito,
                td.telefono_invito, td.sector, td.peticion_oracion, td.captador,
                td.red_pastoral, vla.nombre AS via_de_llegada_nombre,
                td.rango_edad_id, td.via_de_llegada
            FROM TOMADEDATOS AS td
            LEFT JOIN VIA_LLEGADA_ALCANCE vla ON td.via_de_llegada = vla.id
            LEFT JOIN RANGO_EDAD re ON td.rango_edad_id = re.id
            WHERE td.fecha_guardia = ? AND td.eliminado = 0";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param("s", $fecha);
    $stmt->execute();
    $resultado = $stmt->get_result();
    $datos = $resultado->fetch_all(MYSQLI_ASSOC);
    echo json_encode(['status' => 'success', 'data' => $datos]);
    exit;
}

// --- SI NO SE ESTÁ EXPORTANDO NI ES AJAX, SE CARGA LA PÁGINA NORMALMENTE ---
require_once '../../includes/sidebar.php';
$back_link = '../dashboard.php';

// --- DATOS PARA DROPDOWNS ---
$dropdown_data = [];

// Consultas protegidas para evitar Error 500 si fallan
$res_vias = $conn->query("SELECT nombre FROM VIA_LLEGADA_ALCANCE ORDER BY nombre");
$dropdown_data['vias_llegada'] = $res_vias ? array_column($res_vias->fetch_all(MYSQLI_ASSOC), 'nombre') : [];

$res_rangos = $conn->query("SELECT rango FROM RANGO_EDAD ORDER BY id");
$dropdown_data['rangos_edades'] = $res_rangos ? array_column($res_rangos->fetch_all(MYSQLI_ASSOC), 'rango') : [];

$res_redes = $conn->query("SELECT red FROM REDES ORDER BY red");
$dropdown_data['redes'] = $res_redes ? array_column($res_redes->fetch_all(MYSQLI_ASSOC), 'red') : [];

$dropdown_data['sexo_posibles'] = ['M', 'F'];

// --- LISTA PRINCIPAL DE REPORTES ---
$reports = [];
$sql_list = "SELECT fecha_guardia, COUNT(*) as total, GROUP_CONCAT(DISTINCT red_guardia SEPARATOR ', ') as redes FROM TOMADEDATOS WHERE eliminado = 0 GROUP BY fecha_guardia ORDER BY fecha_guardia DESC";
$res_list = $conn->query($sql_list);
if ($res_list) {
    while($row = $res_list->fetch_assoc()) $reports[] = $row;
}

$conn->close();
?>
<link rel="stylesheet" href="../../assets/css/tablas.css">
<style>
    /* Estilos para edición de celdas (copiados de alcance.php) */
    .table-is-editing { /* Estilos para la tabla en modo edición */ }
    .cell-selected { background-color: #e0e0e0 !important; border: 1px solid #007bff !important; }
    .cell-editing { background-color: #fff !important; border: 2px solid #007bff !important; padding: 0 !important; outline: none; }
    .cell-saving { background-color: #fff3cd !important; }
    .cell-saved { background-color: #d4edda !important; }
    .cell-error { background-color: #f8d7da !important; }
    .custom-dropdown-options--global { position: fixed; background-color: #d4e1ef; border: 1px solid #ced4da; box-shadow: 0 5px 15px rgba(0,0,0,0.1); z-index: 1001; max-height: 250px; overflow-y: auto; }
    .custom-dropdown-option { padding: 5px 12px; cursor: pointer; }
    .custom-dropdown-option:hover { background-color: #85b0e2; }
    .custom-dropdown-option.selected { background-color: #2665ae; color: #ffffff; }
    .custom-dropdown-options.open { display: block; }
    
    /* Estilos Modal Grande (tipo Encuentros) */
    .modal-content-large { width: 95%; max-width: 1400px; height: 90vh; display: flex; flex-direction: column; padding: 0; overflow: hidden; color: #333; }
    .modal-body-scroll { flex: 1; overflow-y: auto; padding: 15px 20px; background-color: #fff; }
    .modal-header-custom { border-bottom: 1px solid var(--color-borde); display: flex; justify-content: space-between; align-items: center; padding: 10px 20px; background-color: #f8f9fa; border-radius: 8px 8px 0 0; }
    .modal-header-custom h2 { font-size: 1.1rem; margin: 0; color: var(--color-primario); font-weight: 700; text-align: left; }
    .close-modal-btn { background: none; border: none; font-size: 1.7rem; color: #888; cursor: pointer; transition: color 0.2s; padding: 0; line-height: 1; }
    .close-modal-btn:hover { color: #333; }
    
    /* Estilos Tabla Principal */
    .user-list-table { width: 100%; border-collapse: collapse; font-size: 0.9rem; }
    .user-list-table th, .user-list-table td { padding: 12px 15px; border-bottom: 1px solid var(--color-borde); text-align: center; vertical-align: middle; }
    .user-list-table thead th { background-color: #003764; font-weight: 600; color: #ffffff; text-transform: uppercase; font-size: 0.75rem; text-align: center; }
    .user-list-table tbody tr { transition: background-color 0.2s; }
    .user-list-table tbody tr:hover { background-color: #eef5ff; cursor: pointer; }
    .user-list-table .actions { text-align: center; white-space: nowrap; width: 1%; }
    
    /* Botones Unificados */
    .btn-export, .btn-delete {
        display: inline-block;
        padding: 1px 10px;
        border-radius: 4px;
        font-size: 0.75rem;
        cursor: pointer;
        color: white;
        border: none;
        text-decoration: none;
        text-align: center;
        font-family: inherit;
        line-height: 1.5;
        vertical-align: middle;
        white-space: nowrap;
    }
    
    .btn-export { background-color: #28a745; }
    .btn-export:hover { background-color: #218838; }
    
    .btn-delete { background-color: #dc3545; }
    .btn-delete:hover { background-color: #c82333; }
    
    /* Header Styles (Estilo Encuentros/Alcance) */
    .page-header { position: relative; display: flex; justify-content: space-between; align-items: center; margin-bottom: 1rem; }
    .page-title-container { position: absolute; left: 50%; transform: translateX(-50%); text-align: center; width: 100%; z-index: 1; }
    .btn-back, .button-header { z-index: 2; }
    .button-header { display: flex; gap: 5px; }
    .header-actions { display: flex; align-items: center; gap: 15px; z-index: 2; }
    
    /* Filter Row */
    .filter-row { display: none; }
    .filter-row.visible { display: table-row; }
    .filter-row input { width: 100%; padding: 5px; box-sizing: border-box; border: 1px solid #ccc; border-radius: 4px; }
    
    /* Column Toggle */
    .column-toggle-container { display: none; background: #f8f9fa; padding: 10px; border: 1px solid #e9ecef; border-radius: 6px; margin-bottom: 10px; flex-wrap: wrap; gap: 15px; }
    .column-toggle-container label { font-size: 0.85rem; cursor: pointer; display: flex; align-items: center; gap: 5px; }
    
    #toggleFilterBtn.active, #toggleColumnFiltersBtn.active { background-color: #28a745; color: white; border-color: #28a745; }
</style>

<div class="container container--compact">
    <div class="page-header">
        <div style="display: flex; align-items: center; gap: 10px; z-index: 2;">
            <a href="<?php echo $back_link; ?>" class="btn-back">⬅</a>
        </div>
        <div class="page-title-container">
            <h1>REPORTES DE TOMA DE DATOS</h1>
            <p id="record-count" class="record-counter"></p>
        </div>
        <div class="header-actions">
            <div class="button-header">
                <button id="toggleColumnFiltersBtn" class="btn btn-secondary" title="Mostrar/Ocultar Columnas">🗂️</button>
                <button id="toggleFilterBtn" class="btn btn-secondary" title="Buscar">🔍</button>
            </div>
        </div>
    </div>

    <div class="column-toggle-container"></div>

    <div class="table-container">
        <table class="user-list-table" id="main-table">
            <thead>
                <tr>
                    <th>Fecha Guardia</th>
                    <th>Redes</th>
                    <th>Total Registros</th>
                    <th class="actions">Acciones</th>
                </tr>
                <tr class="filter-row">
                    <th><input type="text" placeholder="Filtrar fecha..."></th>
                    <th><input type="text" placeholder="Filtrar redes..."></th>
                    <th><input type="text" placeholder="Filtrar total..."></th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($reports)): ?>
                    <tr><td colspan="4" style="text-align: center; padding: 20px;">No hay reportes disponibles.</td></tr>
                <?php else: ?>
                    <?php foreach ($reports as $rep): 
                        $fecha_fmt = date('d/m/Y', strtotime($rep['fecha_guardia']));
                    ?>
                        <tr onclick="openReportModal('<?php echo $rep['fecha_guardia']; ?>')">
                            <td><?php echo $fecha_fmt; ?></td>
                            <td><?php echo htmlspecialchars($rep['redes']); ?></td>
                            <td><strong><?php echo $rep['total']; ?></strong></td>
                            <td class="actions">
                                <div style="display: flex; flex-direction: column; gap: 5px; align-items: center; justify-content: center;">
                                    <a href="reporte_tdd.php?action=export&fecha_reporte=<?php echo $rep['fecha_guardia']; ?>" class="btn-export" onclick="event.stopPropagation();">
                                        Exportar 
                                    </a>
                                    <button class="btn-delete" onclick="deleteReport('<?php echo $rep['fecha_guardia']; ?>', event)" title="Eliminar Reporte"> 
                                        Eliminar
                                    </button>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- MODAL DE DETALLES -->
<div id="reportDetailsModal" class="modal-overlay" style="display: none;">
    <div class="modal-content modal-content-large">
        <div class="modal-header-custom">
            <h2 id="modal-report-title">Detalles del Reporte</h2>
            <button class="close-modal-btn" onclick="closeReportModal()">&times;</button>
        </div>
        <div class="modal-body-scroll">
            <table class="excel-style" id="report-table">
                <thead>
                    <tr>
                        <th>#</th>
                        <th data-column-name="Nombre y Apellido">Nombre y Apellido</th>
                        <th data-column-name="Edad">Edad</th>
                        <th data-column-name="Sexo">Sexo</th>
                        <th data-column-name="Cédula">Cédula</th>
                        <th data-column-name="Teléfono">Teléfono</th>
                        <th data-column-name="Quien lo Invitó y Teléfono">Quien lo Invitó y Teléfono</th>
                        <th data-column-name="Dirección">Dirección</th>
                        <th data-column-name="Petición">Petición</th>
                        <th data-column-name="Captador de Datos">Captador de Datos</th>
                        <th data-column-name="Observaciones">Observaciones</th>
                        <th data-column-name="Vía de Llegada">Vía de Llegada</th>
                        <th>Acciones</th>
                    </tr>
                </thead>
                <tbody id="report-table-body">
                    <!-- Data loaded via AJAX -->
                </tbody>
            </table>
        </div>
    </div>
</div>

<div id="confirmationModal" class="modal-overlay">
    <div class="modal-content">
        <h3>Confirmar Cambios</h3>
        <p>¿Deseas guardar los cambios realizados?</p>
        <div class="modal-buttons">
            <button id="cancelButton" class="btn-cancel">Cancelar</button>
            <button id="confirmButton" class="btn-primary">Guardar</button>
        </div>
    </div>
</div>

<div id="toast-container"></div>

<script>
const dropdownOptions = <?php echo json_encode($dropdown_data ?? []); ?>;
let activeCell = null;
let selectedCell = null;

function openReportModal(fecha) {
    const modal = document.getElementById('reportDetailsModal');
    const title = document.getElementById('modal-report-title');
    const tbody = document.getElementById('report-table-body');
    
    // Guardar fecha en dataset para uso posterior (ej. al eliminar registros)
    title.dataset.date = fecha;
    title.textContent = 'Cargando datos...';
    
    tbody.innerHTML = '<tr><td colspan="13" style="text-align:center; padding:20px;">Cargando datos...</td></tr>';
    modal.style.display = 'flex';
    
    fetch(`reporte_tdd.php?ajax_action=get_details&fecha=${fecha}`)
        .then(r => r.json())
        .then(res => {
            if(res.status === 'success') {
                // Calcular redes únicas para el título
                const redes = [...new Set(res.data.map(item => item.red_guardia))].filter(Boolean).join(', ');
                const parts = fecha.split('-');
                title.innerHTML = `Red de Guardia: ${redes || 'N/A'} <br> Fecha: ${parts[2]}/${parts[1]}/${parts[0]}`;
                
                renderDetailsTable(res.data);
            } else {
                tbody.innerHTML = '<tr><td colspan="13" style="text-align:center; color:red;">Error al cargar datos.</td></tr>';
            }
        })
        .catch(e => {
            console.error(e);
            tbody.innerHTML = '<tr><td colspan="13" style="text-align:center; color:red;">Error de conexión.</td></tr>';
        });
}

function closeReportModal() {
    document.getElementById('reportDetailsModal').style.display = 'none';
}

function deleteReport(fecha, event) {
    event.stopPropagation();
    if (!confirm('¿Estás seguro de eliminar este reporte completo? Esta acción ocultará todos los registros de esta fecha.')) return;

    const formData = new FormData();
    formData.append('ajax_action', 'delete_report');
    formData.append('fecha', fecha);

    fetch('reporte_tdd.php', { method: 'POST', body: formData })
        .then(r => r.json())
        .then(res => {
            if (res.status === 'success') location.reload();
            else alert('Error al eliminar');
        });
}

function deleteRecord(id) {
    if (!confirm('¿Estás seguro de eliminar este registro?')) return;

    const formData = new FormData();
    formData.append('ajax_action', 'delete_record');
    formData.append('id', id);

    fetch('reporte_tdd.php', { method: 'POST', body: formData })
        .then(r => r.json())
        .then(res => {
            if (res.status === 'success') {
                // Recargar los detalles del reporte actual
                const fechaISO = document.getElementById('modal-report-title').dataset.date;
                
                // Recargar datos
                fetch(`reporte_tdd.php?ajax_action=get_details&fecha=${fechaISO}`)
                    .then(r => r.json())
                    .then(res => {
                        if(res.status === 'success') renderDetailsTable(res.data);
                    });
            } else alert('Error al eliminar');
        });
}

function renderDetailsTable(data) {
    const tbody = document.getElementById('report-table-body');
    if (data.length === 0) {
        tbody.innerHTML = '<tr><td colspan="13" style="text-align:center;">No hay registros.</td></tr>';
        return;
    }
    
    let html = '';
    data.forEach((fila, index) => {
        html += `<tr>
            <td data-id="${fila.id}">${index + 1}</td>
            <td data-editable="true" data-column="Nombre y Apellido">${(fila.nombre || '') + ' ' + (fila.apellido || '')}</td>
            <td data-editable="true" data-column="Edad" data-type="select" data-options="rangos_edades">${fila.rango_edad || ''}</td>
            <td data-editable="true" data-column="Sexo" data-type="select" data-options="sexo_posibles">${fila.sexo || ''}</td>
            <td data-editable="true" data-column="Cédula">${fila.cedula || ''}</td>
            <td data-editable="true" data-column="Teléfono">${fila.telefono || ''}</td>
            <td data-editable="true" data-column="Quien lo Invitó y Teléfono">${(fila.nombre_invito || '') + ' ' + (fila.telefono_invito || '')}</td>
            <td data-editable="true" data-column="Dirección">${fila.sector || ''}</td>
            <td data-editable="true" data-column="Petición">${fila.peticion_oracion || ''}</td>
            <td data-editable="true" data-column="Captador de Datos">${fila.captador || ''}</td>
            <td data-editable="true" data-column="Observaciones" data-type="select" data-options="redes">${fila.red_pastoral || ''}</td>
            <td data-editable="true" data-column="Vía de Llegada" data-type="select" data-options="vias_llegada">${fila.via_de_llegada_nombre || ''}</td>
            <td class="actions" style="padding: 7px !important;">
                <div style="display: flex; flex-direction: column; gap: 5px; align-items: center; justify-content: center;">
                    <button class="btn-delete" onclick="deleteRecord(${fila.id})" title="Eliminar Registro">Eliminar</button>
                </div>
            </td>
        </tr>`;
    });
    tbody.innerHTML = html;
}

document.addEventListener('DOMContentLoaded', () => {

    // --- Lógica de Filtros y Columnas para la Tabla Principal ---
    const toggleFilterBtn = document.getElementById('toggleFilterBtn');
    const filterRow = document.querySelector('.filter-row');
    const filterInputs = document.querySelectorAll('.filter-row input');
    const tableBodyMain = document.querySelector('#main-table tbody');
    const recordCountEl = document.getElementById('record-count');

    if (toggleFilterBtn) {
        toggleFilterBtn.addEventListener('click', () => {
            const isVisible = filterRow.classList.toggle('visible');
            toggleFilterBtn.classList.toggle('active', isVisible);
            if (!isVisible) {
                filterInputs.forEach(input => { input.value = ''; });
                applyFilters();
            }
        });
    }

    filterInputs.forEach(input => {
        input.addEventListener('keyup', applyFilters);
    });

    function applyFilters() {
        const rows = tableBodyMain.querySelectorAll('tr');
        let visibleCount = 0;
        rows.forEach(row => {
            let show = true;
            filterInputs.forEach((input, index) => {
                const term = input.value.toLowerCase();
                const cell = row.children[index];
                if (cell && term && !cell.textContent.toLowerCase().includes(term)) {
                    show = false;
                }
            });
            row.style.display = show ? '' : 'none';
            if (show) visibleCount++;
        });
        if (recordCountEl) recordCountEl.textContent = `Mostrando ${visibleCount} reportes.`;
    }

    // Column Toggle Logic
    const toggleColumnBtn = document.getElementById('toggleColumnFiltersBtn');
    const columnToggleContainer = document.querySelector('.column-toggle-container');
    
    if (toggleColumnBtn) {
        toggleColumnBtn.addEventListener('click', () => {
            const isVisible = columnToggleContainer.style.display !== 'none';
            columnToggleContainer.style.display = isVisible ? 'none' : 'flex';
            toggleColumnBtn.classList.toggle('active', !isVisible);
        });
        
        // Generate checkboxes
        const headers = document.querySelectorAll('#main-table thead tr:first-child th');
        columnToggleContainer.innerHTML = '';
        headers.forEach((th, index) => {
            if (index === headers.length - 1) return; // Skip actions
            const label = document.createElement('label');
            const checkbox = document.createElement('input');
            checkbox.type = 'checkbox';
            checkbox.checked = true;
            checkbox.addEventListener('change', () => {
                const display = checkbox.checked ? '' : 'none';
                th.style.display = display;
                document.querySelectorAll(`#main-table tbody tr td:nth-child(${index + 1})`).forEach(td => td.style.display = display);
                document.querySelectorAll(`#main-table thead .filter-row th:nth-child(${index + 1})`).forEach(th => th.style.display = display);
            });
            label.appendChild(checkbox);
            label.appendChild(document.createTextNode(' ' + th.textContent));
            columnToggleContainer.appendChild(label);
        });
    }
    

    if (recordCountEl) recordCountEl.textContent = `Mostrando ${tableBodyMain.querySelectorAll('tr').length} reportes.`;

    // --- Lógica existente del modal ---
    const table = document.getElementById('report-table');
    if (!table) return;

    const modal = document.getElementById('confirmationModal');
    const confirmButton = document.getElementById('confirmButton');
    const cancelButton = document.getElementById('cancelButton');

    table.addEventListener('click', (e) => {
        if (activeCell) return;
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
        activeCell = cell;
        selectedCell = null;
        cell.classList.remove('cell-selected');
        table.classList.add('table-is-editing');
        cell.classList.add('cell-editing');
        const originalText = cell.textContent.trim();
        cell.dataset.originalText = originalText;
        cell.dataset.originalValue = cell.dataset.value || originalText;
        const handleEditEnd = (newValue) => {
            if (newValue !== originalText) {
                showConfirmationModal(cell, newValue, originalText);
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
            createGlobalDropdown(cell, originalText, onValueSelect);
        } else {
            cell.setAttribute('contenteditable', 'true');
            cell.focus();
            const range = document.createRange();
            range.selectNodeContents(cell);
            const selection = window.getSelection();
            selection.removeAllRanges();
            selection.addRange(range);

            const onBlur = () => handleEditEnd(cell.textContent.trim());
            cell.addEventListener('blur', onBlur, { once: true });
            cell.addEventListener('keydown', (e) => {
                if (e.key === 'Enter') { e.preventDefault(); cell.blur(); }
                else if (e.key === 'Escape') { revertCellToText(cell, originalText); cell.blur(); }
            });
        }
    }

    function createGlobalDropdown(cell, selectedValue, onValueSelect) {
        const optionsKey = cell.dataset.options;
        const options = dropdownOptions[optionsKey] || [];

        const optionsPanel = document.createElement('div');
        optionsPanel.className = 'custom-dropdown-options custom-dropdown-options--global open';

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

        const closeDropdown = () => {
            document.removeEventListener('click', clickOutsideHandler, true);
            document.removeEventListener('keydown', escapeHandler);
            onValueSelect(selectedValue); // Revert to original if no selection is made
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
            if (e.target.classList.contains('custom-dropdown-option')) {
                document.removeEventListener('click', clickOutsideHandler, true);
                document.removeEventListener('keydown', escapeHandler);
                onValueSelect(e.target.dataset.value);
            }
        });

        setTimeout(() => {
            document.addEventListener('click', clickOutsideHandler, true);
            document.addEventListener('keydown', escapeHandler);
        }, 0);
    }

    function showConfirmationModal(cell, newValue, originalValue) {
        modal.classList.add('show');
        const confirmHandler = () => {
            saveCellData(cell, newValue);
            revertCellToText(cell, newValue);
            hideModal();
        };
        const cancelHandler = () => {
            revertCellToText(cell, originalValue);
            hideModal();
        };
        const hideModal = () => {
            modal.classList.remove('show');
            confirmButton.removeEventListener('click', confirmHandler);
            cancelButton.removeEventListener('click', cancelHandler);
        };
        confirmButton.addEventListener('click', confirmHandler, { once: true });
        cancelButton.addEventListener('click', cancelHandler, { once: true });
    }

    function revertCellToText(cell, text) {
        table.classList.remove('table-is-editing');
        cell.removeAttribute('contenteditable');
        cell.classList.remove('cell-editing', 'cell-selected');
        cell.textContent = text;
        activeCell = null;
    }

    async function saveCellData(cell, newValue) {
        const id = cell.parentElement.querySelector('td[data-id]').dataset.id;
        const columnName = cell.dataset.column;
        cell.classList.add('cell-saving');
        try {
            const formData = new FormData();
            formData.append('id', id);
            formData.append('column', columnName);
            formData.append('value', newValue);
            
            const response = await fetch('/desktop/api/update_cell_reporte.php', { method: 'POST', body: formData });
            const result = await response.json();

            if (result.status === 'success') {
                showToast('Campo actualizado.', 'success');
                cell.classList.add('cell-saved');
            } else {
                throw new Error(result.message || 'Error desconocido');
            }
        } catch (e) {
            showToast(`Error: ${e.message}`, 'error');
            cell.classList.add('cell-error');
            revertCellToText(cell, cell.dataset.originalText);
        } finally {
            cell.classList.remove('cell-saving');
            setTimeout(() => cell.classList.remove('cell-saved', 'cell-error'), 2000);
        }
    }

    function showToast(message, type = 'info') {
        const container = document.getElementById('toast-container');
        const toast = document.createElement('div');
        toast.className = `toast toast-${type} show`;
        toast.textContent = message;
        container.appendChild(toast);
        setTimeout(() => {
            toast.classList.remove('show');
            toast.addEventListener('transitionend', () => toast.remove());
        }, 3000);
    }
});
</script>

<?php require_once '../../includes/footer.php'; ?>
