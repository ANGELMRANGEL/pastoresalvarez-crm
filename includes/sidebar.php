<?php
$current_page = basename($_SERVER['PHP_SELF']);
$current_query = $_SERVER['QUERY_STRING'];
$current_full_url = $current_page . ($current_query ? '?' . $current_query : '');
$user_role = $_SESSION['role'] ?? '';
$user_roles = $_SESSION['user_roles_raw'] ?? [$user_role];

// Definir la estructura del menú y los roles permitidos para cada enlace
$menu_items = [
    'Ruta del Creyente' => [
        [
            'url' => 'dashboard.php',
            'icon' => '🏠',
            'text' => 'Dashboard',
            'roles' => []
        ],
        [
            'url' => 'red.php',
            'icon' => '🌐',
            'text' => 'Red',
            'roles' => ['Admin', 'Pastor', 'Mayordomo', 'Coordinador Territorial', 'Coordinador de Auditoría', 'Coordinador de Alcance', 'Coordinador Acompañamiento', 'Coordinador de Formación', 'Coordinador Toma de Datos', 'Coordinador de Enlace', 'Enlace Alcance', 'Enlace Acompañamiento', 'Enlace Formación']
        ],
        [
            'url' => 'alcance.php',
            'icon' => '🐠',
            'text' => 'Alcance',
            'roles' => ['Admin', 'Pastor', 'Mayordomo', 'Coordinador Territorial', 'Coordinador de Alcance', 'Coordinador de Auditoría', 'Toma de Datos', 'Coordinador Toma de Datos', 'Coordinador de Enlace', 'Enlace Alcance']
        ],
        [
            'url' => 'acompanamiento.php',
            'icon' => '🐑',
            'text' => 'Acompañamiento',
            'roles' => ['Admin', 'Pastor', 'Mayordomo', 'Coordinador Territorial', 'Coordinador de Acompañamiento', 'Coordinador de Auditoría', 'Coordinador de Encuentro', 'Enlace Acompañamiento']
        ],
        [
            'url' => 'formacion.php',
            'icon' => '🦅',
            'text' => 'Formación',
            'roles' => ['Admin', 'Pastor', 'Mayordomo', 'Coordinador Territorial', 'Coordinador de Formación', 'Coordinador de Auditoría', 'Toma de Datos', 'Enlace Formación']
        ],
        [
            'url' => 'lamparas.php',
            'icon' => '🪔',
            'text' => 'Lámparas',
            'roles' => ['Admin', 'Pastor', 'Mayordomo', 'Coordinador Territorial']
        ]
    ],
    'Movimientos' => [
        [
            'type' => 'dropdown',
            'text' => 'Transferencias',
            'icon' => '↔️',
            'roles' => ['Admin', 'Pastor', 'Coordinador de Alcance', 'Coordinador Toma de Datos', 'Coordinador de Enlace'],
            'submenu' => [
                [
                    'url' => 'pasar_alcance.php',
                    'icon' => '📝',
                    'text' => 'Pasar a Alcance',
                    'roles' => ['Admin', 'Pastor', 'Coordinador Toma de Datos', 'Coordinador de Enlace']
                ],
                [
                    'url' => 'pasar_acompanamiento.php',
                    'icon' => '👥',
                    'text' => 'Pasar a Acompañamiento',
                    'roles' => ['Admin', 'Pastor', 'Mayordomo', 'Coordinador Territorial', 'Coordinador de Alcance']
                ],
                [
                    'url' => 'pasar_formacion.php',
                    'icon' => '👨🏻‍🏫',
                    'text' => 'Pasar a Formación',
                    'roles' => ['Admin', 'Pastor']
                ]
            ]
        ],
        [
            'url' => 'encuentros.php',
            'icon' => '🔥',
            'text' => 'Gestión de Encuentros',
            'roles' => ['Admin', 'Pastor', 'Coordinador de Acompañamiento', 'Coordinador de Encuentro']
        ],
        [
            'type' => 'dropdown',
            'text' => 'Ingresos Masivos',
            'icon' => '📥',
            'roles' => ['Admin', 'Pastor', 'Coordinador de Alcance', 'Coordinador Acompañamiento', 'Coordinador Formación', 'Coordinador Toma de Datos', 'Coordinador de Enlace'],
            'submenu' => [
                [
                    'url' => 'masivos_alcance.php',
                    'icon' => '🎣',
                    'text' => 'Alcance',
                    'roles' => ['Admin', 'Pastor', 'Coordinador de Alcance', 'Toma de Datos', 'Coordinador Toma de Datos', 'Coordinador de Enlace']
                ],
                [
                    'url' => 'masivos_acompanamiento.php',
                    'icon' => '👥',
                    'text' => 'Acompañamiento',
                    'roles' => ['Admin', 'Pastor', 'Coordinador Acompañamiento']
                ],
                [
                    'url' => 'masivos_formacion.php',
                    'icon' => '👨🏻‍🏫',
                    'text' => 'Formación',
                    'roles' => ['Admin', 'Pastor', 'Coordinador Formación']
                ]
            ]
        ],
        [
            'url' => 'limpieza_duplicados.php',
            'icon' => '🧹',
            'text' => 'Limpieza Duplicados',
            'roles' => ['Admin', 'Pastor', 'Coordinador de Auditoría', 'Coordinador de Alcance']
        ],
        [
            'url' => 'eliminar_almas.php',
            'icon' => '🗑️',
            'text' => 'Eliminar Almas',
            'roles' => ['Admin', 'Pastor']
        ]
    ],
    'Administración' => [
        [
            'url' => 'gestion.php',
            'icon' => '⚙️',
            'text' => 'Gestión Unificada',
            'roles' => ['Admin', 'Pastor']
        ],
        [
            'url' => 'ofrendas.php',
            'icon' => '💸',
            'text' => 'Ofrendas',
            'roles' => ['Pastor']
        ],
        [
            'url' => 'servidores.php',
            'icon' => '🛡️',
            'text' => 'Servidores',
            'roles' => ['Admin', 'Pastor', 'Coordinador de Auditoría']
        ],
        [
            'url' => 'calendario.php',
            'icon' => '📅',
            'text' => 'Calendario',
            'roles' => ['Admin', 'Pastor']
        ],
        [
            'url' => 'mapa_red.php',
            'icon' => '🗺️',
            'text' => 'Mapa de la Red',
            'roles' => ['Admin', 'Pastor']
        ],
        [
            'type' => 'dropdown',
            'text' => 'Mensajería',
            'icon' => '💬',
            'roles' => ['Admin', 'Pastor'],
            'submenu' => [
                [
                    'url' => 'mensajeria.php',
                    'icon' => '<img src="../assets/images/wicon.svg" style="width: 18px; vertical-align: middle; margin-top: -2px;">',
                    'text' => 'Centro Mensajería',
                    'roles' => ['Admin', 'Pastor']
                ],
                [
                    'url' => 'notificaciones.php',
                    'icon' => '⚙️',
                    'text' => 'Configuración Alertas',
                    'roles' => ['Admin', 'Pastor']
                ]
            ]
        ],
        [
            'type' => 'dropdown',
            'text' => 'Informes Excel',
            'icon' => '📊',
            'roles' => ['Admin', 'Pastor', 'Coordinador de Auditoría', 'Coordinador Toma de Datos'],
            'submenu' => [
                [
                    'url' => 'generar_informe_excel.php?etapa=alcance',
                    'icon' => '🐠',
                    'text' => 'Informe de Alcance',
                    'roles' => ['Admin', 'Pastor', 'Coordinador de Auditoría', 'Coordinador de Alcance']
                ],
                [
                    'url' => 'generar_informe_excel.php?etapa=acompanamiento',
                    'icon' => '🐑',
                    'text' => 'Informe de Acompañamiento',
                    'roles' => ['Admin', 'Pastor', 'Coordinador de Auditoría', 'Coordinador Acompañamiento']
                ],
                [
                    'url' => 'generar_informe_excel.php?etapa=formacion',
                    'icon' => '🦅',
                    'text' => 'Informe de Formación',
                    'roles' => ['Admin', 'Coordinador de Auditoría', 'Pastor']
                ],
                [
                    'url' => 'reporte_tdd.php',
                    'icon' => '📋',
                    'text' => 'Reporte TDD',
                    'roles' => ['Admin', 'Pastor', 'Coordinador Toma de Datos', 'Coordinador de Auditoría']
                ],
                [
                    'url' => 'informe_periodo.php',
                    'icon' => '📅',
                    'text' => 'Informe por Periodo',
                    'roles' => ['Admin', 'Pastor']
                ]
            ]
        ]
    ]

];
?>
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($page_title ?? 'Panel de Administración'); ?></title>
    <link rel="stylesheet" href="../assets/css/styles.css">
    <link href="https://fonts.googleapis.com/css2?family=Jersey+10&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/global_styles.css">
    <link rel="stylesheet" href="../assets/css/styles.css">
    <link href="https://fonts.googleapis.com/css2?family=Jersey+10&display=swap" rel="stylesheet">
    <style>
        html,
        body {
            height: 95vh;
            overflow-y: hidden;
        }

        /* Estilos del Loader */
        #loader-overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(255, 255, 255, 0.9);
            display: flex;
            justify-content: center;
            align-items: center;
            z-index: 9999;
            transition: opacity 0.5s ease-in-out;
        }

        #loader {
            width: 50px;
            height: 50px;
            border: 5px solid #f3f3f3;
            border-top: 5px solid #3498db;
            border-radius: 50%;
            animation: spin 1.5s linear infinite;
        }

        @keyframes spin {
            0% {
                transform: rotate(0deg);
            }

            100% {
                transform: rotate(360deg);
            }
        }

        /* Estilos para el layout principal con sidebar */
        body {
            background-color: #f4f7f6;
        }

        .main-layout-container {
            display: flex;
            min-height: 100vh;
        }

        /* Estilos del sidebar dinámico */
        .sidebar {
            width: 40px;
            background-color: #003764;
            color: white;
            padding: 10px 4px;
            box-shadow: 4px 0 15px rgba(0, 0, 0, 0.2);
            flex-shrink: 0;
            position: fixed;
            /* Sacamos el sidebar del flujo para evitar reflow */
            top: 0;
            left: 0;
            bottom: 0;
            z-index: 100;
            height: 100vh;
            transition: width 0.3s ease-out;
        }

        .sidebar.expanded {
            width: 260px;
            transition: width 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }

        .sidebar-brand {
            font-size: 1.5rem;
            font-weight: bold;
            color: white;
            text-align: center;
            margin-bottom: 5px;
            white-space: nowrap;
            opacity: 0;
            transition: opacity 0.1s ease-out;
        }

        .sidebar.expanded .sidebar-brand {
            opacity: 1;
            transition: opacity 0.3s ease-in;
        }

        .sidebar-nav {
            display: flex;
            flex-direction: column;
            gap: 0px;
        }

        .sidebar-nav h3 {
            color: #fff;
            font-size: 0.65rem;
            text-transform: uppercase;
            margin-top: 0px;
            margin-bottom: 0px;
            padding: 5px;
            white-space: nowrap;
            opacity: 0;
            transition: opacity 0.1s ease-out;
        }

        .sidebar-nav h1 {
            color: #fff;
            font-size: 0.3rem;
            text-transform: uppercase;
            margin-top: 0px;
            margin-bottom: 0px;
            padding: 5px;
            white-space: nowrap;
            opacity: 0;
            transition: opacity 0.1s ease-out;
        }

        .sidebar.expanded .sidebar-nav h3 {
            opacity: 1;
            transition: opacity 0.3s ease-in;
        }

        .sidebar-nav a,
        .sidebar-dropdown .dropdown-toggle {
            display: flex;
            align-items: center;
            gap: 15px;
            padding: 5px 15px;
            color: #fff;
            text-decoration: none;
            border-radius: 0px;
            transition: background-color 0.1s ease, color 0.1s ease;
            white-space: nowrap;
            background-color: transparent;
            /* Fondo transparente por defecto */
        }

        .sidebar-nav a:hover,
        .sidebar-dropdown .dropdown-toggle:hover {
            background-color: #002a4a;
            color: #fff;
        }

        .sidebar-nav a.active,
        .sidebar-dropdown.active>.dropdown-toggle {
            background-color: #002a4a;
            color: #b7e2ff;
        }

        .sidebar-nav a .icon {
            font-size: 1rem;
            width: 25px;
            text-align: center;
        }

        .link-text {
            opacity: 0;
            transition: opacity 0.1s ease-out;
        }

        .sidebar.expanded .link-text {
            opacity: 1;
            transition: opacity 0.3s ease-in;
        }

        .content-area {
            flex-grow: 1;
            padding: 10px 20px;
            display: flex;
            flex-direction: column;
            overflow-y: auto;
            margin-left: 46px;
            transition: transform 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            will-change: transform;
            width: calc(100% - 60px);
        }

        .content-area.pushed {
            transform: translateX(200px);
            /* Deslizar contenido sin recalcular diseño */
        }

        .container--compact {
            margin-top: 11px;
            margin-bottom: 0px;
            padding: 0px 21px;
        }

        .column-toggle-container {
            margin: 0px;
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 5px;
        }

        .status-filter-group {
            display: inline-flex;
            gap: 5px;
            margin-left: 0px;
            padding: 5px 0px;
            border-left: 1px solid #e9ecef;
        }

        .status-filter-group input[type="checkbox"]:checked {
            accent-color: #dc3545;
        }

        .status-filter-group label {
            display: inline-flex;
            align-items: center;
            cursor: pointer;
            font-size: 0.7em;
            font-weight: 500;
            color: var(--color-texto);
        }

        .cell-saved.cell-saved:not(.cell-saving) {
            background-color: #d1e7ff;
            transition: background-color 1s ease-out;
        }

        table.excel-style thead th.sortable {
            cursor: pointer;
            position: relative;
            padding-right: 25px;
            background-color: #2665ae;
            color: #f8f9fa;
        }

        #toggleFilterBtn.active {
            background-color: #28a745;
            color: white;
        }

        /* Dropdown styles */
        .sidebar-dropdown {
            position: relative;
        }

        .sidebar-dropdown .dropdown-toggle {
            background-color: transparent;
            /* Fondo transparente por defecto */
        }

        .sidebar-dropdown .dropdown-arrow {
            margin-left: auto;
            transition: transform 0.1s ease;
        }

        .sidebar-dropdown.active .dropdown-arrow {
            transform: rotate(180deg);
        }

        .sidebar-dropdown .dropdown-menu {
            list-style: none;
            padding: 0;
            margin: 0;
            position: absolute;
            top: 0;
            left: 100%;
            width: max-content;
            display: flex;
            background-color: #002a4a;
            border-radius: 0 8px 8px 0;
            box-shadow: 5px 0 15px rgba(0, 0, 0, 0.2);
            visibility: hidden;
            opacity: 0;
            transform: translateX(-20px);
            transition: all 0.3s cubic-bezier(0.25, 0.8, 0.25, 1);
            z-index: 10000;
        }

        .sidebar-dropdown.active .dropdown-menu {
            visibility: visible;
            opacity: 1;
            transform: translateX(0);
        }

        .sidebar-dropdown .dropdown-menu li a {
            padding: 12px 20px;
            font-size: 0rem;
            white-space: nowrap;
            padding: 6px;
        }

        .sidebar-dropdown .dropdown-menu .link-text {
            opacity: 1 !important;
        }

        /* Centrar iconos cuando el sidebar está colapsado */
        .sidebar:not(.expanded) .sidebar-nav>a,
        .sidebar:not(.expanded) .sidebar-dropdown>.dropdown-toggle {
            justify-content: center;
            padding-left: 0;
            padding-right: 0;
        }

        .sidebar:not(.expanded) .sidebar-nav>a .link-text,
        .sidebar:not(.expanded) .sidebar-dropdown>.dropdown-toggle .link-text,
        .sidebar:not(.expanded) .sidebar-dropdown>.dropdown-toggle .dropdown-arrow {
            display: none;
        }
    </style>
