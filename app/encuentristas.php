<?php
// PHP en la parte superior para iniciar la sesión antes del HTML
session_start();

// Roles autorizados para ver esta página
$authorized_roles = ['Coordinador de Encuentro', 'Pastor']; // Añade otros roles si es necesario

// Si no hay sesión o el rol del usuario no está en la lista de autorizados, redirigir.
if (!isset($_SESSION['user_rol']) || !in_array($_SESSION['user_rol'], $authorized_roles)) {
    header('Location: /app/seguimiento.php'); // Redirige a la página de login principal
    exit;
}

require_once '../includes/db_connection.php'; // Assuming db_connection.php is in ../includes

$evento_activo_id = 'null'; // Default to null
try {
    $evento_sql = "SELECT id FROM ENCUENTROS WHERE culminado = 0 LIMIT 1";
    $result = $conn->query($evento_sql);
    if ($result && $result->num_rows > 0) {
        $evento_activo = $result->fetch_assoc();
        $evento_activo_id = $evento_activo['id'];
    }
} catch (Exception $e) {
    error_log("Error fetching active event for encuentristas.php: " . $e->getMessage());
} finally {
    if (isset($conn)) $conn->close();
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=no">
    <title>Sistema Vida - Encuentristas</title> 
    <link rel="manifest" href="../manifest.json">
    <meta name="theme-color" content="#003764"/>
    <link rel="apple-touch-icon" href="../assets/images/logo_vida_192.png">
    <style>
        /* --- ESTILOS OPTIMIZADOS --- */
        :root {
            --primary-color: #003764;
            --secondary-color: #007bff;
            --background-color: #f4f7f6;
            --card-background: #ffffff;
            --text-color: #333;
            --text-light: #6c757d;
            --error-color: #dc3545;
        }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif; background-color: var(--background-color); color: var(--text-color); line-height: 1.6; }
        .view { display: none; }
        .view.active { display: block; min-height: 100vh; }
        
        /* --- INICIO: ESTILOS PARA BOTONERA DE VISTA --- */
        .header-switch {
            display: flex;
            justify-content: center;
            padding: 10px;
            gap: 10px;
            background-color: var(--background-color);
        }
        .header-switch-btn { background-color: #e9ecef; color: var(--text-light); border: none; padding: 8px 15px; border-radius: 20px; font-weight: 600; cursor: pointer; display: flex; align-items: center; gap: 8px; transition: background-color 0.3s, color 0.3s; }
        .header-switch-btn.active { background-color: var(--primary-color); color: white; }
        .header-switch-btn img { height: 16px; filter: grayscale(1); }
        .header-switch-btn.active img { filter: none; }
        /* Estilo para los botones de filtro de candidatos (Acompañamiento/Formación) */
                .view-switch {
            display: flex;
            justify-content: center;
            padding: 10px;
            gap: 10px;
            background-color: var(--background-color);
        }
        .view-switch-btn { background-color: #e9ecef; color: var(--text-light); border: none; padding: 8px 15px; border-radius: 20px; font-weight: 600; cursor: pointer; display: flex; align-items: center; gap: 8px; transition: background-color 0.3s, color 0.3s; }
        .view-switch-btn.active { background-color: var(--primary-color); color: white; }
        .view-switch-btn img { height: 16px; filter: grayscale(1); }
        .view-switch-btn.active img { filter: none; }

        /* Login */
        #login-view { background-color: var(--primary-color); }
        .login-container { display: flex; flex-direction: column; align-items: center; justify-content: center; height: 100vh; padding: 20px; color: white; }
        .login-container .logo { scale: 0.65; margin-bottom: 0px; }
        .login-container h1 { font-size: 1.5rem; margin-bottom: 5px; }
        input { background-color: rgba(255, 255, 255, 0.15); color: white; width: 100%; outline: none; padding: 14px 20px; border: none; border-radius: 10px; font-size: 1rem; margin-bottom: 15px; }
        .btn-login { background-color: #00ddffdb; color: white; font-weight: bold; cursor: pointer; border: none; border-radius: 10px; font-size: 1rem; width: 100%; padding: 14px 20px; }
        .error-message { color: var(--error-color); text-align: center; margin-top: 20px; }
        
        /* Header and Main */
        .app-header { background-color: var(--primary-color); color: white; padding: 15px 20px; display: flex; justify-content: space-between; align-items: center; position: fixed; top: 0; width: 100%; height: 56px; z-index: 20; }
        .user-info { font-size: 1.1rem; font-weight: bold; }
        .app-main { padding-top: 56px; background-color: var(--background-color); min-height: calc(100vh - 56px); }
        .section-title { padding: 15px 20px; font-size: 1.3rem; color: var(--text-color); font-weight: 500; }
        .btn-logout { background-color: #00ddffdb; color: white; border: none; padding: 8px 12px; border-radius: 8px; font-weight: bold; }
        .header-controls { display: flex; align-items: center; }

        /* Loader */
        .loader { border: 5px solid #f3f3f3; border-top: 5px solid var(--secondary-color); border-radius: 50%; width: 40px; height: 40px; animation: spin 1s linear infinite; margin: 30px auto; }
        @keyframes spin { 0% { transform: rotate(0deg); } 100% { transform: rotate(360deg); } }

        /* Hierarchy List */
        .supervision-list { display: flex; flex-direction: column; gap: 12px; padding: 15px 20px; }
        .person-item { display: flex; align-items: center; background-color: var(--card-background); padding: 15px; border-radius: 10px; box-shadow: 0 2px 6px rgba(0,0,0,0.08); cursor: pointer; border-left: 5px solid transparent; }
        .avatar { width: 48px; height: 48px; border-radius: 50%; color: white; font-size: 1.1rem; font-weight: bold; display: flex; justify-content: center; align-items: center; margin-right: 15px; flex-shrink: 0; }
        .person-details { flex-grow: 1; }
        .person-name { font-weight: 600; font-size: 1.1rem; }
        .person-role { font-size: 0.9em; color: var(--text-light); margin-top: 2px; }
        .person-count { margin-left: auto; font-size: 0.9em; font-weight: bold; color: #fff; background-color: var(--secondary-color); padding: 5px 12px; border-radius: 20px; flex-shrink: 0; }
        .btn-back { background-color: transparent; color: white; border: none; cursor: pointer; font-size: 1.8rem; line-height: 1; padding: 0 10px 0 0; margin-right: 5px; font-weight: bold; display: none; text-decoration: none; }
        .dot { width: 8px; height: 8px; border-radius: 50%; display: inline-block; margin-left: 5px; }
        .dot-green { background-color: #28a745; }
        .dot-yellow { background-color: #ffc107; }
        .dot-red { background-color: #dc3545; }
        .dot-naranja { background-color: #ff8c00; }
        .dot-morado { background-color: #800080; }
        .dot-turquesa { background-color: #40e0d0; } 
        .dot-naranja { background-color: #ff8c00; }
        .dot-morado { background-color: #800080; }
        .dot-turquesa { background-color: #40e0d0; } 
        /* --- CLASES DE COLORES POR ESTATUS --- */
        .dot-naranja { background-color: #ff8c00; }
        .dot-morado { background-color: #800080; }
        .dot-turquesa { background-color: #40e0d0; } 

        /* --- ESTILOS PARA EL FOOTER --- */
        .app-footer {
            position: fixed;
            bottom: 0;
            left: 0;
            width: 100%;
            background-color: var(--primary-color);
            display: flex;
            justify-content: space-around;
            box-shadow: 0 -2px 8px rgba(0,0,0,0.1);
            z-index: 20;
            height: 60px;
            padding: 5px 0;
        }
        .footer-btn {
            flex-grow: 1; display: flex; flex-direction: column; align-items: center; justify-content: center;
            color: #ffffff; background: none; border: none; cursor: pointer; font-size: 0.85rem;
            transition: color 0.2s ease; outline: none; gap: 3px;
        }
        .footer-btn.active { color: #00ddffdb; }
        .footer-btn img { height: 24px; width: auto; }

        /* --- FIN CLASES DE COLORES POR ESTATUS --- */

        /* Modal */
        .modal-overlay { position: fixed; top: 0; left: 0; width: 100%; height: 100%; background-color: rgba(0, 0, 0, 0.6); display: flex; justify-content: center; align-items: flex-end; visibility: hidden; opacity: 0; transition: opacity 0.2s ease, visibility 0.2s ease; z-index: 40; }
        .modal-overlay.show { visibility: visible; opacity: 1; }
        .modal-content { background-color: var(--card-background); width: 100%; max-width: 550px; border-top-left-radius: 20px; border-top-right-radius: 20px; padding: 20px; transform: translateY(100%); transition: transform 0.3s ease-out; box-shadow: 0 -5px 15px rgba(0,0,0,0.15); position: relative; }
        .modal-overlay.show .modal-content { transform: translateY(0); }
        .modal-close-btn { position: absolute; top: 10px; right: 15px; background: none; border: none; font-size: 2rem; color: var(--text-light); cursor: pointer; }
        .avatar-large { width: 80px; height: 80px; border-radius: 50%; font-size: 2rem; font-weight: bold; color: white; display: flex; justify-content: center; align-items: center; margin-bottom: 10px; }
        .detail-item { display: flex; align-items: center; padding: 4px 0; font-size: 1rem; }
        .detail-item > strong { flex-shrink: 0; width: 150px; color: var(--text-light); }
        .status-select { width: 100%; padding: 8px; border-radius: 5px; border: 1px solid #ccc; font-size: 1rem; }
        .phone-actions img { width: 28px; height: 28px; }
        .btn-save { padding: 10px 20px; border: none; border-radius: 8px; background-color: var(--primary-color); color: white; font-weight: bold; width: 100%; margin-top: 15px; }
        .form-group textarea { width: 100%; padding: 12px; border-radius: 8px; border: 1px solid #ccc; resize: vertical; min-height: 60px; font-size: 1em; }
        .btn-confirm-yes { background-color: #28a745; color: white; padding: 12px 25px; border: none; border-radius: 8px; font-weight: bold; cursor: pointer; flex-grow: 1; }
        .btn-confirm-no { background-color: #dc3545; color: white; padding: 12px 25px; border: none; border-radius: 8px; font-weight: bold; cursor: pointer; flex-grow: 1; }
        .modal-actions { display: flex; justify-content: space-around; gap: 15px; margin-top: 20px; }
    </style>
</head>
<body>

    <div id="login-view" class="view active">
        <div class="login-container">
            <div class="logo">
                <img src="../assets/images/logo192.png" alt="Sistema Vida Logo">
            </div>
            <h1>Encuentristas</h1>
            <p>Ingresa tus credenciales de Coordinador o Enlace de Acompañamiento.</p>
            <form id="login-form">
                <input type="text" id="userInput" name="userInput" placeholder="Usuario / ID" required>
                <input type="password" id="pin" name="pin" placeholder="PIN" required>
                <button type="submit" class="btn-login">Ingresar</button>
                <p id="login-error" class="error-message"></p>
            </form>
        </div>
    </div>

    <div id="supervision-view" class="view">
        <header class="app-header">
            <div class="header-controls">
                <a href="#" id="supervision-back-btn" class="btn-back" style="display: none;">&#8249;</a>
                <div class="user-info">
                    <span id="supervision-user-greeting">¡Hola!</span>
                </div>
            </div>
            <button id="supervision-logout-btn" class="btn-logout">
                <img src="../assets/images/salir_normal.png" alt="Logout" height="28" width="28">
            </button>
        </header>
        <main class="app-main">
            <!-- INICIO: BOTONERA DE FILTRO (Candidatos) -->
            <div id="candidatos-filter-header" class="header-switch">
                <button id="btn-view-acompanamiento" class="view-switch-btn active">
                    <img src="../assets/images/acompanamiento_activo.png" alt="Acompañamiento"> Pre-Encuentro
                </button>
                <button id="btn-view-formacion" class="view-switch-btn">
                    <img src="../assets/images/formacion_normal.png" alt="Formación"> Repiten
                </button>
            </div>
            <!-- FIN: BOTONERA DE FILTRO (Candidatos) -->
            <h2 id="supervision-title" class="section-title">Lista de Encuentristas</h2>
            <div id="supervision-list" class="supervision-list">
                <div class="loader"></div>
            </div>
        </main>
    </div>

    <div id="status-confirm-modal" class="modal-overlay">
        <div class="modal-content">
            <div class="modal-header">
                <h2 id="confirm-question"></h2>
            </div>
            <div class="modal-body">
                <div class="modal-actions">
                    <button id="confirm-yes-btn" class="btn-confirm-yes">Sí</button>
                    <button id="confirm-no-btn" class="btn-confirm-no">No</button>
                </div>
            </div>
        </div>
    </div>

    <div id="detail-modal" class="modal-overlay">
        <div class="modal-content">
            <button class="modal-close-btn">&times;</button>
            <div class="modal-header">
                <div id="modal-header-content">
                    <div id="modal-avatar" class="avatar-large"></div>
                    <h2 id="modal-name"></h2>
                    <a id="edit-alma-link" href="#" class="btn-edit-alma" title="Editar Persona"><i class="fas fa-pencil-alt"></i></a>
                </div>
            </div>
            <div class="modal-body">
                <div class="detail-item phone-details">
                    <span class="phone-info" style="display: flex; align-items: center;">
                        <strong>Teléfono:&nbsp;</strong>
                        <span id="modal-phone"></span>
                    </span>
                    <div class="phone-actions">
                        <a id="whatsapp-link" href="#" target="_blank">
                            <img src="../assets/images/wicon.svg" alt="WhatsApp">
                        </a>
                        <a id="call-link" href="#">
                            <img src="../assets/images/picon.svg" alt="Llamar">
                        </a>
                    </div>
                </div>
                <div class="detail-item">
                    <!-- Contenedor para campos específicos que se mostrarán/ocultarán -->
                    <div id="modal-specific-fields">
                        <!-- Campos para Candidatos -->
                        <div id="modal-last-contact-container" class="detail-item specific-field" style="display: none;">
                            <strong>Último Contacto:&nbsp;</strong><span id="modal-last-contact"></span>
                        </div>
                        <div id="modal-status-container" class="detail-item specific-field" style="display: none;">
                            <strong>Estatus:&nbsp;</strong><div id="modal-status-select-wrapper"></div>
                        </div>
                        <div id="modal-date-container" class="detail-item specific-field" style="display: none;">
                            <strong>Último Estatus:&nbsp;</strong><span id="modal-date"></span>
                        </div>

                        <!-- Campos para Confirmados -->
                        <div id="pago-container" class="detail-item specific-field" style="display: none;">
                            <strong>Pago:&nbsp;</strong>
                            <select id="modal-pago" class="status-select">
                                <option value="">Seleccione</option>
                                <option value="Efectivo">Efectivo</option>
                                <option value="Pagomovil">Pagomovil</option>
                            </select>
                        </div>
                        <div id="referencia-container" class="detail-item specific-field" style="display: none;">
                            <strong>Referencia:&nbsp;</strong>
                            <input type="text" id="modal-referencia" class="status-select" placeholder="Número de referencia">
                        </div>
                        <div id="asistio-container" class="detail-item specific-field" style="display: none;">
                            <strong>Asistió:&nbsp;</strong>
                            <select id="modal-asistio" class="status-select">
                                <option value="0">No</option>
                                <option value="1">Sí</option>
                            </select>
                        </div>
                    </div>

                    <div id="seguimiento-section">
                        <form id="modal-seguimiento-form">
                            <input type="hidden" id="seguimiento-alma-id" name="alma_id">
                            <div class="form-group" style="margin-top: 15px;">
                               <label for="modal-observaciones-input" class="etiqueta-negrita">Observaciones (Solo lectura):</label>
                                <textarea id="modal-observaciones-input" placeholder="Observaciones..." readonly></textarea>
                            </div>
                            <button type="button" id="save-seguimiento-btn" class="btn-save" disabled style="display: none;">Guardar</button>
                        </form>
                    </div>
                </div> <!-- Cierre del detail-item que envuelve todo -->
            </div>
        </div>
    </div>
    
    <!-- INICIO: FOOTER DE NAVEGACIÓN -->
    <footer class="app-footer">
        <button class="footer-btn active" id="btn-candidatos">
            <img src="../assets/images/formacion_normal.png" alt="Candidatos">
            <span>Candidatos</span>
        </button>
        <button class="footer-btn" id="btn-confirmados">
            <img src="../assets/images/acompanamiento_activo.png" alt="Confirmados">
            <span>Confirmados</span>
        </button>
    </footer>
    <!-- FIN: FOOTER DE NAVEGACIÓN -->


    <div id="toast-container"></div>

    <script src="/app/scripts/pwa-updater.js"></script>
<script>
    // --- ESTADO GLOBAL ---
    let currentUser = null; // Se llenará con la sesión
    let allStatuses = {}; // Para almacenar los estatus de Acompañamiento permitidos
    let allEncuentristas = []; // Almacenará todos los datos del API
    let eventoActivoId = <?php echo json_encode($evento_activo_id); ?>; // Pass PHP variable
    let listType = 'candidatos'; // 'candidatos' o 'confirmados'
    let candidateView = 'acompanamiento'; // 'acompanamiento' o 'formacion'
    let currentActiveView = 'login-view';

    // --- INICIALIZACIÓN DE VARIABLES CRÍTICAS DEL SERVIDOR ---
    <?php 
    if (isset($_SESSION['user_id']) && $_SESSION['user_id'] !== null) {
    ?>
        currentUser = {
            id: <?php echo json_encode($_SESSION['user_id']); ?>,
            nombre_completo: <?php echo json_encode($_SESSION['user_name']); ?>,
            rol: <?php echo json_encode($_SESSION['user_rol']); ?>,
            evento_activo_id: <?php echo json_encode($evento_activo_id); ?> // Pass PHP variable
        };
    <?php 
    } else { 
    ?>
        currentUser = { id: null, nombre_completo: 'Invitado', rol: 'Invitado' };
    <?php 
    } 
    ?>
    // --- FIN INICIALIZACIÓN DE VARIABLES CRÍTICAS ---

    // --- UTILITIES (Adaptado de coordinaciones.html) ---
    function showView(viewId) {
        document.querySelectorAll('.view').forEach(view => view.classList.remove('active'));
        document.getElementById(viewId).classList.add('active');
        currentActiveView = viewId;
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

    function getInitials(name) {
        if (!name) return '?';
        const words = name.split(' ');
        let initials = words.length > 0 && words[0] ? words[0][0] : '';
        if (words.length > 1 && words[words.length - 1]) {
            initials += words[words.length - 1][0];
        }
        return initials.toUpperCase();
    }

    function getColorForName(name) {
        const colors = ['#1abc9c', '#2ecc71', '#3498db', '#9b59b6', '#34495e', '#16a085', '#27ae60', '#2980b9', '#8e44ad', '#f1c40f', '#e67e22', '#e74c3c'];
        let hash = 0;
        if (!name || name.length === 0) return colors[0];
        for (let i = 0; i < name.length; i++) {
            hash = name.charCodeAt(i) + ((hash << 5) - hash);
        }
        return colors[Math.abs(hash) % colors.length];
    }

    function formatDateToDDMMYY(dateString) {
        if (!dateString) return '';
        const localDateString = dateString.split(' ')[0].replace(/-/g, '/');
        const date = new Date(localDateString);
        if (isNaN(date.getTime())) return '';
        const day = String(date.getDate()).padStart(2, '0');
        const month = String(date.getMonth() + 1).padStart(2, '0');
        const year = String(date.getFullYear()).slice(-2);
        return `${day}/${month}/${year}`;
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
    
    async function fetchData(url, options = {}) {
        try {
            const response = await fetch(url, options);
            
            if (response.status === 401) {
                const result = await response.json().catch(() => ({ error: 'Respuesta de autorización no es JSON' }));
                showToast(result.error || 'Sesión expirada.', 'error');
                setTimeout(() => window.location.href = 'encuentristas.html', 1500);
                throw new Error('Unauthorized');
            }
            if (!response.ok) {
                // Intenta obtener un mensaje de error del cuerpo de la respuesta
                const errorText = await response.text();
                const result = JSON.parse(errorText || '{}');
                throw new Error(result.error || `HTTP error! status: ${response.status}`);
            }
            // Si todo está bien, procesa el JSON
            const result = await response.json();
            return result;
        } catch (error) {
            console.error('Error fetching data:', error);
            throw error;
        }
    }


    // --- AUTHENTICATION & SESSION ---
    const loginForm = document.getElementById('login-form');
    if (loginForm) {
        loginForm.addEventListener('submit', handleLogin);
    }

    async function handleLogin(event) {
        event.preventDefault();
        clearError('login-error');

        const userInput = document.getElementById('userInput').value;
        const pin = document.getElementById('pin').value;

        try {
            const result = await fetchData('/app/api/api_encuentristas.php?action=login', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ userInput: userInput, pin: pin })
            });

            if (result.success && result.user) {
                currentUser = result.user; 
                document.getElementById('supervision-user-greeting').textContent = `¡Hola, ${currentUser.nombre_completo}!`;
                
                // No más jerarquía, cargamos la lista directamente
                
                showView('supervision-view');
                await fetchStatuses();
                renderHierarchy();
            } else {
                showError('login-error', result.error || 'Credenciales no válidas.');
            }
        } catch (error) {
            showError('login-error', 'Error de conexión. Inténtalo de nuevo.');
        }
    }

    async function checkSession() {
        if (!currentUser || !currentUser.id) {
            // Si la variable no fue inyectada por PHP, intentamos la verificación de sesión
            try {
                const response = await fetchData('/app/api/api_encuentristas.php?action=check_session');
                
                if (response.loggedIn && response.user) {
                    currentUser = response.user;
                } else {
                    showView('login-view');
                    return;
                }
            } catch (error) {
                showView('login-view');
                return;
            }
        }
        
        // Finalizar carga para usuario logueado
        if (currentUser.id) {
            document.getElementById('supervision-user-greeting').textContent = `¡Hola, ${currentUser.nombre_completo}!`;
            showView('supervision-view');
            await fetchStatuses();
            renderHierarchy();
        } else {
            showView('login-view');
        }
    }
    
    function logout() {
        window.location.href = '/app/api/logout.php'; // Usa el logout universal
    }

    async function fetchStatuses() {
        try {
            const data = await fetchData('/app/api/api_encuentristas.php?action=get_statuses');
            if (data.status === 'success' && data.data) {
                // allStatuses guarda solo el array de estatus permitidos
                allStatuses = data.data; 
            }
        } catch (error) {
            console.error('Error fetching statuses:', error);
        }
    }

    // --- HIERARCHY NAVIGATION AND RENDERING ---
    // REFACTORIZADO: Carga y renderiza la lista plana de encuentristas
    async function renderHierarchy() { // Mantenemos el nombre de la función por simplicidad
        const listContainer = document.getElementById('supervision-list');
        listContainer.innerHTML = '<div class="loader"></div>';

        try {
            // Llamamos a la nueva acción del API
            if (listType === 'candidatos') {
                allEncuentristas = await fetchData('/app/api/api_encuentristas.php?action=get_all_encuentristas_candidates');
            } else { // 'confirmados'
                if (eventoActivoId === null) {
                    listContainer.innerHTML = '<p class="error-message">No hay un evento de encuentro activo para mostrar confirmados.</p>';
                    showToast('No hay un evento de encuentro activo.', 'error');
                    return; // Stop execution if no active event
                }
                allEncuentristas = await fetchData(`/app/api/api_encuentristas.php?action=get_confirmados&evento_id=${eventoActivoId}`);
            }
            listContainer.innerHTML = '';
            filterAndRenderList(); // Llama a la función que filtra y renderiza
            
        } catch (error) {
            listContainer.innerHTML = `<p class="error-message">Error al cargar la lista: ${error.message}</p>`;
        }
    }

    // NUEVO: Filtra y renderiza la lista según el botón activo
    function filterAndRenderList() {
        const listContainer = document.getElementById('supervision-list');
        listContainer.innerHTML = '';

        let filteredData = [];
        if (listType === 'candidatos') {
            document.getElementById('candidatos-filter-header').style.display = 'flex';
            filteredData = allEncuentristas.filter(item => {
                if (candidateView === 'acompanamiento') {
                    return item.origen === 'Acompañamiento';
                } else { // 'formacion'
                    return item.origen === 'Formación (Repite)';
                }
            });
        } else { // 'confirmados'
            document.getElementById('candidatos-filter-header').style.display = 'none';
            filteredData = allEncuentristas;
        }

        if (filteredData.length === 0) {
            listContainer.innerHTML = '<p class="info-message">No hay personas en esta lista.</p>';
            return;
        }

        filteredData.forEach(item => {
            const nombreCompleto = `${item.Nombre || ''} ${item.Apellido || ''}`.trim();
            const iniciales = getInitials(nombreCompleto);
            const color = getColorForName(nombreCompleto);

            let dotClass = '';
            let statusText = ''; // To display in the person-role div
            if (listType === 'candidatos') {
                dotClass = (item.origen === 'Acompañamiento') ? 'dot-morado' : 'dot-red';
                if (item.origen === 'Acompañamiento') {
                    statusText = `Pre-Encuentro (${item.Mentor || 'Sin asignar'})`;
                } else { // 'formacion'
                    statusText = `Repite (${item.Mentor || 'Sin asignar'})`;
                }
            } else { // 'confirmados'
                if (parseInt(item.asistio, 10) === 1) dotClass = 'dot-green';
                else if (item.pago) dotClass = 'dot-turquesa';
                else dotClass = 'dot-naranja';
                statusText = item.Estatus || 'Sin estatus'; // Use the Estatus from the confirmed item
            }

            // Update section title based on the current view and filtered data
            document.getElementById('supervision-title').textContent = `${listType === 'candidatos' ? 'Candidatos a Encuentro' : 'Encuentristas Confirmados'} (${filteredData.length})`;
            const itemElement = document.createElement('div');
            itemElement.classList.add('person-item');
            itemElement.dataset.almaId = item.alma_id;

            itemElement.innerHTML = `
                <div class="avatar" style="background-color: ${color};">${iniciales}</div>
                <div class="person-details">
                    <div class="person-name">${nombreCompleto} <span class="dot ${dotClass}"></span></div>
                    <div class="person-role">${statusText}</div>
                </div>
            `;

            itemElement.addEventListener('click', () => {
                // Reutilizamos la lógica del modal
                showDetailModal(item, listType);
            });
            listContainer.appendChild(itemElement);
        });
    }

    function goBackInHierarchy() {
        // Ya no hay jerarquía, esta función no hace nada.
    }


    // --- MODAL LOGIC ---
    function closeDetailModal() {
        document.getElementById('detail-modal').classList.remove('show');
    }

    let currentPersonIdForStatusChange, newStatusForConfirmation, oldStatusForConfirmation, statusSelectElement;

    function showDetailModal(person, type) {
        const nombreCompleto = `${person.Nombre || ''} ${person.Apellido || ''}`.trim();
        const iniciales = getInitials(nombreCompleto);
        const color = getColorForName(nombreCompleto);

        // Rellenar Modal
        document.getElementById('modal-avatar').textContent = iniciales;
        document.getElementById('modal-avatar').style.backgroundColor = color;
        document.getElementById('modal-name').textContent = nombreCompleto;
        let phoneIcons = '';
        if (person.whatsapp == 1 || person.whatsapp == '1') {
            phoneIcons += '<i class="fab fa-whatsapp" style="color: #25D366; font-size: 1.4em; margin-right: 5px;" title="Tiene Whatsapp"></i>';
        }
        if (person.propio == 1 || person.propio == '1') {
            phoneIcons += '<i class="fas fa-user-check" style="color: #007bff; font-size: 1.3em; margin-right: 5px;" title="Es Propio"></i>';
        }
        document.getElementById('modal-phone').innerHTML = phoneIcons + (person.Telefono || 'No disponible');
        document.getElementById('edit-alma-link').style.display = 'none'; // Ocultar edición
        
        // Contact buttons
        const callLink = document.querySelector('#detail-modal #call-link');
        const whatsappLink = document.querySelector('#detail-modal #whatsapp-link');
        const cleanPhone = person.Telefono ? String(person.Telefono).replace(/[^0-9]/g, '') : '';

        
        // Contact buttons
        if (cleanPhone) {
            callLink.href = `tel:${cleanPhone}`;
            whatsappLink.href = `https://wa.me/58${cleanPhone.replace(/^0/, '')}`;
            callLink.style.display = 'block';
            whatsappLink.style.display = 'block';
        } else {
            callLink.style.display = 'none';
            whatsappLink.style.display = 'none';
        }

        // Get references to all specific fields
        const lastContactContainer = document.getElementById('modal-last-contact-container');
        const statusContainer = document.getElementById('modal-status-container');
        const statusSelectWrapper = document.getElementById('modal-status-select-wrapper');
        const dateContainer = document.getElementById('modal-date-container');
        const pagoContainer = document.getElementById('pago-container');
        const referenciaContainer = document.getElementById('referencia-container');
        const asistioContainer = document.getElementById('asistio-container');
        const observacionesInput = document.getElementById('modal-observaciones-input');
        const saveSeguimientoBtn = document.getElementById('save-seguimiento-btn');

        // Hide all specific fields by default
        [lastContactContainer, statusContainer, dateContainer, pagoContainer, referenciaContainer, asistioContainer].forEach(el => {
            if (el) el.style.display = 'none';
        });
        saveSeguimientoBtn.style.display = 'none';
        saveSeguimientoBtn.disabled = true;
        observacionesInput.readOnly = true; // Ensure read-only by default

        if (type === 'candidatos') {
            // --- VISTA PARA CANDIDATOS ---
            if (lastContactContainer) lastContactContainer.style.display = 'flex'; // Corrected from lastContactContainer.style.display
            document.getElementById('modal-last-contact').textContent = person.fecha_contacto ? formatDateToDDMMYY(person.fecha_contacto) : 'No definida';
            
            if (statusContainer) statusContainer.style.display = 'flex';
            if (statusSelectWrapper) statusSelectWrapper.innerHTML = `<span class="status-select" style="border:none; background:transparent;">${person.Estatus}</span>`;
            
            if (dateContainer) dateContainer.style.display = 'none'; // Not relevant for candidates
            
            // Observaciones (read-only for candidates)
            observacionesInput.value = person.Observaciones || '';

            saveSeguimientoBtn.textContent = 'Confirmar Asistencia';
            saveSeguimientoBtn.style.display = 'block';
            saveSeguimientoBtn.disabled = false;
            saveSeguimientoBtn.onclick = () => confirmarAsistencia(person);

        } else {
            // --- VISTA PARA CONFIRMADOS ---
            if (pagoContainer) pagoContainer.style.display = 'flex';
            if (referenciaContainer) referenciaContainer.style.display = 'flex';
            if (asistioContainer) asistioContainer.style.display = 'flex';

            // Rellenar los campos con los datos de la persona
            const pagoSelect = document.getElementById('modal-pago');
            if (pagoSelect) pagoSelect.value = person.pago || '';

            const referenciaInput = document.getElementById('modal-referencia');
            if (referenciaInput) referenciaInput.value = person.referencia || '';

            const asistioSelect = document.getElementById('modal-asistio');
            if (asistioSelect) asistioSelect.value = person.asistio || '0';
            
            // Observaciones (read-only for confirmed)
            observacionesInput.value = person.Observaciones || '';

            saveSeguimientoBtn.textContent = 'Guardar Cambios';
            saveSeguimientoBtn.style.display = 'block';
            saveSeguimientoBtn.disabled = false;
            saveSeguimientoBtn.onclick = () => guardarCambiosConfirmado(person);
        }
        
        document.getElementById('detail-modal').classList.add('show');
    }

    // --- NUEVAS FUNCIONES DE ACCIÓN ---
    async function confirmarAsistencia(person) {
        const formData = new FormData();
        formData.append('action', 'confirmar');
        formData.append('evento_id', eventoActivoId);
        formData.append('alma_id', person.alma_id);
        formData.append('mentor_cedula', person.MentorCedula || '');

        try {
            const result = await fetchData('/app/api/api_encuentristas_actions.php', { method: 'POST', body: formData });
            if (result.status === 'success') {
                showToast('¡Confirmado con éxito!', 'success');
                closeDetailModal();
                renderHierarchy(); // Recargar la lista de candidatos
            } else {
                throw new Error(result.message);
            }
        } catch (error) {
            showToast(`Error al confirmar: ${error.message}`, 'error');
        }
    }

    async function guardarCambiosConfirmado(person) {
        const formData = new FormData();
        formData.append('action', 'actualizar');
        formData.append('encuentrista_id', person.id); // Usamos el ID de la tabla ENCUENTRISTAS
        formData.append('pago', document.getElementById('modal-pago').value);
        formData.append('referencia', document.getElementById('modal-referencia').value);
        formData.append('asistio', document.getElementById('modal-asistio').value);

        try {
            const result = await fetchData('/app/api/api_encuentristas_actions.php', { method: 'POST', body: formData });
            if (result.status === 'success') {
                showToast('Cambios guardados con éxito.', 'success');
                closeDetailModal();
                renderHierarchy(); // Recargar la lista de confirmados
            } else {
                throw new Error(result.message);
            }
        } catch (error) {
            showToast(`Error al guardar: ${error.message}`, 'error');
        }
    }

    // --- EVENT LISTENERS ---
    document.getElementById('supervision-logout-btn').addEventListener('click', logout);
    document.getElementById('supervision-back-btn').style.display = 'none'; // Ocultar siempre el botón de atrás
    document.getElementById('login-form')?.addEventListener('submit', handleLogin);
    document.getElementById('detail-modal')?.querySelector('.modal-close-btn').addEventListener('click', closeDetailModal);

    // --- LISTENERS PARA BOTONERA DE FILTRO (CANDIDATOS) ---
    const btnViewAcompanamiento = document.getElementById('btn-view-acompanamiento');
    const btnViewFormacion = document.getElementById('btn-view-formacion');

    function switchCandidateView(newView) {
        if (candidateView === newView) return;
        candidateView = newView;
        
        btnViewAcompanamiento.classList.toggle('active', newView === 'acompanamiento');
        btnViewFormacion.classList.toggle('active', newView === 'formacion');

        // Re-renderizar la lista de candidatos con el nuevo filtro
        filterAndRenderList();
    }

    if (btnViewAcompanamiento && btnViewFormacion) {
        btnViewAcompanamiento.addEventListener('click', () => switchCandidateView('acompanamiento'));
        btnViewFormacion.addEventListener('click', () => switchCandidateView('formacion'));
    }

    // --- LISTENERS PARA FOOTER ---
    const btnCandidatos = document.getElementById('btn-candidatos');
    const btnConfirmados = document.getElementById('btn-confirmados');

    function switchListType(newListType) {
        if (listType === newListType) return;
        listType = newListType;

        btnCandidatos.classList.toggle('active', newListType === 'candidatos');
        btnConfirmados.classList.toggle('active', newListType === 'confirmados');

        // Recargar toda la lista desde la API
        renderHierarchy();
    }

    btnCandidatos.addEventListener('click', () => switchListType('candidatos'));
    btnConfirmados.addEventListener('click', () => switchListType('confirmados'));

    // Initial Check on DOM ready
    document.addEventListener('DOMContentLoaded', () => {
        checkSession();
    });

</script>
</body>
</html>