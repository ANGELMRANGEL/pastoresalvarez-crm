const ICON_MENU = '<i class="fas fa-bars"></i>';
const ICON_BACK = '<i class="fas fa-chevron-left"></i>';



/**
 * modules/navigation.js
 * 
 * Gestión de la navegación SPA, historial y menús.
 */

function setupAdvancedBackButton(config) {
    const smartHashChangeHandler = function () {
        if (config.detailModal && config.detailModal.classList.contains('show')) {
            config.closeDetailModal();
            location.hash = "app";
            return;
        }

        if (config.editPersonModal && config.editPersonModal.classList.contains('show')) {
            config.closeEditModal();
            location.hash = "app";
            return;
        }

        if (navigationStack.length > 1) {
            config.backNavBtn.click();
            return;
        }

        if (location.hash !== "#app") {
            if (confirm("¿Desea salir?")) {
                window.removeEventListener('hashchange', window._currentSmartHashHandler);
                window._currentSmartHashHandler = null;
                history.back();
            } else {
                location.hash = "app";
            }
        }
    };

    if (window._currentSmartHashHandler) {
        window.removeEventListener('hashchange', window._currentSmartHashHandler);
    }

    window._currentSmartHashHandler = smartHashChangeHandler;

    if (location.hash !== "#app") {
        location.hash = "app";
    }

    window.addEventListener('hashchange', window._currentSmartHashHandler);
}

function showView(viewId) {
    document.querySelectorAll('.view').forEach(view => view.classList.remove('active'));
    const targetView = document.getElementById(viewId);
    if (targetView) targetView.classList.add('active');
    currentActiveView = viewId;
}

