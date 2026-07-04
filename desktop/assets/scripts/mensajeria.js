/* desktop/assets/scripts/mensajeria.js */
let hubData = null;

async function loadData() {
    try {
        const res = await fetch('api/manage_whatsapp_hub.php?action=get_data');
        hubData = await res.json();
        if(hubData.status === 'success') {
            renderHub();
        }
    } catch(e) { console.error(e); }
}

function renderHub() {
    // Render Templates & Media
    for(const [slug, data] of Object.entries(hubData.templates)) {
        const el = document.getElementById('temp-' + slug);
        if(el) el.value = data.content || '';
        const elM = document.getElementById('media-' + slug);
        if(elM) elM.value = data.media_url || '';
    }

    // Render Alerts/Switches
    const alertMartes = hubData.alerts.find(a => a.name.includes('Martes'));
    if(alertMartes) {
        document.getElementById('switch-martes').checked = alertMartes.is_active == 1;
        document.getElementById('switch-martes').dataset.id = alertMartes.id;
    }

    const alertCritical = hubData.alerts.find(a => a.name.includes('Crítico'));
    if(alertCritical) {
        document.getElementById('switch-critical').checked = alertCritical.is_active == 1;
        document.getElementById('switch-critical').dataset.id = alertCritical.id;
    }

    // Render Stats List (Alineado con Imagen de Dashboard)
    const statsContainer = document.getElementById('territory-list');
    if (statsContainer) {
        statsContainer.innerHTML = '';
        const avatarColors = ['#f39c12', '#1abc9c', '#2980b9', '#8e44ad', '#e67e22', '#27ae60', '#3498db'];
        
        hubData.stats.forEach((s) => {
            const name = (s.mayordomo || 'Desconocido').toUpperCase();
            const initials = name.split(' ').map(n => n[0]).join('').substring(0, 2).toUpperCase();
            
            let hash = 0;
            for (let i = 0; i < name.length; i++) hash = name.charCodeAt(i) + ((hash << 5) - hash);
            const colors = ['#1abc9c', '#2ecc71', '#3498db', '#9b59b6', '#34495e', '#16a085', '#27ae60', '#2980b9', '#8e44ad', '#f1c40f', '#e67e22', '#e74c3c'];
            const color = colors[Math.abs(hash) % colors.length];
            
            let dotsHtml = '';
            if (s.azules > 0) dotsHtml += `<span style="display:inline-flex; align-items:center; gap:3px; margin-right:8px; font-size:0.75rem; font-weight:700; color:#475569;"><span style="background-color: #007bff; width:8px; height:8px; border-radius:50%; display:inline-block;"></span>${s.azules}</span>`;
            if (s.verdes > 0) dotsHtml += `<span style="display:inline-flex; align-items:center; gap:3px; margin-right:8px; font-size:0.75rem; font-weight:700; color:#475569;"><span style="background-color: #28a745; width:8px; height:8px; border-radius:50%; display:inline-block;"></span>${s.verdes}</span>`;
            if (s.amarillos > 0) dotsHtml += `<span style="display:inline-flex; align-items:center; gap:3px; margin-right:8px; font-size:0.75rem; font-weight:700; color:#475569;"><span style="background-color: #ffc107; width:8px; height:8px; border-radius:50%; display:inline-block;"></span>${s.amarillos}</span>`;
            if (s.rojos > 0) dotsHtml += `<span style="display:inline-flex; align-items:center; gap:3px; margin-right:8px; font-size:0.75rem; font-weight:700; color:#475569;"><span style="background-color: #dc3545; width:8px; height:8px; border-radius:50%; display:inline-block;"></span>${s.rojos}</span>`;

            const totalHtml = `<div style="margin-left:auto; background:#007bff; color:white; border-radius:12px; padding:2px 8px; font-size:0.75rem; font-weight:800; display:flex; align-items:center; justify-content:center; min-width:28px;">${s.total}</div>`;

            statsContainer.innerHTML += `
                <div style="display: flex; align-items: center; padding: 8px 0; border-bottom: 1px solid #f0f0f0; cursor: pointer; transition: background 0.2s; box-sizing: border-box; width: 100%;" onmouseover="this.style.background='#f8fafc'" onmouseout="this.style.background='transparent'">
                    <div style="background-color: ${color}; color: white; display: flex; justify-content: center; align-items: center; border-radius: 50%; width: 32px; height: 32px; min-width: 32px; margin-right: 10px; font-size: 0.8rem; font-weight: 800;">${initials}</div>
                    <div style="flex-grow: 1; min-width: 0;">
                        <div style="white-space: nowrap; overflow: hidden; text-overflow: ellipsis; font-size:0.9rem; font-weight:700; color:#1f2937; line-height:1.2; text-transform:uppercase;">${name}</div>
                        <div style="white-space: nowrap; overflow: hidden; text-overflow: ellipsis; font-size:0.75rem; color:#64748b; text-transform:uppercase; font-weight:600; margin-top:2px;">${s.territorio}</div>
                        <div style="margin-top: 4px;">${dotsHtml}</div>
                    </div>
                    ${totalHtml}
                </div>
            `;
        });
    }
}

