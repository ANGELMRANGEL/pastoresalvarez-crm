<?php
// desktop/chat_whatsapp.php
require_once '../includes/auth_check.php';

// Solo Admin y Pastor
if (!in_array($_SESSION['role'], ['Admin', 'Pastor'])) {
    header("location: dashboard.php");
    exit;
}

require_once '../includes/db_connection.php';
$back_link = 'mensajeria.php';
require_once '../includes/sidebar.php';
?>

<style>
    :root {
        --chat-bg: #e5ddd5;
        --chat-sidebar: #ffffff;
        --chat-header: #f0f2f5;
        --chat-sent: #dcf8c6;
        --chat-received: #ffffff;
        --chat-accent: #003764;
    }

    .chat-app {
        display: flex;
        height: calc(100vh - 40px);
        background: var(--chat-bg);
        margin: 20px;
        border-radius: 12px;
        overflow: hidden;
        box-shadow: 0 4px 30px rgba(0,0,0,0.1);
        border: 1px solid #ddd;
    }

    /* Sidebar de Contactos */
    .chat-sidebar {
        width: 350px;
        background: var(--chat-sidebar);
        display: flex;
        flex-direction: column;
        border-right: 1px solid #ddd;
    }

    .sidebar-header {
        padding: 15px;
        background: var(--chat-header);
        border-bottom: 1px solid #ddd;
        display: flex;
        justify-content: space-between;
        align-items: center;
    }

    .chat-search {
        padding: 10px;
        background: #fff;
    }

    .chat-search input {
        width: 100%;
        padding: 8px 12px;
        border: 1px solid #eee;
        border-radius: 20px;
        background: #f0f2f5;
        font-size: 0.9rem;
    }

    .contacts-list {
        flex: 1;
        overflow-y: auto;
    }

    .contact-item {
        display: flex;
        padding: 15px;
        cursor: pointer;
        border-bottom: 1px solid #f9f9f9;
        transition: 0.2s;
        align-items: center;
        gap: 15px;
    }

    .contact-item:hover { background: #f5f6f6; }
    .contact-item.active { background: #ebebeb; }

    .contact-avatar {
        width: 45px;
        height: 45px;
        background: #ccc;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        font-weight: bold;
        color: white;
        flex-shrink: 0;
    }

    .contact-info { flex: 1; min-width: 0; }
    .contact-name { font-weight: 600; font-size: 0.95rem; margin-bottom: 3px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; color: #111b21 !important; }
    .contact-last-msg { font-size: 0.8rem; color: #667781 !important; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }

    /* Área de Chat Principal */
    .chat-main {
        flex: 1;
        display: flex;
        flex-direction: column;
        background: url('https://user-images.githubusercontent.com/15075759/28719144-86dc0f70-73b1-11e7-911d-60d70fcded21.png');
        background-repeat: repeat;
    }

    .chat-header {
        padding: 10px 20px;
        background: var(--chat-header);
        border-bottom: 1px solid #ddd;
        display: flex;
        align-items: center;
        gap: 15px;
        color: #111b21 !important;
    }

    .chat-header div {
        color: #111b21 !important;
    }

    .messages-container {
        flex: 1;
        padding: 20px;
        overflow-y: auto;
        display: flex;
        flex-direction: column;
        gap: 8px;
    }

    .msg-bubble {
        max-width: 70%;
        padding: 8px 12px;
        border-radius: 8px;
        font-size: 0.9rem;
        position: relative;
        box-shadow: 0 1px 1px rgba(0,0,0,0.1);
        color: #111b21 !important;
    }

    .msg-sent {
        align-self: flex-end;
        background: var(--chat-sent) !important;
        border-top-right-radius: 0;
        color: #111b21 !important;
    }

    .msg-received {
        align-self: flex-start;
        background: var(--chat-received) !important;
        border-top-left-radius: 0;
        color: #111b21 !important;
    }

    .msg-time {
        font-size: 0.65rem;
        color: #667781 !important;
        float: right;
        margin-top: 5px;
        margin-left: 10px;
    }

    .msg-status {
        font-size: 0.8rem;
        margin-left: 5px;
    }

    .msg-text {
        color: #111b21 !important;
        word-wrap: break-word;
    }

    .chat-input-area {
        padding: 10px 20px;
        background: var(--chat-header);
        display: flex;
        align-items: center;
        gap: 15px;
    }

    .chat-input-area input {
        flex: 1;
        padding: 10px 15px;
        border: none;
        border-radius: 20px;
        outline: none;
        font-size: 0.95rem;
    }

    .btn-send {
        background: var(--chat-accent);
        color: white;
        border: none;
        width: 40px;
        height: 40px;
        border-radius: 50%;
        cursor: pointer;
        display: flex;
        align-items: center;
        justify-content: center;
        transition: 0.2s;
    }

    .btn-send:hover { transform: scale(1.1); }

    .no-chat-selected {
        flex: 1;
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        background: #f8f9fa;
        color: #666;
    }

    /* Checks de WhatsApp */
    .status-sent { color: #888 !important; }
    .status-delivered { color: #888 !important; }
    .status-read { color: #34b7f1 !important; }

    /* Forzar visibilidad general en contenedores claros */
    .chat-sidebar *, .chat-header *, .messages-container *, .chat-search * {
        color: #111b21;
    }
    
    .contact-last-msg, .msg-time {
        color: #667781 !important;
    }
    
    .contact-name, .msg-text, .chat-header b, .chat-header span {
        color: #111b21 !important;
    }

    .unread-badge {
        background: #25d366;
        color: white;
        border-radius: 50%;
        padding: 2px 7px;
        font-size: 0.75rem;
        font-weight: bold;
        min-width: 20px;
        text-align: center;
    }
</style>

<div class="chat-app">
    <!-- BARRA LATERAL -->
    <div class="chat-sidebar">
        <div class="sidebar-header">
            <h3>Chats</h3>
            <a href="mensajeria.php" style="text-decoration:none; color:var(--chat-accent); font-weight:600;">Regresar</a>
        </div>
        <div class="chat-search">
            <input type="text" placeholder="Buscar chat o número en directorio..." onkeyup="handleSearch(this.value)">
        </div>
        <div class="contacts-list" id="contacts-list">
            <!-- Cargado dinámicamente -->
            <div style="text-align:center; padding:20px; color:#999;">Cargando chats...</div>
        </div>
        <div id="directory-results-container" style="border-top: 1px solid #ddd; display:none;">
            <div style="padding:10px 15px; background:#f0f2f5; font-size:0.75rem; font-weight:bold; color:#666; text-transform:uppercase;">
                Directorio de Contactos
            </div>
            <div class="contacts-list" id="directory-list"></div>
        </div>
    </div>

    <!-- ÁREA DE MENSAJES -->
    <div class="chat-main" id="chat-main">
        <div class="no-chat-selected">
            <span style="font-size:4rem; margin-bottom:20px;">💬</span>
            <h2>WhatsApp Virtual</h2>
            <p id="chat-welcome-msg">Selecciona un chat para comenzar a conversar.</p>
        </div>
    </div>
</div>

<script>
    let activePhone = null;
    let refreshInterval = null;
    let chatList = [];

    async function loadChats() {
        try {
            const res = await fetch('../api/whatsapp/get_chats.php');
            const data = await res.json();
            if (data.success) {
                chatList = data.chats;
                renderContacts(chatList);
            } else {
                document.getElementById('contacts-list').innerHTML = `<div style="padding:20px; color:red; font-size:0.8rem;">Error: ${data.message}</div>`;
            }
        } catch (err) { 
            document.getElementById('contacts-list').innerHTML = `<div style="padding:20px; color:red; font-size:0.8rem;">Error de conexión</div>`;
        }
    }

    function renderContacts(chats) {
        const list = document.getElementById('contacts-list');
        list.innerHTML = '';
        
        if (chats.length === 0) {
            list.innerHTML = '<div style="text-align:center; padding:20px; color:#999;">No hay chats activos.</div>';
            return;
        }

        chats.forEach(chat => {
            const initials = chat.contact_name.charAt(0).toUpperCase();
            const item = document.createElement('div');
            item.className = `contact-item ${chat.phone === activePhone ? 'active' : ''}`;
            item.onclick = () => selectChat(chat.phone, chat.contact_name);
            
            const unreadHtml = chat.unread_count > 0 ? `<div class="unread-badge">${chat.unread_count}</div>` : '';
            
            item.innerHTML = `
                <div class="contact-avatar" style="background:${stringToColor(chat.phone)}">${initials}</div>
                <div class="contact-info">
                    <div style="display:flex; justify-content:space-between; align-items:center;">
                        <div class="contact-name">${chat.contact_name}</div>
                        ${unreadHtml}
                    </div>
                    <div class="contact-last-msg">${chat.last_message || 'Sin mensajes'}</div>
                </div>
            `;
            list.appendChild(item);
        });
    }

    async function handleSearch(val) {
        // 1. Filtrar chats activos localmente
        filterContacts(val);

        if (val.length < 2) {
            document.getElementById('directory-results-container').style.display = 'none';
            return;
        }

        // 2. Buscar en directorio remoto
        try {
            const res = await fetch(`../api/whatsapp/search_directory.php?term=${encodeURIComponent(val)}`);
            const data = await res.json();
            if (data.success && data.results.length > 0) {
                renderDirectoryResults(data.results);
                document.getElementById('directory-results-container').style.display = 'block';
            } else {
                document.getElementById('directory-results-container').style.display = 'none';
            }
        } catch (err) { console.error('Error en búsqueda:', err); }
    }

    function renderDirectoryResults(results) {
        const list = document.getElementById('directory-list');
        list.innerHTML = '';
        results.forEach(user => {
            // Evitar duplicar si ya está en chats activos
            if (chatList.some(c => c.phone === user.phone)) return;

            const initials = user.nombre.charAt(0).toUpperCase();
            const item = document.createElement('div');
            item.className = 'contact-item';
            item.onclick = () => selectChat(user.phone, user.full_name);
            item.innerHTML = `
                <div class="contact-avatar" style="background:${stringToColor(user.phone)}">${initials}</div>
                <div class="contact-info">
                    <div class="contact-name">${user.full_name}</div>
                    <div class="contact-last-msg">Haz clic para iniciar chat</div>
                </div>
            `;
            list.appendChild(item);
        });
    }

    async function selectChat(phone, name) {
        activePhone = phone;
        document.querySelectorAll('.contact-item').forEach(el => el.classList.remove('active'));
        
        // Limpiamos búsqueda si se seleccionó desde ahí
        document.getElementById('directory-results-container').style.display = 'none';

        const main = document.getElementById('chat-main');
        main.innerHTML = `
            <div class="chat-header">
                <div class="contact-avatar" style="background:${stringToColor(phone)}">${name.charAt(0).toUpperCase()}</div>
                <div>
                    <div style="font-weight:600; color: #111b21 !important;">${name}</div>
                    <div style="font-size:0.75rem; color: #667781 !important;">${phone}</div>
                </div>
            </div>
            <div class="messages-container" id="messages-container">
                <div style="text-align:center; padding:20px; color:#999;">Cargando mensajes...</div>
            </div>
            <form class="chat-input-area" onsubmit="sendMessage(event)">
                <input type="text" id="chat-msg-input" placeholder="Escribe un mensaje..." autocomplete="off">
                <button type="submit" class="btn-send">➤</button>
            </form>
        `;
        
        await loadMessages(phone);
        
        // Iniciar refresco automático para este chat
        if (refreshInterval) clearInterval(refreshInterval);
        refreshInterval = setInterval(() => {
            loadMessages(phone, false);
            loadChats();
        }, 5000);
    }

    async function loadMessages(phone, scroll = true) {
        try {
            // Si es scroll (carga inicial o cambio de chat), marcamos como leído
            const markReadParam = scroll ? '&mark_read=1' : '';
            const res = await fetch(`../api/whatsapp/get_chat_history.php?phone=${phone}${markReadParam}`);
            const data = await res.json();
            if (data.success) {
                const container = document.getElementById('messages-container');
                const atBottom = container.scrollHeight - container.scrollTop <= container.clientHeight + 100;
                
                container.innerHTML = data.messages.map(m => `
                    <div class="msg-bubble ${m.direction === 'OUT' ? 'msg-sent' : 'msg-received'}">
                        <div class="msg-text">${m.body}</div>
                        <div class="msg-time">
                            ${new Date(m.created_at).toLocaleTimeString([], {hour: '2-digit', minute:'2-digit'})}
                            ${m.direction === 'OUT' ? getStatusIcon(m.status) : ''}
                        </div>
                    </div>
                `).join('');
                
                if (scroll || atBottom) container.scrollTop = container.scrollHeight;
            }
        } catch (err) { console.error('Error cargando mensajes:', err); }
    }

    async function sendMessage(e) {
        e.preventDefault();
        const input = document.getElementById('chat-msg-input');
        const text = input.value.trim();
        if (!text || !activePhone) return;
        
        input.value = '';
        try {
            const res = await fetch('../api/whatsapp/send_whatsapp.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({ phone: activePhone, message: text })
            });
            await loadMessages(activePhone);
        } catch (err) { console.error('Error enviando mensaje:', err); }
    }

    function getStatusIcon(status) {
        // 1: Sent, 2: Delivered, 4: Read
        if (status >= 4) return '<span class="msg-status status-read">✔✔</span>';
        if (status >= 2) return '<span class="msg-status status-delivered">✔✔</span>';
        return '<span class="msg-status status-sent">✔</span>';
    }

    function stringToColor(str) {
        let hash = 0;
        for (let i = 0; i < str.length; i++) hash = str.charCodeAt(i) + ((hash << 5) - hash);
        let color = '#';
        for (let i = 0; i < 3; i++) {
            let value = (hash >> (i * 8)) & 0xFF;
            color += ('00' + value.toString(16)).substr(-2);
        }
        return color;
    }

    function filterContacts(val) {
        const items = document.querySelectorAll('.contact-item');
        items.forEach(item => {
            const name = item.querySelector('.contact-name').textContent.toLowerCase();
            item.style.display = name.includes(val.toLowerCase()) ? 'flex' : 'none';
        });
    }

    // Carga inicial
    loadChats();
    setInterval(loadChats, 10000);
</script>