function getAppNavigationOptions() {
    const options = [];

    // Identificación robusta de Red/Filtro (Propiedades de BD + Roles)
    const isReforma = (currentUser.es_reforma == 1 || currentUser.reforma_filter === 'reforma') || (hasRoleLike('Reforma') && (hasRoleLike('Coordinador') || hasRoleLike('Enlace')));
    const isKids = (currentUser.es_kids == 1 || currentUser.reforma_filter === 'kids') || (hasRoleLike('Kids') && (hasRoleLike('Coordinador') || hasRoleLike('Enlace')));
    const reformaFilter = isKids ? 'kids' : (isReforma ? 'reforma' : (currentUser.reforma_filter || null));
    const isPastor = hasRole('Pastor') || hasRole('Pastora') || hasRole('Admin');
    const isMayordomo = hasRoleLike('Mayordomo');
    const isEnlace = (hasRoleLike('Enlace') || (currentUser.impersonate_view === 'coordinador'));

    // Detección específica de Coordinadores de Etapa (Alcance, Acompañamiento, Formación)
    const isCoordEtapa = (hasRoleLike('Alcance') || hasRoleLike('Acompañamiento') || hasRoleLike('Formación')) && hasRoleLike('Coordinador') && !isPastor && !hasRoleLike('Evangelismo') && !hasRoleLike('Auditoría') && !hasRoleLike('Toma de Datos');
    
    // Detección de Coordinadores de Red Reforma/Kids
    const isReformaCoord = reformaFilter && hasRoleLike('Coordinador');

    const labelTerritorio = currentUser.territorio_nombre || 'Territorio';

    // --- LÓGICA DE UNIFICACIÓN PARA REFORMA/KIDS ---
    if (reformaFilter) {
        // 1. Botón de Coordinación (Siempre arriba, ancho total)
        options.push({ 
            text: 'Coordinación', 
            icon: 'enlaces.png', 
            target: isReformaCoord ? 'coordinaciones' : 'enlaces_coordinacion', 
            fullWidth: true 
        });
        
        // 2. Tarjetas de territorio (lado a lado) - Ahora vía MAYORDOMOS
        options.push({
            text: `Territorio<br>${labelTerritorio}`,
            icon: 'territorios.png',
            target: isReformaCoord ? 'reforma_territorio_coord' : 'reforma_territorio_enlace',
            fullWidth: false
        });
        options.push({
            text: `Obreros<br>${labelTerritorio}`,
            icon: 'obreros.png',
            target: 'obreros_reforma_global',
            fullWidth: false
        });


        // Si también es mayordomo, añadir acceso directo a sus lámparas
        if (isMayordomo) {
            options.push({ text: 'Lámparas', icon: 'lampara_icon.png', target: 'lamparas_reporte_territorio', fullWidth: true });
        }

        // 3. Su asignación personal (Obrero)
        options.push({ text: 'Obrero', icon: 'obrero.png', target: 'mis_almas', fullWidth: true });
    } 
    else if (isPastor) {
        // --- VISTA SIMPLIFICADA PARA PASTORES / ADMIN ---
        options.push({ text: 'Coordinaciones', icon: 'coordinaciones.png', target: 'coordinaciones', fullWidth: true });
        options.push({ text: 'Territorio de la Red', icon: 'territorios.png', target: 'territorios_red', fullWidth: false });
        options.push({ text: 'Obreros de la Red', icon: 'obreros.png', target: 'obreros_red', fullWidth: false });
        options.push({ text: 'Lámparas Red', icon: 'lampara_icon.png', target: 'lamparas_reporte_root', fullWidth: true });
        options.push({ text: 'Obrero', icon: 'obrero.png', target: 'mis_almas', fullWidth: true });
    } else {
        // --- VISTA PARA ROLES ESTÁNDAR FUERA DE REFORMA ---
        if (isCoordEtapa) {
            options.push({ text: 'Coordinación', icon: 'enlaces.png', target: 'enlaces_coordinacion', fullWidth: true });
        }
        
        if (isMayordomo) {
            // El territorio y sus obreros aparecen lado a lado
            options.push({
                text: `Territorio<br>${labelTerritorio}`,
                icon: 'territorios.png',
                target: 'territorio_individual',
                fullWidth: false
            });
            options.push({
                text: `Obreros<br>${labelTerritorio}`,
                icon: 'obreros.png',
                target: 'obreros_red',
                fullWidth: false
            });
            options.push({ text: 'Lámparas', icon: 'lampara_icon.png', target: 'lamparas_reporte_territorio', fullWidth: true });
            // Obrero personal siempre al final si es mayordomo
            options.push({ text: 'Obrero', icon: 'obrero.png', target: 'mis_almas', fullWidth: true });
        } else if (isEnlace) {
            // Enlaces que no son coordinadores de etapa ni mayordomos
            options.push({ text: 'Enlace', icon: 'enlaces.png', target: 'obreros_locales', fullWidth: true });
            options.push({ text: 'Obrero', icon: 'obrero.png', target: 'mis_almas', fullWidth: true });
        } else {
            // Obrero raso
            options.push({ text: 'Obrero', icon: 'obrero.png', target: 'mis_almas', fullWidth: true });
        }
    }

    if (hasRoleLike('Evangelismo')) {
        options.push({ text: 'Hacedores Activos', icon: 'obreros.png', target: 'hacedores_activos', fullWidth: true });
    }

    if (hasRoleLike('Encuentro') || hasRole('Pastor') || hasRole('Pastora') || hasRole('Admin')) {
        options.push({ text: 'Encuentro', icon: 'coordinaciones.png', target: 'coordinaciones_encuentro', fullWidth: true });
    }

    if ((hasRoleLike('Toma de Datos') || hasRole('Admin')) && !hasRole('Pastor') && !hasRole('Pastora')) {
        options.push({ text: 'Toma de Datos', icon: 'obreros.png', target: 'coordinador_toma_datos', fullWidth: true });
    }

    return options;
}