async function saveTemplate(slug) {
    const content = document.getElementById('temp-' + slug).value;
    const media_url = document.getElementById('media-' + slug) ? document.getElementById('media-' + slug).value : null;
    const btn = event.currentTarget;
    const originalText = btn.innerHTML;
    btn.innerHTML = '...';
    
    try {
        const res = await fetch('api/manage_whatsapp_hub.php?action=save_template', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({ slug, content, media_url })
        });
        const result = await res.json();
        showToast(result.message || 'Error', result.status === 'success' ? 'success' : 'error');
    } catch(e) { showToast('Error red', 'error'); }
    btn.innerHTML = originalText;
}

async function toggleAlert(alertIndex, active) {
    const switchEl = event.target;
    const id = switchEl.dataset.id;
    
    try {
        const res = await fetch('api/manage_whatsapp_hub.php?action=toggle_alert', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({ id, active: active ? 1 : 0 })
        });
        const result = await res.json();
        showToast(result.message || 'Error', 'success');
    } catch(e) { showToast('Error red', 'error'); }
}

let activeQueueFilter = 'pending';

async function loadMonitoringData() {
    try {
        const res = await fetch('api/manage_whatsapp_hub.php?action=get_monitoring_data');
        const data = await res.json();
        if (data.status === 'success') {
            const pendingCount = (parseInt(data.queue.pending) || 0) + (parseInt(data.queue.sending) || 0);
            document.getElementById('q-pending').innerText = pendingCount;
            
            const sentCount = (parseInt(data.queue.sent) || 0) + (parseInt(data.queue.confirmed) || 0);
            document.getElementById('q-sent').innerText = sentCount;
            
            document.getElementById('q-failed').innerText = data.queue.failed || 0;

            filterQueue(activeQueueFilter);
        }
    } catch(e) { console.error(e); }
}

async function filterQueue(status) {
    activeQueueFilter = status;
    
    document.querySelectorAll('.q-stat-card').forEach(el => el.classList.remove('active-filter'));
    const cardEl = document.getElementById('card-' + status);
    if (cardEl) cardEl.classList.add('active-filter');
    
    const titleEl = document.getElementById('monitor-table-title');
    const statusTitles = {
        'sent': 'MENSAJES ENVIADOS (MUESTRA DE COLA)',
        'pending': 'COLA DE ENVÍOS PENDIENTES',
        'failed': 'ENVÍOS FALLIDOS CON ERROR'
    };
    if (titleEl) titleEl.innerText = statusTitles[status] || 'DETALLES DE COLA';
    
    const actionHeaderEl = document.getElementById('monitor-table-action-header');
    if (actionHeaderEl) {
        actionHeaderEl.innerText = status === 'failed' ? 'Acción' : 'Estado';
    }
    
    const body = document.getElementById('monitor-logs-body');
    if (!body) return;
    body.innerHTML = '<tr><td colspan="4" style="text-align:center; padding:15px;"><i class="fas fa-spinner fa-spin"></i> Cargando...</td></tr>';
    
    try {
        const res = await fetch(`api/manage_whatsapp_hub.php?action=get_queue_details&status=${status}`);
        const data = await res.json();
        body.innerHTML = '';
        if (data.status === 'success' && data.list.length > 0) {
            data.list.forEach(l => {
                let actionHtml = '';
                if (status === 'failed') {
                    actionHtml = `<button class="btn btn-warning btn-small" style="padding: 2px 8px; font-size: 0.7rem; border-radius: 6px; background-color:#ff9800; border:none; color:white;" onclick="retryQueueItem(${l.id})"><i class="fa-solid fa-redo"></i> Reenviar</button>`;
                } else {
                    const currentStatus = l.status || status;
                    let color = '#2563eb'; // azul (pendiente)
                    let label = 'pendiente';
                    if (currentStatus === 'sending') {
                        color = '#eab308'; // amarillo/dorado
                        label = 'enviando';
                    } else if (currentStatus === 'sent') {
                        color = '#28a745'; // verde
                        label = 'enviado';
                    } else if (currentStatus === 'confirmed') {
                        color = '#0d9488'; // teal / verde azulado
                        label = 'confirmado';
                    }
                    actionHtml = `<span class="badge-pill" style="background:${color}; padding: 2px 6px; border-radius: 4px; color: white; font-size: 0.65rem;">${label}</span>`;
                }
                
                let textExcerpt = l.body || '';
                if (textExcerpt.length > 60) {
                    textExcerpt = textExcerpt.substring(0, 60) + '...';
                }
                
                body.innerHTML += `
                    <tr>
                        <td><small>${l.created_at}</small></td>
                        <td><strong>${l.nombre}</strong><br><small style="color:#64748b; font-family:monospace;">${l.phone}</small></td>
                        <td title="${l.body.replace(/"/g, '&quot;')}">${textExcerpt}</td>
                        <td style="text-align: right;">${actionHtml}</td>
                    </tr>
                `;
            });
        } else {
            body.innerHTML = '<tr><td colspan="4" style="text-align:center; padding:15px; color:#64748b;">No hay registros en este estado.</td></tr>';
        }
    } catch(e) {
        console.error(e);
        body.innerHTML = '<tr><td colspan="4" style="text-align:center; padding:15px; color:#dc3545;">Error al cargar detalles.</td></tr>';
    }
}

