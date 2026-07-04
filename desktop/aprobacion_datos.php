<?php
// /Volumes/MacMini Dock/Webs/sistemadevida.org/desktop/aprobacion_datos.php
require_once '../includes/auth_check.php';
// Solo Admin, Pastor, Pastora
if (!in_array($_SESSION['role'], ['Admin', 'Pastor', 'Pastora'])) {
    header("location: dashboard.php");
    exit;
}
require_once '../includes/db_connection.php';

// --- PROCESAR ACCIONES ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id_solicitud = $_POST['id_solicitud'];
    $accion = $_POST['accion']; // 'aprobar' o 'rechazar'

    if ($accion === 'aprobar') {
        // Obtener datos de la solicitud
        $stmt = $conn->prepare("SELECT * FROM ACTUALIZACION_DATOS WHERE id = ?");
        $stmt->bind_param("i", $id_solicitud);
        $stmt->execute();
        $solicitud = $stmt->get_result()->fetch_assoc();
        
        if ($solicitud) {
            // Actualizar tabla ALMAS
            // CORRECCIÓN: Se añaden los campos de dirección desglosados
            $stmtUpd = $conn->prepare("UPDATE ALMAS SET cedula=?, nombre=?, apellido=?, sexo=?, telefono=?, correo=?, fecha_nacimiento=?, estado=?, municipio=?, sector=?, barrio_urb=?, av_calle=?, casa_apto=?, nro_casa_apto=? WHERE alma_id=?");
            $stmtUpd->bind_param("ssssssssssssssi", $solicitud['cedula'], $solicitud['nombre'], $solicitud['apellido'], $solicitud['sexo'], $solicitud['telefono'], $solicitud['correo'], $solicitud['fecha_nacimiento'], $solicitud['estado'], $solicitud['municipio'], $solicitud['sector'], $solicitud['barrio_urb'], $solicitud['av_calle'], $solicitud['casa_apto'], $solicitud['nro_casa_apto'], $solicitud['alma_id']);
            $stmtUpd->execute();
            
            // Borrar solicitud
            $conn->query("DELETE FROM ACTUALIZACION_DATOS WHERE id = $id_solicitud");
            $mensaje = "Datos actualizados correctamente.";
        }
    } elseif ($accion === 'rechazar') {
        $conn->query("DELETE FROM ACTUALIZACION_DATOS WHERE id = $id_solicitud");
        $mensaje = "Solicitud rechazada y eliminada.";
    }
}

// --- OBTENER SOLICITUDES PENDIENTES ---
$sql = "SELECT ad.*, a.cedula as cedula_actual, a.nombre as nombre_actual, a.apellido as apellido_actual, a.sexo as sexo_actual, a.telefono as telefono_actual, a.correo as correo_actual, a.fecha_nacimiento as fecha_actual, a.estado as estado_actual, a.municipio as municipio_actual, a.sector as sector_actual, a.barrio_urb as barrio_urb_actual, a.av_calle as av_calle_actual, a.casa_apto as casa_apto_actual, a.nro_casa_apto as nro_casa_apto_actual 
        FROM ACTUALIZACION_DATOS ad 
        JOIN ALMAS a ON ad.alma_id = a.alma_id 
        WHERE ad.estatus = 'pendiente'";
$result = $conn->query($sql);

$page_title = 'APROBACIÓN DE DATOS';
require_once '../includes/sidebar.php';
?>