function initializeNavigation(rol) {
    navigationStack = [];
    let initialState = {};

    // Prioridad absoluta: Si se pide explícitamente la vista de Obrero (asignación personal por cédula)
    if (rol === 'Obrero') {
        initialState = { 
            level: 'obrero', 
            title: `Almas::${currentUser.nombre}`, 
            obrero_id: currentUser.cedula || currentUser.id,
            apiType: 'obreros'
        };
        navigationStack.push(initialState);
        
        // Asegurar visibilidad de botonera para Obreros
        if (typeof footer !== 'undefined' && footer) {
            footer.style.display = 'flex';
            footer.classList.add('active-footer');
        }
        
        // Sincronizar botón activo (Alcance por defecto)
        if (typeof updateActiveFooterButton === 'function') {
            updateActiveFooterButton(`${currentEtapa}-btn`);
        }
        return;
    }

    if (currentUser.impersonate_view === 'coordinador') {
        if (rol === 'Obrero') {
            initialState = { level: 'obrero', title: `Almas en ${capitalize(currentEtapa)}::${currentUser.nombre}`, obrero_id: currentUser.cedula };
            navigationStack.push(initialState);
            return;
        }
        currentEtapa = currentUser.impersonate_etapa;
        const isReformaContext = currentUser.impersonate_filter && currentUser.impersonate_filter.includes('Reforma');
        initialState = {
            level: 'coordinador',
            title: `${isReformaContext ? 'Coordinadores' : 'Enlaces'} de ${capitalize(currentEtapa)}::${currentUser.impersonate_filter}`,
            coordinador_id: currentUser.impersonate_coord_id,
            is_impersonating: true,
            is_reforma: isReformaContext
        };
        updateActiveFooterButton(`${currentEtapa.replace('ó', 'o')}-btn`);
    } else if (currentUser.impersonate_view === 'reforma_root') {
        if (rol === 'Obrero') {
            initialState = { level: 'obrero', title: `Almas en ${capitalize(currentEtapa)}::${currentUser.nombre}`, obrero_id: currentUser.cedula };
            navigationStack.push(initialState);
            return;
        }
        initialState = {
            level: 'reforma_root',
            title: `Coordinaciones::${currentUser.impersonate_filter && currentUser.impersonate_filter.includes('Kids') ? 'Reforma Kids' : 'Reforma'}`,
            coordinador_id: currentUser.impersonate_coord_id,
            is_reforma: true
        };
        document.querySelectorAll('.footer-btn').forEach(btn => btn.classList.remove('active'));
    }
    else if (rol === 'Pastor' || (userViewMode === 'PASTOR_FULL' && !rol)) {
        const urlParams = new URLSearchParams(window.location.search);
        const viewParam = urlParams.get('view');
        if (viewParam === 'mayordomos') {
            initialState = { level: 'pastor', title: 'Coordinadores Territoriales', apiType: 'mayordomos' };
        } else {
            initialState = { level: 'pastor', title: 'Coordinadores' };
        }
    } else if (rol === 'Mixed' || (userViewMode === 'MIXED' && !rol)) {
        if (hasRoleLike('Alcance')) currentEtapa = 'alcance';
        else if (hasRoleLike('Acompañamiento')) currentEtapa = 'acompanamiento';
        else if (hasRoleLike('Formación')) currentEtapa = 'formacion';

        initialState = {
            level: 'coordinador',
            title: `Enlaces de ${capitalize(currentEtapa)}::${currentUser.nombre}`,
            coordinador_id: currentUser.id
        };
        updateActiveFooterButton(`${currentEtapa.replace('ó', 'o')}-btn`);
    } else if (rol === 'Mayordomo' || (userViewMode === 'MAYORDOMO' && !rol)) {
        const territorio = currentUser.territorio_nombre || currentUser.nombre;
        initialState = { level: 'mayordomo', title: `Enlaces::${territorio}`, mayordomo_id: currentUser.id, apiType: 'mayordomos' };
    } else if (rol === 'Coordinador' || (userViewMode === 'COORDINATOR' && !rol) || (rol && rol.includes('Coordinador'))) {
        if (rol.includes('Alcance')) currentEtapa = 'alcance';
        else if (rol.includes('Acompañamiento')) currentEtapa = 'acompanamiento';
        else if (rol.includes('Formación')) currentEtapa = 'formacion';

        if (rol.includes('Reforma')) {
            initialState = { level: 'reforma_root', title: `Coordinaciones::${rol.includes('Kids') ? 'Reforma Kids' : 'Reforma'}`, coordinador_id: currentUser.id };
            document.querySelectorAll('.footer-btn').forEach(btn => btn.classList.remove('active'));
        } else {
            initialState = { level: 'coordinador', title: `Enlaces de ${capitalize(currentEtapa)}::${currentUser.nombre}`, coordinador_id: currentUser.id };
            updateActiveFooterButton(`${currentEtapa.replace('ó', 'o')}-btn`);
        }
    } else if (rol === 'Enlace' || (userViewMode === 'ENLACE' && !rol) || (rol && rol.includes('Enlace'))) {
        const isReforma = rol.includes('Reforma');
        if (rol.includes('Alcance')) currentEtapa = 'alcance';
        else if (rol.includes('Acompañamiento')) currentEtapa = 'acompanamiento';
        else if (rol.includes('Formación')) currentEtapa = 'formacion';
        
        // Sincronizar etapa global por si acaso
        window.currentEtapa = currentEtapa;


        const territorio = currentUser.territorio_nombre || currentUser.nombre;

        if (isReforma) {
            initialState = {
                level: 'enlaces_coordinacion',
                title: 'Enlaces ' + capitalize(currentEtapa),
                coordinador_id: currentUser.id,
                reforma_filter: rol.includes('Kids') ? 'kids' : 'reforma'
            };
        } else {
            initialState = { level: 'enlace', title: `Obreros::${territorio}`, enlace_id: currentUser.id };
        }
        updateActiveFooterButton(`${currentEtapa.replace('ó', 'o')}-btn`);
    } else {
        initialState = { level: 'obrero', title: `Almas en ${capitalize(currentEtapa)}::${currentUser.nombre}`, obrero_id: currentUser.cedula };
    }
    navigationStack.push(initialState);

    // --- SOPORTE PARA NAVEGACIÓN DESDE EL PORTAL (Gestionado en api.js) ---
}

