/**
 * modules/utils.js
 * 
 * Funciones de utilidad pura y formateadores para la aplicación.
 */

// ATENCIÓN: Si actualizas SYSTEM_VERSION, recuerda actualizar CACHE_NAME en service-worker.js y los ?v= en index.html
const SYSTEM_VERSION = 'v3.24';

function getInitials(name) {
    if (!name) return '';
    const words = name.split(' ');
    let initials = '';
    if (words.length > 0 && words[0]) {
        initials += words[0][0];
        if (words.length > 1 && words[words.length - 1]) {
            initials += words[words.length - 1][0];
        }
    }
    return initials.toUpperCase();
}

function getColorForName(name) {
    if (!name) name = 'Default';
    const colors = ['#1abc9c', '#2ecc71', '#3498db', '#9b59b6', '#34495e', '#16a085', '#27ae60', '#2980b9', '#8e44ad', '#f1c40f', '#e67e22'];
    let hash = 0;
    for (let i = 0; i < name.length; i++) {
        hash = name.charCodeAt(i) + ((hash << 5) - hash);
    }
    return colors[Math.abs(hash) % colors.length];
}

function formatDateToDDMMYY(dateString) {
    if (!dateString || dateString === '0000-00-00') return '';
    try {
        const date = new Date(dateString + 'T00:00:00');
        if (isNaN(date.getTime())) return '';

        const day = String(date.getDate()).padStart(2, '0');
        const month = String(date.getMonth() + 1).padStart(2, '0');
        const year = String(date.getFullYear()).slice(-2);
        return `${day}/${month}/${year}`;
    } catch (e) {
        console.error("Error formatting date:", dateString, e);
        return '';
    }
}

function capitalize(s) {
    if (typeof s !== 'string') return '';
    return s.charAt(0).toUpperCase() + s.slice(1);
}

function showError(elementId, message) {
    const element = document.getElementById(elementId);
    if (element) {
        element.textContent = message;
        element.style.display = 'block';
    }
}

function clearError(elementId) {
    const element = document.getElementById(elementId);
    if (element) {
        element.textContent = '';
        element.style.display = 'none';
    }
}

function showToast(message, type = 'info') {
    const toastContainer = document.getElementById('toast-container');
    if (!toastContainer) return;
    const toast = document.createElement('div');
    toast.classList.add('toast-message', `toast-${type}`);
    toast.textContent = message;
    toastContainer.appendChild(toast);
    void toast.offsetWidth;
    toast.classList.add('show');
    setTimeout(() => {
        toast.classList.remove('show');
        toast.addEventListener('transitionend', () => toast.remove(), { once: true });
    }, 3000);
}

async function forceClearCache() {
    const modal = document.getElementById('cache-confirm-modal');
    const btnConfirm = document.getElementById('btn-confirm-cache');
    const btnCancel = document.getElementById('btn-cancel-cache');

    if (!modal || !btnConfirm || !btnCancel) {
        // Fallback si la modal no existe en el DOM por alguna razón
        if (confirm('¿Borrar caché del sistema y reiniciar?')) {
            await performCachePurge();
        }
        return;
    }

    modal.classList.add('show');

    btnConfirm.onclick = async function () {
        modal.classList.remove('show');
        await performCachePurge();
    };

    btnCancel.onclick = function () {
        modal.classList.remove('show');
    };
}

async function performCachePurge() {
    try {
        showToast("Limpiando caché...", "info");
        // 1. Eliminar Service Workers
        if ('serviceWorker' in navigator) {
            const registrations = await navigator.serviceWorker.getRegistrations();
            for (const registration of registrations) {
                await registration.unregister();
            }
        }
        // 2. Limpiar Cache Storage
        if (window.caches) {
            const keys = await caches.keys();
            for (const key of keys) {
                await caches.delete(key);
            }
        }
        // 3. Limpiar LocalStorage y SessionStorage (Opcional, pero recomendado para limpieza total)
        localStorage.clear();
        sessionStorage.clear();

        showToast("Caché limpia. Reiniciando de cero...", "success");
        setTimeout(() => {
            // Recarga forzada desde el origen con bypass de caché mediante timestamp
            window.location.href = window.location.origin + window.location.pathname + '?v=' + Date.now();
        }, 1000);
    } catch (e) {
        console.error("Error clearing cache:", e);
        alert("Hubo un error al limpiar el caché. Intenta cerrar la aplicación manualmente.");
    }
}

// --- EXPOSICIÓN AL OBJETO WINDOW ---
window.getInitials = getInitials;
window.getColorForName = getColorForName;
window.formatDateToDDMMYY = formatDateToDDMMYY;
window.capitalize = capitalize;
window.showError = showError;
window.clearError = clearError;
window.showToast = showToast;
window.forceClearCache = forceClearCache;

/**
 * Renderiza el pie de página del sidebar de forma centralizada con estilos de precisión.
 * @param {string} containerId - El ID del contenedor donde inyectar la versión.
 */
function renderSidebarFooter(containerId = 'sw-version') {
    const container = document.getElementById(containerId);
    if (!container) return;

    // Limpiar estilos en línea heredados del HTML para que el CSS tenga prioridad
    container.removeAttribute('style');

    container.innerHTML = `
        Red Álvarez ${SYSTEM_VERSION}
        <i class="fas fa-sync-alt cache-clear-btn" title="Forzar borrado de caché" onclick="forceClearCache()"></i>
    `;
}

window.renderSidebarFooter = renderSidebarFooter;
window.SYSTEM_VERSION = SYSTEM_VERSION;