async function retryQueueItem(id) {
    try {
        const res = await fetch(`api/manage_whatsapp_hub.php?action=retry_queue_item&id=${id}`);
        const data = await res.json();
        showToast(data.message || 'Completado', data.status === 'success' ? 'success' : 'error');
        if (data.status === 'success') {
            loadMonitoringData();
        }
    } catch(e) {
        showToast('Error de conexión', 'error');
    }
}

let confirmCallback = null;
function showConfirm(message, callback) {
    document.getElementById('confirmMessage').textContent = message;
    document.getElementById('confirmModal').classList.add('show');
    confirmCallback = callback;
}
function closeConfirmModal() {
    document.getElementById('confirmModal').classList.remove('show');
    confirmCallback = null;
}
document.getElementById('confirmActionBtn').onclick = function () {
    if (confirmCallback) confirmCallback();
    closeConfirmModal();
};

async function clearQueue() {
    showConfirm('¿Estás seguro de que deseas borrar TODA la cola y el historial?', async () => {
        try {
            const res = await fetch('api/manage_whatsapp_hub.php?action=clear_queue');
            const result = await res.json();
            showToast(result.message, result.status === 'success' ? 'success' : 'error');
            if (result.status === 'success') loadMonitoringData();
        } catch(e) { showToast('Error al reiniciar', 'error'); }
    });
}

async function runStandaloneCron(script) {
    if (window.isRunningStandalone) return;
    window.isRunningStandalone = true;

    const btn = event.currentTarget;
    const originalText = btn.innerHTML;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> ...';
    btn.disabled = true;

    try {
        const res = await fetch(`api/manage_whatsapp_hub.php?action=run_standalone_cron&script=${script}`);
        const result = await res.json();
        showToast(result.message || 'Completado', result.status === 'success' ? 'success' : 'error');
        if (result.status === 'success') {
            console.log("Output:", result.output);
            setTimeout(loadMonitoringData, 1500);
        }
    } catch(e) { showToast('Error en el servidor', 'error'); }
    
    setTimeout(() => {
        btn.innerHTML = originalText;
        btn.disabled = false;
        window.isRunningStandalone = false;
    }, 1500);
}

async function runManualCron() {
    if (window.isRunningCron) return;
    window.isRunningCron = true;

    const btn = event.currentTarget;
    const originalText = btn.innerHTML;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Ejecutando...';
    btn.disabled = true;

    try {
        const res = await fetch('api/manage_whatsapp_hub.php?action=run_manual_cron');
        const result = await res.json();
        showToast(result.message || 'Completado', result.status === 'success' ? 'success' : 'error');
        if (result.status === 'success') {
            setTimeout(loadMonitoringData, 2000);
        }
    } catch(e) { showToast('Error en el servidor', 'error'); }
    
    setTimeout(() => {
        btn.innerHTML = originalText;
        btn.disabled = false;
        window.isRunningCron = false;
    }, 2000);
}

