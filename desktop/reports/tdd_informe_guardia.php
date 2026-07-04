<?php
$allowed_roles = ['Admin', 'Pastor', 'Coordinador Toma de Datos'];
if (!isset($_SESSION['role']) || !in_array($_SESSION['role'], $allowed_roles)) {
    header("location: ../dashboard.php");
    exit;
}

ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once '../../includes/db_connection.php';

$page_title = 'INFORME TOMA DE DATOS';
$mensaje = '';
$error = '';

$back_link = '../dashboard.php';
$subtitle = 'Informe detallado de registros de la guardia.';

// --- LÓGICA PARA OBTENER DATOS (GET) ---
$informe_data = [];

try {
    $sql = "SELECT * FROM TOMADEDATOS ORDER BY fecha_guardia DESC, red_guardia ASC";
    $result = $conn->query($sql);
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $informe_data[] = $row;
        }
    } else {
        throw new Exception($conn->error);
    }
} catch (Exception $e) {
    $error = "Error al cargar los datos para el informe: " . $e->getMessage();
}

$current_user_name = $_SESSION['username'] ?? '';

require_once '../../includes/sidebar.php';
?>
<style>
textarea { resize: vertical; min-height: 30px; }
input[type="text"], input[type="number"], input[type="password"], select, textarea {
    width: 100%; padding: 0px; border: none; border-radius: 0px;
    box-sizing: border-box; background-color: #fff;
    transition: border-color 0.2s ease, box-shadow 0.2s ease;
}
textarea:focus { outline: none; border: none; box-shadow: 0 0 0 3px rgba(30, 74, 123, 0.15); }
.container--compact { margin: auto; padding: 25px; height: 89vh; margin: 15px auto 0px auto; width: 90%; display: flex; flex-direction: column; min-height: 85vh;}
.page-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 0rem; width: 99%; }
.table-container { flex-grow: 1; overflow-y: auto; max-height: none; }
#report-table { table-layout: auto; width: 100%; }
#report-table th, #report-table td { width: 1%; white-space: nowrap; }
.observaciones-col { width: 100%; white-space: normal; }