function handleMenuNavigation(target) {
    const isSeguimiento = window.location.pathname.includes('seguimiento.php');

    if (target === 'hacedores_activos') {
        window.location.href = 'hacedoresactivos.php';
        return;
    }

    if (target === 'coordinaciones_encuentro') {
        window.location.href = 'encuentro_coordinador.php';
        return;
    }

    if (target === 'coordinador_toma_datos') {
        window.location.href = 'toma_datos_coordinador.php';
        return;
    }

    if (target === 'inicio') {
        if (isSeguimiento) {
            if (typeof showView === 'function') {
                showView('home-view');
            } else {
                window.location.href = 'seguimiento.php';
            }
        } else {
            window.location.href = 'seguimiento.php';
        }
        return;
    }

    if (!isSeguimiento) {
        window.location.href = 'seguimiento.php?target=' + target;
        return;
    }

    if (navigationStack.length > 0) {
        navigationStack = [];
    }

    let initialState = {};

    // Detectar si el usuario es de Reforma o Reforma Kids (ahora incluye Enlaces)
    const isReforma = hasRoleLike('Coordinador Reforma') || (hasRoleLike('Enlace') && hasRoleLike('Reforma'));
    const isKids = hasRoleLike('Reforma Kids') || (hasRoleLike('Enlace') && hasRoleLike('Kids'));
    const reformaFilter = isKids ? 'kids' : (isReforma ? 'reforma' : null);

    if (target === 'notificaciones') {
        showView('notifications-view');
        return;
    }

    if (target === 'coordinaciones') {
        if (reformaFilter) {
            initialState = {
                level: 'reforma_root',
                title: 'Coordinadores Generales',
                coordinador_id: currentUser.id,
                reforma_filter: reformaFilter,
                territorio_id: null,
                is_reforma_terminology: true
            };
        } else {
            initialState = { level: 'pastor', title: 'Coordinadores' };
        }
        navigationStack.push(initialState);
    }
    else if (target === 'obreros_locales') {
        const isReformaEnlace = (hasRoleLike('Enlace') && hasRoleLike('Reforma'));
        const reforma_filter = isReformaEnlace ? (hasRoleLike('Kids') ? 'kids' : 'reforma') : (isKids ? 'kids' : (isReforma ? 'reforma' : null));

        initialState = {
            level: 'enlace',
            title: 'Obreros Locales',
            enlace_id: currentUser.id,
            reforma_filter: reforma_filter
        };
        navigationStack.push(initialState);
    }
    else if (target === 'territorios_red') {
        initialState = {
            level: 'pastor',
            title: 'Territorios de la Red',
            apiType: 'mayordomos',
            reforma_filter: reformaFilter
        };
        navigationStack.push(initialState);
    }
    else if (target === 'territorio_individual') {
        // Vista de carpetas local (para Reforma o Mayordomo)
        if (reformaFilter) {
            const territoryId = isKids ? 8 : 1;
            initialState = {
                level: 'reforma_root',
                title: `Territorio::${isKids ? 'Reforma Kids' : 'Reforma'}`,
                coordinador_id: currentUser.id,
                reforma_filter: reformaFilter,
                territorio_id: territoryId,
                is_reforma_terminology: false
            };
            navigationStack.push(initialState);
        } else if (hasRole('Pastor') || hasRole('Pastora') || hasRole('Admin')) {
            // Caso específico solicitado para Pastor/Admin: Territorio "Sin Territorio" con ID 18
            initialState = {
                level: 'mayordomo',
                title: 'Territorio::Sin Territorio',
                mayordomo_id: currentUser.id,
                apiType: 'mayordomos',
                territorio_id: 18
            };
            navigationStack.push(initialState);
        } else if (hasRole('Mayordomo')) {
            const territorio = currentUser.territorio_nombre || currentUser.nombre;
            initialState = { level: 'mayordomo', title: `Enlaces::${territorio}`, mayordomo_id: currentUser.id, apiType: 'mayordomos' };
            navigationStack.push(initialState);
        } else {
            initialState = { level: 'pastor', title: 'Territorios', apiType: 'mayordomos' };
        }
    }
    else if (target === 'enlaces_coordinacion') {
        const isReformaEnlace = (hasRoleLike('Enlace') && hasRoleLike('Reforma'));
        const reforma_filter = isReformaEnlace ? (hasRoleLike('Kids') ? 'kids' : 'reforma') : (isKids ? 'kids' : (isReforma ? 'reforma' : null));

        initialState = {
            level: 'enlaces_coordinacion',
            title: 'Enlaces ' + capitalize(currentEtapa),
            coordinador_id: currentUser.id,
            reforma_filter: reforma_filter
        };
        navigationStack.push(initialState);
    }
    else if (target === 'enlaces') {
        const isCoordEtapa = (hasRoleLike('Coordinador') || (hasRoleLike('Enlace') && hasRoleLike('Reforma'))) && !hasRole('Pastor') && (!hasRoleLike('Reforma') || hasRoleLike('Coordinador') || hasRoleLike('Enlace'));
        // Enlaces directos del usuario (Obreros por Etapa de este líder)
        if (reformaFilter || hasRole('Mayordomo') || isPastor) {
            initialState = {
                level: 'mayordomo',
                title: 'Enlaces Directos',
                mayordomo_id: currentUser.cedula || currentUser.id,
                apiType: 'mayordomos',
                reforma_filter: reformaFilter,
                api_mode: isCoordEtapa ? 'coordinacion' : null
            };
            navigationStack.push(initialState);
        } else {
            initializeNavigation(currentUser.rol);
        }
    }
    else if (target === 'reforma_territorio_coord') {
        const territoryId = isKids ? 8 : 1;
        initialState = {
            level: 'mayordomo',
            title: `Territorio::${isKids ? 'Kids' : 'Reforma'}`,
            mayordomo_id: currentUser.id,
            apiType: 'mayordomos',
            territorio_id: territoryId,
            reforma_filter: reformaFilter
        };
        navigationStack.push(initialState);
    }
    else if (target === 'reforma_territorio_enlace') {
        const territoryId = isKids ? 8 : 1;
        initialState = {
            level: 'enlace',
            title: `Mis Obreros::${isKids ? 'Kids' : 'Reforma'}`,
            enlace_id: currentUser.id,
            apiType: 'mayordomos',
            territorio_id: territoryId,
            reforma_filter: reformaFilter
        };
        navigationStack.push(initialState);
    }
    else if (target === 'obreros_reforma_global') {
        initialState = {
            level: 'all_obreros',
            title: `Obreros Globales::${isKids ? 'Kids' : 'Reforma'}`,
            apiType: 'pastor', // Forzamos pastor.php para la vista global
            reforma_filter: reformaFilter
        };
        navigationStack.push(initialState);
    }
    else if (target === 'obreros_red') {

        const roles = currentUser.roles_raw || [currentUser.rol];
        if (hasRole('Pastor') || hasRole('Pastora') || hasRole('Admin') || reformaFilter) {
            initialState = {
                level: 'all_obreros',
                title: 'Obreros de la Red',
                apiType: 'mayordomos',
                reforma_filter: reformaFilter,
                is_reforma: !!reformaFilter
            };
            navigationStack.push(initialState);
        } else if (hasRole('Mayordomo')) {
            initialState = { level: 'all_obreros', title: 'Obreros del Territorio', apiType: 'mayordomos', mayordomo_id: currentUser.id };
            navigationStack.push(initialState);
        } else {
            const isEnlaceReforma = hasRoleLike('Enlace Reforma') || (currentUser.impersonate_view === 'coordinador');
            if (isEnlaceReforma) {
                initialState = { level: 'mayordomo', title: 'Enlaces Reforma', apiType: 'mayordomos', mayordomo_id: currentUser.id };
                navigationStack.push(initialState);
            } else {
                const enlaceRole = roles.find(r => r && r.startsWith('Enlace'));
                initializeNavigation(enlaceRole || currentUser.rol);
            }
        }
    }
    else if (target === 'lamparas_reporte_root') {
        initialState = {
            level: 'lamparas_root',
            title: 'Lámparas de la Red',
            apiType: 'lamparas_reporte'
        };
        navigationStack.push(initialState);
    }
    else if (target === 'lamparas_reporte_territorio') {
        initialState = {
            level: 'lamparas_territorio',
            title: 'Lámparas del Territorio',
            apiType: 'lamparas_reporte',
            territorio_id: currentUser.territorio_id
        };
        navigationStack.push(initialState);
    }
    else if (target === 'almas' || target === 'mis_almas') {
        // Almas siempre muestra el footer
        if (footer) footer.classList.add('active-footer');
        initializeNavigation('Obrero');
    }

    // --- CORRECCIÓN: CAMBIAR VISTA Y ACTUALIZAR CABECERA (Modo Título Instantáneo sin Conteo) ---
    showView('data-view');
    if (typeof updateHeader === 'function') updateHeader(false);

    if (typeof fetchAndRenderData === 'function') fetchAndRenderData();
}

