(function() {
    // 1. Inyectar Estilos del Modal
    const style = document.createElement('style');
    style.textContent = `
        #pwa-update-modal {
            position: fixed; top: 0; left: 0; width: 100%; height: 100%;
            background-color: rgba(0, 35, 60, 0.95);
            display: none; justify-content: center; align-items: center;
            z-index: 20000; font-family: sans-serif;
        }
        #pwa-update-modal.show { display: flex; }
        .pwa-modal-content {
            background-color: #ffffff; padding: 30px; border-radius: 15px;
            text-align: center; max-width: 90%; width: 320px;
            box-shadow: 0 10px 25px rgba(0,0,0,0.5); color: #333;
        }
        .pwa-modal-header h2 { color: #003764; margin: 0 0 15px 0; font-size: 1.2rem; }
        .pwa-modal-body p { font-size: 1rem; margin-bottom: 25px; color: #555; }
        #btn-pwa-update {
            background-color: #00ddffdb; color: white; border: none;
            padding: 15px 0; border-radius: 10px; font-weight: bold;
            cursor: pointer; width: 100%; font-size: 1rem;
            text-transform: uppercase; transition: background-color 0.3s;
        }
        #btn-pwa-update:hover { background-color: #01aac4db; }
    `;
    document.head.appendChild(style);

    // 2. Inyectar HTML del Modal
    if (!document.getElementById('pwa-update-modal')) {
        const modalDiv = document.createElement('div');
        modalDiv.id = 'pwa-update-modal';
        modalDiv.innerHTML = `
            <div class="pwa-modal-content">
                <div class="pwa-modal-header"><h2>ACTUALIZACIÓN</h2></div>
                <div class="pwa-modal-body">
                    <p>Hay una nueva versión disponible.</p>
                    <button id="btn-pwa-update">ACTUALIZAR AHORA</button>
                </div>
            </div>
        `;
        document.body.appendChild(modalDiv);
    }

    // 3. Lógica del Service Worker
    if ('serviceWorker' in navigator) {
        let refreshing;
        const hasController = !!navigator.serviceWorker.controller;

        navigator.serviceWorker.addEventListener('controllerchange', () => {
            if (refreshing) return;
            // Solo recargar si ya había un controlador activo previamente (es decir, es una actualización, no una instalación inicial)
            if (!hasController) {
                console.log("SW: Primera instalación, omitiendo recarga.");
                return;
            }
            refreshing = true;
            window.location.reload();
        });

        const CURRENT_VERSION = '3.24';

        async function checkServerVersion(reg) {
            try {
                const res = await fetch(`/app/version.json?_=${new Date().getTime()}`, { cache: 'no-store' });
                if (!res.ok) return;
                const data = await res.json();
                if (data.version && data.version !== CURRENT_VERSION) {
                    console.log("PWA: Nueva versión detectada en servidor:", data.version);
                    if (reg) {
                        await reg.update();
                    }
                }
            } catch (e) {
                console.warn("PWA: Error al verificar versión:", e);
            }
        }

        navigator.serviceWorker.register('/service-worker.js').then(reg => {
            const invokeUpdate = () => {
                const modal = document.getElementById('pwa-update-modal');
                const btn = document.getElementById('btn-pwa-update');
                modal.classList.add('show');
                
                btn.addEventListener('click', () => {
                    if (reg.waiting) {
                        reg.waiting.postMessage({ type: 'SKIP_WAITING' });
                        btn.disabled = true;
                        btn.textContent = 'Actualizando...';
                    }
                }, { once: true });
            };

            if (reg.waiting) invokeUpdate();
            
            reg.addEventListener('updatefound', () => {
                const newWorker = reg.installing;
                newWorker.addEventListener('statechange', () => {
                    if (newWorker.state === 'installed' && navigator.serviceWorker.controller) {
                        invokeUpdate();
                    }
                });
            });

            // Disparar evento personalizado para que otros scripts (como notificaciones) puedan usar el registro
            window.dispatchEvent(new CustomEvent('swRegistered', { detail: reg }));

            // Ejecutar chequeo inicial
            checkServerVersion(reg);

            // Polling de versión cada 5 minutos
            setInterval(() => checkServerVersion(reg), 5 * 60 * 1000);

            // Chequeo cuando la app recobra visibilidad / foco
            document.addEventListener('visibilitychange', () => {
                if (document.visibilityState === 'visible') {
                    checkServerVersion(reg);
                }
            });

        }).catch(err => console.error('SW Register Error:', err));
    }
})();