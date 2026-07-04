<?php
// desktop/notificaciones.php
require_once '../includes/auth_check.php';

// Solo Admin y Pastor pueden acceder
if (!in_array($_SESSION['role'], ['Admin', 'Pastor'])) {
    header("location: dashboard.php");
    exit;
}

require_once '../includes/db_connection.php';
$back_link = 'dashboard.php';
$page_title = "Centro de Notificaciones Push";

// --- Asegurar existencia de alertas de PUSH y LIMPIEZA de legadas ---
$push_alerts_to_check = [
    ['name' => 'Push Red Dots', 'desc' => 'Alertas automáticas Push para Puntos Rojos (30+ días) - 9 AM', 'script' => 'desktop/api/push/cron_push_red_dots.php', 'time' => '09:00:00'],
    ['name' => 'Push Blue Dots', 'desc' => 'Alertas automáticas Push para Puntos Azules (Nuevos) - 8 PM', 'script' => 'desktop/api/push/cron_push_blue_dots.php', 'time' => '20:00:00']
];

// 1. Insertar/Actualizar las requeridas
foreach ($push_alerts_to_check as $alert) {
    $name = $alert['name']; $desc = $alert['desc']; $script = $alert['script']; $time = $alert['time'];
    $checkAlert = $conn->query("SELECT id FROM AUTOMATIC_ALERTS_CONFIG WHERE name = '$name'");
    if ($checkAlert->num_rows == 0) {
        $conn->query("INSERT INTO AUTOMATIC_ALERTS_CONFIG (name, description, script_path, is_active, execution_time) 
                      VALUES ('$name', '$desc', '$script', 0, '$time')");
    } else {
        $conn->query("UPDATE AUTOMATIC_ALERTS_CONFIG SET script_path = '$script' WHERE name = '$name'");
    }
}

// 2. ELIMINAR CUALQUIER OTRA LÓGICA LEGADA (Push antiguos, alertas de 7 días, etc.)
// Mantenemos solo las de Push nuevas y las de WhatsApp existentes
$conn->query("DELETE FROM AUTOMATIC_ALERTS_CONFIG 
              WHERE name NOT LIKE 'Push Red Dots' 
              AND name NOT LIKE 'Push Blue Dots' 
              AND name NOT LIKE 'WhatsApp%'");


// --- Obtener Alertas Automáticas (Solo Push) ---
$auto_alerts = [];
$res = $conn->query("SELECT * FROM AUTOMATIC_ALERTS_CONFIG WHERE (name LIKE '%Push Red%' OR name LIKE '%Push Blue%') ORDER BY name ASC");
if ($res) {
    while($r = $res->fetch_assoc()) $auto_alerts[] = $r;
}

// --- NUEVO: Obtener Suscriptores Push ---
$subscribers = [];
$sql_subs = "SELECT A.cedula, CONCAT(A.nombre, ' ', A.apellido) as nombre, (PS.cedula IS NOT NULL) as activa 
            FROM OBREROS O 
            JOIN ALMAS A ON O.cedula = A.cedula 
            LEFT JOIN push_subscriptions PS ON O.cedula = PS.cedula 
            ORDER BY activa DESC, nombre ASC";
$res_subs = $conn->query($sql_subs);
if ($res_subs) {
    while($s = $res_subs->fetch_assoc()) $subscribers[] = $s;
}

$stat_activos = 0;
$stat_inactivos = 0;
$counted = [];
foreach ($subscribers as $s) {
    if (!isset($counted[$s['cedula']])) {
        $counted[$s['cedula']] = $s['activa'];
        if ($s['activa']) {
            $stat_activos++;
        } else {
            $stat_inactivos++;
        }
    }
}


// --- NUEVO: Obtener Últimas Conexiones ---
$connections = [];
$sql_conn = "SELECT A.cedula, CONCAT(A.nombre, ' ', A.apellido) as nombre, O.last_login 
            FROM OBREROS O 
            JOIN ALMAS A ON O.cedula = A.cedula 
            WHERE O.activo = 1
            ORDER BY O.last_login DESC NULLS LAST LIMIT 100";
// Si el servidor es MySQL antiguo y no soporta NULLS LAST, ordenamos normal
$res_conn = $conn->query("SELECT A.cedula, CONCAT(A.nombre, ' ', A.apellido) as nombre, O.last_login FROM OBREROS O JOIN ALMAS A ON O.cedula = A.cedula WHERE O.activo = 1 ORDER BY O.last_login DESC LIMIT 100");
if ($res_conn) {
    while($c = $res_conn->fetch_assoc()) $connections[] = $c;
}

require_once '../includes/sidebar.php';
?>

<link rel="stylesheet" href="../assets/css/tablas.css">
<link rel="stylesheet" href="assets/css/gestion.css">
<link rel="stylesheet" href="assets/css/notificaciones.css">
<link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;600;700;800&display=swap" rel="stylesheet">

<div class="container container--compact">
    <div class="page-header">
        <a href="<?php echo $back_link; ?>" class="btn-back">⬅</a>
        <div class="page-title-wrapper">
            <h1><?php echo mb_strtoupper($page_title); ?></h1>
        </div>
        <div class="header-actions"></div>
    </div>

    <div class="tabs">
        <div class="tab active" data-tab="push-general" onclick="switchTab('push-general')">Mensaje General</div>
        <div class="tab" data-tab="push-programado" onclick="switchTab('push-programado')">Automatización Obreros</div>
        <div class="tab" data-tab="push-individual" onclick="switchTab('push-individual')">Mensaje Individual</div>
        <div class="tab" data-tab="push-subscribers" onclick="switchTab('push-subscribers')">Suscriptores</div>
        <div class="tab" data-tab="push-connections" onclick="switchTab('push-connections')">Conexiones</div>
    </div>

    <!-- Pestaña A: Mensaje General (Todos los Suscriptores) -->
    <div id="tab-push-general" class="tab-content active">
        <div class="form-container">
            <form id="mass-push-form">
                <input type="hidden" name="group" value="all_subscribers">
                <div class="form-group">
                    <label>Título del Mensaje:</label>
                    <input type="text" name="title" class="form-control" placeholder="Ej: Próximo Evento / Actualización" required>
                </div>
                <div class="form-group">
                    <label>Mensaje:</label>
                    <textarea name="message" class="form-control" style="min-height:120px; resize:vertical;" placeholder="Escribe aquí el contenido..." required></textarea>
                </div>
                <button type="submit" class="btn btn-primary" id="btn-send-mass">Enviar a Todos los Suscriptores 🚀</button>
            </form>
        </div>
    </div>

    <!-- Pestaña B: Programación Obreros -->
    <div id="tab-push-programado" class="tab-content">
        <div class="form-container">
            <div style="display:grid; grid-template-columns: 1fr 1fr; gap:25px;">
                <!-- Puntos Rojos -->
                <?php $red_alert = array_values(array_filter($auto_alerts, fn($a) => stripos($a['name'], 'Red') !== false))[0] ?? null; ?>
                <div style="padding:20px; border:1px solid #ddd; border-radius:12px; display:flex; flex-direction:column; gap:10px;">
                    <div class="form-group">
                        <label>Hora de Envío</label>
                        <input type="time" class="form-control" value="<?php echo $red_alert ? date('H:i', strtotime($red_alert['execution_time'])) : '09:00'; ?>" 
                               onchange="updateAlertTime(<?php echo $red_alert['id']; ?>, this.value)">
                    </div>

                    <div class="form-group">
                        <label>Título del Push</label>
                        <input type="text" id="push-title-<?php echo $red_alert['id']; ?>" class="form-control" value="<?php echo $red_alert['template_title'] ?? ''; ?>" placeholder="Ej: Tienes Puntos Rojos">
                    </div>

                    <div class="form-group">
                        <label>Cuerpo del Mensaje</label>
                        <textarea id="push-body-<?php echo $red_alert['id']; ?>" class="form-control" style="font-size:0.85rem; min-height:80px;"><?php echo $red_alert['template_body'] ?? ''; ?></textarea>
                    </div>

                    <div style="display:flex; justify-content:space-between; align-items:center;">
                        <button class="btn btn-primary btn-small" onclick="savePushTemplate(<?php echo $red_alert['id']; ?>)">Guardar</button>
                        <button class="btn btn-outline-success btn-small" onclick="testCron(<?php echo $red_alert['id']; ?>)">🧪 Probar</button>
                        <label class="switch">
                            <input type="checkbox" onchange="toggleAlert(<?php echo $red_alert['id']; ?>, this.checked)" <?php echo ($red_alert && $red_alert['is_active']) ? 'checked' : ''; ?>>
                            <span class="slider"></span>
                        </label>
                    </div>
                </div>

                <!-- Puntos Azules -->
                <?php $blue_alert = array_values(array_filter($auto_alerts, fn($a) => stripos($a['name'], 'Blue') !== false))[0] ?? null; ?>
                <div style="padding:20px; border:1px solid #ddd; border-radius:12px; display:flex; flex-direction:column; gap:10px;">
                    <div class="form-group">
                        <label>Hora de Envío</label>
                        <input type="time" class="form-control" value="<?php echo $blue_alert ? date('H:i', strtotime($blue_alert['execution_time'])) : '20:00'; ?>" 
                               onchange="updateAlertTime(<?php echo $blue_alert['id']; ?>, this.value)">
                    </div>

                    <div class="form-group">
                        <label>Título del Push</label>
                        <input type="text" id="push-title-<?php echo $blue_alert['id']; ?>" class="form-control" value="<?php echo $blue_alert['template_title'] ?? ''; ?>" placeholder="Ej: Nueva Alma Asignada">
                    </div>

                    <div class="form-group">
                        <label>Cuerpo del Mensaje</label>
                        <textarea id="push-body-<?php echo $blue_alert['id']; ?>" class="form-control" style="font-size:0.85rem; min-height:80px;"><?php echo $blue_alert['template_body'] ?? ''; ?></textarea>
                    </div>

                    <div style="display:flex; justify-content:space-between; align-items:center;">
                        <button class="btn btn-primary btn-small" onclick="savePushTemplate(<?php echo $blue_alert['id']; ?>)">Guardar</button>
                        <button class="btn btn-outline-success btn-small" onclick="testCron(<?php echo $blue_alert['id']; ?>)">🧪 Probar</button>
                        <label class="switch">
                            <input type="checkbox" onchange="toggleAlert(<?php echo $blue_alert['id']; ?>, this.checked)" <?php echo ($blue_alert && $blue_alert['is_active']) ? 'checked' : ''; ?>>
                            <span class="slider"></span>
                        </label>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Pestaña C: Mensaje Individual -->
    <div id="tab-push-individual" class="tab-content">
        <div class="form-container">
            <form id="direct-push-form">
                <div class="form-group autocomplete-container">
                    <label>Buscar Suscriptor:</label>
                    <input type="text" id="direct-user-search" class="form-control" placeholder="Escribe nombre o cédula..." required autocomplete="off">
                    <input type="hidden" id="direct-user-cedula" name="cedula">
                    <div class="autocomplete-results" id="direct-user-results"></div>
                </div>
                <div class="form-group">
                    <label>Título:</label>
                    <input type="text" name="title" class="form-control" placeholder="Ej: Aviso Personal" required>
                </div>
                <div class="form-group">
                    <label>Mensaje:</label>
                    <textarea name="message" class="form-control" style="min-height:100px; resize:vertical;" placeholder="Cuerpo de la notificación..." required></textarea>
                </div>
                <button type="submit" class="btn-primary" id="btn-send-push">Enviar Notificación 🔔</button>
            </form>
        </div>
    </div>

    <!-- Pestaña D: Suscriptores -->
    <div id="tab-push-subscribers" class="tab-content">
        <div class="form-container">
            <div style="display: flex; gap: 15px; margin-bottom: 20px;">
                <div style="background: #e8f5e9; border: 1px solid #a5d6a7; padding: 10px 20px; border-radius: 8px; font-weight: bold; color: #2e7d32;">
                    Con Notificaciones: <?php echo $stat_activos; ?>
                </div>
                <div style="background: #ffebee; border: 1px solid #ef9a9a; padding: 10px 20px; border-radius: 8px; font-weight: bold; color: #c62828;">
                    Sin Notificaciones: <?php echo $stat_inactivos; ?>
                </div>
            </div>
            <div class="table-responsive-container" style="max-height: 500px;">
                <table class="user-list-table">
                    <thead>
                        <tr>
                            <th>Nombre del Obrero</th>
                            <th>Cédula</th>
                            <th>Notificaciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($subscribers as $s): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($s['nombre']); ?></td>
                            <td><?php echo htmlspecialchars($s['cedula']); ?></td>
                            <td>
                                <?php if ($s['activa']): ?>
                                    <span style="color:var(--brand-success); font-weight:bold;">✅ ACTIVO</span>
                                <?php else: ?>
                                    <span style="color:#dc3545; font-weight:bold;">❌ INACTIVO</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Pestaña E: Conexiones -->
    <div id="tab-push-connections" class="tab-content">
        <div class="form-container">
            <div class="table-responsive-container" style="max-height: 500px;">
                <table class="user-list-table">
                    <thead>
                        <tr>
                            <th>Nombre</th>
                            <th>Cédula</th>
                            <th>Última Conexión App</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($connections as $c): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($c['nombre']); ?></td>
                            <td><?php echo htmlspecialchars($c['cedula']); ?></td>
                            <td>
                                <?php 
                                    if ($c['last_login']) {
                                        echo date('d/m/Y H:i', strtotime($c['last_login'])); 
                                    } else {
                                        echo '<span style="color:#888; font-style:italic;">Sin registro</span>';
                                    }
                                ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div id="toast-container" class="toast-container"></div>

<script>
    function switchTab(tabId) {
        document.querySelectorAll('.tab-content').forEach(el => el.classList.remove('active'));
        document.querySelectorAll('.tab').forEach(el => el.classList.remove('active'));
        
        document.getElementById('tab-' + tabId).classList.add('active');
        document.querySelector(`.tab[data-tab="${tabId}"]`).classList.add('active');
    }

    function showToast(message, type = 'info') {
        const container = document.getElementById('toast-container');
        const toast = document.createElement('div');
        toast.className = `toast ${type}`;
        toast.textContent = message;
        container.appendChild(toast);
        setTimeout(() => { toast.style.opacity = '0'; setTimeout(() => toast.remove(), 500); }, 3000);
    }

    // --- Autocomplete (Solo Suscriptores Activos) ---
    const pushSearch = document.getElementById('direct-user-search');
    const pushRes = document.getElementById('direct-user-results');
    const pushCedula = document.getElementById('direct-user-cedula');

    pushSearch.addEventListener('input', async () => {
        const term = pushSearch.value;
        if (term.length < 2) { pushRes.style.display = 'none'; return; }
        try {
            const res = await fetch(`api/search_almas_for_push.php?term=${encodeURIComponent(term)}`);
            const result = await res.json();
            pushRes.innerHTML = '';
            if (result.status === 'success' && result.data.length > 0) {
                result.data.forEach(user => {
                    const div = document.createElement('div');
                    div.className = 'autocomplete-item';
                    div.innerHTML = `<strong>${user.nombre_completo}</strong> <small>(C.I: ${user.cedula})</small>`;
                    div.onclick = () => {
                        pushSearch.value = user.nombre_completo;
                        pushCedula.value = user.cedula;
                        pushRes.style.display = 'none';
                    };
                    pushRes.appendChild(div);
                });
                pushRes.style.display = 'block';
            } else {
                pushRes.innerHTML = '<div class="autocomplete-item" style="color:#999;">Sin suscriptores activos encontrados.</div>';
                pushRes.style.display = 'block';
            }
        } catch (err) { console.error(err); }
    });

    // --- Envíos ---
    document.getElementById('mass-push-form').addEventListener('submit', async function(e) {
        e.preventDefault();
        const btn = document.getElementById('btn-send-mass');
        btn.disabled = true; btn.textContent = 'Procesando Envío...';
        try {
            const res = await fetch('../app/api/push/send_mass_push.php', {
                method: 'POST', 
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(Object.fromEntries(new FormData(this)))
            });
            const result = await res.json();
            showToast(result.success ? `🚀 Envío masivo iniciado (${result.sent_count} equipos)` : '❌ Error al procesar', result.success ? 'exito' : 'error');
        } catch (err) { showToast('Error de conexión', 'error'); }
        btn.disabled = false; btn.textContent = 'Enviar a Todos los Suscriptores 🚀';
    });

    document.getElementById('direct-push-form').addEventListener('submit', async function(e) {
        e.preventDefault();
        if (!pushCedula.value) { showToast('Selecciona un usuario de la lista', 'error'); return; }
        const btn = document.getElementById('btn-send-push');
        btn.disabled = true; btn.textContent = 'Enviando...';
        try {
            const res = await fetch('api/send_direct_push.php', {
                method: 'POST', 
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(Object.fromEntries(new FormData(this)))
            });
            const result = await res.json();
            showToast(result.success ? '✅ Notificación enviada' : '❌ Error: ' + result.message, result.success ? 'exito' : 'error');
            if (result.success) this.reset();
        } catch (err) { showToast('Error de conexión', 'error'); }
        btn.disabled = false; btn.textContent = 'Enviar Notificación 🔔';
    });

    // --- Automatización ---
    async function savePushTemplate(id) {
        const title = document.getElementById(`push-title-${id}`).value;
        const body = document.getElementById(`push-body-${id}`).value;
        
        try {
            const res = await fetch('../app/api/modules/auto_alerts.php', {
                method: 'POST', 
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ 
                    action: 'update_template', 
                    id: id, 
                    title: title, 
                    body: body 
                })
            });
            const result = await res.json();
            showToast(result.status === 'success' ? 'Plantilla guardada' : 'Error al guardar', result.status === 'success' ? 'exito' : 'error');
        } catch (err) { showToast('Error de conexión', 'error'); }
    }

    async function toggleAlert(id, active) {
        try {
            await fetch('../app/api/modules/auto_alerts.php', {
                method: 'POST', 
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'toggle', id: id, active: active ? 1 : 0 })
            });
            showToast('Alerta ' + (active ? 'activada' : 'desactivada'), 'exito');
        } catch (err) { showToast('Error', 'error'); }
    }

    async function updateAlertTime(id, time) {
        try {
            await fetch('../app/api/modules/auto_alerts.php', {
                method: 'POST', 
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'update_time', id: id, time: time })
            });
            showToast('Hora programada actualizada', 'exito');
        } catch (err) { showToast('Error', 'error'); }
    }
    async function testCron(id) {
        if (!confirm('¿Deseas ejecutar esta tarea de forma manual ahora mismo?')) return;
        const btn = event.currentTarget;
        const originalText = btn.innerHTML;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i>';
        btn.disabled = true;

        try {
            const res = await fetch('../app/api/modules/auto_alerts.php', {
                method: 'POST', 
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'execute', id: id })
            });
            const result = await res.json();
            if (result.success) {
                alert('Ejecución terminada: ' + result.output);
                showToast('Ejecución manual terminada', 'exito');
            } else {
                showToast('Error: ' + result.message, 'error');
            }
        } catch (err) { showToast('Error de conexión', 'error'); }
        
        btn.innerHTML = originalText;
        btn.disabled = false;
    }
</script>

<?php require_once '../includes/footer.php'; ?>
