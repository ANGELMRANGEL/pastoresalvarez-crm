/**
 * modules/notifications.js
 */

window.publicVapidKey = 'BClMcHw5X5N6Ygnuy_-vfYSsqJwwTWXe1YWZmf2vnCSifIbLSdcH8h_iCixMbT0g00kPBp6-OwtzuI5Scr-VaZY';

function timeAgo(dateString) {
    if (!dateString) return '';
    const date = new Date(dateString.replace(/-/g, "/"));
    const now = new Date();
    const seconds = Math.floor((now - date) / 1000);

    let interval = Math.floor(seconds / 2592000);
    if (interval >= 1) return `hace ${interval} m`; // meses
    interval = Math.floor(seconds / 86400);
    if (interval >= 1) return `hace ${interval} d`;
    interval = Math.floor(seconds / 3600);
    if (interval >= 1) return `hace ${interval} h`;
    interval = Math.floor(seconds / 60);
    if (interval >= 1) return `hace ${interval} min`;
}

function showLocalToast(msg, url = null, id = null) {
    const container = document.getElementById('toast-container');
    if (!container) return;
    const t = document.createElement('div');
    t.className = 'toast-notification';
    // Estilos atómicos para forzar el centrado pase lo que pase
    t.style.position = 'fixed';
    t.style.bottom = '90px';
    t.style.left = '50%';
    t.style.transform = 'translate(-50%, 20px) scale(0.8)';
    t.style.width = 'max-content';
    t.style.minWidth = '280px';
    t.style.maxWidth = '90%';
    t.style.zIndex = '999999';
    t.style.display = 'flex';
    t.style.alignItems = 'center';
    t.style.justifyContent = 'center';
    t.style.margin = '0';

    t.innerHTML = `
        <img src="../assets/images/notion.png" style="height: 22px; width: auto; margin-right: 12px; filter: brightness(0) invert(1);" alt="Notif">
        <div class="toast-content" style="text-align: center; flex-grow: 1; font-weight: 500;">${msg}</div>
    `;
    t.onclick = () => {
        if (url) window.handleNotificationClick(url, id);
        t.remove();
    };
    container.appendChild(t);
    setTimeout(() => {
        t.style.opacity = '1';
        t.style.transform = 'translate(-50%, 0) scale(1)';
    }, 10);
    setTimeout(() => {
        t.style.opacity = '0';
        t.style.transform = 'translate(-50%, 20px) scale(0.8)';
        setTimeout(() => t.remove(), 400);
    }, 6000);
}
window.showLocalToast = showLocalToast;