</head>

<body>
    <div class="main-layout-container">
        <aside class="sidebar" id="sidebar">
            <nav class="sidebar-nav">
                <?php foreach ($menu_items as $category => $items): ?>
                    <?php
                    $has_visible_items = false;
                    foreach ($items as $item) {
                        if (isset($item['type']) && $item['type'] === 'dropdown') {
                            foreach ($item['submenu'] as $sub_item) {
                                if (empty($sub_item['roles']) || count(array_intersect($user_roles, $sub_item['roles'])) > 0) {
                                    $has_visible_items = true;
                                    break 2;
                                }
                            }
                        } else {
                            if (empty($item['roles']) || count(array_intersect($user_roles, $item['roles'])) > 0) {
                                $has_visible_items = true;
                                break;
                            }
                        }
                    }
                    ?>
                    <?php if ($has_visible_items): ?>
                        <h3><?php echo $category; ?></h3>
                        <?php foreach ($items as $item): ?>
                            <?php if (isset($item['type']) && $item['type'] === 'dropdown'): ?>
                                <?php
                                $dropdown_visible = false;
                                $is_active_dropdown = false;
                                $main_icon = $item['icon'];
                                $active_sub_icon = '';
                                foreach ($item['submenu'] as $sub_item) {
                                    if (empty($sub_item['roles']) || count(array_intersect($user_roles, $sub_item['roles'])) > 0) {
                                        $dropdown_visible = true;
                                        if ($current_full_url === $sub_item['url'] || ($current_page === $sub_item['url'] && strpos($sub_item['url'], '?') === false)) {
                                            $is_active_dropdown = true;
                                            $active_sub_icon = $sub_item['icon'];
                                        }
                                    }
                                }
                                if ($dropdown_visible):
                                    ?>
                                    <div class="sidebar-dropdown">
                                        <a href="#" class="dropdown-toggle" title="<?php echo htmlspecialchars($item['text']); ?>">
                                            <span class="icon" style="position: relative;">
                                                <?php if ($is_active_dropdown): ?>
                                                    <span style="opacity: 0.7; display: inline-block;"><?php echo $main_icon; ?></span>
                                                    <span
                                                        style="position: absolute; bottom: -2px; right: 0px; font-size: 0.75em; line-height: 1;"><?php echo $active_sub_icon; ?></span>
                                                <?php else: ?>
                                                    <?php echo $main_icon; ?>
                                                <?php endif; ?>
                                            </span>
                                            <span class="link-text"><?php echo $item['text']; ?></span>
                                            <span class="dropdown-arrow"></span>
                                        </a>
                                        <ul class="dropdown-menu">
                                            <?php foreach ($item['submenu'] as $sub_item): ?>
                                                <?php if (empty($sub_item['roles']) || count(array_intersect($user_roles, $sub_item['roles'])) > 0): ?>
                                                    <li>
                                                        <a href="<?php echo $sub_item['url']; ?>"
                                                            class="<?php echo ($current_full_url === $sub_item['url'] || ($current_page === $sub_item['url'] && strpos($sub_item['url'], '?') === false) ? 'active' : ''); ?>"
                                                            title="<?php echo htmlspecialchars($sub_item['text']); ?>">
                                                            <span class="icon"><?php echo $sub_item['icon']; ?></span>
                                                            <span class="link-text"><?php echo $sub_item['text']; ?></span>
                                                        </a>
                                                    </li>
                                                <?php endif; ?>
                                            <?php endforeach; ?>
                                        </ul>
                                    </div>
                                <?php endif; ?>
                            <?php else: ?>
                                <?php if (empty($item['roles']) || count(array_intersect($user_roles, $item['roles'])) > 0): ?>
                                    <a href="<?php echo $item['url']; ?>"
                                        class="<?php echo ($current_page === $item['url'] ? 'active' : ''); ?>"
                                        title="<?php echo htmlspecialchars($item['text']); ?>">
                                        <span class="icon"><?php echo $item['icon']; ?></span>
                                        <span class="link-text"><?php echo $item['text']; ?></span>
                                    </a>
                                <?php endif; ?>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    <?php endif; ?>
                <?php endforeach; ?>

                <a href="../logout.php" title="Cerrar Sesión">
                    <span class="icon">🚪</span>
                    <span class="link-text">Cerrar Sesión</span>
                </a>
            </nav>
        </aside>

        <div class="content-area">
            <script>
                document.addEventListener('DOMContentLoaded', () => {
                    const sidebar = document.getElementById('sidebar');

                    document.querySelectorAll('.sidebar-dropdown .dropdown-toggle').forEach(toggle => {
                        toggle.addEventListener('click', function (e) {
                            e.preventDefault();
                            const parentDropdown = this.closest('.sidebar-dropdown');
                            document.querySelectorAll('.sidebar-dropdown.active').forEach(openDropdown => {
                                if (openDropdown !== parentDropdown) {
                                    openDropdown.classList.remove('active');
                                }
                            });
                            parentDropdown.classList.toggle('active');
                        });
                    });

                    // Cerrar dropdowns al hacer clic fuera
                    document.addEventListener('click', function (e) {
                        if (!e.target.closest('.sidebar-dropdown')) {
                            document.querySelectorAll('.sidebar-dropdown.active').forEach(openDropdown => {
                                openDropdown.classList.remove('active');
                            });
                        }
                    });

                });
            </script>
            <script>
                // Script de Cierre de Sesión por Inactividad
                (function () {
                    let time;
                    const timeoutDuration = 3600000; // 1 hora (3600000 ms)

                    function resetTimer() {
                        clearTimeout(time);
                        time = setTimeout(logout, timeoutDuration);
                    }

                    function logout() {
                        // Redirigir al login indicando que fue por timeout
                        window.location.href = '../login.php?timeout=true';
                    }

                    // Eventos que reinician el temporizador
                    window.addEventListener('load', resetTimer);
                    document.addEventListener('click', resetTimer);
                })();
            </script>