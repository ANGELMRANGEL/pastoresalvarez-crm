<?php
// desktop/mensajeria.php
require_once '../includes/db_connection.php';
require_once '../includes/auth_check.php';

if (!isset($_SESSION['role']) || !in_array($_SESSION['role'], ['Admin', 'Pastor'])) {
    header("Location: dashboard.php");
    exit();
}

$page_title = "Hub de Mensajería WhatsApp";
$back_link = 'dashboard.php';
require_once '../includes/sidebar.php';
?>

<link rel="stylesheet" href="assets/css/gestion.css">
<link rel="stylesheet" href="assets/css/mensajeria.css">
<link rel="stylesheet" href="../assets/vendor/fontawesome/css/all.min.css">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">

<style>
/* Modern Premium Styles */
.modern-card {
    background: #ffffff;
    border-radius: 16px;
    padding: 1.5rem;
    box-shadow: 0 1px 2px 0 rgba(0, 0, 0, 0.05), 0 4px 6px -1px rgba(0, 0, 0, 0.02);
    border: 1px solid rgba(0,0,0,0.04);
}

.modern-card-header {
    font-size: 0.75rem;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    color: #64748b;
    margin-bottom: 15px;
    text-align: center;
    width: 100%;
}

.modern-input {
    width: 100%;
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 12px;
    padding: 12px;
    font-family: 'Inter', sans-serif;
    font-size: 0.85rem;
    color: #1e293b;
    box-sizing: border-box;
    transition: all 0.2s;
}
.modern-input:focus {
    outline: none;
    border-color: #3b82f6;
    box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1);
    background: #ffffff;
}

textarea.modern-input {
    resize: none;
}

.modern-btn-primary {
    background: #003764;
    color: white;
    border: none;
    border-radius: 10px;
    padding: 10px;
    font-weight: 600;
    font-size: 0.85rem;
    cursor: pointer;
    transition: background 0.2s;
    text-align: center;
}
.modern-btn-primary:hover {
    background: #002b4d;
}

.modern-btn-danger {
    background: #fee2e2;
    color: #ef4444;
    border: none;
    border-radius: 10px;
    padding: 10px;
    font-weight: 800;
    font-size: 0.85rem;
    cursor: pointer;
    transition: background 0.2s;
    text-align: center;
}
.modern-btn-danger:hover {
    background: #fecaca;
    color: #dc2626;
}

.modern-variables-box {
    background: #f0fdf4;
    border: 1px solid #bbf7d0;
    border-radius: 10px;
    padding: 12px;
    margin-top: 15px;
}
.modern-variables-title {
    font-size: 0.7rem;
    color: #166534;
    font-weight: 800;
    text-transform: uppercase;
    margin-bottom: 4px;
}
.modern-variables-code {
    font-size: 0.75rem;
    color: #15803d;
    font-family: monospace;
}

.q-stat-card.active-filter {
    transform: scale(1.03);
    box-shadow: 0 4px 12px rgba(0,0,0,0.08);
    font-weight: bold;
}
</style>


