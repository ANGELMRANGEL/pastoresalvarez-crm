<?php
require_once '../includes/auth_check.php';

// Roles permitidos
$allowed_roles = ['Coordinador de Encuentro', 'Admin', 'Pastor'];
if (!isset($_SESSION['role']) || !in_array($_SESSION['role'], $allowed_roles)) {
    header("Location: dashboard.php");
    exit;
}

require_once '../includes/db_connection.php';
require '../vendor/autoload.php'; // Para exportar Excel

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Alignment;

// ==============================================================================
// 1. LÓGICA DE EXPORTACIÓN (Reemplaza a reporte_encuentro.php)
// ==============================================================================
if (isset($_GET['action']) && ($_GET['action'] === 'export' || $_GET['action'] === 'export_preliminar') && !empty($_GET['encuentro_id'])) {
    $encuentro_id = (int) $_GET['encuentro_id'];
    $is_preliminar = ($_GET['action'] === 'export_preliminar');

    // Obtener detalles del encuentro
    $stmt_encuentro = $conn->prepare("SELECT nombre_evento, fecha, es_reforma, culminado FROM ENCUENTROS WHERE id = ?");
    $stmt_encuentro->bind_param("i", $encuentro_id);
    $stmt_encuentro->execute();
    $encuentro_details = $stmt_encuentro->get_result()->fetch_assoc();
    $stmt_encuentro->close();

    if (!$encuentro_details)
        die("Encuentro no encontrado.");

    if ($is_preliminar) {
        $is_active = ($encuentro_details['culminado'] == 0);
        $reforma_filter = "";
        if ($is_active) {
            if (isset($encuentro_details['es_reforma']) && $encuentro_details['es_reforma'] == 1) {
                $reforma_filter = " AND a.rango_edad_id IN (2, 3, 4)";
            } else {
                $reforma_filter = " AND a.rango_edad_id NOT IN (1, 2, 3, 4)";
            }
        }

        $sql_export = "SELECT 
                a.nombre, 
                a.apellido, 
                a.cedula AS alma_cedula, 
                a.telefono, 
                CONCAT_WS(', ', 
                    NULLIF(TRIM(a.municipio), ''), 
                    NULLIF(TRIM(a.sector), ''), 
                    NULLIF(TRIM(a.barrio_urb), ''), 
                    NULLIF(TRIM(a.av_calle), ''), 
                    NULLIF(TRIM(CONCAT_WS(' ', NULLIF(TRIM(a.casa_apto), ''), NULLIF(TRIM(a.nro_casa_apto), ''))), '')
                ) AS domicilio, 
                COALESCE(t_form.territorio, t_acomp.territorio) AS territorio,
                CASE 
                    WHEN enc.id IS NOT NULL THEN 'Participante' 
                    WHEN (esf.estatus IN ('Repite', 'Repite Encuentro') OR esa.estatus IN ('Repite', 'Repite Encuentro')) THEN 'Repite' 
                    ELSE COALESCE(esa.estatus, esf.estatus) 
                END AS estatus_preliminar,
                CASE 
                    WHEN enc.confirma = 1 THEN 'Sí' 
                    WHEN enc.confirma = 0 THEN 'No' 
                    ELSE 'Pendiente' 
                END AS quiere_ir,
                COALESCE(enc.pago, '') AS pago
            FROM ALMAS a
            LEFT JOIN ETAPA_ACOMPANAMIENTO ea ON a.alma_id = ea.alma_id
            LEFT JOIN ESTATUS_DE_ACOMPANAMIENTO esa ON ea.estatus_acompanamiento_id = esa.id
            LEFT JOIN (SELECT cedula, MAX(territorio_id) AS territorio_id FROM OBREROS GROUP BY cedula) o_acomp ON ea.cedula_acompanante = o_acomp.cedula
            LEFT JOIN TERRITORIOS t_acomp ON COALESCE(o_acomp.territorio_id, ea.territorio_id) = t_acomp.id_territorio
            LEFT JOIN ETAPA_FORMACION ef ON a.alma_id = ef.alma_id
            LEFT JOIN ESTATUS_DE_FORMACION esf ON ef.estatus_formacion_id = esf.id
            LEFT JOIN (SELECT cedula, MAX(territorio_id) AS territorio_id FROM OBREROS GROUP BY cedula) o_form ON ef.cedula_mentor = o_form.cedula
            LEFT JOIN TERRITORIOS t_form ON COALESCE(o_form.territorio_id, ef.territorio_id) = t_form.id_territorio
            LEFT JOIN ENCUENTRISTAS enc ON a.alma_id = enc.alma_id AND enc.encuentro_id = ?
            WHERE enc.id IS NOT NULL " . ($is_active ? " OR ( (esa.estatus IN ('Pre-Encuentro', 'Pre-encuentro', 'Repite Encuentro') OR esf.estatus IN ('Pre-Encuentro', 'Pre-encuentro', 'Repite Encuentro')) $reforma_filter )" : "") . "
            ORDER BY (enc.id IS NOT NULL) DESC, a.nombre ASC";
    } else {
        $sql_export = "SELECT a.nombre, a.apellido, a.cedula AS alma_cedula, a.telefono, 
            CONCAT_WS(', ', 
                NULLIF(TRIM(a.municipio), ''), 
                NULLIF(TRIM(a.sector), ''), 
                NULLIF(TRIM(a.barrio_urb), ''), 
                NULLIF(TRIM(a.av_calle), ''), 
                NULLIF(TRIM(CONCAT_WS(' ', NULLIF(TRIM(a.casa_apto), ''), NULLIF(TRIM(a.nro_casa_apto), ''))), '')
            ) AS domicilio, 
            COALESCE(t_form.territorio, t_acomp.territorio) AS territorio
            FROM ENCUENTRISTAS AS e
            JOIN ALMAS a ON e.alma_id = a.alma_id
            LEFT JOIN ETAPA_ACOMPANAMIENTO ea ON a.alma_id = ea.alma_id
            LEFT JOIN OBREROS o_acomp ON ea.cedula_acompanante = o_acomp.cedula
            LEFT JOIN TERRITORIOS t_acomp ON COALESCE(o_acomp.territorio_id, ea.territorio_id) = t_acomp.id_territorio
            LEFT JOIN ETAPA_FORMACION ef ON a.alma_id = ef.alma_id
            LEFT JOIN OBREROS o_form ON ef.cedula_mentor = o_form.cedula
            LEFT JOIN TERRITORIOS t_form ON COALESCE(o_form.territorio_id, ef.territorio_id) = t_form.id_territorio
            WHERE e.encuentro_id = ? AND e.confirma = 1
            ORDER BY a.nombre, a.apellido";
    }

    $stmt_export = $conn->prepare($sql_export);
    $stmt_export->bind_param("i", $encuentro_id);
    $stmt_export->execute();
    $resultado_export = $stmt_export->get_result();

    $spreadsheet = new Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->setTitle($is_preliminar ? 'Lista Preliminar' : 'Reporte Encuentro');

    // Encabezados
    $sheet->setCellValue('A1', ($is_preliminar ? 'Lista Preliminar de Encuentro: ' : 'Reporte de Encuentro: ') . $encuentro_details['nombre_evento']);
    $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);

    if ($is_preliminar) {
        $sheet->mergeCells('A1:I1');
        $sheet->getStyle('A1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $headers = ['Nombre y Apellido', 'Cédula', 'Teléfono', 'Domicilio', 'Territorio', 'Estatus', '¿Quiere ir?', 'Pago', 'Fecha del Evento'];
        $colRange = range('A', 'I');
    } else {
        $sheet->mergeCells('A1:F1');
        $sheet->getStyle('A1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $headers = ['Nombre y Apellido', 'Cédula', 'Teléfono', 'Domicilio', 'Territorio', 'Fecha del Evento'];
        $colRange = range('A', 'F');
    }

    $col = 'A';
    foreach ($headers as $header) {
        $sheet->setCellValue($col . '3', $header);
        $sheet->getStyle($col . '3')->getFont()->setBold(true);
        $col++;
    }

    $fila = 4;
    $fecha_fmt = (new DateTime($encuentro_details['fecha']))->format('d/m/Y');
    while ($row = $resultado_export->fetch_assoc()) {
        $sheet->setCellValue('A' . $fila, trim($row['nombre'] . ' ' . $row['apellido']));
        $sheet->setCellValueExplicit('B' . $fila, (string)$row['alma_cedula'], \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        $sheet->setCellValueExplicit('C' . $fila, (string)$row['telefono'], \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        $sheet->setCellValue('D' . $fila, $row['domicilio']);
        $sheet->setCellValue('E' . $fila, $row['territorio']);
        if ($is_preliminar) {
            $sheet->setCellValue('F' . $fila, $row['estatus_preliminar']);
            $sheet->setCellValue('G' . $fila, $row['quiere_ir']);
            $sheet->setCellValue('H' . $fila, $row['pago']);
            $sheet->setCellValue('I' . $fila, $fecha_fmt);
        } else {
            $sheet->setCellValue('F' . $fila, $fecha_fmt);
        }
        $fila++;
    }

    foreach ($colRange as $col)
        $sheet->getColumnDimension($col)->setAutoSize(true);

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment;filename="' . ($is_preliminar ? 'Preliminar_' : 'Reporte_') . str_replace(' ', '_', $encuentro_details['nombre_evento']) . '.xlsx"');
    header('Cache-Control: max-age=0');
    $writer = new Xlsx($spreadsheet);
    $writer->save('php://output');
    exit;
}

// ==============================================================================
// 2. LÓGICA DE ELIMINACIÓN
// ==============================================================================
if (isset($_POST['action']) && $_POST['action'] === 'delete_encounter') {
    $id_to_delete = (int) $_POST['encuentro_id'];
    if ($id_to_delete) {
        $conn->begin_transaction();
        try {
            $conn->query("DELETE FROM ENCUENTRISTAS WHERE encuentro_id = $id_to_delete");
            $conn->query("DELETE FROM ENCUENTROS WHERE id = $id_to_delete");
            $conn->commit();
            $mensaje = "Encuentro eliminado correctamente.";
        } catch (Exception $e) {
            $conn->rollback();
            $error = "Error al eliminar: " . $e->getMessage();
        }
    }
}

// ==============================================================================
// 3. DATOS INICIALES
// ==============================================================================
$evento_activo = null;
$dropdown_data = [];

// Buscar evento activo para el botón principal
$evento_sql = "SELECT * FROM ENCUENTROS WHERE culminado = 0 LIMIT 1";
$result = $conn->query($evento_sql);
if ($result && $result->num_rows > 0) {
    $evento_activo = $result->fetch_assoc();
}

// Opciones para dropdowns en JS
$dropdown_data['bool_options'] = ['Pendiente', 'No', 'Sí'];
$dropdown_data['pago_options'] = ['Vacío', 'Efectivo', 'Pagomovil', 'Exonerado'];

// Listado histórico
$all_encounters = [];
$res_all = $conn->query("SELECT * FROM ENCUENTROS ORDER BY fecha DESC");
while ($row = $res_all->fetch_assoc()) {
    $all_encounters[] = $row;
}

$page_title = 'GESTIÓN DE ENCUENTROS';
$back_link = 'dashboard.php';
require_once '../includes/sidebar.php';
?>

<link rel="stylesheet" href="../assets/css/tablas.css">
<link rel="stylesheet" href="assets/css/gestion.css">
<link rel="stylesheet" href="assets/css/encuentros.css">
<style>
    .filter-row input {
        width: 100%;
        box-sizing: border-box;
        padding: 4px;
        font-size: 0.85rem;
        border: 1px solid #ccc;
        border-radius: 4px;
    }

    /* Modales Estilo Premium */
    .modal-overlay {
        position: fixed;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        background: rgba(0, 0, 0, 0.4);
        backdrop-filter: blur(8px);
        display: flex;
        justify-content: center;
        align-items: center;
        z-index: 11000;
        opacity: 1;
        visibility: hidden;
        transition: all 0.3s ease;
        display: none;
        /* Oculto por defecto */
    }

    .modal-overlay.show {
        display: flex;
        visibility: visible;
    }

    .modal-content {
        background: white;
        padding: 2.5rem;
        border-radius: 24px;
        box-shadow: 0 20px 50px rgba(0, 0, 0, 0.15);
        max-width: 550px;
        width: 90%;
        text-align: center;
        transform: translateY(20px);
        transition: all 0.3s ease;
        border: 1px solid rgba(255, 255, 255, 0.2);
    }

    .modal-overlay.show .modal-content {
        transform: translateY(0);
    }

    .modal-content h2,
    .modal-content h3 {
        margin-bottom: 0.5rem;
        color: #003764;
    }

    .modal-buttons {
        display: flex;
        gap: 1.2rem;
        justify-content: center;
        margin-top: 2rem;
    }

    .btn-confirm-p {
        background: #003764;
        color: white;
        border: none;
        padding: 12px 30px;
        border-radius: 12px;
        cursor: pointer;
        font-weight: 700;
        transition: all 0.2s;
    }

    .btn-confirm-p:hover {
        background: #002646;
        transform: scale(1.02);
    }

    .btn-cancel-p {
        background: #f1f3f5;
        color: #495057;
        border: none;
        padding: 12px 30px;
        border-radius: 12px;
        cursor: pointer;
        font-weight: 700;
        transition: all 0.2s;
    }

    .btn-cancel-p:hover {
        background: #e9ecef;
    }

    /* Tabla de Resumen Premium */
    .summary-table {
        width: 100%;
        border-collapse: separate;
        border-spacing: 0;
        margin: 25px 0;
        border-radius: 15px;
        overflow: hidden;
        border: 1px solid #edf2f7;
    }

    .summary-table th {
        background: #f8fafc;
        color: #64748b;
        padding: 15px;
        font-size: 0.75rem;
        text-transform: uppercase;
        letter-spacing: 1.5px;
        font-weight: 800;
        border-bottom: 2px solid #e2e8f0;
    }

    .summary-table td {
        padding: 16px;
        color: #1e293b;
        border-bottom: 1px solid #f1f5f9;
        font-size: 1.05rem;
    }

    .summary-table tr:last-child td {
        border-bottom: none;
    }

    .val-count {
        font-weight: 900;
        color: #003764;
        font-size: 1.2rem;
    }

    .desc-col {
        text-align: left;
        font-weight: 600;
        color: #475569;
    }

    .total-row {
        background: #f1f5f9;
    }

    .total-row td {
        color: #003764 !important;
        font-weight: 900 !important;
    }

    .massive-stat {
        margin-top: 25px;
    }

    .massive-number {
        font-size: 3.5rem;
        font-weight: 900;
        color: #003764;
        line-height: 1;
    }

    .massive-label {
        font-size: 0.8rem;
        color: #94a3b8;
        text-transform: uppercase;
        letter-spacing: 3px;
        margin-top: 5px;
        font-weight: 700;
    }

    /* Estilos para modal Reforma */
    #reformaModal {
        color: #343a40;
    }
    #reformaModal h3 {
        color: #003764;
    }
    #reformaModal p {
        color: #475569;
    }
    #reformaModal table.excel-style td {
        color: #343a40 !important;
    }
