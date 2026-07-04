<?php
// Iniciar/Resumir sesión con la configuración centralizada
require_once 'includes/session_config.php';

// Si el usuario ya está logueado y NO es un cierre por timeout, redirigir al dashboard
if (isset($_SESSION['loggedin']) && $_SESSION['loggedin'] === true && (!isset($_GET['timeout']) || $_GET['timeout'] != 'true')) {
    echo "<script>window.top.location.href = 'desktop/dashboard.php';</script>";
    exit;
}

// Si se recibe el parámetro de timeout, destruir la sesión explícitamente
if (isset($_GET['timeout']) && $_GET['timeout'] == 'true') {
    session_unset();
    session_destroy();
}
$page_title = 'Iniciar Sesión';

require_once 'includes/header.php';
?>
<div id="splash-screen">
    <img src="assets/images/logo.png" alt="Logo">
</div>
<style>
    /* Splash Screen Styles */
    #splash-screen {
        display: none; /* Hidden by default */
        position: fixed;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        background-color: #003764; /* White background */
        z-index: 9999; /* Ensure it's on top */
        justify-content: center;
        align-items: center;
        flex-direction: column;
        transition: opacity 0.5s ease-in-out;
        opacity: 0; /* Start invisible for fade-in */
    }

    #splash-screen.show {
        display: flex; /* Show when 'show' class is added */
        opacity: 1;
    }

    #splash-screen img {
        width: 250px;
        height: auto;
        animation: pulse 2.5s infinite alternate;
    }

    #splash-screen p {
        margin-top: 20px;
        font-size: 1.2em;
        color: #333;
    }

    @keyframes pulse {
        0% {
            transform: scale(1);
        }
        100% {
            transform: scale(1.1);
        }
    }

    body {
        background-color: #f4f7f6; /* Un fondo claro para el panel del formulario */
        /* overflow: hidden; // Eliminado para permitir scroll en móviles cuando el teclado aparece */
    }
    .login-page-wrapper {
        display: flex;
        width: 100vw;
        height: 100vh;
    }
    .login-branding-panel {
        width: 50%;
        background-color: var(--color-primario);
        color: var(--color-blanco);
        display: flex;
        flex-direction: column;
        justify-content: center;
        align-items: center;
        padding: 0px;
        text-align: center;
    }
    .login-branding-panel h1 {
        font-family: "Helvetica Neue", sans-serif;
        font-weight: 700;
        font-size: 3rem;
        color: var(--color-blanco);
        margin: 0;
        letter-spacing: 1px;
    }
    .login-branding-panel p {
        font-size: 1.1rem;
        color: rgba(255, 255, 255, 0.8);
        max-width: 400px;
        margin-top: 15px;
        line-height: 1.6;
    }
    .login-form-panel {
        width: 50%;
        display: flex;
        justify-content: center;
        align-items: center;
        background-color: var(--color-blanco);
        animation: slideIn 0.6s ease-out;
        box-sizing: border-box; /* Clave para que el padding no cause desbordamiento en móviles */
    }
    .login-container {
        max-width: 400px;
        width: 100%;
        padding: 40px;
        box-shadow: none;
        margin: 0;
    }
    .login-container h2 {
        text-align: center;
        font-size: 2rem;
        margin-bottom: 10px;
        color: var(--color-primario);
        font-weight: 900;
    }
    .login-container .subtitle {
        text-align: center;
        color: #6c757d;
        margin-bottom: 30px;
    }
    .login-form .form-group label {
        text-align: left;
    }
    .login-form .input-with-icon {
        position: relative;
    }
    .login-form .input-with-icon .icon {
        position: absolute;
        left: 15px;
        top: 50%;
        transform: translateY(-50%);
        color: #adb5bd;
    }
    .login-form input[type="text"],
    .login-form input[type="password"] {
        padding-left: 45px;
    }
    .login-form button {
        width: 100%;
        margin-top: 10px;
    }
    .login-footer {
        text-align: center;
        margin-top: 40px;
        font-size: 0.8em;
        color: #6c757d;
    }

    @keyframes slideIn {
        from {
            transform: translateX(50px);
            opacity: 0;
        }
        to {
            transform: translateX(0);
            opacity: 1;
        }
    }

    @media (max-width: 768px) {
        .login-page-wrapper {
            flex-direction: column;
            justify-content: center; /* Centrar el formulario verticalmente */
            height: auto; /* Permitir que el contenedor crezca */
            min-height: 100vh; /* Asegurar que ocupe al menos toda la pantalla */
        }
        .login-branding-panel,
        .login-form-panel {
            width: 100%;
            height: 100vh; /* Permitir que los paneles crezcan con el contenido */
        }
        .login-branding-panel {
            display: none; /* Ocultar el panel de branding en móviles */
        }
        .login-branding-panel h1 { font-size: 2.2rem; }
        .login-branding-panel p { font-size: 0.9rem; max-width: 90%; }
        .login-form-panel {
            align-items: center; /* Centrar el formulario */
            justify-content: center; /* Forzar centrado horizontal */
            padding: 20px; /* Padding más equilibrado para no apretar el contenido */
        }
        .login-container {
            padding: 20px;
            width: 100%; /* Asegurar que el contenedor use todo el espacio del panel */
        }
        /* Cambiar color del botón volver a azul cuando el fondo es blanco */
        .btn-back-login {
            color: #003764 !important;
        }
    }

