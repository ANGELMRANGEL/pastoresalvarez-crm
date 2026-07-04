<?php
// --- GUARDIÁN DE SESIÓN (PHP) ---
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// Roles autorizados para ver esta página
$authorized_roles = ['Coordinador de Evangelismo', 'Pastor']; // Añade otros roles si es necesario

// Si no hay sesión o el rol del usuario no está en la lista de autorizados, redirigir.
$has_auth_role = false;
if (isset($_SESSION['user_roles_raw'])) {
    foreach ($_SESSION['user_roles_raw'] as $r) {
        if (in_array($r, $authorized_roles)) {
            $has_auth_role = true;
            break;
        }
    }
}
if (isset($_SESSION['user_rol']) && in_array($_SESSION['user_rol'], $authorized_roles)) {
    $has_auth_role = true;
}

if (!$has_auth_role) {
    header('Location: /app/seguimiento.html');
    exit;
}
?>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hacedores Activos</title>
    <link rel="stylesheet" href="css/styles.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <style>
        /* Pequeños ajustes para la vista de hacedores */
        .header-title-container {
            padding: 15px 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .header-title-container h2 {
            margin: 0;
            font-size: 1.3rem;
        }
        .header-title-container .total-summary {
            font-size: 1rem;
            font-weight: bold;
            text-align: right;
        }
        .dots-summary {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
            margin-top: 5px;
        }
        .dots-summary .dot-item {
            display: flex;
            align-items: center;
            font-size: 0.9rem;
            font-weight: 500;
        }
        .dots-summary .dot {
            width: 10px;
            height: 10px;
            margin-right: 4px;
        }
        /* Renombramos la clase para que coincida con el JS */
        .person-list {
             padding: 0 20px 20px 20px; /* Ajuste de padding */
        }
        .person-card { /* Renombramos para que coincida con el JS */
            cursor: pointer;
        }
    </style>
</head>
<?php require_once 'views/inline_styles.php'; ?>
<body>
    <header class="app-header">
        <div class="header-controls">
            <button class="menu-toggle-btn" id="portal-nav-btn" title="Menú">
                <div id="nav-icon-container">
                    <i class="fas fa-bars"></i>
                </div>
            </button>

            <div class="header-logo-container">
                <img src="../assets/images/logosidemenu.png" class="header-logo" alt="Vida">
            </div>

            <div class="header-right-actions">
                <a href="#" id="back-btn" class="btn-back" style="display: none; color: white; text-decoration: none; font-weight: bold; font-size: 1.3rem; padding-right: 10px;">&#8249;</a>
            </div>
        </div>
    </header>

    <main class="app-main" style="padding-top: 66px;">
        <div class="header-title-container">
            <h2 id="titulo-seccion">Hacedores</h2>
            <div id="titulo-hacedores" class="total-summary"></div>
        </div>

        <div id="hacedor-list-container" class="view active">
            <div id="hacedor-list" class="person-list"></div>
        </div>
        <div id="almas-list-container" class="view">
            <div id="almas-list" class="person-list"></div>
        </div>
    </main>

    <!-- Side Menu -->
    <?php require_once 'views/side_menu_overlay.php'; ?>
    <?php require_once 'views/side_menu.php'; ?>

    <div id="detail-modal" class="modal-overlay">
        <div class="modal-content">
            <button class="modal-close-btn">&times;</button>
            <div class="modal-header">
                <div id="modal-avatar" class="avatar-large"></div>
                <h3 id="modal-name"></h3>
            </div>
            <div class="modal-body">
                <div class="detail-item">
                    <strong>Teléfono</strong>
                    <div class="phone-details">
                        <span id="modal-phone"></span>
                        <div class="phone-actions">
    <a id="call-link" href="#"><img src="../assets/images/picon.svg" alt="Llamar"></a>
    <a id="whatsapp-link" href="#"><img src="../assets/images/wicon.svg" alt="WhatsApp"></a>
</div>
                    </div>
                </div>
                 <div class="detail-item">
                    <strong>Sexo</strong>
                    <span id="modal-sexo"></span>
                </div>
                <div class="detail-item">
                    <strong>Edad</strong>
                    <span id="modal-edad"></span>
                </div>
                <div class="detail-item">
                    <strong>Sector</strong>
                    <span id="modal-sector"></span>
                </div>
            </div>
        </div>
    </div>

    <script src="/app/scripts/pwa-updater.js?v=3.24"></script>
    <script src="scripts/modules/utils.js?v=3.24"></script>
    <script src="scripts/modules/state.js?v=3.24"></script>
    <script>
        // Sobrescribir el objeto currentUser global definido en state.js de forma segura
        window.currentUser = {
            id: <?php echo json_encode($_SESSION['user_id'] ?? null); ?>,
            nombre: <?php echo json_encode($_SESSION['user_name'] ?? 'Usuario'); ?>,
            nombre_completo: <?php echo json_encode($_SESSION['user_name'] ?? 'Usuario'); ?>,
            rol: <?php echo json_encode($_SESSION['user_rol'] ?? 'Invitado'); ?>,
            roles_raw: <?php echo json_encode($_SESSION['user_roles_raw'] ?? [$_SESSION['user_rol']]); ?>
        };
    </script>
    <script src="scripts/modules/api.js?v=3.24"></script>
    <script src="scripts/modules/navigation.js?v=3.24"></script>
    <script src="/app/scripts/hacedoresactivos.js?v=3.24"></script>
    <script>
        document.addEventListener('DOMContentLoaded', async () => {
            try {
                const res = await fetch('api/auth/session.php');
                const data = await res.json();
                if (data.loggedIn && data.user) {
                    window.currentUser = data.user;
                    currentUser = data.user;
                }
            } catch (e) {
                console.error("Error cargando sesión completa:", e);
            }
            setupSideMenu();
        });
    </script>
</body>
</html>