<style>
    .diff-table { width: 100%; border-collapse: collapse; margin-top: 10px; }
    .diff-table th { text-align: left; color: #666; font-size: 0.8em; }
    .diff-table td { padding: 5px; border-bottom: 1px solid #eee; }
    .val-new { color: #28a745; font-weight: bold; }
    .val-old { color: #dc3545; text-decoration: line-through; font-size: 0.9em; margin-right: 5px; }
    .card-request { background: white; border: 1px solid #ddd; border-radius: 8px; padding: 15px; margin-bottom: 15px; }
    .req-header { display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid #eee; padding-bottom: 10px; margin-bottom: 10px; }
    .btn-approve { background: #28a745; color: white; border: none; padding: 8px 15px; border-radius: 5px; cursor: pointer; }
    .btn-reject { background: #dc3545; color: white; border: none; padding: 8px 15px; border-radius: 5px; cursor: pointer; }
    /* Modal Styles */
    .modal-overlay { position: fixed; top: 0; left: 0; width: 100%; height: 100%; background-color: rgba(0, 0, 0, 0.5); display: none; justify-content: center; align-items: center; z-index: 1060; }
    .modal-overlay.show { display: flex; }
    .modal-content { background-color: white; padding: 25px; border-radius: 8px; box-shadow: 0 4px 15px rgba(0,0,0,0.2); width: 90%; max-width: 400px; text-align: center; }
    .modal-content h3 { margin-top: 0; color: #003764; }
    .modal-buttons { margin-top: 20px; display: flex; justify-content: center; gap: 15px; }
    .btn-modal { padding: 10px 20px; border: none; border-radius: 5px; cursor: pointer; font-weight: 600; }
    .btn-modal-confirm { background-color: #003764; color: white; }
    .btn-modal-cancel { background-color: #ccc; color: #333; }
    /* Modal Animation */
.modal-overlay.show { display: flex; }
</style>

<div class="container container--compact">
    <div class="page-header">
        <div class="page-title-container">
            <h1>SOLICITUDES DE ACTUALIZACIÓN</h1>
        </div>
    </div>

    <?php if (isset($mensaje)): ?><div class="mensaje exito"><?php echo $mensaje; ?></div><?php endif; ?>

    <?php if ($result->num_rows === 0): ?>
        <p style="text-align:center; color:#666; margin-top:50px;">No hay solicitudes pendientes.</p>
    <?php else: ?>
        <?php while($row = $result->fetch_assoc()): ?>
            <div class="card-request">
                <div class="req-header">
                    <strong><?php echo htmlspecialchars($row['nombre_actual'] . ' ' . $row['apellido_actual']); ?></strong>
                    <small><?php echo $row['fecha_solicitud']; ?></small>
                </div>
                <table class="diff-table">
                    <tr>
                        <th>Campo</th>
                        <th>Cambio Propuesto</th>
                    </tr>
                    <?php 
                    $campos = [
                        'cedula' => 'Cédula',
                        'nombre' => 'Nombre', 
                        'apellido' => 'Apellido', 
                        'sexo' => 'Sexo',
                        'telefono' => 'Teléfono', 
                        'correo' => 'Correo',
                        'fecha_nacimiento' => 'Fecha Nac.', 
                        'estado' => 'Estado',
                        'municipio' => 'Municipio',
                        'barrio_urb' => 'Barrio/Urb',
                        'av_calle' => 'Av/Calle',
                        'casa_apto' => 'Casa/Edif',
                        'nro_casa_apto' => 'Nro Casa/Apto',
                        'sector' => 'Sector (Opc)'
                    ];
                    foreach($campos as $key => $label): 
                        if($row[$key] != $row[$key.'_actual']):
                    ?>
                    <tr>
                        <td><?php echo $label; ?></td>
                        <td>
                            <span class="val-old"><?php echo htmlspecialchars($row[$key.'_actual']); ?></span>
                            <span class="val-new"><?php echo htmlspecialchars($row[$key]); ?></span>
                        </td>
                    </tr>
                    <?php endif; endforeach; ?>
                </table>
                <div style="text-align:right; margin-top:15px;">
                    <form method="POST" style="display:inline;">
                        <input type="hidden" name="id_solicitud" value="<?php echo $row['id']; ?>">
                        <input type="hidden" name="accion" value="rechazar">
                        <button type="button" class="btn-reject" onclick="confirmAction(this.form, '¿Estás seguro de rechazar estos cambios?')">Rechazar</button>
                    </form>
                    <form method="POST" style="display:inline;">
                        <input type="hidden" name="id_solicitud" value="<?php echo $row['id']; ?>">
                        <input type="hidden" name="accion" value="aprobar">
                        <button type="submit" class="btn-approve">Aprobar Cambios</button>
                    </form>
                </div>
            </div>
        <?php endwhile; ?>
    <?php endif; ?>
</div>

<div id="confirmModal" class="modal-overlay">
    <div class="modal-content">
        <h3>Confirmación</h3>
        <p id="confirmMessage"></p>
        <div class="modal-buttons">
            <button class="btn-modal btn-modal-cancel" onclick="closeConfirmModal()">Cancelar</button>
            <button class="btn-modal btn-modal-confirm" id="confirmActionBtn">Confirmar</button>
        </div>
    </div>
</div>

<script>
let formToSubmit = null;
function confirmAction(form, message) {
    formToSubmit = form;
    document.getElementById('confirmMessage').textContent = message;
    document.getElementById('confirmModal').classList.add('show');
}
function closeConfirmModal() {
    document.getElementById('confirmModal').classList.remove('show');
    formToSubmit = null;
}
document.getElementById('confirmActionBtn').onclick = function() {
    if (formToSubmit) formToSubmit.submit();
};
</script>
<?php require_once '../includes/footer.php'; ?>