/* Estilos de filtro */
.filter-row { display: none; }
.filter-row.visible { display: table-row; }
.filter-row input { padding: 4px; border: 1px solid #ccc; border-radius: 4px; }

/* Estilos de la tabla */
.excel-style { border-collapse: collapse; width: 100%; font-size: 0.9em; table-layout: fixed; }
.excel-style thead th { background-color: #f0f0f0; border: 1px solid #ddd; padding: 8px; text-align: left; position: sticky; top: 0; z-index: 2; }
.excel-style tbody td { border: 1px solid #ddd; padding: 8px; vertical-align: top; }
.excel-style tbody tr:nth-child(even) { background-color: #f9f9f9; }
.excel-style tbody tr:hover { background-color: #f1f1f1; }
.sortable { cursor: pointer; position: relative; }
.sortable:hover { background-color: #e0e0e0; }
.sortable::after { content: ''; position: absolute; right: 8px; top: 50%; transform: translateY(-50%); width: 0; height: 0; border-left: 5px solid transparent; border-right: 5px solid transparent; }
.sortable[data-sort-direction='asc']::after { border-bottom: 5px solid #000; }
.sortable[data-sort-direction='desc']::after { border-top: 5px solid #000; }
.content-area { padding: 0px; }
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

    <div id="global-message-container"></div>
    <?php if ($error): ?><div class="mensaje error" style="text-align: center;"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>

    <?php if (empty($informe_data) && empty($error)): ?>
        <div class="mensaje info" style="text-align:center; padding: 20px;">No hay datos de guardia disponibles.</div>
    <?php else: ?>
        <form id="report-form" onsubmit="return false;">
            <div class="table-container">
                <table class="excel-style" id="report-table">
                    <thead>
                        <tr>
                            <th class="sortable" data-column-name="fecha_guardia">Fecha Guardia</th>
                            <th class="sortable" data-column-name="red_guardia">Red Guardia</th>
                            <th class="sortable" data-column-name="captador">Captador</th>
                            <th class="sortable" data-column-name="nombre">Nombre</th>
                            <th class="sortable" data-column-name="apellido">Apellido</th>
                            <th class="sortable" data-column-name="cedula">Cédula</th>
                            <th class="sortable" data-column-name="sexo">Sexo</th>
                            <th class="sortable" data-column-name="edad">Edad</th>
                            <th class="sortable" data-column-name="telefono">Teléfono</th>
                            <th class="sortable" data-column-name="sector">Sector</th>
                            <th class="sortable" data-column-name="barrio_urb">Barrio/Urb.</th>
                            <th class="sortable" data-column-name="av_calle">Av./Calle</th>
                            <th class="sortable" data-column-name="casa_apto">Casa/Apto</th>
                            <th class="sortable" data-column-name="nombre_invito">Invito</th>
                            <th class="sortable" data-column-name="telefono_invito">Tel. Invito</th>
                            <th class="sortable" data-column-name="peticion_oracion">Petición Oración</th>
                            <th class="sortable" data-column-name="red_pastoral">Red Pastoral</th>
                            <th class="sortable" data-column-name="pasa_alcance">Pasa Alcance</th>
                        </tr>
                        <tr class="filter-row">
                            <th><input type="text" placeholder="Filtrar..." data-column-name="fecha_guardia"></th>
                            <th><input type="text" placeholder="Filtrar..." data-column-name="red_guardia"></th>
                            <th><input type="text" placeholder="Filtrar..." data-column-name="captador"></th>
                            <th><input type="text" placeholder="Filtrar..." data-column-name="nombre"></th>
                            <th><input type="text" placeholder="Filtrar..." data-column-name="apellido"></th>
                            <th><input type="text" placeholder="Filtrar..." data-column-name="cedula"></th>
                            <th><input type="text" placeholder="Filtrar..." data-column-name="sexo"></th>
                            <th><input type="text" placeholder="Filtrar..." data-column-name="edad"></th>
                            <th><input type="text" placeholder="Filtrar..." data-column-name="telefono"></th>
                            <th><input type="text" placeholder="Filtrar..." data-column-name="sector"></th>
                            <th><input type="text" placeholder="Filtrar..." data-column-name="barrio_urb"></th>
                            <th><input type="text" placeholder="Filtrar..." data-column-name="av_calle"></th>
                            <th><input type="text" placeholder="Filtrar..." data-column-name="casa_apto"></th>
                            <th><input type="text" placeholder="Filtrar..." data-column-name="nombre_invito"></th>
                            <th><input type="text" placeholder="Filtrar..." data-column-name="telefono_invito"></th>
                            <th><input type="text" placeholder="Filtrar..." data-column-name="peticion_oracion"></th>
                            <th><input type="text" placeholder="Filtrar..." data-column-name="red_pastoral"></th>
                            <th><input type="text" placeholder="Filtrar..." data-column-name="pasa_alcance"></th>
                        </tr>
                    </thead>
                    <tbody id="report-table-body">
                        </tbody>
                </table>
            </div>
        </form>
    <?php endif; ?>
</div>

<div id="toast-container" class="toast-container"></div>

<script>
    const allReportData = <?php echo json_encode($informe_data ?? []); ?>;
    let currentViewData = [...allReportData];

    document.addEventListener('DOMContentLoaded', () => {
        const tableBody = document.getElementById('report-table-body');
        const recordCountEl = document.getElementById('record-count');
        const filterInputs = document.querySelectorAll('#report-table .filter-row input');
        const tableHeaders = document.querySelectorAll('#report-table th.sortable');

        function escapeHtml(unsafe) {
            if (unsafe === null || typeof unsafe === 'undefined') return '';
            return unsafe.toString().replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;").replace(/'/g, "&#039;");
        }

        function updateRecordCount() {
            if (!recordCountEl) return;
            const totalRows = allReportData.length;
            const visibleRows = currentViewData.length;
            recordCountEl.textContent = totalRows === visibleRows ? `Mostrando ${totalRows} registros.` : `Mostrando ${visibleRows} de ${totalRows} registros.`;
        }

        function rebuildTableBody(dataToRender) {
            tableBody.innerHTML = '';
            if (dataToRender.length === 0) {
                const colCount = document.querySelectorAll('#report-table th').length;
                tableBody.innerHTML = `<tr><td colspan="${colCount}" style="text-align: center; padding: 20px;">No se encontraron registros que coincidan con el filtro.</td></tr>`;
                return;
            }

            let content = '';
            dataToRender.forEach(item => {
                content += `
                    <tr>
                        <td>${escapeHtml(item.fecha_guardia || '')}</td>
                        <td>${escapeHtml(item.red_guardia || '')}</td>
                        <td>${escapeHtml(item.captador || '')}</td>
                        <td>${escapeHtml(item.nombre || '')}</td>
                        <td>${escapeHtml(item.apellido || '')}</td>
                        <td>${escapeHtml(item.cedula || '')}</td>
                        <td>${escapeHtml(item.sexo === 'Masculino' || item.sexo === 'M' ? 'M' : (item.sexo === 'Femenino' || item.sexo === 'F' ? 'F' : ''))}</td>
                        <td>${escapeHtml(item.edad || '')}</td>
                        <td>${escapeHtml(item.telefono || '')}</td>
                        <td>${escapeHtml(item.sector || '')}</td>
                        <td>${escapeHtml(item.barrio_urb || '')}</td>
                        <td>${escapeHtml(item.av_calle || '')}</td>
                        <td>${escapeHtml(item.casa_apto || '')}</td>
                        <td>${escapeHtml(item.nombre_invito || '')}</td>
                        <td>${escapeHtml(item.telefono_invito || '')}</td>
                        <td class="observaciones-col">${escapeHtml(item.peticion_oracion || '')}</td>
                        <td>${escapeHtml(item.red_pastoral || '')}</td>
                        <td>${item.pasa_alcance == 1 ? 'Sí' : 'No'}</td>
                    </tr>
                `;
            });
            tableBody.innerHTML = content;
            updateRecordCount();
        }

        function debounce(func, delay) {
            let timeout;
            return function(...args) {
                const context = this;
                clearTimeout(timeout);
                timeout = setTimeout(() => func.apply(context, args), delay);
            };
        }

        function applyFilters() {
            const filters = Array.from(filterInputs).map(input => ({
                text: input.value.toLowerCase().trim(),
                columnName: input.dataset.columnName
            }));

            currentViewData = allReportData.filter(item => {
                return filters.every(filter => {
                    if (!filter.text) return true;
                    
                    let cellValue = item[filter.columnName] || '';
                    return cellValue.toString().toLowerCase().includes(filter.text);
                });
            });

            rebuildTableBody(currentViewData);
        }
        
        function sortTableByColumn(columnName, th) {
            const currentDirection = th.dataset.sortDirection || 'desc';
            const newDirection = currentDirection === 'asc' ? 'desc' : 'asc';
            const directionModifier = newDirection === 'asc' ? 1 : -1;

            tableHeaders.forEach(header => header.removeAttribute('data-sort-direction'));
            th.dataset.sortDirection = newDirection;

            currentViewData.sort((a, b) => {
                const valA = a[columnName] || '';
                const valB = b[columnName] || '';

                if (!isNaN(Date.parse(valA)) && !isNaN(Date.parse(valB))) {
                    return (new Date(valA) - new Date(valB)) * directionModifier;
                }

                return String(valA).localeCompare(String(valB), undefined, { numeric: true }) * directionModifier;
            });

            rebuildTableBody(currentViewData);
        }

        function setupFilterToggle() {
            const toggleBtn = document.getElementById('toggleFilterBtn');
            const filterRow = document.querySelector('#report-table .filter-row');
            if (toggleBtn && filterRow) {
                toggleBtn.addEventListener('click', () => {
                    filterRow.classList.toggle('visible');
                    toggleBtn.classList.toggle('active', filterRow.classList.contains('visible'));
                });
            }
        }
        
        // --- INICIALIZACIÓN ---
        setupFilterToggle();
        filterInputs.forEach(input => input.addEventListener('keyup', () => debounce(applyFilters, 300)()));
        tableHeaders.forEach(th => {
            th.addEventListener('click', () => sortTableByColumn(th.dataset.columnName, th));
        });
        rebuildTableBody(currentViewData);
    });
</script>

<?php
require_once '../../includes/footer.php';
if (isset($conn)) $conn->close();
?>