async function runLogic(slug, mode) {
    if (window.isRunningLogic) return;
    
    let testPhone = '';
    if (mode === 'test') {
        testPhone = prompt("Ingrese el número de teléfono para la prueba (ej: 584243565765):", "584243565765");
        if (!testPhone) return;
    }
    
    window.isRunningLogic = true;
    const btn = event.currentTarget;
    const originalText = btn.innerHTML;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i>';
    btn.disabled = true;

    try {
        const res = await fetch(`api/manage_whatsapp_hub.php?action=run_logic_test&slug=${slug}&mode=${mode}&test_phone=${encodeURIComponent(testPhone)}`);
        const result = await res.json();
        showToast(result.message || 'Completado', result.status === 'success' ? 'success' : 'error');
        if (result.status === 'success') {
            setTimeout(loadMonitoringData, 1500);
        }
    } catch(e) { showToast('Error en el servidor', 'error'); }
    
    setTimeout(() => {
        btn.innerHTML = originalText;
        btn.disabled = false;
        window.isRunningLogic = false;
    }, 2000);
}

function switchTab(tabId) {
    document.querySelectorAll('.tab-content').forEach(el => el.classList.remove('active'));
    document.querySelectorAll('.tab').forEach(el => el.classList.remove('active'));
    
    document.querySelector(`.tab[data-tab="${tabId}"]`).classList.add('active');
    document.getElementById(`tab-${tabId}`).classList.add('active');

    if (tabId === 'monitor') loadMonitoringData();
    if (tabId === 'sin-gps') loadSinGPSData();
    if (tabId === 'web') {
        loadContacts();
        if (window.contactsInterval) clearInterval(window.contactsInterval);
        window.contactsInterval = setInterval(loadContacts, 15000); // Refrescar contactos cada 15s
    } else {
        if (window.contactsInterval) clearInterval(window.contactsInterval);
    }
}

let sinGPSListData = [];

async function loadSinGPSData() {
    const body = document.getElementById('singps-list-body');
    if (!body) return;
    body.innerHTML = '<tr><td colspan="3" style="text-align:center; padding:30px;"><i class="fas fa-spinner fa-spin" style="font-size:1.5rem; color:#64748b;"></i><br><span style="margin-top:10px; display:inline-block; color:#64748b;">Cargando discípulos...</span></td></tr>';
    
    try {
        const res = await fetch('api/manage_whatsapp_hub.php?action=get_sin_gps');
        const data = await res.json();
        if (data.status === 'success') {
            sinGPSListData = data.list;
            renderSinGPSList(sinGPSListData);
        }
    } catch(e) { 
        console.error(e);
        body.innerHTML = '<tr><td colspan="3" style="text-align:center; padding:20px; color:#ef4444;"><i class="fa-solid fa-triangle-exclamation"></i> Error al cargar datos.</td></tr>';
    }
}

function renderSinGPSList(list) {
    const body = document.getElementById('singps-list-body');
    const countEl = document.getElementById('singps-count');
    if(!body) return;
    body.innerHTML = '';
    
    if (list.length === 0) {
        body.innerHTML = '<tr><td colspan="3" style="text-align:center; padding:40px; color:#64748b;"><i class="fa-solid fa-circle-check" style="font-size:2rem; color:#10b981; margin-bottom:10px;"></i><br>No se encontraron resultados.</td></tr>';
        if(countEl) countEl.innerText = '0 PERSONAS';
        return;
    }

    list.forEach(p => {
        body.innerHTML += `
            <tr style="border-bottom: 1px solid #f1f5f9; transition: background 0.2s;" onmouseover="this.style.background='#f8fafc'" onmouseout="this.style.background='transparent'">
                <td style="padding: 12px 15px; font-size:0.9rem; font-weight:600; color:#1e293b;">${p.nombre}</td>
                <td style="padding: 12px 15px; font-size:0.85rem; color:#64748b; font-family: monospace;">${p.telefono}</td>
                <td style="padding: 12px 15px; text-align:right;">
                    <button class="modern-btn-primary" style="padding: 6px 14px; font-size:0.75rem; border-radius:8px;" onclick="sendSinGPS(${p.alma_id})">
                        <i class="fa-solid fa-paper-plane"></i> ENVIAR
                    </button>
                </td>
            </tr>
        `;
    });

    if(countEl) countEl.innerText = `${list.length} PERSONAS EN LISTA`;
}

