<?php
require_once '../includes/auth_check.php';

// Permite el acceso solo a 'Admin', 'Pastor', 'Coordinador de Alcance' y 'Coordinador Acompañamiento'
if (!in_array($_SESSION['role'], ['Admin', 'Pastor', 'Coordinador de Alcance', 'Coordinador Acompañamiento'])) {
    header("location: dashboard.php");
    exit;
}

ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once '../includes/db_connection.php';

$page_title = 'GESTIÓN DE CALENDARIO';
$back_link = 'dashboard.php';

// --- Lógica de Filtros de Fecha ---
// Por defecto: Desde hace 3 meses hasta dentro de 1 año
$fecha_inicio = $_GET['fecha_inicio'] ?? date('Y-m-d', strtotime('-3 months'));
$fecha_fin = $_GET['fecha_fin'] ?? date('Y-m-d', strtotime('+1 year'));

$events = [];
$error = ''; // Se mantiene para errores de carga iniciales

try {
    // Log a message to indicate that the script is running
    file_put_contents('../cache/sv_debug_log.txt', "calendario.php started at " . date('Y-m-d H:i:s') . "\n", FILE_APPEND);

    // Ordena los eventos:
    // 1. Pone los eventos futuros y de hoy primero.
    // 2. Dentro de los futuros, ordena del más cercano al más lejano.
    // 3. Dentro de los pasados, ordena del más reciente al más antiguo.
    $sql = "SELECT * FROM CALENDARIO 
            WHERE dia BETWEEN '$fecha_inicio' AND '$fecha_fin'
            ORDER BY CASE WHEN dia >= CURDATE() THEN 0 ELSE 1 END, 
                     CASE WHEN dia >= CURDATE() THEN dia END ASC, 
                     CASE WHEN dia < CURDATE() THEN dia END DESC, hora ASC";
    $result = $conn->query($sql);
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $events[] = $row;
        }
    } else {
        throw new Exception($conn->error);
    }
} catch (Exception $e) {
    $error = "Error al cargar los eventos: " . $e->getMessage();
}

require_once '../includes/sidebar.php';
?>

