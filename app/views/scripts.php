<script>
    document.addEventListener('DOMContentLoaded', () => {
        // --- SELECTORES COMUNES ---
        const btnBiometric = document.getElementById('btn-biometric-login');
        const btnLogin = document.querySelector('.btn-login');
        const containerBiometric = document.getElementById('biometric-container');
        const switchCheck = document.getElementById('activate-bio-check');
        const registerWrapper = document.getElementById('bio-register-wrapper');
        const forgetWrapper = document.getElementById('bio-forget-wrapper');
        const btnForgetBio = document.getElementById('btn-forget-bio');
        const userInput = document.getElementById('userInput');
        const pinInput = document.getElementById('pin');
        
        const notifyModal = document.getElementById('notification-confirm-modal');
        const notifyYesBtn = document.getElementById('notify-confirm-yes-btn');
        const notifyLaterBtn = document.getElementById('notify-confirm-later-btn');
        const btnManualNotifyEls = document.querySelectorAll('.btn-manual-notify');
        const badgeEls = document.querySelectorAll('.notification-badge');
        
        const dataView = document.getElementById('data-view');
        
        const notesLink = document.getElementById('notes-link');
        const notesModal = document.getElementById('notes-modal');
        const closeNotesBtn = document.getElementById('close-notes-modal');
        const saveNotesBtn = document.getElementById('save-notes-btn');
        const notesTextarea = document.getElementById('notes-textarea');
        const notesStatus = document.getElementById('notes-status');



        // --- BIOMETRÍA ---
        window.toggleInterface = () => {
            const hasRegisteredBio = localStorage.getItem('biometric_token') !== null;
            const isNativeApp = typeof Android !== 'undefined';
            
            if ((window.PublicKeyCredential || isNativeApp) && containerBiometric) {
                containerBiometric.style.display = 'block';
                if (registerWrapper) registerWrapper.style.display = hasRegisteredBio ? 'none' : 'block';
                if (forgetWrapper) forgetWrapper.style.display = hasRegisteredBio ? 'block' : 'none';
            }
            if (switchCheck && btnLogin && btnBiometric) {
                const hasBioToken = localStorage.getItem('biometric_token') !== null;
                const modeRegister = switchCheck.checked;
                
                // Ya no deshabilitamos el botón de Ingresar
                btnLogin.disabled = false;
                btnLogin.style.opacity = '1';
                
                // El botón de huella solo aparece si ya hay un token guardado Y no estamos en modo registro
                btnBiometric.disabled = !hasBioToken || modeRegister;
                btnBiometric.style.opacity = (hasBioToken && !modeRegister) ? '1' : '0.3';
            }
        };
        if (switchCheck) switchCheck.addEventListener('change', window.toggleInterface);
        if (btnForgetBio) btnForgetBio.addEventListener('click', () => {
            if(confirm('¿Eliminar huella guardada?')) {
                localStorage.removeItem('biometric_token');
                localStorage.removeItem('biometric_user_id');
                window.toggleInterface();
            }
        });
        window.toggleInterface();

        if (btnBiometric) {
            btnBiometric.addEventListener('click', async (e) => {
                e.preventDefault();
                if (btnBiometric.disabled) return;

                // --- SOPORTE NATIVO ANDROID ---
                if (typeof Android !== 'undefined') {
                    if (switchCheck.checked) {
                        // En modo registro, simplemente avisamos que debe loguearse con PIN una vez
                        showLocalToast("Para activar la huella, ingresa con tu PIN primero.");
                        switchCheck.checked = false;
                        window.toggleInterface();
                    } else {
                        // Lanzar sensor nativo
                        Android.authenticateBiometric();
                    }
                    return;
                }

                // --- SOPORTE WEBAUTHN (Navegador Estándar) ---
                if (switchCheck.checked) {
                    // Registro
                    const user = userInput.value;
                    const pass = pinInput.value;
                    if(!user || !pass) return showLocalToast('Usuario y contraseña requeridos');
                    try {
                        const loginResp = await fetch('/app/api/auth/webauthn.php?action=validate_user', {
                            method: 'POST',
                            headers: {'Content-Type': 'application/json'},
                            body: JSON.stringify({ user, pass })
                        });
                        const loginResult = await loginResp.json();
                        if (!loginResult.success) throw new Error(loginResult.message);
                        
                        const challengeResp = await fetch('/app/api/auth/webauthn.php?action=register_challenge');
                        const options = await challengeResp.json();
                        options.challenge = base64urlToBuffer(options.challenge);
                        options.user.id = base64urlToBuffer(options.user.id);
                        
                        const credential = await navigator.credentials.create({ publicKey: options });
                        const verifyResp = await fetch('/app/api/auth/webauthn.php?action=register_verify', {
                            method: 'POST',
                            headers: {'Content-Type': 'application/json'},
                            body: JSON.stringify({
                                id: credential.id,
                                rawId: bufferToBase64url(credential.rawId),
                                type: credential.type,
                                response: {
                                    clientDataJSON: bufferToBase64url(credential.response.clientDataJSON),
                                    attestationObject: bufferToBase64url(credential.response.attestationObject)
                                }
                            })
                        });
                        if ((await verifyResp.json()).success) {
                            localStorage.setItem('device_has_biometrics', 'true');
                            window.location.reload();
                        }
                    } catch (err) { showLocalToast(err.message); }
                } else {
                    // Login
                    try {
                        const resp = await fetch('/app/api/auth/webauthn.php?action=login_challenge');
                        const options = await resp.json();
                        options.challenge = base64urlToBuffer(options.challenge);
                        const credential = await navigator.credentials.get({ publicKey: options });
                        const verifyResp = await fetch('/app/api/auth/webauthn.php?action=login_verify', {
                            method: 'POST',
                            headers: {'Content-Type': 'application/json'},
                            body: JSON.stringify({
                                id: credential.id,
                                rawId: bufferToBase64url(credential.rawId),
                                type: credential.type,
                                response: {
                                    clientDataJSON: bufferToBase64url(credential.response.clientDataJSON),
                                    authenticatorData: bufferToBase64url(credential.response.authenticatorData),
                                    signature: bufferToBase64url(credential.response.signature),
                                    userHandle: credential.response.userHandle ? bufferToBase64url(credential.response.userHandle) : null
                                }
                            })
                        });
                        if ((await verifyResp.json()).success) window.location.reload();
                    } catch (err) { console.error(err); }
                }
            });
        }

        // --- PULL TO REFRESH ---
        let touchStart = 0;
        let pullDistance = 0;
        const ptrLoader = document.getElementById('ptr-loader');
        const pullThreshold = 80;

        document.addEventListener('touchstart', (e) => {
            if (window.scrollY > 0) return;
            touchStart = e.touches[0].pageY;
        }, { passive: true });

        document.addEventListener('touchmove', (e) => {
            if (!touchStart || !ptrLoader) return;
            pullDistance = Math.max(0, (e.touches[0].pageY - touchStart) * 0.5);
            if (pullDistance > 10) {
                ptrLoader.classList.add('pulling');
                ptrLoader.style.transform = `translateY(${Math.min(pullDistance - 80, 0)}px)`;
                ptrLoader.style.opacity = Math.min(pullDistance / pullThreshold, 1);
            }
        }, { passive: true });

        document.addEventListener('touchend', async () => {
            if (!touchStart || !ptrLoader) return;
            ptrLoader.classList.remove('pulling');
            if (pullDistance >= pullThreshold) {
                ptrLoader.classList.add('loading');
                ptrLoader.style.transform = `translateY(40px)`;
                try {
                    const activeViewId = document.querySelector('.view.active')?.id;
                    if (activeViewId === 'data-view' && typeof fetchAndRenderData === 'function') await fetchAndRenderData();
                    else if (activeViewId === 'notifications-view' && typeof fetchNotifications === 'function') await fetchNotifications();
                    else await updateNotificationBadge();
                } catch (e) {} finally {
                    setTimeout(() => {
                        ptrLoader.classList.remove('loading');
                        ptrLoader.style.transform = `translateY(-100%)`;
                    }, 500);
                }
            } else { ptrLoader.style.transform = `translateY(-100%)`; }
            touchStart = 0;
        });

        // --- NOTAS ---
        if (notesLink) {
            notesLink.addEventListener('click', async (e) => {
                e.preventDefault();
                const almaId = document.getElementById('seguimiento-alma-id')?.value;
                if (!almaId) return;
                notesTextarea.value = '...';
                notesModal.classList.add('show');
                try {
                    const res = await fetch(`/app/api/almas/notes.php?alma_id=${almaId}`);
                    const data = await res.json();
                    notesTextarea.value = data.notas || '';
                } finally { notesTextarea.focus(); }
            });
        }
        if (closeNotesBtn) closeNotesBtn.addEventListener('click', () => notesModal.classList.remove('show'));
        if (saveNotesBtn) {
            saveNotesBtn.addEventListener('click', async () => {
                const almaId = document.getElementById('seguimiento-alma-id').value;
                if (!almaId) return;
                
                saveNotesBtn.disabled = true;
                try {
                    const res = await fetch('/app/api/almas/notes.php', {
                        method: 'POST',
                        headers: {'Content-Type': 'application/json'},
                        body: JSON.stringify({ alma_id: almaId, notas: notesTextarea.value })
                    });
                    const result = await res.json();
                    if (result.success) {
                        if (typeof showToast === 'function') {
                            showToast('Notas actualizadas correctamente', 'success');
                        }
                        notesModal.classList.remove('show');
                    } else {
                        if (typeof showToast === 'function') {
                            showToast('Error al guardar notas: ' + (result.message || 'Desconocido'), 'error');
                        }
                    }
                } catch (e) {
                    if (typeof showToast === 'function') {
                        showToast('Error de conexión al guardar notas', 'error');
                    }
                } finally { 
                    saveNotesBtn.disabled = false; 
                }
            });
        }

        // --- LISTENERS FINALES ---
        if (notifyYesBtn) notifyYesBtn.addEventListener('click', enableNotifications);
        if (notifyLaterBtn) notifyLaterBtn.addEventListener('click', () => {
            notifyModal.classList.remove('show');
            sessionStorage.setItem('notification_prompt_dismissed', 'true');
        });

        btnManualNotifyEls.forEach(btn => {
            btn.addEventListener('click', (e) => {
                e.stopPropagation();
                // Si estamos en la APK (Android nativo), entramos directo
                if (window.Android) {
                    showNotificationView();
                    return;
                }
                
                if (Notification.permission === 'granted') showNotificationView();
                else enableNotifications();
            });
        });

        if ('serviceWorker' in navigator) {
            window.addEventListener('swRegistered', () => checkAndEnsureNotifications());
            navigator.serviceWorker.addEventListener('message', (event) => {
                if (event.data?.type === 'PUSH_RECEIVED') {
                    showLocalToast(`🔔 ${event.data.title}`);
                    updateNotificationBadge();
                }
            });
        }

        // Observer para auto-sincronizar notificaciones tras login
        const dataViewObserver = new MutationObserver((mutations) => {
            if (dataView?.classList.contains('active')) checkAndEnsureNotifications();
        });
        if (dataView) dataViewObserver.observe(dataView, { attributes: true });
    });

    const v = '3.24';
    document.write('<script src="scripts/modules/notifications.js?v=' + v + '"><\/script>');
    document.write('<script src="scripts/modules/utils.js?v=' + v + '"><\/script>');
    document.write('<script src="scripts/modules/state.js?v=' + v + '"><\/script>');
    document.write('<script src="scripts/modules/api.js?v=' + v + '"><\/script>');
    document.write('<script src="scripts/modules/navigation.js?v=' + v + '"><\/script>');
    document.write('<script src="scripts/modules/render.js?v=' + v + '"><\/script>');
    document.write('<script src="scripts/seguimiento.js?v=' + v + '"><\/script>');
    document.write('<script src="scripts/lamparas_reporte.js?v=' + v + '"><\/script>');
    document.write('<script src="scripts/pwa-updater.js?v=' + v + '"><\/script>');
</script>