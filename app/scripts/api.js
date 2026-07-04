/**
 * modules/api.js
 * 
 * Lógica de comunicación con el backend y gestión de sesión.
 */

async function fetchData(url, options = {}) {
    try {
        const response = await fetch(url, options);
        if (!response.ok) {
            if (response.status === 401) {
                const errorData = await response.json();
                showToast(errorData.message || 'Sesión expirada. Inicia sesión de nuevo.', 'error');
                setTimeout(() => window.location.href = 'seguimiento.php', 1500);
                throw new Error('Unauthorized');
            }
            let errorText = await response.text();
            try {
                const errorJson = JSON.parse(errorText);
                if (errorJson.message) {
                    errorText = errorJson.message;
                }
            } catch (e) {}
            throw new Error(`HTTP error! status: ${response.status}, message: ${errorText}`);
        }
        return await response.json();
    } catch (error) {
        console.error('Error fetching data:', error);
        throw error;
    }
}

function determineViewMode(user) {
    if (!user) {
        userViewMode = 'DEFAULT';
        return;
    }

    // Asegurar que roles_raw sea siempre un array para los helpers
    if (!user.roles_raw) {
        user.roles_raw = [user.rol, user.rol_secundario, user.rol_terciario].filter(Boolean);
    }

    if (hasRole('Pastor')) {
        userViewMode = 'PASTOR_FULL';
    } else if (hasRoleLike('Mayordomo') && (hasRoleLike('Coordinador') || hasRoleLike('Enlace'))) {
         userViewMode = 'MIXED';
    } else if (hasRoleLike('Mayordomo')) {
        userViewMode = 'MAYORDOMO';
    } else if (hasRoleLike('Coordinador')) {
        userViewMode = 'COORDINATOR';
    } else if (hasRoleLike('Enlace')) {
        userViewMode = 'ENLACE';
    } else if (hasRoleLike('Obrero')) {
        userViewMode = 'OBRERO';
    } else {
        userViewMode = 'DEFAULT';
    }
}


async function handleLogin(event) {
    event.preventDefault();
    clearError('login-error');

    const userInput = document.getElementById('userInput').value;
    const pin = document.getElementById('pin').value;

    if (!userInput || !pin) {
        // No alertar, simplemente ignorar si está vacío para evitar errores por auto-envío del navegador
        return;
    }

    try {
        const response = await fetch('/app/api/auth/login.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ userInput: userInput, pin: pin })
        });

        const responseText = await response.text();
        let result;

        try {
            result = JSON.parse(responseText);
        } catch (jsonError) {
            console.error("El servidor NO devolvió un JSON válido. Respuesta del servidor:", responseText);
            showError('login-error', 'Error del servidor. Revisa la consola (F12).');
            console.error('Error de parseo JSON:', jsonError);
            throw new Error('Respuesta de servidor inválida'); 
        }

        if (result.success && result.user) {
            currentUser = result.user; 
            determineViewMode(currentUser);
            
            const navOptions = getAppNavigationOptions();
            
            if (navOptions.length > 1) {
                renderHomeView(navOptions);
            } else {
                if (currentUser.rol === 'Coordinador de Evangelismo') {
                    window.location.href = 'hacedoresactivos.php';
                    return; 
                }

                if (currentUser.rol === 'Coordinador de Encuentro') {
                    window.location.href = 'encuentristas.php';
                    return; 
                }

                showView('data-view');
                if (currentUser.rol === 'Obrero') {
                    footer.classList.add('active-footer');
                } else {
                    footer.classList.remove('active-footer'); 
                }
                
                const backButtonConfig = {
                    backNavBtn: document.getElementById('back-nav-btn'),
                    detailModal: document.getElementById('detail-modal'),
                    editPersonModal: document.getElementById('edit-person-modal'),
                    closeDetailModal: typeof closeDetailModal === 'function' ? closeDetailModal : null,
                    closeEditModal: typeof closeEditModal === 'function' ? closeEditModal : null
                };
                setupAdvancedBackButton(backButtonConfig);
            }
            
            // Llamar siempre al final del login exitoso
            setupSideMenu();
            await fetchStatuses(); 
            await fetchAgeRanges(); 

            if (window.checkAndEnsureNotifications && window.swRegistration) {
                window.checkAndEnsureNotifications(window.swRegistration);
            }

            // --- DEEP LINKING (Navegación directa desde el Portal) ---
            const urlParams = new URLSearchParams(window.location.search);
            const target = urlParams.get('target');
            if (target && typeof handleMenuNavigation === 'function') {
                handleMenuNavigation(target);
            } else {
                fetchAndRenderData();
            }
        } else {
            showError('login-error', result.message || 'Usuario o PIN incorrectos.');
        }
    } catch (error) {
        if (error.message !== 'Respuesta de servidor inválida') {
            showError('login-error', error.message.includes("HTTP error") ? "Error de conexión o del servidor." : error.message);
        }
        console.error('Error en handleLogin:', error);
    }
}

