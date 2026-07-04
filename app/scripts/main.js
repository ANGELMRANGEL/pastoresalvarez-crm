/**
 * Main Application Logic for Sistema Vida
 */
document.addEventListener('DOMContentLoaded', () => {
    const splashScreen = document.getElementById('splash-screen');
    const portalContainer = document.querySelector('.portal-container');
    const btnReset = document.getElementById('btn-reset-app');

    // --- BLOQUEO INSTANTÁNEO SI VIENE REDIRIGIDO ---
    const urlParams = new URLSearchParams(window.location.search);
    if (urlParams.get('update_required') === 'true') {
        const modal = document.getElementById('update-modal');
        if(modal) modal.classList.add('show');
    }

    // Splash Screen Timer
    setTimeout(() => {
        if (splashScreen) splashScreen.style.display = 'none';
        if (window.location.hash === '' || window.location.hash === '#portal') {
            if (portalContainer) portalContainer.style.display = 'flex';
        }
        if (btnReset) btnReset.style.display = 'block';
    }, 1500);

    // Reset App Logic
    if (btnReset) {
        btnReset.addEventListener('click', async () => {
            if (!confirm('¿Estás seguro? Esto borrará todos los datos locales, caché y reiniciará la aplicación.')) return;
            
            if ('serviceWorker' in navigator) {
                const regs = await navigator.serviceWorker.getRegistrations();
                for (let r of regs) await r.unregister();
            }
            if ('caches' in window) {
                const keys = await caches.keys();
                for (let k of keys) await caches.delete(k);
            }
            
            localStorage.clear();
            sessionStorage.clear();
            window.location.reload(true);
        });
    }

    // Update Modal Logic
    const btnUpdate = document.getElementById('btn-update-app');
    if (btnUpdate) {
        btnUpdate.addEventListener('click', () => {
            window.location.reload(true);
        });
    }

    // Cache Version Display
    if ('caches' in window) {
        caches.keys().then(keys => {
            const cacheNames = keys.filter(key => key.startsWith('vida-cache-'));
            if (cacheNames.length > 0) {
                const activeCache = cacheNames[cacheNames.length - 1];
                const versionEl = document.getElementById('sw-version');
                if (versionEl) versionEl.textContent = activeCache.replace('vida-cache-', '');
            }
        });
    }
});

// Service Worker Registration
if ('serviceWorker' in navigator) {
    window.addEventListener('load', async () => {
        try {
            const reg = await navigator.serviceWorker.register('/service-worker.js');
            console.log('SW registered:', reg.scope);
        } catch (e) {
            console.error('SW registration failed:', e);
        }
    });

    let refreshing;
    navigator.serviceWorker.addEventListener('controllerchange', () => {
        if (refreshing) return;
        refreshing = true;
        window.location.reload(true);
    });
}