// Global search for Sin GPS
document.addEventListener('input', (e) => {
    if (e.target.id === 'search-sin-gps') {
        const term = e.target.value.toLowerCase().trim();
        const filtered = sinGPSListData.filter(p => 
            p.nombre.toLowerCase().includes(term) || 
            p.telefono.toLowerCase().includes(term)
        );
        renderSinGPSList(filtered);
    }
});

async function sendSinGPS(alma_id) {
    const btn = event.currentTarget;
    const originalText = btn.innerHTML;
    btn.innerHTML = '...';
    btn.disabled = true;

    try {
        const res = await fetch('api/manage_whatsapp_hub.php?action=send_sin_gps', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({ alma_id })
        });
        const result = await res.json();
        showToast(result.message, result.status === 'success' ? 'success' : 'error');
    } catch(e) { showToast('Error red', 'error'); }
    
    btn.innerHTML = originalText;
    btn.disabled = false;
}

async function sendAllGPS() {
    const btn = document.getElementById('btn-send-all-gps');
    const originalText = btn.innerHTML;
    
    showConfirm('¿Deseas enviar el mensaje de registro a TODA la lista actual?', async () => {
        btn.innerHTML = 'Enviando...';
        btn.disabled = true;
        try {
            const res = await fetch('api/manage_whatsapp_hub.php?action=send_sin_gps', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({ alma_id: null })
            });
            const result = await res.json();
            showToast(result.message, result.status === 'success' ? 'success' : 'error');
        } catch(e) { showToast('Error red', 'error'); }
        btn.innerHTML = originalText;
        btn.disabled = false;
    });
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
    toast.className = `toast ${type}`;
    toast.textContent = message;
    container.appendChild(toast);
    setTimeout(() => toast.classList.add('show'), 10);
    setTimeout(() => { toast.classList.remove('show'); toast.addEventListener('transitionend', () => toast.remove()); }, 3000);
}

// --- CHAT SIMULATOR LOGIC ---
let currentChatPhone = null;
let chatRefreshInterval = null;

async function loadContacts() {
    try {
        const res = await fetch('api/whatsapp/get_chat_data.php?action=list_contacts');
        const data = await res.json();
        const list = document.getElementById('wa-contact-list');
        if (!list) return;
        list.innerHTML = '';
        
        if (data.status === 'success') {
                data.contacts.forEach(c => {
                    const item = document.createElement('div');
                    item.className = 'contact-item' + (currentChatPhone === c.phone ? ' active' : '');
                    item.onclick = () => selectChat(c.phone, c.name);
                    
                    const initial = c.name ? c.name.charAt(0).toUpperCase() : '?';
                    const lastMsg = c.last_msg_body || 'Haz clic para chatear';
                    let time = '';
                    if (c.last_msg && c.last_msg.includes(' ')) {
                        time = c.last_msg.split(' ')[1].substring(0, 5);
                    }
                    
                    item.innerHTML = `
                        <div class="contact-avatar">${initial}</div>
                        <div class="contact-info" style="flex:1; min-width:0; overflow:hidden;">
                            <div style="display:flex; justify-content:space-between; align-items: baseline; gap: 8px;">
                                <h5 style="margin:0; font-size:0.95rem; font-weight:600; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;" title="${c.name}">${c.name}</h5>
                                <small style="font-size:0.7rem; color:#667781; flex-shrink: 0; white-space:nowrap;">${time}</small>
                            </div>
                            <p style="margin:2px 0 0 0; font-size:0.85rem; color:#667781; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;" title="${lastMsg}">${lastMsg}</p>
                        </div>
                    `;
                    list.appendChild(item);
                });
        }
    } catch(e) { console.error(e); }
}

async function selectChat(phone, name) {
    currentChatPhone = phone;
    document.getElementById('chat-header-name').innerText = name;
    document.getElementById('chat-header-phone').innerText = phone;
    document.getElementById('wa-chat-input').disabled = false;
    document.getElementById('wa-send-btn').disabled = false;
    
    // Refresh history immediately
    loadHistory();
    
    // Auto refresh every 3s (Más rápido para testing)
    if (window.chatInterval) clearInterval(window.chatInterval);
    window.chatInterval = setInterval(loadHistory, 3000);

    // Highlight active contact
    document.querySelectorAll('.contact-item').forEach(el => el.classList.remove('active'));
    event.currentTarget.classList.add('active');
}

