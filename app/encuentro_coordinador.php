<?php
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

$authorized_roles = ['Coordinador de Encuentro', 'Pastor'];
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
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Coordinación de Encuentros</title>
    <link rel="stylesheet" href="css/styles.css">
    <style>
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
        .dots-summary {
            display: flex;
            gap: 12px;
            flex-wrap: wrap;
            margin-top: 5px;
        }
        .dots-summary .dot-item {
            display: flex;
            align-items: center;
            font-size: 0.85rem;
            font-weight: bold;
        }
        .dots-summary .dot {
            width: 10px;
            height: 10px;
            border-radius: 50%;
            margin-right: 5px;
            display: inline-block;
        }
        .person-list {
            padding: 0 20px 20px 20px;
        }
        .person-card {
            cursor: pointer;
        }
        .modal-body select, .modal-body input {
            width: 100%;
            padding: 10px;
            margin: 8px 0 15px 0;
            border: 1px solid #ccc;
            border-radius: 5px;
            box-sizing: border-box;
            background: #fff;
            color: #333;
        }
        .modal-body label {
            font-weight: bold;
            font-size: 0.9rem;
            color: #555;
        }
        #btn-save-alma {
            background-color: #007bff;
            color: white;
            border: none;
            padding: 12px;
            border-radius: 8px;
            width: 100%;
            font-weight: bold;
            cursor: pointer;
            font-size: 1rem;
        }
        #btn-save-alma:hover {
            background-color: #0056b3;
        }
        .phone-details {
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .phone-actions a img {
            width: 32px;
            height: 32px;
            margin-left: 10px;
        }
    </style>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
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
            <h2 id="titulo-seccion">Territorios</h2>
        </div>

        <div id="territorio-list-container" class="view active">
            <div id="territorio-list" class="person-list"></div>
        </div>
        <div id="almas-list-container" class="view">
            <div id="almas-list" class="person-list"></div>
        </div>
    </main>

    <!-- Side Menu -->
    <?php require_once 'views/side_menu_overlay.php'; ?>
    <?php require_once 'views/side_menu.php'; ?>

    <!-- Modal de Detalle y Edición -->
    <div id="detail-modal" class="modal-overlay">
        <div class="modal-content" style="max-height: 85vh; overflow-y: auto;">
            <button class="modal-close-btn">&times;</button>
            <div class="modal-header">
                <h3 id="modal-name" style="margin: 0; color: #003764;"></h3>
            </div>
            <div class="modal-body">
                <div class="detail-item" style="margin-bottom: 10px; font-size: 0.9rem;">
                    <strong>Teléfono: </strong> <span id="modal-phone"></span>
                    <div class="phone-actions" style="display: inline-block; vertical-align: middle;">
                        <a id="call-link" href="#" style="display: none;"><img src="../assets/images/picon.svg" alt="Llamar"></a>
                        <a id="whatsapp-link" href="#" style="display: none;"><img src="../assets/images/wicon.svg" alt="WhatsApp"></a>
                    </div>
                </div>
                <div style="font-size: 0.9rem; margin-bottom: 15px;">
                    <strong>Sexo:</strong> <span id="modal-sexo"></span> | 
                    <strong>Edad:</strong> <span id="modal-edad"></span> | 
                    <strong>Sector:</strong> <span id="modal-sector"></span>
                </div>

                <hr style="border: 0; border-top: 1px solid #eee; margin: 15px 0;">

                <label for="edit-confirma">¿Quiere ir?</label>
                <select id="edit-confirma">
                    <option value="0">Pendiente / No</option>
                    <option value="1">Sí (Confirmado)</option>
                </select>

                <label for="edit-pago">Forma de Pago</label>
                <select id="edit-pago">
                    <option value="">Pendiente</option>
                    <option value="Efectivo">Efectivo</option>
                    <option value="Transferencia">Transferencia</option>
                    <option value="Pago Móvil">Pago Móvil</option>
                    <option value="Exonerado">Exonerado</option>
                </select>

                <div id="row-referencia" style="display: none;">
                    <label for="edit-referencia">Referencia de Pago</label>
                    <input type="text" id="edit-referencia" placeholder="Número de referencia">
                </div>

                <label for="edit-asistio">¿Asistió al Encuentro?</label>
                <select id="edit-asistio">
                    <option value="0">No</option>
                    <option value="1">Sí</option>
                </select>

                <label for="edit-bautizado">¿Se Bautizó?</label>
                <select id="edit-bautizado">
                    <option value="0">No</option>
                    <option value="1">Sí</option>
                </select>

                <button id="btn-save-alma">GUARDAR CAMBIOS</button>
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
    <script src="/app/scripts/coordinador_encuentros.js?v=3.24"></script>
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