/* Toast Notifications */
#toast-container {
    position: fixed;
    top: 20px;
    right: 20px;
    left: auto;
    transform: none;
    z-index: 1000;
    display: flex;
    flex-direction: column;
    gap: 10px;
    align-items: flex-end;
}

.toast-message {
    background-color: rgba(0, 0, 0, 0.8); /* Default background, will be overridden by type-specific */
    color: white;
    padding: 10px 20px;
    border-radius: 5px;
    font-size: 0.9rem;
    opacity: 0;
    transition: opacity 0.3s ease-in-out, transform 0.3s ease-in-out;
    transform: translateY(20px);
    box-shadow: 0 2px 10px rgba(0, 0, 0, 0.2);
    min-width: 200px;
    text-align: center;
}

.toast-message.show {
    opacity: 1;
    transform: translateY(0);
}

.toast-message.toast-error {
    background-color: #dc3545; /* Red color for error toasts */
}

/* Estilos para el Modal de Timeout */
.modal-overlay {
    position: fixed; top: 0; left: 0; width: 100%; height: 100%;
    background-color: rgba(0, 0, 0, 0.6);
    display: none; justify-content: center; align-items: center;
    z-index: 10000;
}
.modal-overlay.show { display: flex; }
.modal-content {
    background-color: #fff; padding: 30px; border-radius: 10px;
    text-align: center; max-width: 400px; width: 90%;
    box-shadow: 0 4px 15px rgba(0,0,0,0.2);
}
.modal-content h3 { color: #003764; margin-top: 0; }
.modal-buttons button {
    background-color: #003764; color: white; border: none;
    padding: 10px 20px; border-radius: 5px; cursor: pointer;
    font-weight: bold; margin-top: 15px;
}
    /* Botón atrás en login (Idéntico a versión móvil) */
    .btn-back-login {
        position: absolute;
        top: 20px;
        left: 20px;
        color: rgba(255, 255, 255, 0.6);
        font-size: 2.5rem;
        text-decoration: none;
        z-index: 100;
        line-height: 0.5;
        transition: color 0.3s;
    }
    .btn-back-login:hover {
        color: white;
    }
</style>

<div class="login-page-wrapper">
    <a href="index.html" class="btn-back-login" title="Volver">&#8249;</a>
    <div class="login-branding-panel">
        <h1>Red Pastores Álvarez</h1>
        <p>Una herramienta para la edificación del cuerpo de Cristo y la extensión de Su Reino.</p>
    </div>
    <div class="login-form-panel">
        <div class="container login-container">
        <h2>Iniciar Sesión</h2>
        <p class="subtitle">Bienvenido de nuevo.</p>

        

        <form action="/desktop/api/procesar_login.php" method="post" class="login-form">
            <div class="form-group">
                <label for="username">Usuario</label>
                <div class="input-with-icon">
                    <span class="icon">👤</span>
                    <input type="text" name="username" id="username" required>
                </div>
            </div>
            <div class="form-group">
                <label for="pin">PIN (6 dígitos)</label>
                <div class="input-with-icon">
                    <span class="icon">🔒</span>
                    <input type="password" name="pin" id="pin" required maxlength="6" inputmode="numeric" pattern="\d{6}">
                </div>
            </div>
            <button type="submit">Entrar</button>
        </form>
        <div class="login-footer">
            <p>RED ÁLVAREZ BY AMWEB</p>
        </div>
        </div>
    </div>
</div>

<div id="timeout-modal" class="modal-overlay">
    <div class="modal-content">
        <h3>Sesión Cerrada</h3>
        <p>Se cerró la sesión por seguridad debido a inactividad.</p>
        <div class="modal-buttons">
            <button id="close-timeout-modal">Aceptar</button>
        </div>
    </div>
</div>

<div id="toast-container"></div>
<script>
    function showToast(message, type = 'info', duration = 5000) {
        const container = document.getElementById('toast-container');
        if (!container) return;

        const toast = document.createElement('div');
        toast.className = `toast-message toast-${type}`;
        toast.textContent = message;

        container.appendChild(toast);

        // Animate in
        setTimeout(() => {
            toast.classList.add('show');
        }, 100);

        // Animate out and remove
        setTimeout(() => {
            toast.classList.remove('show');
            toast.addEventListener('transitionend', () => {
                if (toast.parentNode === container) {
                    container.removeChild(toast);
                }
            });
        }, duration);
    }

document.addEventListener('DOMContentLoaded', function() {
    // Verificar si venimos de un timeout
    const urlParams = new URLSearchParams(window.location.search);
    if (urlParams.has('timeout')) {
        const timeoutModal = document.getElementById('timeout-modal');
        if (timeoutModal) timeoutModal.classList.add('show');
        // Limpiar la URL para que no salga el modal si refrescan
        window.history.replaceState({}, document.title, window.location.pathname);
    }
    document.getElementById('close-timeout-modal')?.addEventListener('click', () => {
        document.getElementById('timeout-modal').classList.remove('show');
    });

    setTimeout(function() {
    document.body.classList.add('fade-in');
}, 10);

        const links = document.querySelectorAll('a:not([href^="#"]):not([href^="javascript:"]):not([target="_blank"])');
        links.forEach(link => {
            link.addEventListener('click', e => {
                const href = link.getAttribute('href');
                if (href && !href.startsWith('mailto:')) {
                    e.preventDefault();
                    document.body.classList.remove('fade-in');
                    setTimeout(() => {
                        window.location.href = href;
                    }, 700);
                }
            });
        });

        const loginForm = document.querySelector('.login-form');
        const splashScreen = document.getElementById('splash-screen');

        loginForm.addEventListener('submit', function(event) {
            event.preventDefault(); // Prevent default form submission

            // Show splash screen
                    // Show splash screen (moved to success block)

            const formData = new FormData(loginForm);

            fetch('/desktop/api/api_login.php', { // <-- APUNTAMOS AL NUEVO SCRIPT
                method: 'POST',
                body: formData
            })
            .then(response => response.json()) // Assuming procesar_login.php returns JSON
            .then(data => {
                if (data.success) {
                    splashScreen.classList.add('show'); // Show splash screen on success

                    setTimeout(() => {
                        window.top.location.href = 'desktop/dashboard.php?login_success=true';
                    }, 1500); // 1.5 seconds delay for splash screen
                } else {
                    // Hide splash screen and show error
                    splashScreen.classList.remove('show');
                    showToast(data.message || 'Usuario o PIN incorrecto. Por favor, intente de nuevo.', 'error');
                }
            })
            .catch(error => {
                console.error('Error:', error);
                splashScreen.classList.remove('show');
                showToast('Ocurrió un error al intentar iniciar sesión. Por favor, intente de nuevo.', 'error');
            });
        });
    });
    </script>


<?php
// No incluimos el footer estándar para mantener la página de login limpia, ya que tiene su propio diseño.
?>