<link rel="stylesheet" href="assets/css/gestion.css">
<style>
    .past-event {
        opacity: 0.65;
        background-color: #f8f9fa;
    }
    /* Estilos específicos para la página de calendario */
    .status-badge {
        padding: 5px 12px;
        border-radius: 15px;
        font-size: 0.8rem;
        font-weight: 600;
        color: white;
        text-transform: uppercase;
        display: inline-block;
    }
    .badge-hacedores { background-color: #ffb300ff; }
    .badge-mentores { background-color: #ff0000ff; }
    .badge-acompanantes { background-color: #00ffb3ff; }
    .badge-coordinadores { background-color: #6f42c1; }
    .badge-toda-la-red { background-color: #00ab03ff; }

    .btn-filter-icon:hover {
        transform: scale(1.2);
    }
</style>

<div class="container container--compact">
    <div class="page-header">
        <a href="<?php echo $back_link; ?>" class="btn-back">⬅</a>
        <div class="page-title-wrapper">
            <h1><?php echo mb_strtoupper($page_title); ?></h1>
        </div>
        <div class="header-actions">
            <button type="button" id="add-event-btn" class="btn btn-primary">+</button>
        </div>
    </div>

    <div id="toast-container"></div>

    <?php if ($error): ?><div class="mensaje error"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>


    <div class="user-list-container">
        <h2>Eventos Programados</h2>
        <table class="user-list-table excel-style">
            <thead>
                <tr>
                    <th>Día</th>
                    <th>Hora</th>
                    <th>Nombre de la Actividad</th>
                    <th>Lugar</th>
                    <th>Convocados</th>
                    <th class="actions">Acciones</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($events)): ?>
                    <tr><td colspan="6" style="text-align:center;">No hay eventos en el rango seleccionado.</td></tr>
                <?php else: ?>
                    <?php foreach ($events as $event): ?>
                        <?php
                        // Check if the event is in the past (ignoring today)
                        $is_past = strtotime($event['dia']) < strtotime(date('Y-m-d'));
                        $row_class = $is_past ? 'past-event' : '';
                        ?>
                        <tr class="<?php echo $row_class; ?>"><td>
                                <?php 
                                    $date = new DateTime($event['dia']);
                                    echo htmlspecialchars($date->format('d/m/Y')); 
                                ?>
                            </td>
                            <td><?php echo htmlspecialchars(date('h:i A', strtotime($event['hora']))); ?></td>
                            <td><?php echo htmlspecialchars($event['nombre_actividad']); ?></td>
                            <td><?php echo htmlspecialchars($event['lugar']); ?></td>
                            <td>
                                <?php
                                $class = '';
                                if ($event['convocados'] === 'Hacedores') {
                                    $class = 'badge-hacedores';
                                } elseif ($event['convocados'] === 'Acompañantes') {
                                    $class = 'badge-acompanantes';
                                } elseif ($event['convocados'] === 'Mentores') {
                                    $class = 'badge-mentores';
                                } elseif ($event['convocados'] === 'Coordinadores') {
                                    $class = 'badge-coordinadores';
                                } elseif ($event['convocados'] === 'Toda la Red') {
                                    $class = 'badge-toda-la-red';
                                }
                                ?>
                                <span class="status-badge <?php echo $class; ?>"><?php echo htmlspecialchars($event['convocados']); ?></span>
                            </td>
                            <td class="actions">
                                <button class="btn-small btn-edit" 
                                    data-id="<?php echo $event['id']; ?>" 
                                    data-nombre="<?php echo htmlspecialchars($event['nombre_actividad']); ?>"
                                    data-dia="<?php echo htmlspecialchars($event['dia']); ?>"
                                    data-hora="<?php echo htmlspecialchars($event['hora']); ?>"
                                    data-lugar="<?php echo htmlspecialchars($event['lugar']); ?>"
                                    data-convocados="<?php echo htmlspecialchars($event['convocados']); ?>">Editar</button>
                                
                                <form action="api/procesar_calendario.php" method="post" style="display:inline;">
                                    <input type="hidden" name="event_id" value="<?php echo $event['id']; ?>">
                                    <button type="button" name="action_delete" class="btn-small btn-delete" onclick="confirmDelete(this.form)">Eliminar</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <div id="event-modal" class="modal-overlay">
        <div class="modal-content">
            <form id="event-form" action="api/procesar_calendario.php" method="post">
                <div class="modal-header">
                    <h2 id="modal-title"></h2>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="event_id" id="event_id">
                    <div class="form-group">
                        <label for="nombre_actividad">Nombre de la Actividad</label>
                        <input type="text" id="nombre_actividad" name="nombre_actividad" required>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label for="dia">Día</label>
                            <input type="date" id="dia" name="dia" required>
                        </div>
                        <div class="form-group">
                            <label for="hora">Hora</label>
                            <input type="time" id="hora" name="hora" required>
                        </div>
                    </div>
                    <div class="form-group">
                        <label for="lugar">Lugar</label>
                        <input type="text" id="lugar" name="lugar" required>
                    </div>
                    <div class="form-group">
                        <label for="convocados">Convocados</label>
                        <select id="convocados" name="convocados" required>
                            <option value="">Seleccione...</option>
                            <option value="Hacedores">Hacedores</option>
                            <option value="Acompañantes">Acompañantes</option>
                            <option value="Mentores">Mentores</option>
                            <option value="Coordinadores">Coordinadores</option>
                            <option value="Toda la Red">Toda la Red</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer modal-buttons">
                    <button type="button" class="btn btn-cancel modal-close-btn">Cancelar</button>
                    <button type="submit" name="action_add" id="btn-add" class="btn btn-primary">Agregar Evento</button>
                    <button type="submit" name="action_update" id="btn-update" class="btn btn-primary" style="display: none;">Actualizar Evento</button>
                </div>
            </form>
        </div>
    </div>
</div>

<div id="confirmDeleteModal" class="modal-overlay">
    <div class="modal-content-confirm">
        <h3>Eliminar Evento</h3>
        <p>¿Estás seguro de que quieres eliminar este evento?</p>
        <div class="modal-buttons-confirm">
            <button class="btn-modal btn-modal-cancel" onclick="closeDeleteModal()">Cancelar</button>
            <button class="btn-modal btn-modal-confirm" id="confirmDeleteBtn">Eliminar</button>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const eventModal = document.getElementById('event-modal');
    const eventForm = document.getElementById('event-form');
    const modalTitle = document.getElementById('modal-title');
    const addBtn = document.getElementById('btn-add');
    const updateBtn = document.getElementById('btn-update');

    // --- INICIO: LÓGICA DE TOAST ---
    function showToast(message, type = 'info') {
        let container = document.getElementById('toast-container');
        if (!container) {
            console.error('Toast container not found!');
            return;
        }

        const toast = document.createElement('div');
        toast.className = `toast ${type}`;
        toast.textContent = message;
        container.appendChild(toast);

        // Show toast
        setTimeout(() => {
            toast.classList.add('show');
        }, 100);

        // Hide and remove toast after 5 seconds
        setTimeout(() => {
            toast.classList.remove('show');
            toast.addEventListener('transitionend', () => {
                toast.remove();
            });
        }, 5000);
    }

    // Leer mensajes de la URL y mostrar toasts
    const urlParams = new URLSearchParams(window.location.search);
    const message = urlParams.get('message');
    const error = urlParams.get('error');

    if (message) {
        showToast(message, 'exito');
    }
    if (error) {
        showToast(error, 'error');
    }
    // --- FIN: LÓGICA DE TOAST ---

    // --- INICIO: VALIDACIÓN DE FECHA ---
    // Obtener el campo de la fecha
    const diaInput = document.getElementById('dia');

    // Obtener la fecha de hoy en formato YYYY-MM-DD
    const hoy = new Date().toISOString().split('T')[0];

    // Establecer el atributo 'min' en el campo de fecha para deshabilitar fechas pasadas
    diaInput.setAttribute('min', hoy);
    // --- FIN: VALIDACIÓN DE FECHA ---

    const openModal = () => eventModal.classList.add('show');
    const closeModal = () => eventModal.classList.remove('show');

    // Botón para abrir el modal de agregar
    document.getElementById('add-event-btn').addEventListener('click', () => {
        eventForm.reset();
        document.getElementById('event_id').value = '';
        modalTitle.textContent = 'Agregar Evento';
        addBtn.style.display = 'block';
        updateBtn.style.display = 'none';
        openModal();
    });

    // Botones de editar en la tabla
    document.querySelectorAll('.btn-edit').forEach(button => {
        button.addEventListener('click', () => {
            const { id, nombre, dia, hora, lugar, convocados } = button.dataset;
            document.getElementById('event_id').value = id;
            document.getElementById('nombre_actividad').value = nombre;
            document.getElementById('dia').value = dia;
            document.getElementById('hora').value = hora;
            document.getElementById('lugar').value = lugar;
            document.getElementById('convocados').value = convocados;
            
            modalTitle.textContent = 'Editar Evento';
            addBtn.style.display = 'none';
            updateBtn.style.display = 'block';
            openModal();
        });
    });

    // Botones de cerrar el modal
    eventModal.querySelectorAll('.modal-close-btn').forEach(btn => {
        btn.addEventListener('click', closeModal);
    });

    // --- Logic for Delete Confirmation ---
    window.formToDelete = null;
    window.confirmDelete = function(form) {
        window.formToDelete = form;
        document.getElementById('confirmDeleteModal').classList.add('show');
    };
    window.closeDeleteModal = function() {
        document.getElementById('confirmDeleteModal').classList.remove('show');
        window.formToDelete = null;
    };
    document.getElementById('confirmDeleteBtn').onclick = function() {
        if (window.formToDelete) window.formToDelete.submit();
    };
});
</script>

<?php
require_once '../includes/footer.php';
if (isset($conn) && $conn instanceof mysqli && !$conn->connect_error) { $conn->close(); }
?>