</style>

<div class="container container--compact">
    <div class="page-header">
        <a href="<?php echo $back_link; ?>" class="btn-back">⬅</a>
        <div class="page-title-wrapper">
            <h1><?php echo $page_title; ?></h1>
        </div>
        <div class="header-actions">
            <!-- Pestañas de Navegación -->
            <div class="tabs-nav"
                style="display: flex; gap: 5px; margin-right: 15px; background: #e2e8f0; padding: 4px; border-radius: 8px;">
                <button type="button" class="tab-btn active" data-tab="active-workspace"
                    style="margin:0; padding: 8px 16px; border-radius: 6px; background: #003764; color: white;">GESTIÓN
                    ACTIVA</button>
                <button type="button" class="tab-btn" data-tab="history-tab"
                    style="margin:0; padding: 8px 16px; border-radius: 6px; background: transparent; color: #475569;">HISTORIAL</button>
            </div>

            <?php if (!$evento_activo): ?>
                <button id="btn-agendar-nuevo" class="btn btn-primary" style="margin:0;"
                    onclick="showCreateEncounterForm()">
                    AGENDAR NUEVO
                </button>
            <?php endif; ?>
        </div>
    </div>

    <?php if (isset($mensaje)): ?>
        <div class="mensaje exito"><?php echo htmlspecialchars($mensaje); ?></div><?php endif; ?>
    <?php if (isset($error)): ?>
        <div class="mensaje error"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>

    <!-- PESTAÑA: HISTORIAL (Muestra todos los encuentros) -->
    <div id="history-tab" class="tab-content" style="display: none; flex-direction: column; flex: 1; min-height: 0;">
        <div class="table-container">
            <table class="excel-style" id="tabla-encuentros">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Nombre del Evento</th>
                        <th>Fecha</th>
                        <th>Estado</th>
                        <th class="actions">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($all_encounters)): ?>
                        <tr>
                            <td colspan="5" style="text-align:center; padding:20px;">No hay encuentros registrados.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($all_encounters as $evt): ?>
                            <tr class="row-encuentro" data-evento-id="<?php echo $evt['id']; ?>" style="cursor: pointer;">
                                <td><?php echo $evt['id']; ?></td>
                                <td style="text-align: left;">
                                    <?php echo htmlspecialchars($evt['nombre_evento']); ?>
                                    <?php if ($evt['es_reforma'] == 1): ?>
                                        <span class="reforma-badge">Reforma</span>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo date('d/m/Y', strtotime($evt['fecha'])); ?></td>
                                <td>
                                    <?php if ($evt['culminado']): ?>
                                        <span class="status-badge inactive">Culminado</span>
                                    <?php else: ?>
                                        <span class="status-badge active">Activo</span>
                                    <?php endif; ?>
                                </td>
                                <td class="actions">
                                    <div class="actions-group">
                                        <button type="button" class="btn-action btn-export"
                                            onclick="event.stopPropagation(); window.open('encuentros.php?action=export&encuentro_id=<?php echo $evt['id']; ?>', '_blank');">REPORTE</button>
                                        <form action="encuentros.php" method="post" style="display: contents;"
                                            onsubmit="return confirm('¿Estás seguro de eliminar este encuentro? Se borrarán los registros asociados.');">
                                            <input type="hidden" name="action" value="delete_encounter">
                                            <input type="hidden" name="encuentro_id" value="<?php echo $evt['id']; ?>">
                                            <button type="submit" class="btn-action btn-delete"
                                                onclick="event.stopPropagation();">ELIMINAR</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- PESTAÑA: ESPACIO DE TRABAJO ENCUENTRO ACTIVO -->
    <div id="active-workspace" class="tab-content" style="display: flex; flex-direction: column; flex: 1; min-height: 0;">
        <!-- CASO 1: NO HAY EVENTO ACTIVO (Mensaje y Formulario de Creación en tarjeta premium) -->
        <div id="workspace-empty-state" class="workspace-empty-state"
            style="display: <?php echo !$evento_activo ? 'flex' : 'none'; ?>; flex-direction: column; align-items: center; justify-content: center; padding: 40px; text-align: center; flex: 1; background: #f8fafc; border-radius: 16px; border: 2px dashed #cbd5e1; margin: 20px 0;">
            <div style="font-size: 3rem; margin-bottom: 15px;">📅</div>
            <h3 style="color: #0f172a; margin-bottom: 8px; font-weight: 700;">No hay ningún encuentro activo</h3>
            <p style="color: #64748b; max-width: 400px; margin-bottom: 24px; line-height: 1.5;">Planifica y agenda un
                nuevo encuentro para comenzar a registrar y gestionar encuentristas.</p>

            <div class="create-form-container"
                style="background: white; padding: 30px; border-radius: 16px; box-shadow: 0 10px 25px rgba(0,0,0,0.05); width: 100%; max-width: 500px; text-align: left;">
                <h4
                    style="margin-top: 0; margin-bottom: 20px; color: #003764; font-weight: 700; border-bottom: 1px solid #e2e8f0; padding-bottom: 10px;">
                    Crear Encuentro</h4>
                <form id="crearEventoForm">
                    <div class="form-group">
                        <label for="evento_nombre"
                            style="font-weight: 600; color: #475569; display: block; margin-bottom: 6px;">Nombre del
                            Encuentro:</label>
                        <input type="text" id="evento_nombre" placeholder="Ej: Encuentro Varones 2025"
                            style="width:100%; padding: 10px; border: 1px solid #cbd5e1; border-radius: 8px;">
                    </div>
                    <div class="form-group" style="margin-top: 15px;">
                        <label for="evento_fecha"
                            style="font-weight: 600; color: #475569; display: block; margin-bottom: 6px;">Fecha del
                            Encuentro:</label>
                        <input type="text" id="evento_fecha" placeholder="DD/MM/AAAA"
                            style="width:100%; padding: 10px; border: 1px solid #cbd5e1; border-radius: 8px;">
                    </div>
                    <div class="form-group" style="display:flex; align-items:center; gap:10px; margin-top: 15px;">
                        <input type="checkbox" id="evento_es_reforma" style="width:auto; transform: scale(1.2);">
                        <label for="evento_es_reforma" style="margin:0; font-weight: 600; color: #475569;">¿Es
                            Reforma?</label>
                    </div>
                    <div style="text-align:right; margin-top: 25px;">
                        <button type="submit" id="guardarEventoBtn" class="btn btn-primary"
                            style="margin:0; width:100%; padding: 12px;">Crear Encuentro</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- CASO 2: HAY EVENTO ACTIVO (Espacio de Trabajo Completo) -->
        <div id="workspace-active-container"
            style="display: <?php echo $evento_activo ? 'flex' : 'none'; ?>; flex-direction: column; flex: 1; min-height: 0; gap: 8px;">

                <!-- Cabecera del Encuentro Activo -->
                <div class="workspace-header"
                    style="display: flex; justify-content: space-between; align-items: center; background: white; padding: 10px 20px; border-radius: 12px; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.05); border: 1px solid #e2e8f0; margin-top: 5px;">
                    <div style="display: flex; align-items: center; gap: 12px;">
                        <h2 id="workspace-event-title"
                            style="margin:0; font-weight: 800; color: #003764; font-size: 1.25rem;">
                            <?php echo htmlspecialchars($evento_activo['nombre_evento'] ?? ''); ?>
                            <span
                                style="font-size: 0.85rem; font-weight: 500; color: #64748b;">(<?php echo $evento_activo ? date('d/m/Y', strtotime($evento_activo['fecha'])) : ''; ?>)</span>
                        </h2>
                        <button id="btn-edit-event-details" class="btn-edit-icon" title="Editar Nombre y Fecha"
                            onclick="openEditEventModal(<?php echo htmlspecialchars(json_encode($evento_activo ?? [])); ?>)"
                            style="background:none; border:none; cursor:pointer; font-size:1.1rem; display: <?php echo $evento_activo ? 'inline-block' : 'none'; ?>;">✏️</button>
                    </div>
                    <div style="display: flex; gap: 8px;">
                        <button id="reformaBtn" class="btn" onclick="openReformaModal()" style="margin:0; font-weight:700; padding: 6px 12px; font-size: 0.85rem; background-color: black; color: white; border: none; border-radius: 6px; cursor: pointer;">REFORMA</button>
                        <button id="exportarPreliminarBtn" class="btn" onclick="window.open('encuentros.php?action=export_preliminar&encuentro_id=' + currentEventoId, '_blank');" style="margin:0; font-weight:700; padding: 6px 12px; font-size: 0.85rem; background-color: #107c41; color: white; border: none; border-radius: 6px; cursor: pointer;">🟢 Preliminar</button>
                        <button id="culminarEventoBtn" class="btn btn-delete" style="margin:0; font-weight:700; padding: 6px 12px; font-size: 0.85rem;">Finalizar
                            Encuentro</button>
                        <button id="resumenBtn" class="btn btn-primary" style="margin:0; font-weight:700; padding: 6px 12px; font-size: 0.85rem;">📊
                            Resumen</button>
                        <button id="toggleFilterBtnWorkspace" class="btn btn-secondary"
                            style="margin:0; font-weight:700; padding: 6px 12px; font-size: 0.85rem;">🔍 Filtros</button>
                    </div>
                </div>

                <!-- Dashboard de Métricas Clave (Premium Cards Grid Compacto) -->
                <style>
                    .stat-card {
                        cursor: pointer;
                        transition: transform 0.2s, box-shadow 0.2s;
                    }
                    .stat-card:hover {
                        transform: translateY(-2px);
                        box-shadow: 0 4px 10px rgba(0,0,0,0.15) !important;
                    }
                    .stat-card.active-filter-card {
                        outline: 2px solid white;
                        outline-offset: -2px;
                        box-shadow: 0 0 10px rgba(255,255,255,0.5) !important;
                    }
                </style>
                <div class="stat-card-grid"
                    style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 8px;">
                    <!-- Tarjeta 1: Candidatos -->
                    <div class="stat-card" data-filter="candidatos"
                        style="background: linear-gradient(135deg, #003764 0%, #002646 100%); color: white; padding: 10px 15px; border-radius: 8px; box-shadow: 0 2px 5px rgba(0,0,0,0.1); position: relative; overflow: hidden; display: flex; align-items: center; justify-content: space-between;">
                        <div style="text-align: left;">
                            <div style="font-size: 0.72rem; font-weight: 700; text-transform: uppercase; letter-spacing: 1px; opacity: 0.8;">Candidatos</div>
                            <div style="font-size: 0.65rem; margin-top: 2px; opacity: 0.9;" id="stat-candidatos-details">Pre-Encuentro: 0 | Repite: 0</div>
                        </div>
                        <div style="font-size: 1.8rem; font-weight: 900; line-height: 1;" id="stat-total-candidatos">0</div>
                    </div>
                    <!-- Tarjeta 2: Participantes -->
                    <div class="stat-card" data-filter="participantes"
                        style="background: linear-gradient(135deg, #0284c7 0%, #0369a1 100%); color: white; padding: 10px 15px; border-radius: 8px; box-shadow: 0 2px 5px rgba(0,0,0,0.1); position: relative; overflow: hidden; display: flex; align-items: center; justify-content: space-between;">
                        <div style="text-align: left;">
                            <div style="font-size: 0.72rem; font-weight: 700; text-transform: uppercase; letter-spacing: 1px; opacity: 0.8;">Participantes</div>
                            <div style="font-size: 0.65rem; margin-top: 2px; opacity: 0.9;" id="stat-participantes-details">Femenino: 0 | Masculino: 0</div>
                        </div>
                        <div style="font-size: 1.8rem; font-weight: 900; line-height: 1;" id="stat-total-participantes">0</div>
                    </div>
                    <!-- Tarjeta 3: Pagos -->
                    <div class="stat-card" data-filter="pagados"
                        style="background: linear-gradient(135deg, #059669 0%, #047857 100%); color: white; padding: 10px 15px; border-radius: 8px; box-shadow: 0 2px 5px rgba(0,0,0,0.1); position: relative; overflow: hidden; display: flex; align-items: center; justify-content: space-between;">
                        <div style="text-align: left;">
                            <div style="font-size: 0.72rem; font-weight: 700; text-transform: uppercase; letter-spacing: 1px; opacity: 0.8;">Pagados</div>
                            <div style="font-size: 0.65rem; margin-top: 2px; opacity: 0.9;" id="stat-pagos-details">Efectivo: 0 | PagoMóvil: 0 | Exon: 0</div>
                        </div>
                        <div style="font-size: 1.8rem; font-weight: 900; line-height: 1;" id="stat-total-pagos">0</div>
                    </div>
                    <!-- Tarjeta 4: Asistieron -->
                    <div class="stat-card" data-filter="asistieron"
                        style="background: linear-gradient(135deg, #7c3aed 0%, #6d28d9 100%); color: white; padding: 10px 15px; border-radius: 8px; box-shadow: 0 2px 5px rgba(0,0,0,0.1); position: relative; overflow: hidden; display: flex; align-items: center; justify-content: space-between;">
                        <div style="text-align: left;">
                            <div style="font-size: 0.72rem; font-weight: 700; text-transform: uppercase; letter-spacing: 1px; opacity: 0.8;">Asistieron</div>
                            <div style="font-size: 0.65rem; margin-top: 2px; opacity: 0.9;" id="stat-asistieron-details">Bautizados: 0</div>
                        </div>
                        <div style="font-size: 1.8rem; font-weight: 900; line-height: 1;" id="stat-total-asistieron">0</div>
                    </div>
                </div>

                <!-- Tabla de Encuentristas Activos -->
                <div id="gestion-container"
                    style="display:block; flex: 1; min-height: 0; display: flex; flex-direction: column;">
                    <div class="table-container" style="flex: 1; min-height: 0;">
                        <table class="excel-style" id="encuentristas-table">
                            <thead>
                                <tr>
                                    <th class="sortable" data-column-name="Cedula">Cédula</th>
                                    <th class="sortable" data-column-name="Nombre">Nombre</th>
                                    <th class="sortable" data-column-name="Apellido">Apellido</th>
                                    <th class="sortable" data-column-name="Telefono">Teléfono</th>
                                    <th class="sortable" data-column-name="Sexo">Sexo</th>
                                    <th class="sortable" data-column-name="Mentor">Acompañante</th>
                                    <th class="sortable" data-column-name="Territorio">Territorio</th>
                                    <th class="sortable" data-column-name="Estatus">Estatus</th>
                                    <th class="sortable" data-column-name="confirma">¿Quiere ir?</th>
                                    <th class="sortable" data-column-name="pago">Pago</th>
                                    <th class="sortable" data-column-name="referencia">Referencia</th>
                                    <th class="sortable" data-column-name="asistio">Asistió</th>
                                    <th class="sortable" data-column-name="bautizado">Bautizado</th>
                                </tr>
                                <tr class="filter-row" style="display:none;">
                                    <?php
                                    $columns = ['Cedula', 'Nombre', 'Apellido', 'Telefono', 'Sexo', 'Mentor', 'Territorio', 'Estatus', 'confirma', 'pago', 'referencia', 'asistio', 'bautizado'];
                                    foreach ($columns as $col)
                                        echo "<th><input type=\"text\" placeholder=\"Filtrar...\"></th>";
                                    ?>
                                </tr>
                            </thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div>
            </div>
    </div>