function updateActiveFooterButton(buttonId) {
    document.querySelectorAll('.footer-btn').forEach(btn => btn.classList.remove('active'));
    const activeBtn = document.getElementById(buttonId);
    if (activeBtn) activeBtn.classList.add('active');
}

function setupSideMenu() {
    console.log("Configurando Side Menu...");
    const sideMenu = document.getElementById('side-menu');
    const menuOverlay = document.getElementById('side-menu-overlay');
    const menuCloseBtn = document.getElementById('menu-close-btn');
    const menuToggleBtns = document.querySelectorAll('.menu-toggle-btn');
    const sideMenuNav = document.getElementById('side-menu-nav');

    if (!sideMenu || !menuOverlay) return;

    // Actualizar saludo en el menú lateral con Branding del Portal
    const menuGreeting = document.getElementById('menu-greeting');
    if (menuGreeting) {
        if (currentUser && currentUser.nombre) {
            // Saludo personalizado: Solo primer nombre, o Pastor/Pastora si corresponde
            let displayName = 'Usuario';
            const isPastor = hasRole('Pastor') || (currentUser.rol === 'Pastor');
            const isPastora = hasRole('Pastora') || (currentUser.rol === 'Pastora');

            if (isPastor) displayName = 'Pastor';
            else if (isPastora) displayName = 'Pastora';
            else displayName = currentUser.nombre.split(' ')[0];

            menuGreeting.innerHTML = `<span>Hola, ${displayName}</span>`;
        } else {
            menuGreeting.innerHTML = `<img src="../assets/images/logo.png" style="height: 45px; filter: brightness(0) invert(1);" alt="Logo">`;
        }
    }

    const openMenu = () => {
        sideMenu.classList.add('show');
        menuOverlay.classList.add('show');
    };

    const closeMenu = () => {
        sideMenu.classList.remove('show');
        menuOverlay.classList.remove('show');
    };

    // Vincular botón dinámico de cabecera (Portal Style)
    const navBtn = document.getElementById('portal-nav-btn');
    if (navBtn) {
        navBtn.onclick = (e) => {
            e.preventDefault();
            const isSeguimiento = window.location.pathname.includes('seguimiento.php');
            if (!isSeguimiento) {
                openMenu();
                return;
            }
            const isHome = currentActiveView === 'home-view' && navigationStack.length <= 1;
            if (isHome) {
                openMenu();
            } else {
                // Retroceso inteligente
                if (navigationStack.length > 1) {
                    if (backNavBtn) backNavBtn.click();
                } else {
                    handleMenuNavigation('inicio');
                }
            }
        };
    }

    // Vincular todos los botones de hamburguesa viejos (compatibilidad)
    menuToggleBtns.forEach(btn => {
        if (btn.id !== 'portal-nav-btn') {
            btn.onclick = (e) => { e.preventDefault(); openMenu(); };
        }
    });

    if (menuCloseBtn) menuCloseBtn.onclick = closeMenu;
    menuOverlay.onclick = closeMenu;

    // Inyectar versión y botón de forma centralizada
    if (typeof renderSidebarFooter === 'function') {
        renderSidebarFooter('sw-version');
    }

    // Renderizar opciones del menú lateral según el rol del usuario
    const options = getAppNavigationOptions();

    // Añadimos 'Inicio' al principio manualmente solo al menú lateral
    const menuOptions = [
        { text: 'Inicio', icon: 'home.png', target: 'inicio' },
        ...options
    ];

    if (sideMenuNav) {
        sideMenuNav.innerHTML = menuOptions.map(opt => `
            <div class="menu-item" data-target="${opt.target}">
                <img src="../assets/images/${opt.icon}" class="menu-item-icon">
                <span>${opt.text}</span>
            </div>
        `).join('');

        sideMenuNav.querySelectorAll('.menu-item').forEach(item => {
            item.onclick = (e) => {
                e.preventDefault();
                const target = item.getAttribute('data-target');
                handleMenuNavigation(target);
                closeMenu();
            };
        });
    }

    // Configurar botón de cierre de sesión
    const logoutBtn = document.getElementById('menu-logout-btn');
    if (logoutBtn) {
        logoutBtn.onclick = (e) => {
            e.preventDefault();
            window.location.href = '/app/api/logout.php';
        };
    }
}

// --- EXPOSICIÓN AL OBJETO WINDOW ---
window.setupAdvancedBackButton = setupAdvancedBackButton;
window.showView = showView;
window.initializeNavigation = initializeNavigation;
window.handleMenuNavigation = handleMenuNavigation;
window.updateActiveFooterButton = updateActiveFooterButton;
window.setupSideMenu = setupSideMenu;