async function checkSession() {
    try {
        const response = await fetchData(`/app/api/auth/session.php?_=${new Date().getTime()}`);
        
        if (response.loggedIn && response.user) {
            currentUser = response.user;
            determineViewMode(currentUser);

            const navOptions = getAppNavigationOptions();
            
            if (navOptions.length > 1 && !localStorage.getItem('lastActiveFooterButton')) {
                renderHomeView(navOptions);
            } else {
                if (currentUser.rol === 'Coordinador de Evangelismo') {
                    window.location.href = 'hacedoresactivos.php';
                    return; 
                }
                if (currentUser.rol === 'Coordinador de Encuentro') {
                    window.location.href = 'encuentristas.php';
                    return; 
                }

                const lastActiveButtonId = localStorage.getItem('lastActiveFooterButton') || 'alcance-btn';
                
                if (lastActiveButtonId === 'alcance-btn') currentEtapa = 'alcance';
                else if (lastActiveButtonId === 'acompanamiento-btn') currentEtapa = 'acompanamiento';
                else if (lastActiveButtonId === 'formacion-btn') currentEtapa = 'formacion';

                let viewToShow = 'data-view';
                if (lastActiveButtonId === 'calendario-btn') viewToShow = 'calendario-view';
                
                showView(viewToShow);
                if (currentUser.rol === 'Obrero') {
                    footer.classList.add('active-footer');
                } else {
                    footer.classList.remove('active-footer'); 
                }
                
                updateActiveFooterButton(lastActiveButtonId);
                await fetchStatuses();
                await fetchAgeRanges();
                
                const backButtonConfig = {
                    backNavBtn: document.getElementById('back-nav-btn'),
                    detailModal: document.getElementById('detail-modal'),
                    editPersonModal: document.getElementById('edit-person-modal'),
                    closeDetailModal: typeof closeDetailModal === 'function' ? closeDetailModal : null,
                    closeEditModal: typeof closeEditModal === 'function' ? closeEditModal : null
                };
                setupAdvancedBackButton(backButtonConfig);
            }

            // Llamar siempre al validar sesión
            setupSideMenu();
            if (window.checkAndEnsureNotifications && window.swRegistration) {
                window.checkAndEnsureNotifications(window.swRegistration);
            }

            // --- DEEP LINKING (Navegación directa desde el Portal) ---
            const urlParams = new URLSearchParams(window.location.search);
            const target = urlParams.get('target');
            if (target && typeof handleMenuNavigation === 'function') {
                handleMenuNavigation(target);
            } else {
                fetchAndRenderData();
            }
        } else {
            showView('login-view');
        }
    } catch (e) {
        console.error('Error checking session:', e);
        showView('login-view');
    }
}

// --- EXPOSICIÓN AL OBJETO WINDOW ---
window.fetchData = fetchData;
window.determineViewMode = determineViewMode;
window.handleLogin = handleLogin;
window.checkSession = checkSession;