</div>

<!-- Modal Excepciones Reforma -->
<div id="reformaModal" class="modal-overlay" style="display: none; z-index: 10600;">
    <div class="modal-content" style="max-width: 1000px; padding: 25px; background: white; border-radius: 12px; text-align: left;">
        <h3 style="margin-top:0; color: #003764; font-weight:800; text-align: center;">Excepciones Reforma</h3>
        <p style="color: #64748b; font-size: 0.9rem; margin-bottom: 15px; text-align: center;">Personas con edades de reforma elegibles para el encuentro.</p>
        <div style="margin-bottom: 15px;">
            <input type="text" id="reformaSearchInput" placeholder="Buscar por nombre, apellido, cédula o territorio..." style="width:100%; padding: 10px; border: 1px solid #cbd5e1; border-radius: 8px; box-sizing: border-box;">
        </div>
        <div class="table-container" style="max-height: 400px; overflow-y: auto;">
            <table class="excel-style" id="reforma-candidates-table" style="width: 100%;">
                <thead>
                    <tr>
                        <th>Cédula</th>
                        <th>Nombre</th>
                        <th>Apellido</th>
                        <th>Sexo</th>
                        <th>Acompañante</th>
                        <th>Territorio</th>
                        <th>Estatus</th>
                        <th>Acción</th>
                    </tr>
                </thead>
                <tbody>
                    <!-- Dinámico -->
                </tbody>
            </table>
        </div>
        <div style="display:flex; justify-content:flex-end; gap:10px; margin-top:20px;">
            <button type="button" onclick="closeReformaModal()" class="btn btn-secondary" style="margin:0;">Cerrar</button>
        </div>
    </div>