async function loadHistory() {
    if (!currentChatPhone) return;
    try {
        const res = await fetch(`api/whatsapp/get_chat_data.php?action=get_history&phone=${currentChatPhone}`);
        const data = await res.json();
        const chatWindow = document.getElementById('chat-window');
        if (!chatWindow) return;
        
        // Preserve scroll position if at bottom (or if it's the first load)
        const isFirstLoad = chatWindow.innerHTML === '' || chatWindow.innerHTML.includes('WhatsApp Integrado');
        const isAtBottom = isFirstLoad || (chatWindow.scrollHeight - chatWindow.scrollTop <= chatWindow.clientHeight + 100);
        
        chatWindow.innerHTML = '';
        
        if (data.status === 'success') {
            if (data.history.length === 0) {
                chatWindow.innerHTML = `<div style="height:100%; display:flex; align-items:center; justify-content:center; color:#667781; font-size:0.9rem;">Sin mensajes previos</div>`;
                return;
            }

            data.history.forEach(m => {
                const bubble = document.createElement('div');
                bubble.className = 'msg-bubble ' + (m.direction === 'OUT' ? 'msg-out' : 'msg-in');
                
                let time = '--:--';
                if (m.created_at && m.created_at.includes(' ')) {
                    time = m.created_at.split(' ')[1].substring(0, 5);
                }
                
                bubble.innerHTML = `
                    <div style="word-break: break-word;">${m.body.replace(/\n/g, '<br>')}</div>
                    <div style="font-size:0.65rem; text-align:right; color:#667781; margin-top:2px; margin-right: -4px;">
                        ${time} 
                        ${m.direction === 'OUT' ? '<i class="fas fa-check-double" style="margin-left:3px; color:#53bdeb;"></i>' : ''}
                    </div>
                `;
                chatWindow.appendChild(bubble);
            });
            
            if (isAtBottom) {
                setTimeout(() => { chatWindow.scrollTop = chatWindow.scrollHeight; }, 50);
            }
        }
    } catch(e) { console.error(e); }
}

async function sendManualMessage() {
    const input = document.getElementById('wa-chat-input');
    const message = input.value.trim();
    if (!message || !currentChatPhone) return;
    
    input.value = '';
    try {
        const res = await fetch('api/whatsapp/send_manual_message.php', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({ phone: currentChatPhone, message: message })
        });
        const result = await res.json();
        if (result.status === 'success') {
            loadHistory();
        } else {
            showToast(result.message, 'error');
        }
    } catch(e) { showToast('Error al enviar', 'error'); }
}

// Search Almas for Chat
const initSearchChat = () => {
    const searchInput = document.getElementById('search-alma-chat');
    if (searchInput) {
        searchInput.addEventListener('input', async () => {
            const term = searchInput.value;
            if (term.length < 2) { loadContacts(); return; }
            
            try {
                const res = await fetch(`api/whatsapp/get_chat_data.php?action=search_almas&term=${encodeURIComponent(term)}`);
                const data = await res.json();
                const list = document.getElementById('wa-contact-list');
                list.innerHTML = '';
                
                if (data.status === 'success') {
                    data.contacts.forEach(c => {
                        const item = document.createElement('div');
                        item.className = 'contact-item';
                        item.onclick = () => selectChat(c.phone, c.name);
                        item.innerHTML = `
                            <div class="contact-avatar" style="background:var(--wa-green);">${c.name.charAt(0)}</div>
                            <div class="contact-info">
                                <h5 style="margin:0; font-size:0.9rem;">${c.name}</h5>
                                <p style="margin:0; font-size:0.75rem; color:#777;">${c.phone}</p>
                            </div>
                        `;
                        list.appendChild(item);
                    });
                }
            } catch(e) { console.error(e); }
        });
    }
};

document.addEventListener('DOMContentLoaded', () => {
    loadData();
    loadContacts();
    initSearchChat();

    // Tab Event Listeners
    document.querySelectorAll('.tab').forEach(t => {
        t.addEventListener('click', () => switchTab(t.dataset.tab));
    });
});