<div class="container container--compact">
    <div class="page-header">
        <a href="<?php echo $back_link; ?>" class="btn-back">⬅</a>
        <div class="page-title-wrapper">
            <h1><?php echo mb_strtoupper($page_title); ?></h1>
        </div>
        <div class="header-actions"></div>
    </div>

    <div class="tabs" style="gap: 8px; margin-bottom: 15px;">
        <div class="tab active" data-tab="azules" style="padding: 8px 15px; font-size: 0.8rem;">Azules (Alcance)</div>
        <div class="tab" data-tab="martes" style="padding: 8px 15px; font-size: 0.8rem;">Martes Rotativo</div>
        <div class="tab" data-tab="rojos" style="padding: 8px 15px; font-size: 0.8rem;">Rojos (Territorios)</div>
        <div class="tab" data-tab="monitor" style="padding: 8px 15px; font-size: 0.8rem;">Monitor de Cola</div>
        <div class="tab" data-tab="web" style="padding: 8px 15px; font-size: 0.8rem;">WhatsApp Web</div>
        <div class="tab" data-tab="sin-gps" style="padding: 8px 15px; font-size: 0.8rem;">SIN GPS</div>
    </div>

    <!-- TAB: AZULES -->
    <div id="tab-azules" class="tab-content active">
        <div class="modern-card" style="padding: 1rem; margin-bottom: 15px; background: linear-gradient(135deg, #f0f9ff 0%, #e0f2fe 100%); border: 1px solid #bae6fd;">
            <div style="display:flex; justify-content: space-between; align-items: center;">
                <div style="display:flex; align-items:center; gap:10px;">
                    <div style="background: #007bff; color: white; width: 36px; height: 36px; border-radius: 8px; display: flex; align-items: center; justify-content: center; font-size: 1.1rem;">
                        <i class="fa-solid fa-user-plus"></i>
                    </div>
                    <div>
                        <h3 style="margin:0; color:#0369a1; font-size:1rem; font-weight:800;">MENSAJERÍA DE ALCANCE</h3>
                        <p style="margin:2px 0 0 0; color:#475569; font-size:0.75rem;">Bienvenida a nuevas almas y asignación automática de obreros.</p>
                    </div>
                </div>
                <label class="switch" style="margin: 0; transform: scale(0.85);">
                    <input type="checkbox" id="switch-azules" onchange="toggleAlert(3, this.checked)">
                    <span class="slider round"></span>
                </label>
            </div>
        </div>

        <div class="template-grid" style="grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 1rem;">
            <div class="template-card" style="padding: 15px;">
                <label style="font-size: 0.8rem; margin-bottom: 8px;">Bienvenida al Alma (Nueva)</label>
                <textarea id="temp-welcome_alma" style="min-height: 100px; font-size: 0.85rem;" placeholder="Mensaje..."></textarea>
                <input type="text" id="media-welcome_alma" class="modern-input" style="margin-top:8px; padding: 8px; font-size:0.75rem;" placeholder="URL Imagen">
                <div style="display:flex; gap:8px; margin-top:10px;">
                    <button class="modern-btn-primary" style="flex:2; padding: 8px; font-size:0.8rem;" onclick="saveTemplate('welcome_alma')">Guardar</button>
                    <button class="btn btn-warning" style="flex:1.2; padding: 8px; font-size:0.8rem; border-radius:10px;" onclick="runLogic('welcome_alma', 'manual')">⚙️ Manual</button>
                    <button class="btn btn-success" style="flex:1; padding: 8px; font-size:0.8rem; border-radius:10px;" onclick="runLogic('welcome_alma', 'test')">🚀 Test</button>
                </div>
                <p style="font-size:0.7rem; color:#94a3b8; margin-top:8px;">Tag: {nombre}</p>
            </div>
            <div class="template-card" style="padding: 15px;">
                <label style="font-size: 0.8rem; margin-bottom: 8px;">Aviso al Obrero (Asignación)</label>
                <textarea id="temp-notify_worker_blue" style="min-height: 100px; font-size: 0.85rem;" placeholder="Mensaje..."></textarea>
                <input type="text" id="media-notify_worker_blue" class="modern-input" style="margin-top:8px; padding: 8px; font-size:0.75rem;" placeholder="URL Imagen">
                <div style="display:flex; gap:8px; margin-top:10px;">
                    <button class="modern-btn-primary" style="flex:2; padding: 8px; font-size:0.8rem;" onclick="saveTemplate('notify_worker_blue')">Guardar</button>
                    <button class="btn btn-warning" style="flex:1.2; padding: 8px; font-size:0.8rem; border-radius:10px;" onclick="runLogic('notify_worker_blue', 'manual')">⚙️ Manual</button>
                    <button class="btn btn-success" style="flex:1; padding: 8px; font-size:0.8rem; border-radius:10px;" onclick="runLogic('notify_worker_blue', 'test')">🚀 Test</button>
                </div>
                <p style="font-size:0.7rem; color:#94a3b8; margin-top:8px;">Tags: {obrero}, {nombre}</p>
            </div>
        </div>
    </div>

    <!-- TAB: MARTES -->
    <div id="tab-martes" class="tab-content">
        <div class="modern-card" style="padding: 1rem; margin-bottom: 15px; background: linear-gradient(135deg, #f0fdf4 0%, #dcfce7 100%); border: 1px solid #bbf7d0;">
            <div style="display:flex; justify-content: space-between; align-items: center;">
                <div style="display:flex; align-items:center; gap:10px;">
                    <div style="background: #28a745; color: white; width: 36px; height: 36px; border-radius: 8px; display: flex; align-items: center; justify-content: center; font-size: 1.1rem;">
                        <i class="fa-solid fa-calendar-day"></i>
                    </div>
                    <div>
                        <h3 style="margin:0; color:#166534; font-size:1rem; font-weight:800;">MARTES ROTATIVO</h3>
                        <p style="margin:2px 0 0 0; color:#475569; font-size:0.75rem;">Invitaciones automáticas escalonadas cada martes a las 9:00 AM.</p>
                    </div>
                </div>
                <label class="switch" style="margin: 0; transform: scale(0.85);">
                    <input type="checkbox" id="switch-martes" onchange="toggleAlert(0, this.checked)">
                    <span class="slider round"></span>
                </label>
            </div>
        </div>
        <div class="template-grid" style="grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap: 1rem;">
            <?php for($i=1; $i<=6; $i++): ?>
            <div class="template-card" style="padding: 15px;">
                <label style="font-size: 0.8rem; margin-bottom: 8px;">Semana <?php echo $i; ?></label>
                <textarea id="temp-martes_<?php echo $i; ?>" style="min-height: 80px; font-size: 0.85rem;" placeholder="Invitación..."></textarea>
                <input type="text" id="media-martes_<?php echo $i; ?>" class="modern-input" style="margin-top:8px; padding: 6px; font-size:0.7rem;" placeholder="URL Imagen">
                <div style="display:flex; gap:8px; margin-top:10px;">
                    <button class="modern-btn-primary" style="flex:1.5; padding: 8px; font-size:0.75rem;" onclick="saveTemplate('martes_<?php echo $i; ?>')">Guardar</button>
                    <button class="btn btn-warning" style="flex:1.2; padding: 8px; font-size:0.75rem; border-radius:10px;" onclick="runLogic('martes_<?php echo $i; ?>', 'manual')">⚙️ Manual</button>
                    <button class="btn btn-success" style="flex:1; padding: 8px; font-size:0.75rem; border-radius:10px;" onclick="runLogic('martes_<?php echo $i; ?>', 'test')">🚀 Test</button>
                </div>
            </div>
            <?php endfor; ?>
        </div>
    </div>

    <!-- TAB: ROJOS -->
    <div id="tab-rojos" class="tab-content">
        <div class="modern-card" style="padding: 1rem; margin-bottom: 15px; background: linear-gradient(135deg, #fff1f2 0%, #ffe4e6 100%); border: 1px solid #fecaca;">
            <div style="display:flex; justify-content: space-between; align-items: center;">
                <div style="display:flex; align-items:center; gap:10px;">
                    <div style="background: #ef4444; color: white; width: 36px; height: 36px; border-radius: 8px; display: flex; align-items: center; justify-content: center; font-size: 1.1rem;">
                        <i class="fa-solid fa-triangle-exclamation"></i>
                    </div>
                    <div>
                        <h3 style="margin:0; color:#9f1239; font-size:1rem; font-weight:800;">ALERTAS CRÍTICAS (ROJOS)</h3>
                        <p style="margin:2px 0 0 0; color:#475569; font-size:0.75rem;">Notificación automática a coordinadores con territorios inactivos.</p>
                    </div>
                </div>
                <label class="switch" style="margin: 0; transform: scale(0.8);">
                    <input type="checkbox" id="switch-critical" onchange="toggleAlert(1, this.checked)">
                    <span class="slider round"></span>
                </label>
            </div>
        </div>
        
        <div style="display:flex; gap:15px; align-items: flex-start;">
            <div style="width: 300px; display: flex; flex-direction: column; gap: 12px; flex-shrink: 0;">
                <div class="modern-card" style="padding: 12px;">
                    <div class="modern-card-header" style="font-size: 0.65rem; margin-bottom: 8px;">MENSAJE DE ALERTA</div>
                    <textarea id="temp-mayordomo_critical" class="modern-input" style="height: 120px; font-size: 0.8rem;" placeholder="Mensaje..."></textarea>
                    <input type="text" id="media-mayordomo_critical" class="modern-input" style="margin-top:8px; font-size: 0.7rem; padding: 6px;" placeholder="URL Imagen Alerta">
                    <div class="modern-variables-box" style="padding: 6px; margin-top: 8px;">
                        <div class="modern-variables-title" style="font-size: 0.55rem;">VARIABLES:</div>
                        <div class="modern-variables-code" style="font-size: 0.6rem;">{coordinador}, {territorio}, {rojos}</div>
                    </div>
                    <div style="display:flex; gap:8px; margin-top:12px;">
                        <button class="modern-btn-primary" style="flex:1.5; font-size: 0.75rem; padding: 8px;" onclick="saveTemplate('mayordomo_critical')">Guardar</button>
                        <button class="btn btn-warning" style="flex:1.2; font-size: 0.75rem; padding: 8px; border-radius:10px;" onclick="runLogic('mayordomo_critical', 'manual')">⚙️ Manual</button>
                        <button class="btn btn-success" style="flex:1; font-size: 0.75rem; padding: 8px; border-radius:10px;" onclick="runLogic('mayordomo_critical', 'test')">🚀 Test</button>
                    </div>
                </div>
            </div>
            
            <div class="modern-card" style="flex:1; display: flex; flex-direction: column; padding: 12px; overflow: hidden; min-width: 0;">
                <div class="modern-card-header" style="font-size: 0.65rem; margin-bottom: 8px;">TERRITORIOS EN ALERTA</div>
                <div id="territory-list" style="max-height: 380px; overflow-y: auto;">
                    <!-- Inyectado por JS -->
                </div>
            </div>
        </div>
    </div>

    <!-- TAB: MONITOR -->
    <div id="tab-monitor" class="tab-content">
        <div class="modern-card" style="padding: 1rem; margin-bottom: 15px; background: linear-gradient(135deg, #f8fafc 0%, #f1f5f9 100%); border: 1px solid #e2e8f0;">
            <div style="display:flex; justify-content: space-between; align-items: center;">
                <div style="display:flex; align-items:center; gap:10px;">
                    <div style="background: #64748b; color: white; width: 36px; height: 36px; border-radius: 8px; display: flex; align-items: center; justify-content: center; font-size: 1.1rem;">
                        <i class="fa-solid fa-server"></i>
                    </div>
                    <div>
                        <h3 style="margin:0; color:#1e293b; font-size:1rem; font-weight:800;">MONITOR DE COLA</h3>
                        <p style="margin:2px 0 0 0; color:#475569; font-size:0.75rem;">Estado en tiempo real de los mensajes programados y enviados.</p>
                    </div>
                </div>
                <div style="text-align:right;">
                    <button class="modern-btn-danger" style="background:#dc2626; padding: 6px 12px; font-size: 0.75rem; color:white;" onclick="clearQueue()">
                        <i class="fa-solid fa-trash-can"></i> Limpiar Todo
                    </button>
                </div>
            </div>
        </div>

        <div class="template-grid" style="grid-template-columns: repeat(3, 1fr); gap: 12px; margin-bottom: 15px;">
            <div class="q-stat-card" id="card-sent" style="background: #ecfdf5; border: 1px solid #10b981; padding: 12px; cursor: pointer; transition: all 0.2s;" onclick="filterQueue('sent')">
                <h2 id="q-sent" style="color: #059669; font-size: 1.6rem; margin: 0;">0</h2>
                <p style="color: #059669; font-size: 0.65rem; font-weight: 800; margin: 0;">ENVIADOS</p>
            </div>
            <div class="q-stat-card" id="card-pending" style="background: #eff6ff; border: 1px solid #3b82f6; padding: 12px; cursor: pointer; transition: all 0.2s;" onclick="filterQueue('pending')">
                <h2 id="q-pending" style="color: #2563eb; font-size: 1.6rem; margin: 0;">0</h2>
                <p style="color: #2563eb; font-size: 0.65rem; font-weight: 800; margin: 0;">PENDIENTES</p>
            </div>
            <div class="q-stat-card" id="card-failed" style="background: #fef2f2; border: 1px solid #ef4444; padding: 12px; cursor: pointer; transition: all 0.2s;" onclick="filterQueue('failed')">
                <h2 id="q-failed" style="color: #dc2626; font-size: 1.6rem; margin: 0;">0</h2>
                <p style="color: #dc2626; font-size: 0.65rem; font-weight: 800; margin: 0;">FALLIDOS</p>
            </div>
        </div>

        <div class="modern-card" style="padding: 12px; overflow: hidden; min-width: 0;">
            <div class="modern-card-header" id="monitor-table-title" style="font-size: 0.7rem; margin-bottom: 8px;">LOGS RECIENTES</div>
            <div class="table-responsive-container" style="max-height: 350px; overflow-y: auto; border: 1px solid #f1f5f9; border-radius: 10px;">
                <table class="user-list-table">
                    <thead style="background: #f8fafc; position: sticky; top: 0; z-index: 10;">
                        <tr>
                            <th style="font-size: 0.65rem; padding: 8px;">Fecha/Hora</th>
                            <th style="font-size: 0.65rem; padding: 8px;">Destinatario</th>
                            <th style="font-size: 0.65rem; padding: 8px;">Mensaje</th>
                            <th style="font-size: 0.65rem; padding: 8px; text-align: right;" id="monitor-table-action-header">Acción</th>
                        </tr>
                    </thead>
                    <tbody id="monitor-logs-body" style="font-size: 0.75rem;">
                        <!-- Injected by JS -->
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- TAB: WEB -->
    <div id="tab-web" class="tab-content">
        <div class="wa-simulator" style="height: calc(100vh - 180px);">
            <!-- Sidebar / Chat List -->
            <div class="wa-sidebar">
                <div class="wa-header-chat" style="display: flex; justify-content: space-between; align-items: center;">
                    <h4 style="margin: 0; font-size: 0.9rem; color: #1e293b;"><i class="fa-brands fa-whatsapp" style="color:#25D366; font-size: 1.1rem; margin-right: 5px;"></i> Chats Oficiales</h4>
                    <button class="btn btn-secondary btn-small" style="padding: 4px 8px; font-size: 0.7rem;" onclick="loadContacts()"><i class="fa-solid fa-rotate"></i></button>
                </div>
                <div style="padding: 10px; background: #f0f2f5; border-bottom: 1px solid #ddd;">
                    <input type="text" id="search-alma-chat" placeholder="Buscar chat..." style="width:100%; padding:8px 12px; border-radius:8px; border:none; outline:none; font-size: 0.85rem;">
                </div>
                <div class="contact-list" id="wa-contact-list" style="overflow-y: auto; flex: 1;">
                    <p style="padding:20px; color:#999; text-align:center; font-size: 0.85rem;">Cargando chats...</p>
                </div>
            </div>

            <!-- Main Chat Area -->
            <div class="wa-main">
                <div class="wa-header-chat" style="background:#f0f2f5; border-left:1px solid #ddd;">
                    <div class="contact-avatar" id="chat-header-avatar" style="background: #cbd5e1;">?</div>
                    <div>
                        <h4 id="chat-header-name" style="margin:0; font-size:1rem; color: #1e293b;">Selecciona un chat</h4>
                        <p id="chat-header-phone" style="margin:0; font-size:0.75rem; color:#64748b;">Para ver el historial</p>
                    </div>
                </div>
                
                <div class="chat-window" id="chat-window" style="background: #e5ddd5; background-image: url('https://user-images.githubusercontent.com/15075759/28719144-86dc0f70-73b1-11e7-911d-60d70fcded21.png');">
                    <div style="height:100%; display:flex; align-items:center; justify-content:center; color:#64748b; flex-direction:column; text-align: center;">
                        <i class="fa-brands fa-whatsapp" style="font-size:4rem; margin-bottom:15px; color: #cbd5e1;"></i>
                        <p style="font-size: 1.2rem; font-weight: 300; color: #475569; margin: 0;">WhatsApp Integrado</p>
                        <small style="margin-top: 10px;">Envía y recibe mensajes a través del Webhook.</small>
                    </div>
                </div>
                
                <div class="wa-footer-chat" style="background: #f0f2f5;">
                    <button class="wa-btn" title="Emojis"><i class="wa-icon far fa-smile"></i></button>
                    <button class="wa-btn" title="Adjuntar"><i class="wa-icon fas fa-paperclip"></i></button>
                    
                    <input type="text" id="wa-chat-input" placeholder="Escribe un mensaje..." disabled onkeypress="if(event.key === 'Enter') sendManualMessage()">
                    
                    <button id="wa-send-btn" class="wa-btn" disabled onclick="sendManualMessage()" title="Enviar mensaje">
                        <i class="wa-icon fas fa-paper-plane"></i>
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- TAB: SIN GPS -->
    <div id="tab-sin-gps" class="tab-content">
        <div class="modern-card" style="padding: 1.2rem; margin-bottom: 20px; background: linear-gradient(135deg, #f0f7ff 0%, #e0f2fe 100%); border: 1px solid #bae6fd;">
            <div style="display:flex; justify-content: space-between; align-items: center;">
                <div style="display:flex; align-items:center; gap:12px;">
                    <div style="background: var(--premium-blue); color: white; width: 40px; height: 40px; border-radius: 10px; display: flex; align-items: center; justify-content: center; font-size: 1.2rem;">
                        <i class="fa-solid fa-location-dot"></i>
                    </div>
                    <div>
                        <h3 style="margin:0; color:var(--premium-blue); font-size:1.1rem; font-weight:800;">ACTUALIZACIÓN GEO-SION</h3>
                        <p style="margin:2px 0 0 0; color:#475569; font-size:0.8rem;">Localización de discípulos sin registro de coordenadas.</p>
                    </div>
                </div>
                <div style="text-align:right;">
                    <button class="modern-btn-primary" onclick="loadSinGPSData()" style="padding: 8px 15px; font-size: 0.8rem;">
                        <i class="fa-solid fa-rotate"></i> Actualizar
                    </button>
                </div>
            </div>
        </div>

        <div style="display:flex; gap:20px; align-items: flex-start;">
            <div style="width: 320px; flex-shrink: 0; display: flex; flex-direction: column; gap: 15px;">
                <div class="modern-card" style="padding: 15px;">
                    <div class="modern-card-header" style="font-size: 0.75rem; margin-bottom: 10px;">PLANTILLA DE REGISTRO</div>
                    <textarea id="temp-sin_gps" class="modern-input" style="height: 140px; font-size: 0.85rem;" placeholder="Escribe el mensaje..."></textarea>
                    <div class="modern-variables-box" style="padding: 8px; margin-top: 10px; background: #f0f9ff; border-color: #bae6fd;">
                        <div class="modern-variables-title" style="color: var(--premium-blue); font-size: 0.6rem;">VARIABLES:</div>
                        <div class="modern-variables-code" style="color: #0369a1; font-size: 0.65rem;">{nombre}</div>
                    </div>
                    <div style="margin-top:15px;">
                        <button class="modern-btn-primary" style="width:100%; padding: 10px; font-size: 0.8rem;" onclick="saveTemplate('sin_gps')">
                            <i class="fa-solid fa-floppy-disk"></i> Guardar
                        </button>
                    </div>
                </div>
            </div>

            <div class="modern-card" style="flex:1; overflow: hidden; display: flex; flex-direction: column; padding: 15px;">
                <div class="modern-card-header" style="font-size: 0.75rem; margin-bottom: 10px; display: flex; justify-content: space-between; align-items: center;">
                    <span>DISCÍPULOS PENDIENTES</span>
                    <input type="text" id="search-sin-gps" placeholder="Filtrar..." style="width: 140px; padding: 4px 10px; border-radius: 8px; border: 1px solid #e2e8f0; font-size: 0.75rem;">
                </div>
                
                <div class="table-responsive-container" style="max-height: 400px; overflow-y: auto; border: 1px solid #f1f5f9; border-radius: 10px;">
                    <table class="user-list-table">
                        <thead style="background: #f8fafc; position: sticky; top: 0; z-index: 10;">
                            <tr>
                                <th style="padding: 10px; font-size: 0.7rem;">Discípulo</th>
                                <th style="padding: 10px; font-size: 0.7rem;">WhatsApp</th>
                                <th style="padding: 10px; font-size: 0.7rem; text-align: right;">Acción</th>
                            </tr>
                        </thead>
                        <tbody id="singps-list-body" style="font-size: 0.85rem;"></tbody>
                    </table>
                </div>
                
                <div style="margin-top: 15px; display: flex; justify-content: space-between; align-items: center;">
                    <div id="singps-count" style="font-size: 0.75rem; color: #64748b; font-weight: 600;"></div>
                    <button class="modern-btn-primary" id="btn-send-all-gps" onclick="sendAllGPS()" style="background: #003764; padding: 10px 20px; font-size: 0.8rem;">
                        🚀 ENVIAR A TODOS
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<div id="confirmModal" class="modal-overlay">
    <div class="modal-content-confirm">
        <h3>Confirmación</h3>
        <p id="confirmMessage"></p>
        <div class="modal-buttons-confirm">
            <button class="btn-modal btn-modal-cancel" onclick="closeConfirmModal()">Cancelar</button>
            <button class="btn-modal btn-modal-confirm" id="confirmActionBtn">Confirmar</button>
        </div>
    </div>
</div>

<div id="toast-container" class="toast-container"></div>

<script src="assets/scripts/mensajeria.js"></script>

<?php require_once '../includes/footer.php'; ?>