</div>

<!-- Formulario de Creación de Encuentro Modal (Secundario/Pequeño) -->
<div id="crearEncuentroModal" class="modal-overlay" style="display: none; z-index: 10600;">
    <div class="modal-content" style="max-width: 450px; padding: 25px; background: white; border-radius: 12px;">
        <h3 style="margin-top:0; color: #003764; font-weight:800;">Planificar Nuevo Encuentro</h3>
        <form id="modalCrearEventoForm">
            <div class="form-group" style="margin-bottom:15px;">
                <label style="font-weight:600; display:block; margin-bottom:5px;">Nombre del Encuentro:</label>
                <input type="text" id="modal_evento_nombre" required placeholder="Ej: Encuentro Varones 2025"
                    style="width:100%; padding:10px; border:1px solid #ddd; border-radius:6px;">
            </div>
            <div class="form-group" style="margin-bottom:15px;">
                <label style="font-weight:600; display:block; margin-bottom:5px;">Fecha del Encuentro:</label>
                <input type="text" id="modal_evento_fecha" required placeholder="DD/MM/AAAA"
                    style="width:100%; padding:10px; border:1px solid #ddd; border-radius:6px;">
            </div>
            <div class="form-group" style="display:flex; align-items:center; gap:10px; margin-bottom:20px;">
                <input type="checkbox" id="modal_evento_es_reforma" style="width:auto; transform: scale(1.1);">
                <label for="modal_evento_es_reforma" style="margin:0; font-weight:600;">¿Es Reforma?</label>
            </div>
            <div style="display:flex; justify-content:flex-end; gap:10px;">
                <button type="button" onclick="closeCreateEncounterForm()" class="btn btn-secondary"
                    style="margin:0;">Cancelar</button>
                <button type="submit" class="btn btn-primary" style="margin:0;">Crear</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Editar Evento (Anidado) -->
<div id="editarEventoModal" class="modal-overlay" style="display: none; z-index: 10600;">
    <div class="modal-content" style="max-width: 400px; padding: 20px; background: white; border-radius: 8px;">
        <h3 style="margin-top:0; color: #003764; font-weight:700;">Editar Encuentro</h3>
        <form id="editarEventoForm">
            <input type="hidden" id="edit_evento_id">
            <div class="form-group" style="margin-bottom: 12px;">
                <label style="font-weight:600; display:block; margin-bottom:4px;">Nombre:</label>
                <input type="text" id="edit_evento_nombre" required
                    style="width:100%; padding:8px; border:1px solid #ddd; border-radius:6px;">
            </div>
            <div class="form-group" style="margin-bottom: 12px;">
                <label style="font-weight:600; display:block; margin-bottom:4px;">Fecha:</label>
                <input type="text" id="edit_evento_fecha" required placeholder="DD/MM/AAAA"
                    style="width:100%; padding:8px; border:1px solid #ddd; border-radius:6px;">
            </div>
            <div class="form-group" style="display:flex; align-items:center; gap:10px; margin-bottom: 15px;">
                <input type="checkbox" id="edit_evento_es_reforma" style="width:auto; transform:scale(1.1);">
                <label for="edit_evento_es_reforma" style="margin:0; font-weight:600;">¿Es Reforma?</label>
            </div>
            <div style="display:flex; justify-content:flex-end; gap:10px; margin-top:20px;">
                <button type="button"
                    onclick="const m = document.getElementById('editarEventoModal'); m.style.display='none'; m.classList.remove('show');"
                    class="btn btn-secondary" style="margin:0;">Cancelar</button>
                <button type="submit" class="btn btn-primary" style="margin:0;">Actualizar</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Resumen (Anidado) -->
<div id="resumenModal" class="modal-overlay" style="display: none; z-index: 10600;">
    <div class="modal-content" style="max-width:400px; padding:20px; background:white; border-radius:8px; color: #333;">
        <h3 style="margin-top:0; color:#003764; font-weight:700;">Resumen Estadístico</h3>
        <table class="excel-style" style="width:100%;">
            <thead>
                <tr>
                    <th>Estatus</th>
                    <th>Mujeres</th>
                    <th>Hombres</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td>Candidatos <small>(No inscritos)</small></td>
                    <td id="candidatas-count">0</td>
                    <td id="candidatos-count">0</td>
                </tr>
                <tr style="background-color: #f0f8ff; font-weight: bold;">
                    <td>Participantes <small>(Inscritos)</small></td>
                    <td id="participantes-f-count">0</td>
                    <td id="participantes-m-count">0</td>
                </tr>
                <tr>
                    <td>Quieren ir</td>
                    <td id="confirmadas-count">0</td>
                    <td id="confirmados-count">0</td>
                </tr>
                <tr>
                    <td>Pagados</td>
                    <td id="pagadas-count">0</td>
                    <td id="pagados-count">0</td>
                </tr>
            </tbody>
        </table>
        <div id="total-summary"
            style="margin-top:15px; font-weight:bold; border-top:1px solid #eee; padding-top:10px; text-align:center; color:#003764;">
            Total en Encuentro: <span id="total-inscritos-count">0</span>
        </div>
        <div style="margin-top:20px; text-align:center;">
            <button
                onclick="const m = document.getElementById('resumenModal'); m.style.display='none'; m.classList.remove('show');"
                class="btn btn-secondary" style="margin:0;">Cerrar</button>
        </div>
    </div>
</div>

<div id="toast-container"></div>

<!-- Modal de Confirmación Estilo Alcance -->
<div id="confirmCulminarModal" class="modal-overlay">
    <div class="modal-content" style="max-width: 1200px; width: 95%; padding: 1.5rem;">
        <h3 style="color:#003764; font-weight:700; text-align: center; margin-bottom: 10px;">Confirmar Culminación</h3>
        <p style="color: #64748b; line-height: 1.6; text-align:center; margin-bottom: 20px;">
            A continuación se muestra una simulación de los cambios que se aplicarán en la base de datos al finalizar el encuentro:
        </p>
        
        <div class="table-container" style="max-height: calc(100vh - 280px); overflow-y: auto; margin-bottom: 20px; border: 1px solid #e2e8f0; border-radius: 8px;">
            <table class="excel-style" id="culminarSimulacionTable" style="width: 100%; border-collapse: collapse;">
                <thead>
                    <tr style="background-color: #f8fafc; border-bottom: 2px solid #e2e8f0;">
                        <th style="text-align: left; padding: 10px;">Participante</th>
                        <th style="padding: 10px; text-align: center;">Asistió</th>
                        <th style="padding: 10px; text-align: center;">Bautizado</th>
                        <th style="padding: 10px; text-align: left;">Estatus Actual</th>
                        <th style="padding: 10px; text-align: left;">Nuevo Estatus</th>
                        <th style="padding: 10px; text-align: center;">F. Encuentro</th>
                        <th style="padding: 10px; text-align: center;">F. Bautizo</th>
                    </tr>
                </thead>
                <tbody>
                    <!-- Dinámico -->
                </tbody>
            </table>
        </div>

        <div class="modal-buttons" style="display: flex; justify-content: flex-end; gap: 10px;">
            <button id="btnNoCulminar" class="btn-cancel-p" style="margin: 0;">Cancelar</button>
            <button id="btnSiCulminar" class="btn-confirm-p" style="margin: 0;">Sí, Finalizar</button>
        </div>
    </div>
</div>

<!-- Modal de Resumen Final Premium -->
<div id="resumenCulminarModal" class="modal-overlay">
    <div class="modal-content" style="max-width: 600px;">
        <h2 id="resNombreEv" style="margin:0; font-weight:900; color:#003764;">RESUMEN ENCUENTRO</h2>
        <p id="resFechaEv"
            style="color:#94a3b8; margin:5px 0 20px 0; font-weight:600; letter-spacing:1px; text-align:center;"></p>

        <table class="summary-table">
            <thead>
                <tr>
                    <th style="text-align:left;">Descripción</th>
                    <th>Hombres</th>
                    <th>Mujeres</th>
                </tr>
            </thead>
            <tbody id="resumenTableBody">
                <!-- Dinámico -->
            </tbody>
        </table>

        <div class="massive-stat">
            <div class="massive-number" id="resTotalGral">0</div>
            <div class="massive-label">ENCUENTROS PERSONALES</div>
        </div>

        <div class="modal-buttons">
            <button onclick="window.location.reload();" class="btn-confirm-p" style="width: 100%;">Finalizar y
                Salir</button>
        </div>
    </div>