const bufferToBase64url = (buffer) => {
    const bytes = new Uint8Array(buffer);
    let str = '';
    for (const charCode of bytes) str += String.fromCharCode(charCode);
    return btoa(str).replace(/\+/g, '-').replace(/\//g, '_').replace(/=/g, '');
};

const base64urlToBuffer = (base64url) => {
    const padding = '='.repeat((4 - base64url.length % 4) % 4);
    const base64 = (base64url + padding).replace(/-/g, '+').replace(/_/g, '/');
    const rawData = atob(base64);
    const outputArray = new Uint8Array(rawData.length);
    for (let i = 0; i < rawData.length; ++i) outputArray[i] = rawData.charCodeAt(i);
    return outputArray.buffer;
};

function syncNotificationIcon() {
    const icon = document.getElementById('notif-icon-header');
    const btnManualNotifyEls = document.querySelectorAll('.btn-manual-notify');

    // Determinar la base de la ruta según la ubicación actual
    const isAppFolder = window.location.pathname.includes('/app/');
    const basePath = isAppFolder ? '../assets/images/' : 'assets/images/';

    const hasNativeBadge = (window.Android && typeof window.Android.getFcmToken === 'function' && window.Android.getFcmToken());

    if (('Notification' in window && Notification.permission === 'granted') || hasNativeBadge) {
        if (icon) icon.src = basePath + 'notion.png';
        btnManualNotifyEls.forEach(btn => btn.style.opacity = '1');
    } else {
        if (icon) icon.src = basePath + 'notioff.png';
        btnManualNotifyEls.forEach(btn => btn.style.opacity = '0.5');
    }
}
window.syncNotificationIcon = syncNotificationIcon;

async function updateNotificationBadge(showAlerts = false) {
    try {
        const res = await fetch('/app/api/push/get_notifications.php');
        const data = await res.json();
        if (data.success) {
            const count = data.unread_count || 0;
            document.querySelectorAll('.notification-badge').forEach(badge => {
                badge.textContent = count;
                badge.style.display = count > 0 ? 'flex' : 'none';
            });
            if (showAlerts && data.notifications && data.notifications.length > 0) {
                let delay = 300;
                data.notifications.forEach(n => {
                    if (n.is_read == 0) {
                        setTimeout(() => showLocalToast(`${n.title}: ${n.message}`, n.url, n.id), delay);
                        delay += 800;
                    }
                });
            }
        }
    } catch (e) {
        // Error de red
        console.warn('Error fetching notification badge count:', e);
    }
}
window.updateNotificationBadge = updateNotificationBadge;

function syncSubscription(subscription) {
    if (!subscription) return;

    // Validar integridad antes de enviar
    const subJSON = subscription.toJSON();
    if (!subJSON.endpoint || !subJSON.keys || !subJSON.keys.p256dh || !subJSON.keys.auth) {
        console.warn("Suscripción incompleta, cancelando sincronización.");
        return;
    }

    fetch('/app/api/push/save_subscription.php', {
        method: 'POST',
        body: JSON.stringify(subJSON),
        headers: { 'Content-Type': 'application/json' }
    })
        .catch(() => { /* Error de red */ });
}

async function sendTestPush() {
    try {
        const res = await fetch('/app/api/push/test_push.php');
        const data = await res.json();
        if (data.success) {
            showLocalToast('Prueba enviada. Deberías recibirla en breve.');
        } else {
            alert('Error al enviar prueba: ' + (data.message || 'Error desconocido'));
        }
    } catch (e) {
        console.error(e);
        alert('Error de conexión al servidor de notificaciones.');
    }
}
window.sendTestPush = sendTestPush;

async function enableNotifications() {
    try {
        if (!('Notification' in window) && !window.Android) {
            alert('Este navegador no soporta notificaciones de escritorio');
            return;
        }

        // --- MODO NATIVO (APK) ---
        if (window.Android) {
            console.log("Activando notificaciones vía puente nativo...");
            const nativeToken = window.Android.getFcmToken();
            if (nativeToken) {
                fetch('/app/api/push/save_subscription.php', {
                    method: 'POST',
                    body: JSON.stringify({ native_token: nativeToken }),
                    headers: { 'Content-Type': 'application/json' }
                });
                showLocalToast('Notificaciones activadas (Modo Nativo)');
                syncNotificationIcon();

                const notifyModal = document.getElementById('notification-confirm-modal');
                if (notifyModal) notifyModal.classList.remove('show');
            }
            return;
        }

        if (Notification.permission === 'denied') {
            alert('⚠️ Notificaciones bloqueadas. Habilítalas en la configuración de la app (icono de candado 🔒).');
            return;
        }
        const permission = await Notification.requestPermission();
        if (permission !== 'granted') return;

        const reg = await navigator.serviceWorker.ready;
        let sub = await reg.pushManager.getSubscription();
        if (!sub) {
            sub = await reg.pushManager.subscribe({
                userVisibleOnly: true,
                applicationServerKey: base64urlToBuffer(window.publicVapidKey)
            });
        }
        syncSubscription(sub);
        syncNotificationIcon();
        showLocalToast('Notificaciones activadas correctamente');

        const notifyModal = document.getElementById('notification-confirm-modal');
        if (notifyModal) notifyModal.classList.remove('show');
    } catch (err) { console.error('Error enabling notifications:', err); }
}
window.enableNotifications = enableNotifications;

function handleNotificationClick(url, id) {
    if (!id) {
        if (url && url !== '#') window.location.href = url;
        return;
    }
    fetch(`/app/api/push/get_notifications.php?action=mark_read&id=${id}`).then(() => {
        updateNotificationBadge();
        if (url && url !== '#') window.location.href = url;
    }).catch(err => {
        if (url && url !== '#') window.location.href = url;
    });
}
window.handleNotificationClick = handleNotificationClick;

function showNotificationView() {
    if (typeof showView === 'function') {
        showView('notifications-view');
        fetchNotifications();
    } else {
        // Fallback for portal
        window.location.href = '/app/seguimiento.php#notifications';
    }
}
window.showNotificationView = showNotificationView;

async function fetchNotifications() {
    const list = document.getElementById('notifications-list');
    if (!list) return;
    list.innerHTML = '<div class="loader"></div>';
    try {
        const res = await fetch('/app/api/push/get_notifications.php'); // URL absoluta
        if (res.status === 401) {
            list.innerHTML = '<p style="text-align:center; padding:20px;">Inicia sesión para ver notificaciones.</p>';
            return;
        }
        const data = await res.json();
        if (data.success) {
            const count = data.unread_count || 0;
            const titleEl = document.getElementById('notif-view-title');
            if (titleEl) {
                titleEl.textContent = count > 0 ? `Notificaciones (${count})` : 'Notificaciones';
            }
            renderNotifications(data.notifications);
            updateNotificationBadge();
        }
    } catch (e) {
        list.innerHTML = 'Error al cargar notificaciones.';
    }
}
window.fetchNotifications = fetchNotifications;

function renderNotifications(items) {
    const list = document.getElementById('notifications-list');
    if (!list) return;

    if (!items || items.length === 0) {
        list.innerHTML = '<p style="text-align:center; padding:40px; color:#999;">No hay notificaciones</p>';
        return;
    }

    // Generar la lista con seguridad
    const html = items.map(n => {
        const title = n.title || 'Sistema';
        const message = n.message || '';
        const dateRaw = n.created_at || '';
        const timeFormatted = timeAgo(dateRaw);
        const isReadClass = n.is_read == 1 ? 'read' : 'unread';
        const url = n.url || '#';

        return `
            <div class="notification-item home-btn-look ${isReadClass}" onclick="handleNotificationClick('${url}', ${n.id})">
                <div class="nt-icon-side">
                    <img src="../assets/images/notion.png" style="height: 22px; width: auto;" alt="Icon">
                </div>
                <div class="nt-main-content">
                    <div class="nt-top-row">
                        <span class="nt-title">${title}</span>
                        <span class="nt-date">${timeFormatted}</span>
                    </div>
                    <div class="nt-body">${message}</div>
                </div>
            </div>
        `;
    }).join('');

    list.innerHTML = `<div class="notifications-scroll-area">${html}</div>`;
}

// Inicialización de eventos para notificaciones
document.addEventListener('DOMContentLoaded', () => {
    // Botón Atrás
    const backBtn = document.getElementById('notif-back-btn');
    if (backBtn) {
        backBtn.onclick = (e) => {
            e.preventDefault();
            if (typeof showView === 'function') showView('home-view');
        };
    }

    // Botón Marcar Todo como Leído (Header)
    const markAllBtn = document.getElementById('mark-all-read-btn');
    if (markAllBtn) {
        markAllBtn.onclick = () => markAllNotificationsAsRead();
    }
});

async function markAllNotificationsAsRead() {
    try {
        const res = await fetch('/app/api/push/get_notifications.php?action=mark_all_read');
        const data = await res.json();
        if (data.success) {
            showLocalToast('Mensajes leidos');
            fetchNotifications();
            updateNotificationBadge();
            syncNotificationIcon();
        }
    } catch (e) { console.error(e); }
}
window.markAllNotificationsAsRead = markAllNotificationsAsRead;

async function checkAndEnsureNotifications(swReg = null) {
    if (window.hasCheckedNotifications) return;
    window.hasCheckedNotifications = true;
    syncNotificationIcon();
    updateNotificationBadge(true); // show alerts if any

    // --- PUENTE NATIVO: Sincronizar token de Android si existe ---
    if (window.Android && typeof window.Android.getFcmToken === 'function') {
        const nativeToken = window.Android.getFcmToken();
        if (nativeToken) {
            console.log("Sincronizando token nativo FCM...");
            fetch('/app/api/push/save_subscription.php', {
                method: 'POST',
                body: JSON.stringify({ native_token: nativeToken }),
                headers: { 'Content-Type': 'application/json' }
            }).catch(e => console.error("Error syncing native token:", e));
        }
    }

    if ('Notification' in window && Notification.permission === 'granted' && window.location.pathname.includes('/app/')) {
        try {
            const reg = swReg || await navigator.serviceWorker.ready;
            if (reg && reg.pushManager) {
                let sub = await reg.pushManager.getSubscription();
                if (sub) syncSubscription(sub);
            }
        } catch (e) {
            console.warn("Could not sync subscription:", e);
        }
    } else if (!window.Android && 'Notification' in window && Notification.permission === 'default' && window.location.pathname.includes('/app/')) {
        if (!sessionStorage.getItem('notification_prompt_dismissed')) {
            setTimeout(() => {
                const notifyModal = document.getElementById('notification-confirm-modal');
                if (notifyModal) notifyModal.classList.add('show');
            }, 1000);
        }
    }
}
window.checkAndEnsureNotifications = checkAndEnsureNotifications;
