<?php
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

$authorized_roles = ['Coordinador Toma de Datos', 'Pastor', 'Admin'];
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
    <title>Coordinación Toma de Datos</title>
    <link rel="stylesheet" href="css/styles.css">
    <style>
        .header-title-container {
            padding: 15px 20px 5px 20px;
            display: flex;
            flex-direction: column;
            gap: 10px;
        }
        .header-title-container h2 {
            margin: 0;
            font-size: 1.3rem;
        }
        .date-select-container {
            width: 100%;
        }
        .date-select-container select {
            width: 100%;
            padding: 12px;
            border: 1px solid #ccc;
            border-radius: 8px;
            font-size: 1rem;
            background-color: #fff;
            color: #333;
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
        #btn-save-td {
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
        #btn-save-td:hover {
            background-color: #0056b3;
        }
        .phone-actions a img {
            width: 28px;
            height: 28px;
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
            <h2>Últimas Guardias</h2>
            <div class="date-select-container">
                <select id="guardia-date-select">
                    <option value="">Cargando guardias...</option>
                </select>
            </div>
        </div>

        <div id="candidatos-list-container" class="view active">
            <div id="candidatos-list" class="person-list">
                <p style="text-align: center; color: #666; margin-top: 20px;">Cargando registros...</p>
            </div>
        </div>
    </main>

    <!-- Side Menu -->
    <?php require_once 'views/side_menu_overlay.php'; ?>
    <?php require_once 'views/side_menu.php'; ?>

    <!-- Modal de Detalle y Edición de Candidato -->
    <div id="detail-modal" class="modal-overlay">
        <div class="modal-content" style="max-height: 85vh; overflow-y: auto;">
            <button class="modal-close-btn">&times;</button>
            <div class="modal-header">
                <h3 style="margin: 0; color: #003764;">Detalle del Candidato</h3>
            </div>
            <div class="modal-body" style="text-align: left;">
                <label for="edit-cedula">Cédula</label>
                <input type="text" id="edit-cedula" placeholder="Cédula">

                <label for="edit-nombre">Nombre</label>
                <input type="text" id="edit-nombre" placeholder="Nombre">

                <label for="edit-apellido">Apellido</label>
                <input type="text" id="edit-apellido" placeholder="Apellido">

                <label for="edit-telefono">Teléfono</label>
                <div style="display: flex; align-items: center;">
                    <input type="text" id="edit-telefono" placeholder="Teléfono" style="flex-grow: 1; margin-bottom: 0;">
                    <div class="phone-actions" style="margin-left: 10px; display: flex;">
                        <a id="call-link" href="#" style="display: none;"><img src="../assets/images/picon.svg" alt="Llamar"></a>
                        <a id="whatsapp-link" href="#" style="display: none;"><img src="../assets/images/wicon.svg" alt="WhatsApp"></a>
                    </div>
                </div>
                <div style="margin-bottom: 15px;"></div>

                <label for="edit-sector">Sector / Domicilio</label>
                <input type="text" id="edit-sector" placeholder="Sector o Domicilio">

                <label for="edit-via-llegada">Vía de Llegada</label>
                <select id="edit-via-llegada">
                    <option value="">Seleccione...</option>
                </select>

                <label for="edit-rango-edad">Rango de Edad</label>
                <select id="edit-rango-edad">
                    <option value="">Seleccione...</option>
                </select>

                <label for="edit-hacedor">Asignar Hacedor</label>
                <select id="edit-hacedor">
                    <option value="">Por asignar</option>
                </select>

                <label for="edit-pasa-alcance">Pasar a Alcance / Estatus</label>
                <select id="edit-pasa-alcance">
                    <option value="0">Aún no</option>
                    <option value="1">Sí (Pasar a Alcance)</option>
                    <option value="2">No pasa / Otra red</option>
                </select>

                <button id="btn-save-td">GUARDAR CAMBIOS</button>
            </div>
        </div>
    </div>

    <script src="/app/scripts/pwa-updater.js?v=3.24"></script>
    <script src="scripts/modules/utils.js?v=3.24"></script>
    <script src="scripts/modules/state.js?v=3.24"></script>
    <script>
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
    <script src="/app/scripts/coordinador_toma_datos.js?v=3.24"></script>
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