</div>

<script>
    // --- VARIABLES GLOBALES ---
    let allData = [];
    const dropdownOptions = <?php echo json_encode($dropdown_data ?? [], JSON_UNESCAPED_UNICODE); ?>;
    let currentEventoId = <?php echo $evento_activo ? $evento_activo['id'] : 'null'; ?>;
    let currentModalEventoNombre = '<?php echo $evento_activo ? addslashes($evento_activo['nombre_evento']) : ''; ?>';
    let currentEventoFecha = '<?php echo $evento_activo ? $evento_activo['fecha'] : ''; ?>';
    let currentSort = { column: null, direction: 'asc' };

    let currentViewData = [];
    let activeCell = null;
    let selectedCell = null;

    // --- FUNCIONES DE UI ---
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

    // Cargar datos de un encuentro en el espacio de trabajo
    window.loadWorkspaceEncounter = function (id) {
        if (!id) return;
        currentEventoId = id;

        fetch(`../api/api_encuentros.php?action=get_details&evento_id=${id}`)
            .then(r => r.json())
            .then(res => {
                if (res.status === 'success') {
                    allData = res.data;
                    currentViewData = [...allData];

                    const emptyState = document.getElementById('workspace-empty-state');
                    const activeContainer = document.getElementById('workspace-active-container');
                    if (emptyState) emptyState.style.display = 'none';
                    if (activeContainer) activeContainer.style.display = 'flex';

                    const fechaObj = new Date(res.meta.fecha);
                    const fechaStr = fechaObj.toLocaleDateString('es-ES', { timeZone: 'UTC' });

                    currentModalEventoNombre = res.meta.nombre_evento;
                    currentEventoFecha = res.meta.fecha;

                    const titleEl = document.getElementById('workspace-event-title');
                    if (!titleEl) {
                        location.reload();
                        return;
                    }

                    titleEl.innerHTML = `${res.meta.nombre_evento} <span style="font-size: 0.95rem; font-weight: 500; color: #64748b;">(${fechaStr})</span>`;

                    if (res.meta.culminado == 0) {
                        const btnEdit = document.getElementById('btn-edit-event-details');
                        if (btnEdit) {
                            btnEdit.style.display = 'inline-block';
                            btnEdit.onclick = () => openEditEventModal(res.meta);
                        }
                        const btnCulm = document.getElementById('culminarEventoBtn');
                        if (btnCulm) btnCulm.style.display = 'inline-block';
                    } else {
                        const btnEdit = document.getElementById('btn-edit-event-details');
                        if (btnEdit) btnEdit.style.display = 'none';
                        const btnCulm = document.getElementById('culminarEventoBtn');
                        if (btnCulm) btnCulm.style.display = 'none';
                    }

                    rebuildTableBody(currentViewData);
                    switchTab('active-workspace');
                } else {
                    showToast(res.message, 'error');
                }
            })
            .catch(err => {
                console.error("Error al cargar encuentro:", err);
                showToast("Error de conexión al cargar el encuentro.", 'error');
            });
    };

    window.openEditEventModal = function (meta) {
        document.getElementById('edit_evento_id').value = meta.id;
        document.getElementById('edit_evento_nombre').value = meta.nombre_evento;

        const parts = meta.fecha.split('-');
        document.getElementById('edit_evento_fecha').value = `${parts[2]}/${parts[1]}/${parts[0]}`;
        document.getElementById('edit_evento_es_reforma').checked = (meta.es_reforma == 1);

        const editModal = document.getElementById('editarEventoModal');
        if (editModal) {
            editModal.style.display = 'flex';
            setTimeout(() => editModal.classList.add('show'), 10);
        }
    };

    window.showCreateEncounterForm = function () {
        const modal = document.getElementById('crearEncuentroModal');
        if (modal) {
            modal.style.display = 'flex';
            setTimeout(() => modal.classList.add('show'), 10);
        }
    };

    window.closeCreateEncounterForm = function () {
        const modal = document.getElementById('crearEncuentroModal');
        if (modal) {
            modal.classList.remove('show');
            setTimeout(() => modal.style.display = 'none', 300);
        }
    };

    function switchTab(tabId) {
        document.querySelectorAll('.tab-content').forEach(content => {
            content.style.display = 'none';
        });
        document.querySelectorAll('.tab-btn').forEach(btn => {
            btn.classList.remove('active');
            btn.style.background = 'transparent';
            btn.style.color = '#475569';
        });

        const activeContent = document.getElementById(tabId);
        if (activeContent) {
            activeContent.style.display = 'flex';
        }

        const activeBtn = document.querySelector(`.tab-btn[data-tab="${tabId}"]`);
        if (activeBtn) {
            activeBtn.classList.add('active');
            activeBtn.style.background = '#003764';
            activeBtn.style.color = 'white';
        }
    }

    function rebuildTableBody(dataToRender) {
        const tableBody = document.querySelector('#encuentristas-table tbody');
        if (!tableBody) return;

        tableBody.innerHTML = '';
        if (dataToRender.length === 0) {
            tableBody.innerHTML = '<tr><td colspan="12" style="text-align: center; padding: 20px;">No se encontraron registros.</td></tr>';
            updateRecordCount();
            return;
        }

        const rowsHtml = dataToRender.map(item => {
            const isParticipante = parseInt(item.es_participante, 10) === 1;
            const rowClass = isParticipante ? 'participante-row' : 'candidato-row';
            
            let confirmaTxt = 'Pendiente';
            if (item.confirma !== null && item.confirma !== undefined) {
                const confVal = parseInt(item.confirma, 10);
                if (confVal === 1) confirmaTxt = 'Sí';
                else if (confVal === 0) confirmaTxt = 'No';
            }
            
            const asistioTxt = parseInt(item.asistio, 10) === 1 ? 'Sí' : 'No';
            const bautizadoTxt = parseInt(item.bautizado, 10) === 1 ? 'Sí' : 'No';

            const cellDisabledClass = !isParticipante ? 'cell-disabled' : '';
            const cellDisabledData = !isParticipante ? 'data-editable="false"' : 'data-editable="true"';

            const sexTxt = (item['Sexo'] || '').toString().trim().toUpperCase().startsWith('M') ? 'M' : (((item['Sexo'] || '').toString().trim().toUpperCase().startsWith('F')) ? 'F' : '');

            return `
            <tr class="${rowClass}" 
                data-alma-id="${item.alma_id}" 
                data-es-participante="${item.es_participante}" 
                data-mentor-cedula="${item.MentorCedula || ''}"
                data-origen-tabla="${item.origen_tabla || ''}"
                data-origen-id="${item.origen_id || ''}">
                
                <td data-column="Cedula" data-editable="false">${item['Cedula'] || ''}</td>
                <td data-column="Nombre" data-editable="false">${item['Nombre'] || ''}</td>
                <td data-column="Apellido" data-editable="false">${item['Apellido'] || ''}</td>
                <td data-column="Telefono" data-editable="false">${item['Telefono'] || ''}</td>
                <td data-column="Sexo" data-editable="false">${sexTxt}</td>
                <td data-column="Mentor" data-editable="false">${item['Mentor'] || ''}</td>
                <td data-column="Territorio" data-editable="false">${item['Territorio'] || item['territorio'] || ''}</td>
                <td data-column="Estatus" data-editable="false">${item['Estatus'] || ''}</td>
                
                <td data-column="confirma" data-editable="true" data-type="select" data-options="bool_options">${confirmaTxt}</td>
                
                <td data-column="pago" data-editable="true" data-type="select" data-options="pago_options">${(item.pago === 'Vacío' || !item.pago) ? '' : item.pago}</td>
                <td data-column="referencia" data-editable="true">${item['referencia'] || ''}</td>
                <td data-column="asistio" data-editable="true" data-type="select" data-options="bool_options">${asistioTxt}</td>
                <td data-column="bautizado" data-editable="true" data-type="select" data-options="bool_options">${bautizadoTxt}</td>
            </tr>
        `;
        }).join('');
        tableBody.innerHTML = rowsHtml;
        updateRecordCount();
    }

    function updateRecordCount() {
        const totalCandidatosEl = document.getElementById('stat-total-candidatos');
        if (!totalCandidatosEl) return;

        // 1. Candidatos
        const listaCandidatos = allData;
        const repiteCandidatos = listaCandidatos.filter(i => parseInt(i.es_repite, 10) === 1).length;
        const preEncuentroCandidatos = listaCandidatos.length - repiteCandidatos;
        totalCandidatosEl.textContent = listaCandidatos.length;
        document.getElementById('stat-candidatos-details').textContent = `Pre-Encuentro: ${preEncuentroCandidatos} | Repite: ${repiteCandidatos}`;

        // 2. Participantes
        const parts = allData.filter(i => parseInt(i.es_participante, 10) === 1);
        const countSexo = (arr, sex) => arr.filter(p => p.Sexo && p.Sexo.toUpperCase().startsWith(sex)).length;
        const partsFem = countSexo(parts, 'F');
        const partsMasc = countSexo(parts, 'M');
        document.getElementById('stat-total-participantes').textContent = parts.length;
        document.getElementById('stat-participantes-details').textContent = `Femenino: ${partsFem} | Masculino: ${partsMasc}`;

        // 3. Pagos
        const pags = allData.filter(i => i.pago && i.pago.trim() !== '');
        const pagoEfectivo = pags.filter(i => i.pago === 'Efectivo').length;
        const pagoMovil = pags.filter(i => i.pago === 'Pagomovil').length;
        const exonerados = pags.filter(i => i.pago.toLowerCase() === 'exonerado').length;
        document.getElementById('stat-total-pagos').textContent = pags.length;
        document.getElementById('stat-pagos-details').textContent = `Efectivo: ${pagoEfectivo} | PagoMóvil: ${pagoMovil} | Exon: ${exonerados}`;

        // 4. Asistieron
        const asistieron = allData.filter(i => parseInt(i.asistio, 10) === 1);
        const bautizados = asistieron.filter(i => parseInt(i.bautizado, 10) === 1).length;
        document.getElementById('stat-total-asistieron').textContent = asistieron.length;
        document.getElementById('stat-asistieron-details').textContent = `Bautizados: ${bautizados}`;
    }

    document.addEventListener('click', (e) => {
        if (!e.target.closest('#encuentristas-table')) return;
        if (e.target.closest('.custom-dropdown-options--global')) return;

        const clickedCell = e.target.closest('td');
        if (!clickedCell || clickedCell === activeCell) return;

        if (activeCell) {
            revertCellToText(activeCell, activeCell.dataset.originalValue || activeCell.textContent.trim(), false);
        }

        if (clickedCell.dataset.editable === 'true') {
            makeCellEditable(clickedCell);
        }
    });

    function makeCellEditable(cell) {
        activeCell = cell;
        cell.classList.add('cell-editing');
        const originalText = cell.textContent.trim();
        cell.dataset.originalValue = originalText;

        const handleEditEnd = (newValue) => {
            if (activeCell) {
                if (newValue !== originalText) {
                    saveCellData(activeCell, newValue);
                    revertCellToText(activeCell, newValue, true);
                } else {
                    revertCellToText(activeCell, originalText, true);
                }
            }
        };

        if (cell.dataset.type === 'select') {
            createGlobalDropdown(cell, originalText, handleEditEnd);
        } else {
            cell.setAttribute('contenteditable', 'true');
            cell.focus();

            const onBlur = () => { if (activeCell === cell) handleEditEnd(cell.textContent.trim()); };
            const onKeyDown = (e) => {
                if (e.key === 'Enter') { e.preventDefault(); cell.blur(); }
                else if (e.key === 'Escape') { revertCellToText(cell, originalText, true); cell.blur(); }
            };

            cell.addEventListener('blur', onBlur, { once: true });
            cell.addEventListener('keydown', onKeyDown);
        }
    }

    function revertCellToText(cell, text, andSelect = false) {
        cell.removeAttribute('contenteditable');
        cell.classList.remove('cell-editing');
        cell.innerHTML = text;
        activeCell = null;
    }

    function saveCellData(cell, newValue) {
        const row = cell.closest('tr');
        const alma_id = row.dataset.almaId;
        const es_participante = row.dataset.esParticipante;
        const mentor_cedula = row.dataset.mentorCedula;
        const origen_tabla = row.dataset.origenTabla;
        const origen_id = row.dataset.origenId;
        const columnName = cell.dataset.column;

        const action = (es_participante === '1') ? 'update' : 'insert';
        let valueToSave = newValue;
        if (newValue === 'Sí') valueToSave = 1;
        else if (newValue === 'No') valueToSave = 0;
        else if (newValue === 'Pendiente') valueToSave = null;
        else if (newValue === 'Vacío') valueToSave = null;
        else if (newValue.trim() === '') valueToSave = '';

        cell.classList.add('cell-saving');

        const formData = new FormData();
        formData.append('action', action);
        formData.append('evento_id', currentEventoId);
        formData.append('alma_id', alma_id);
        formData.append('column', columnName);
        formData.append('value', valueToSave);
        formData.append('mentor_cedula', mentor_cedula);
        formData.append('origen_tabla', origen_tabla);
        formData.append('origen_id', origen_id);

        fetch('api/gestionar_participante.php', { method: 'POST', body: formData })
            .then(async response => {
                const text = await response.text();
                try {
                    return JSON.parse(text);
                } catch (e) {
                    console.error("⚠️ RESPUESTA NO JSON DEL SERVIDOR:", text);
                    throw new Error("El servidor devolvió un error. Abre la consola (F12) para ver los detalles.");
                }
            })
            .then(data => {
                if (data.status === 'success') {
                    cell.classList.remove('cell-saving');
                    cell.classList.add('cell-saved');

                    const recordIndex = allData.findIndex(item => item.alma_id == alma_id);
                    if (recordIndex > -1) {
                        allData[recordIndex][columnName] = valueToSave;

                        if (columnName === 'confirma' && (valueToSave === 0 || valueToSave === null)) {
                            // Si se quita la confirmación (No o Pendiente), desaparece del listado y de los datos locales
                            allData.splice(recordIndex, 1);
                            row.remove();
                        } else if (action === 'insert') {
                            allData[recordIndex].es_participante = 1;
                            allData[recordIndex].Estatus = 'Participante';
                            row.dataset.esParticipante = '1';
                            row.classList.remove('candidato-row');
                            row.classList.add('participante-row');
                            row.querySelector('td[data-column="Estatus"]').textContent = 'Participante';
                            row.querySelectorAll('.cell-disabled').forEach(c => {
                                c.classList.remove('cell-disabled');
                                c.dataset.editable = 'true';
                            });
                        }
                    }
                    if (newValue === 'Vacío') {
                        cell.innerHTML = '';
                    }
                    updateRecordCount();
                    setTimeout(() => cell.classList.remove('cell-saved'), 1500);
                } else {
                    throw new Error(data.message);
                }
            })
            .catch(error => {
                cell.classList.remove('cell-saving');
                cell.classList.add('cell-error');
                cell.textContent = cell.dataset.originalValue;
                showToast('Error: ' + error.message, 'error');
            });
    }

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

        const panelHeight = Math.min(options.length * 36 + 20, 250);
        const spaceBelow = window.innerHeight - cellRect.bottom;

        optionsPanel.style.position = 'fixed';
        optionsPanel.style.left = `${cellRect.left}px`;
        optionsPanel.style.minWidth = `${cellRect.width}px`;
        optionsPanel.style.zIndex = '11000';

        if (spaceBelow < panelHeight && cellRect.top > panelHeight) {
            optionsPanel.style.bottom = `${window.innerHeight - cellRect.top}px`;
            optionsPanel.style.top = 'auto';
            optionsPanel.style.marginBottom = '2px';
        } else {
            optionsPanel.style.top = `${cellRect.bottom}px`;
            optionsPanel.style.bottom = 'auto';
            optionsPanel.style.marginTop = '2px';
        }

        const close = () => { optionsPanel.remove(); document.removeEventListener('click', outsideClick); };
        const outsideClick = (e) => { if (!optionsPanel.contains(e.target) && e.target !== cell) close(); };

        optionsPanel.addEventListener('click', (e) => {
            if (e.target.classList.contains('custom-dropdown-option')) {
                onValueSelect(e.target.dataset.value);
                close();
            }
        });
        setTimeout(() => document.addEventListener('click', outsideClick), 0);
    }

    function setupEventListeners() {
        document.querySelectorAll('.tab-btn').forEach(btn => {
            btn.addEventListener('click', () => {
                switchTab(btn.dataset.tab);
            });
        });

        const toggleBtnWorkspace = document.getElementById('toggleFilterBtnWorkspace');
        if (toggleBtnWorkspace) {
            toggleBtnWorkspace.addEventListener('click', () => {
                const row = document.querySelector('#encuentristas-table .filter-row');
                row.style.display = row.style.display === 'none' ? 'table-row' : 'none';
                if (row.style.display === 'none') {
                    row.querySelectorAll('input').forEach(i => i.value = '');
                    applyFilters();
                }
            });
        }

        const resBtn = document.getElementById('resumenBtn');
        if (resBtn) {
            resBtn.addEventListener('click', () => {
                const cands = allData;
                const confs = allData.filter(i => parseInt(i.confirma, 10) === 1);
                const pags = allData.filter(i => i.pago && i.pago.trim() !== '');
                const count = (arr, sex) => arr.filter(p => p.Sexo && p.Sexo.toUpperCase().startsWith(sex)).length;

                document.getElementById('candidatas-count').textContent = count(cands, 'F');
                document.getElementById('candidatos-count').textContent = count(cands, 'M');

                const parts = allData.filter(i => parseInt(i.es_participante, 10) === 1);
                if (document.getElementById('participantes-f-count')) {
                    document.getElementById('participantes-f-count').textContent = count(parts, 'F');
                    document.getElementById('participantes-m-count').textContent = count(parts, 'M');
                }

                document.getElementById('confirmadas-count').textContent = count(confs, 'F');
                document.getElementById('confirmados-count').textContent = count(confs, 'M');
                document.getElementById('pagadas-count').textContent = count(pags, 'F');
                document.getElementById('pagados-count').textContent = count(pags, 'M');
                document.getElementById('total-inscritos-count').textContent = parts.length;

                const resModal = document.getElementById('resumenModal');
                resModal.style.display = 'flex';
                setTimeout(() => resModal.classList.add('show'), 10);
            });
        }

        const btnCulminar = document.getElementById('culminarEventoBtn');
        if (btnCulminar) {
            btnCulminar.addEventListener('click', () => {
                const participantes = allData.filter(item => parseInt(item.es_participante, 10) === 1);
                const tbody = document.querySelector('#culminarSimulacionTable tbody');
                tbody.innerHTML = '';

                // Formatear fecha del encuentro para mostrarla en d/m/Y
                let fechaFormateada = '';
                if (currentEventoFecha) {
                    const parts = currentEventoFecha.split('-');
                    if (parts.length === 3) {
                        fechaFormateada = `${parts[2]}/${parts[1]}/${parts[0]}`;
                    }
                }

                const hierarchy = {
                    'en acompañamiento': 1,
                    'pre-encuentro': 2,
                    'repite encuentro': 3,
                    'encuentrista': 4,
                    'bautizado': 5,
                    'ganado': 6,
                    'otra red': 7,
                    'otra iglesia': 8,
                    'desistió': 9
                };

                if (participantes.length === 0) {
                    tbody.innerHTML = '<tr><td colspan="7" style="text-align: center; padding: 20px; color: #64748b;">No hay participantes registrados.</td></tr>';
                } else {
                    participantes.forEach(item => {
                        const asistio = parseInt(item.asistio, 10) === 1;
                        const bautizado = parseInt(item.bautizado, 10) === 1;
                        
                        // Determinar estatus de acompañamiento actual
                        let estatusActual = item.EstatusAcompanamientoActual || 'Pre-encuentro';
                        let nuevoEstatus = estatusActual;
                        let fEncuentro = 'Sin cambios';
                        let fBautizo = 'Sin cambios';

                        if (asistio) {
                            const targetStatus = bautizado ? 'Bautizado' : 'Encuentrista';
                            const currentRank = hierarchy[estatusActual.toLowerCase().trim()] || 0;
                            const targetRank = hierarchy[targetStatus.toLowerCase()] || 0;
                            
                            if (targetRank > currentRank) {
                                nuevoEstatus = `<strong style="color: #0284c7;">${targetStatus}</strong>`;
                            } else {
                                nuevoEstatus = `${estatusActual} <span style="font-size:0.75rem; color:#64748b;">(Mantiene actual)</span>`;
                            }
                            fEncuentro = fechaFormateada;
                            if (bautizado) {
                                fBautizo = fechaFormateada;
                            }
                        } else {
                            // Si NO asistió, aplicar reversión de estatus
                            const estatusL = estatusActual.toLowerCase().trim();
                            let revertStatus = estatusActual;
                            if (estatusL === 'pre-encuentro') {
                                revertStatus = 'En acompañamiento';
                            } else if (estatusL === 'repite encuentro') {
                                const hasEnc = item.FechaDeEncuentroActual && item.FechaDeEncuentroActual !== '0000-00-00';
                                const hasBau = item.FechaDeBautizoActual && item.FechaDeBautizoActual !== '0000-00-00';
                                if (!hasEnc) {
                                    revertStatus = 'En acompañamiento';
                                } else if (!hasBau) {
                                    revertStatus = 'Encuentrista';
                                } else {
                                    revertStatus = 'Bautizado';
                                }
                            }
                            nuevoEstatus = `<strong style="color: #ea580c;">${revertStatus}</strong> <span style="font-size:0.75rem; color:#ef4444;">(No asistió)</span>`;
                        }

                        const tr = document.createElement('tr');
                        tr.innerHTML = `
                            <td style="text-align: left; padding: 8px;">${item.Nombre || ''} ${item.Apellido || ''}</td>
                            <td style="text-align: center; padding: 8px;">${asistio ? '✅ Sí' : '❌ No'}</td>
                            <td style="text-align: center; padding: 8px;">${asistio && bautizado ? '✅ Sí' : (asistio ? '❌ No' : '-')}</td>
                            <td style="text-align: left; padding: 8px; color: #475569;">${estatusActual}</td>
                            <td style="text-align: left; padding: 8px;">${nuevoEstatus}</td>
                            <td style="text-align: center; padding: 8px; color: ${fEncuentro !== 'Sin cambios' ? '#059669' : '#94a3b8'}; font-weight: ${fEncuentro !== 'Sin cambios' ? '600' : 'normal'};">${fEncuentro}</td>
                            <td style="text-align: center; padding: 8px; color: ${fBautizo !== 'Sin cambios' ? '#059669' : '#94a3b8'}; font-weight: ${fBautizo !== 'Sin cambios' ? '600' : 'normal'};">${fBautizo}</td>
                        `;
                        tbody.appendChild(tr);
                    });
                }

                const modal = document.getElementById('confirmCulminarModal');
                modal.style.display = 'flex';
                setTimeout(() => modal.classList.add('show'), 10);
            });
        }

        const btnNoCulm = document.getElementById('btnNoCulminar');
        if (btnNoCulm) {
            btnNoCulm.addEventListener('click', () => {
                const modal = document.getElementById('confirmCulminarModal');
                modal.classList.remove('show');
                setTimeout(() => modal.style.display = 'none', 300);
            });
        }

        const btnSiCulm = document.getElementById('btnSiCulminar');
        if (btnSiCulm) {
            btnSiCulm.addEventListener('click', () => {
                btnSiCulm.disabled = true;
                btnSiCulm.textContent = 'Procesando...';

                fetch('../api/api_encuentros.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ action: 'culminar', evento_id: currentEventoId })
                })
                    .then(r => r.text().then(text => {
                        try {
                            return JSON.parse(text);
                        } catch(e) {
                            throw new Error("Respuesta no es JSON válida: " + text.substring(0, 500));
                        }
                    }))
                    .then(data => {
                        if (data.status === 'success') {
                            const confirmModal = document.getElementById('confirmCulminarModal');
                            confirmModal.classList.remove('show');
                            setTimeout(() => confirmModal.style.display = 'none', 300);

                            const stats = data.stats;
                            document.getElementById('resNombreEv').textContent = `RESUMEN ENCUENTRO: ${currentModalEventoNombre.toUpperCase()}`;
                            const fParts = stats.fecha_evento.split('-');
                            document.getElementById('resFechaEv').textContent = `${fParts[2]}/${fParts[1]}/${fParts[0]}`;

                            const body = document.getElementById('resumenTableBody');
                            const totalGral = stats.h_asistio + stats.m_asistio;

                            body.innerHTML = `
                            <tr><td class="desc-col">Participantes</td><td class="val-count">${stats.h_asistio - stats.h_bautizado}</td><td class="val-count">${stats.m_asistio - stats.m_bautizado}</td></tr>
                            <tr><td class="desc-col">Bautizados</td><td class="val-count">${stats.h_bautizado}</td><td class="val-count">${stats.m_bautizado}</td></tr>
                            <tr class="subtotal-row" style="background: #f8fafc; font-weight: bold;"><td class="desc-col">Sub Total</td><td class="val-count">${stats.h_asistio}</td><td class="val-count">${stats.m_asistio}</td></tr>
                            <tr class="total-row"><td class="desc-col">TOTAL</td><td colspan="2" class="val-count" style="text-align:center; font-size:1.5rem;">${totalGral}</td></tr>
                        `;
                            document.getElementById('resTotalGral').textContent = totalGral;

                            const resumenModal = document.getElementById('resumenCulminarModal');
                            setTimeout(() => {
                                resumenModal.style.display = 'flex';
                                setTimeout(() => resumenModal.classList.add('show'), 10);
                            }, 400);
                        } else {
                            alert('Error: ' + data.message);
                            btnSiCulm.disabled = false;
                            btnSiCulm.textContent = 'Sí, Finalizar';
                        }
                    }).catch(err => {
                        alert('Error de conexión: ' + err.message);
                        btnSiCulm.disabled = false;
                        btnSiCulm.textContent = 'Sí, Finalizar';
                    });
            });
        }

        const createForm = document.getElementById('crearEventoForm');
        if (createForm) {
            createForm.addEventListener('submit', (e) => {
                e.preventDefault();
                const btn = document.getElementById('guardarEventoBtn');
                btn.disabled = true; btn.textContent = 'Guardando...';
                const nombre = document.getElementById('evento_nombre').value;
                const fecha = document.getElementById('evento_fecha').value;
                const es_reforma = document.getElementById('evento_es_reforma').checked ? 1 : 0;

                if (!/^\d{2}\/\d{2}\/\d{4}$/.test(fecha)) {
                    showToast('Formato de fecha inválido (DD/MM/AAAA)', 'error');
                    btn.disabled = false; btn.textContent = 'Crear Encuentro';
                    return;
                }

                fetch('../api/api_encuentros.php', {
                    method: 'POST', headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ action: 'crear', nombre_evento: nombre, fecha: fecha, es_reforma: es_reforma })
                })
                    .then(r => r.json())
                    .then(data => {
                        if (data.status === 'success') { alert('Encuentro creado.'); location.reload(); }
                        else { showToast(data.message, 'error'); btn.disabled = false; btn.textContent = 'Crear Encuentro'; }
                    });
            });
        }

        const modalCreateForm = document.getElementById('modalCrearEventoForm');
        if (modalCreateForm) {
            modalCreateForm.addEventListener('submit', (e) => {
                e.preventDefault();
                const btn = modalCreateForm.querySelector('button[type="submit"]');
                btn.disabled = true; btn.textContent = 'Guardando...';
                const nombre = document.getElementById('modal_evento_nombre').value;
                const fecha = document.getElementById('modal_evento_fecha').value;
                const es_reforma = document.getElementById('modal_evento_es_reforma').checked ? 1 : 0;

                if (!/^\d{2}\/\d{2}\/\d{4}$/.test(fecha)) {
                    showToast('Formato de fecha inválido (DD/MM/AAAA)', 'error');
                    btn.disabled = false; btn.textContent = 'Crear';
                    return;
                }

                fetch('../api/api_encuentros.php', {
                    method: 'POST', headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ action: 'crear', nombre_evento: nombre, fecha: fecha, es_reforma: es_reforma })
                })
                    .then(r => r.json())
                    .then(data => {
                        if (data.status === 'success') { alert('Encuentro creado.'); location.reload(); }
                        else { showToast(data.message, 'error'); btn.disabled = false; btn.textContent = 'Crear'; }
                    });
            });
        }

        const editForm = document.getElementById('editarEventoForm');
        if (editForm) {
            editForm.addEventListener('submit', (e) => {
                e.preventDefault();
                const id = document.getElementById('edit_evento_id').value;
                const nombre = document.getElementById('edit_evento_nombre').value;
                const fecha = document.getElementById('edit_evento_fecha').value;
                const es_reforma = document.getElementById('edit_evento_es_reforma').checked ? 1 : 0;

                if (!/^\d{2}\/\d{2}\/\d{4}$/.test(fecha)) {
                    alert('Formato de fecha inválido (DD/MM/AAAA)');
                    return;
                }

                fetch('../api/api_encuentros.php', {
                    method: 'POST', headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ action: 'actualizar_evento', evento_id: id, nombre_evento: nombre, fecha: fecha, es_reforma: es_reforma })
                })
                    .then(r => r.json())
                    .then(data => {
                        if (data.status === 'success') { alert('Evento actualizado.'); location.reload(); }
                        else { alert('Error: ' + data.message); }
                    });
            });
        }
    }

    let activeCardFilter = null;

    function applyFilters() {
        const filterInputs = document.querySelectorAll('#encuentristas-table .filter-row input');
        const filterValues = Array.from(filterInputs).map(input => input.value.toLowerCase().trim());
        const columns = ['Cedula', 'Nombre', 'Apellido', 'Telefono', 'Sexo', 'Mentor', 'Territorio', 'Estatus', 'confirma', 'pago', 'referencia', 'asistio', 'bautizado'];

        currentViewData = allData.filter(item => {
            // Primero validar filtro por tarjeta
            if (activeCardFilter) {
                const isParticipante = parseInt(item.es_participante, 10) === 1;
                if (activeCardFilter === 'candidatos') {
                    if (isParticipante) return false;
                } else if (activeCardFilter === 'participantes') {
                    if (!isParticipante) return false;
                } else if (activeCardFilter === 'pagados') {
                    if (!item.pago || item.pago.trim() === '') return false;
                } else if (activeCardFilter === 'asistieron') {
                    if (parseInt(item.asistio, 10) !== 1) return false;
                }
            }

            // Luego filtros por input de columnas
            return filterValues.every((val, index) => {
                if (!val) return true;
                const colName = columns[index];
                let cellValue = (item[colName] || '').toString().toLowerCase();
                if (['confirma', 'asistio', 'bautizado'].includes(colName)) {
                    const txt = parseInt(item[colName], 10) === 1 ? 'sí' : 'no';
                    return txt.includes(val);
                }
                return cellValue.includes(val);
            });
        });
        if (currentSort.column) sortData(currentSort.column, currentSort.direction);
        rebuildTableBody(currentViewData);
    }

    function sortData(columnName, direction) {
        const directionModifier = direction === 'asc' ? 1 : -1;
        currentViewData.sort((a, b) => {
            let valA = a[columnName] || '';
            let valB = b[columnName] || '';
            if (['confirma', 'asistio', 'bautizado'].includes(columnName)) {
                valA = parseInt(a[columnName], 10) === 1 ? 'Sí' : 'No';
                valB = parseInt(b[columnName], 10) === 1 ? 'Sí' : 'No';
            }
            if (!isNaN(valA) && !isNaN(valB) && valA !== '' && valB !== '') {
                return (parseFloat(valA) - parseFloat(valB)) * directionModifier;
            }
            return valA.toString().toLocaleLowerCase().localeCompare(valB.toString().toLocaleLowerCase(), 'es', { numeric: true }) * directionModifier;
        });
    }

    function handleHeaderClick(e) {
        const th = e.target.closest('th.sortable');
        if (!th) return;
        const columnName = th.dataset.columnName;
        const newDirection = (currentSort.column === columnName && currentSort.direction === 'asc') ? 'desc' : 'asc';
        currentSort = { column: columnName, direction: newDirection };
        document.querySelectorAll('#encuentristas-table th.sortable').forEach(el => el.removeAttribute('data-sort-direction'));
        th.dataset.sortDirection = newDirection;
        sortData(columnName, newDirection);
        rebuildTableBody(currentViewData);
    }

    let filterTimeout;
    function handleFilterKeyup() {
        if (allData.length > 100) {
            clearTimeout(filterTimeout);
            filterTimeout = setTimeout(applyFilters, 200);
        } else {
            applyFilters();
        }
    }

    setTimeout(() => {
        document.querySelectorAll('#encuentristas-table .filter-row input').forEach((input) => {
            input.addEventListener('keyup', handleFilterKeyup);
        });
        document.querySelectorAll('#encuentristas-table thead th.sortable').forEach(th => {
            th.addEventListener('click', handleHeaderClick);
        });
        
        // Manejador de Filtros por Tarjeta
        document.querySelectorAll('.stat-card[data-filter]').forEach(card => {
            card.addEventListener('click', () => {
                const filter = card.dataset.filter;
                if (activeCardFilter === filter) {
                    // Desactivar filtro
                    activeCardFilter = null;
                    card.classList.remove('active-filter-card');
                } else {
                    // Activar filtro
                    document.querySelectorAll('.stat-card').forEach(c => c.classList.remove('active-filter-card'));
                    activeCardFilter = filter;
                    card.classList.add('active-filter-card');
                }
                applyFilters();
            });
        });
    }, 500);

    let reformaCandidates = [];

    window.openReformaModal = function () {
        if (!currentEventoId) {
            showToast("No hay un encuentro activo.", "error");
            return;
        }
        fetch(`../api/api_encuentros.php?action=get_reforma_candidates&evento_id=${currentEventoId}`)
            .then(r => r.json())
            .then(res => {
                if (res.status === 'success') {
                    reformaCandidates = res.data;
                    renderReformaCandidates(reformaCandidates);
                    const modal = document.getElementById('reformaModal');
                    if (modal) {
                        modal.style.display = 'flex';
                        setTimeout(() => modal.classList.add('show'), 10);
                    }
                } else {
                    showToast(res.message, 'error');
                }
            })
            .catch(err => {
                console.error(err);
                showToast("Error al cargar candidatos de Reforma.", 'error');
            });
    };

    window.closeReformaModal = function () {
        const modal = document.getElementById('reformaModal');
        if (modal) {
            modal.classList.remove('show');
            setTimeout(() => modal.style.display = 'none', 300);
        }
    };

    function renderReformaCandidates(data) {
        const tbody = document.querySelector('#reforma-candidates-table tbody');
        if (!tbody) return;
        tbody.innerHTML = '';
        if (data.length === 0) {
            tbody.innerHTML = '<tr><td colspan="8" style="text-align:center; padding:20px;">No hay excepciones disponibles.</td></tr>';
            return;
        }
        tbody.innerHTML = data.map(item => {
            return `
                <tr>
                    <td>${item.Cedula || ''}</td>
                    <td>${item.Nombre || ''}</td>
                    <td>${item.Apellido || ''}</td>
                    <td>${item.Sexo || ''}</td>
                    <td>${item.Mentor || ''}</td>
                    <td>${item.Territorio || ''}</td>
                    <td>${item.Estatus || ''}</td>
                    <td>
                        <button class="btn btn-primary" style="margin:0; padding:4px 8px; font-size:0.8rem;" onclick="addReformaCandidate(${item.alma_id}, '${item.MentorCedula || ''}', '${item.origen_tabla || ''}', ${item.origen_id})">Añadir</button>
                    </td>
                </tr>
            `;
        }).join('');
    }

    window.addReformaCandidate = function (almaId, mentorCedula, origenTabla, origenId) {
        const formData = new FormData();
        formData.append('action', 'insert');
        formData.append('evento_id', currentEventoId);
        formData.append('alma_id', almaId);
        formData.append('column', 'confirma');
        formData.append('value', 1);
        formData.append('mentor_cedula', mentorCedula);
        formData.append('origen_tabla', origenTabla);
        formData.append('origen_id', origenId);

        fetch('api/gestionar_participante.php', { method: 'POST', body: formData })
            .then(r => r.json())
            .then(data => {
                if (data.status === 'success') {
                    showToast("Persona añadida al encuentro.", "success");
                    reformaCandidates = reformaCandidates.filter(c => c.alma_id != almaId);
                    renderReformaCandidates(reformaCandidates);
                    if (window.loadWorkspaceEncounter) {
                        window.loadWorkspaceEncounter(currentEventoId);
                    }
                } else {
                    showToast(data.message, 'error');
                }
            })
            .catch(err => {
                console.error(err);
                showToast("Error al añadir participante.", 'error');
            });
    };

    document.addEventListener('DOMContentLoaded', () => {
        const searchInput = document.getElementById('reformaSearchInput');
        if (searchInput) {
            searchInput.addEventListener('input', (e) => {
                const query = e.target.value.toLowerCase().trim();
                const filtered = reformaCandidates.filter(item => {
                    return (item.Nombre || '').toLowerCase().includes(query) ||
                           (item.Apellido || '').toLowerCase().includes(query) ||
                           (item.Cedula || '').toLowerCase().includes(query) ||
                           (item.Territorio || '').toLowerCase().includes(query) ||
                           (item.Mentor || '').toLowerCase().includes(query);
                });
                renderReformaCandidates(filtered);
            });
        }
    });

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            const reformaModal = document.getElementById('reformaModal');
            if (reformaModal && reformaModal.classList.contains('show')) {
                window.closeReformaModal();
                return;
            }
            const resumenModal = document.getElementById('resumenModal');
            if (resumenModal && resumenModal.classList.contains('show')) {
                resumenModal.classList.remove('show');
                setTimeout(() => resumenModal.style.display = 'none', 300);
                return;
            }
            const editarModal = document.getElementById('editarEventoModal');
            if (editarModal && editarModal.classList.contains('show')) {
                editarModal.classList.remove('show');
                setTimeout(() => editarModal.style.display = 'none', 300);
                return;
            }
            const confirmModal = document.getElementById('confirmCulminarModal');
            if (confirmModal && confirmModal.classList.contains('show')) {
                confirmModal.classList.remove('show');
                setTimeout(() => confirmModal.style.display = 'none', 300);
                return;
            }
            const crearModal = document.getElementById('crearEncuentroModal');
            if (crearModal && crearModal.classList.contains('show')) {
                window.closeCreateEncounterForm();
                return;
            }
        }
    });

    document.addEventListener('DOMContentLoaded', () => {
        setupEventListeners();

        if (currentEventoId) {
            loadWorkspaceEncounter(currentEventoId);
        } else {
            switchTab('active-workspace');
        }

        const tablaEncuentros = document.getElementById('tabla-encuentros');
        if (tablaEncuentros) {
            tablaEncuentros.addEventListener('click', (e) => {
                const tr = e.target.closest('tr.row-encuentro');
                if (tr) {
                    if (e.target.closest('.actions')) return;
                    const eventoId = tr.dataset.eventoId;
                    if (eventoId) {
                        window.loadWorkspaceEncounter(eventoId);
                    }
                }
            });
        }
    });
</script>

<?php require_once '../includes/footer.php'; ?>