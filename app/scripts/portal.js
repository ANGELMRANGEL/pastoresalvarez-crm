// Lógica principal para el portal estático (PWA Entry Point)

const API_URL = '/app/api/metadata/portal.php';
let appConfig = null;

const ICON_MENU = '<i class="fas fa-bars"></i>';
const ICON_BACK = '<i class="fas fa-chevron-left"></i>';

let currentUser = null;

// --- UTILIDADES DE ROLES (Portadas de navigation.js) ---
const hasRole = (role) => currentUser && currentUser.roles_raw && currentUser.roles_raw.includes(role);
const hasRoleLike = (rolePart) => currentUser && currentUser.roles_raw && currentUser.roles_raw.some(r => r && r.toLowerCase().includes(rolePart.toLowerCase()));

function getAppNavigationOptions() {
    if (!currentUser) return [];
    const options = [];

    const isPastor = hasRole('Pastor') || hasRole('Pastora') || hasRole('Admin');
    const isMayordomo = hasRoleLike('Mayordomo');
    const isCoordEtapa = (hasRoleLike('Alcance') || hasRoleLike('Acompañamiento') || hasRoleLike('Formación')) && hasRoleLike('Coordinador') && !isPastor && !hasRoleLike('Evangelismo') && !hasRoleLike('Auditoría') && !hasRoleLike('Toma de Datos');
    const isEnlace = hasRoleLike('Enlace') || (currentUser.impersonate_view === 'coordinador');

    if (isPastor) {
        options.push({ text: 'Coordinaciones', icon: 'coordinaciones.png', target: 'coordinaciones', fullWidth: true });
        options.push({ text: 'Territorios de la Red', icon: 'territorios.png', target: 'territorios_red' });
        options.push({ text: 'Obreros de la Red', icon: 'obreros.png', target: 'obreros_red' });
        options.push({ text: 'Sin Territorio', icon: 'territorios.png', target: 'territorio_individual', fullWidth: true });
    } else {
        const labelTerritorio = currentUser.territorio_nombre || 'Territorio';

        let etapaName = '';
        const rolesToCheck = (currentUser.roles_raw || [currentUser.rol]).filter(Boolean);
        for (const r of rolesToCheck) {
            if (typeof r === 'string' && r.includes('Alcance')) { etapaName = 'Alcance'; break; }
            if (typeof r === 'string' && r.includes('Acompañamiento')) { etapaName = 'Acompañamiento'; break; }
            if (typeof r === 'string' && r.includes('Formación')) { etapaName = 'Formación'; break; }
        }

        if (isCoordEtapa) {
            const coordLabel = etapaName ? `Coordinación de ${etapaName}` : 'Coordinación de Red';
            options.push({ text: coordLabel, icon: 'enlaces.png', target: 'enlaces_coordinacion', fullWidth: true });

            if (isMayordomo) {
                options.push({ text: labelTerritorio, icon: 'territorios.png', target: 'territorio_individual' });
                options.push({ text: 'Obreros Territorio', icon: 'obreros.png', target: 'obreros_red' });
            }
        } else if (isMayordomo) {
            options.push({ text: labelTerritorio, icon: 'territorios.png', target: 'territorio_individual' });
            options.push({ text: 'Obreros Territorio', icon: 'obreros.png', target: 'obreros_red' });
        } else if (isEnlace) {
            options.push({ text: 'Obreros Territorio', icon: 'obreros.png', target: 'obreros_red', fullWidth: true });
        }
    }
    options.push({ text: 'Obrero', icon: 'almas.png', target: 'almas', fullWidth: true });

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

document.addEventListener('DOMContentLoaded', async () => {
    // 1. Splash Screen Logic
    const splashScreen = document.getElementById('splash-screen');
    const mainPortal = document.getElementById('main-portal');

    // Bloqueo instantáneo si viene de una redirección de actualización
    const urlParams = new URLSearchParams(window.location.search);
    if (urlParams.get('update_required') === 'true') {
        const modal = document.getElementById('update-modal');
        if (modal) modal.classList.add('show');
    }

    // Función para mostrar el contenido principal con transición seda (Cross-fade)
    // MOSTRAR PORTAL INMEDIATAMENTE PARA EVITAR BLOQUEOS
    const showPortal = () => {
        if (!mainPortal) return;
        mainPortal.style.display = 'block';
        mainPortal.style.opacity = '1';
        if (splashScreen) splashScreen.style.display = 'none';
    };
    showPortal();

    try {
        await loadSidebarComponent();
        await checkSession();

        setupSideMenu();
    } catch (e) {
        console.error("Portal: Error en sesión o carga", e);
    }


    // Función para cargar el sidebar centralizado y corregir rutas
    async function loadSidebarComponent() {
        const container = document.getElementById('sidebar-container');
        if (!container) return;
        try {
            const response = await fetch('/app/views/side_menu.php');
            let html = response.ok ? await response.text() : '';

            // Corrección quirúrgica de rutas para el nivel de index.html
            html = html.replace(/\.\.\/assets\//g, 'assets/');

            container.innerHTML = html;

            // INYECCIÓN DE VERSIÓN Y BOTÓN (Justo después de cargar el HTML)
            if (typeof renderSidebarFooter === 'function') {
                renderSidebarFooter('sw-version');
            }
        } catch (err) {
            console.error("Error cargando sidebar centralizado:", err);
        }
    }

    // 3. Fetch Config (Banners & Basic Data)
    try {
        const response = await fetch(API_URL);
        if (response.ok) {
            appConfig = await response.json();
            if (appConfig.success) {
                renderBanners(appConfig.banners);
                updateStaticContent(appConfig);
                setupCongregationalLamps(appConfig.cong_data);

                if (appConfig.is_admin) {
                    const adminMenu = document.getElementById('admin-menu');
                    if (adminMenu) adminMenu.style.display = 'block';
                }
            }
        }
    } catch (err) {
        console.error("Error fetching config:", err);
    } finally {
        // Garantizar que llegamos a mostrar el portal aunque falle el fetch de banners
        if (appConfig === null) {
            renderMainGrid(!!currentUser, currentUser);
        }
        showPortal();
    }

    initServiceWorker();
    setupPullToRefresh();
    setupCacheModalListeners();
});

// --- LÓGICA DE LIMPIEZA DE CACHÉ ---
function setupCacheModalListeners() {
    const btnConfirm = document.getElementById('btn-confirm-cache');
    const btnCancel = document.getElementById('btn-cancel-cache');
    const modal = document.getElementById('cache-confirm-modal');

    if (btnConfirm) {
        btnConfirm.onclick = () => {
            if (modal) modal.classList.remove('show');
            executeDetailedCacheClear();
        };
    }
    if (btnCancel) {
        btnCancel.onclick = () => {
            if (modal) modal.classList.remove('show');
        };
    }
}

async function forceClearCache(silent = false) {
    if (silent) {
        executeDetailedCacheClear(true);
    } else {
        // Cerrar el sidebar automáticamente para ver el modal
        if (typeof window.toggleSideMenu === 'function') window.toggleSideMenu(false);

        const modal = document.getElementById('cache-confirm-modal');
        if (modal) modal.classList.add('show');
    }
}

async function executeDetailedCacheClear(silent = false) {
    try {
        // Mostrar algún feedback si no es silent (ya sea vía modal o toast)
        console.log("Portal: Iniciando limpieza profunda de caché...");

        // 1. Desregistrar Service Workers
        if (navigator.serviceWorker) {
            const registrations = await navigator.serviceWorker.getRegistrations();
            for (let registration of registrations) {
                await registration.unregister();
            }
        }

        // 2. Limpiar Cache Storage
        if (window.caches) {
            const keys = await caches.keys();
            for (let key of keys) {
                await caches.delete(key);
            }
        }

        // 3. Limpiar Local y Session Storage
        localStorage.clear();
        sessionStorage.clear();

        // 4. Recarga forzada
        window.location.reload(true);
    } catch (err) {
        console.error("Error al limpiar el caché:", err);
        if (!silent) alert("Hubo un error al limpiar el caché. Intenta cerrar la aplicación manualmente.");
    }
}

// --- LÓGICA PULL TO REFRESH ---
function setupPullToRefresh() {
    let startY = 0;
    let currentY = 0;
    let isPulling = false;
    const threshold = 60;
    const maxPull = 80;
    const portal = document.getElementById('main-portal');
    const indicator = document.getElementById('ptr-indicator');
    const icon = indicator ? indicator.querySelector('.ptr-spinner') : null;

    document.addEventListener('touchstart', (e) => {
        const activeView = document.querySelector('.view.active');
        if (!activeView || activeView.scrollTop !== 0) return;

        startY = e.touches[0].pageY;
        isPulling = true;
        portal.classList.remove('main-portal-pulling');
        if (activeView) activeView.style.transition = 'none';
        if (icon) icon.classList.remove('ptr-spinning');
    }, { passive: true });

    document.addEventListener('touchmove', (e) => {
        if (!isPulling) return;

        currentY = e.touches[0].pageY;
        const pullDist = currentY - startY;

        if (pullDist > 0) {
            const activeView = document.querySelector('.view.active');
            if (!activeView) return;

            // Aplicar resistencia
            const resistance = Math.min(pullDist * 0.4, maxPull);
            activeView.style.transform = `translateY(${resistance}px)`;

            if (resistance > 0) {
                portal.classList.add('main-portal-pulling');
            }
        }
    }, { passive: true });

    document.addEventListener('touchend', async () => {
        if (!isPulling) return;
        isPulling = false;

        const activeView = document.querySelector('.view.active');
        if (!activeView) return;

        const pullDist = currentY - startY;
        const finalPull = Math.min(pullDist * 0.4, maxPull);

        if (finalPull >= threshold) {
            // Activar actualización
            if (icon) {
                icon.classList.add('ptr-spinning');
            }
            if (indicator) indicator.classList.add('ptr-refreshing');
            activeView.style.transform = `translateY(${threshold}px)`;

            // Acción real de refresco
            setTimeout(() => forceClearCache(true), 500);
        } else {
            // Cancelar y volver
            activeView.style.transition = 'transform 0.3s cubic-bezier(0.16, 1, 0.3, 1)';
            activeView.style.transform = 'translateY(0)';
            portal.classList.remove('main-portal-pulling');
        }

        startY = 0;
        currentY = 0;
    });
}


// --- LÓGICA DE SESIÓN Y MENÚ ---
async function checkSession() {
    try {
        const response = await fetch('/app/api/auth/session.php');
        const data = await response.json();

        if (data.loggedIn && data.user) {
            console.log("Portal: Sesión detectada para", data.user.nombre);
            currentUser = data.user;
            renderSidebar(true, data.user);
            renderMainGrid(true, data.user);

            // --- Sincronización de Notificaciones ---
            syncNotificationIcon();
            updateNotificationBadge();
            // Refrescar cada minuto
            setInterval(updateNotificationBadge, 60000);
        } else {
            console.log("Portal: No hay sesión activa.");
            currentUser = null;
            renderSidebar(false, null);
            renderMainGrid(false, null);
        }
    } catch (err) {
        console.error("Session check failed:", err);
        renderSidebar(false, null);
        renderMainGrid(false, null);
    }
}

// --- LÓGICA DE NOTIFICACIONES REMOVIDA (Ahora en modules/notifications.js) ---

// El módulo notifications.js maneja globalmente todo lo referente a Push.
// Solo se retiene el listener del portal para redirección a PWA si fuera necesario.
document.addEventListener('click', (e) => {
    const btn = e.target.closest('.btn-manual-notify');
    if (btn) {
        if ('Notification' in window && Notification.permission === 'granted') {
            if (typeof showNotificationView === 'function') showNotificationView();
        } else {
            if (typeof enableNotifications === 'function') enableNotifications();
        }
    }
});

function setupSideMenu() {
    const navBtn = document.getElementById('portal-nav-btn');
    const closeBtn = document.getElementById('menu-close-btn');
    const overlay = document.getElementById('side-menu-overlay');
    const sideMenu = document.getElementById('side-menu');

    if (!navBtn || !sideMenu || !overlay) return;


    navBtn.onclick = (e) => {
        if (e) e.preventDefault();
        const isHome = document.getElementById('view-home').classList.contains('active');
        if (isHome) {
            toggleSideMenu(true);
        } else {
            if (window.history.length > 1 && previousView && previousView !== 'view-home') {
                goTo(previousView);
            } else {
                goTo('view-home');
            }
        }
    };
}

// Redundant definition removed as it is now in the HTML for performance
/*
window.toggleSideMenu = function (show) { ... }
*/

function renderSidebar(isLoggedIn, user) {
    const nav = document.getElementById('side-menu-nav');
    const greeting = document.getElementById('menu-greeting');
    const fixedOptions = document.getElementById('side-menu-fixed-options');
    const logoutBtn = document.getElementById('menu-logout-btn');

    if (!nav) return;
    nav.innerHTML = '';

    if (isLoggedIn && user) {
        // Saludo personalizado: Solo primer nombre, o Pastor/Pastora si corresponde
        let displayName = 'Usuario';
        const isPastor = hasRole('Pastor') || (user.rol === 'Pastor');
        const isPastora = hasRole('Pastora') || (user.rol === 'Pastora');

        if (isPastor) displayName = 'Pastor';
        else if (isPastora) displayName = 'Pastora';
        else if (user.nombre) displayName = user.nombre.split(' ')[0];

        greeting.innerHTML = `<span>Hola, ${displayName}</span>`;
        if (logoutBtn) logoutBtn.style.display = 'flex';

        // Opciones principales (Mapeadas de la PWA)
        const pwaOptions = getAppNavigationOptions();
        const items = [
            { text: 'Inicio', icon: 'assets/images/home.png', link: '#' },
            ...pwaOptions.map(opt => ({
                text: opt.text,
                icon: opt.icon.startsWith('assets/') ? opt.icon : `assets/images/${opt.icon}`,
                link: `/app/seguimiento.php?target=${opt.target}`
            }))
        ];

        items.forEach(item => {
            const el = document.createElement('a');
            el.className = 'menu-item';
            el.href = item.link;
            if (item.link === '#') el.onclick = (e) => { e.preventDefault(); goTo('view-home'); toggleSideMenu(false); };
            el.innerHTML = `<img src="${item.icon}" class="menu-item-icon"><span>${item.text}</span>`;
            nav.appendChild(el);
        });

        // Opciones fijas (Arriba de la línea)
        if (fixedOptions) {
            fixedOptions.innerHTML = `
                <a href="/login.php" class="menu-item">
                    <img src="assets/images/admin.png" class="menu-item-icon">
                    <span>Admin</span>
                </a>
            `;
        }
    } else {
        // Logo para visitante
        greeting.innerHTML = `<img src="assets/images/logosidemenu.png" style="height: 32px; width: auto; filter: brightness(0) invert(1);" alt="Logo">`;
        if (logoutBtn) logoutBtn.style.display = 'none';

        const publicItems = [
            { text: 'APP', icon: 'assets/images/app.png', link: '/app/seguimiento.php' },
            { text: 'Admin', icon: 'assets/images/admin.png', link: '/login.php' }
        ];

        publicItems.forEach(item => {
            const el = document.createElement('a');
            el.className = 'menu-item';
            el.href = item.link;
            el.innerHTML = `<img src="${item.icon}" class="menu-item-icon"><span>${item.text}</span>`;
            nav.appendChild(el);
        });

        if (fixedOptions) {
            fixedOptions.innerHTML = `
                <div class="side-menu-divider"></div>
            `;
        }
    }
}

function renderMainGrid(isLoggedIn, user) {
    const container = document.getElementById('main-buttons-container');
    if (!container) return;

    // Solo limpiar si no hay botones estáticos visibles o si queremos regenerar
    container.innerHTML = '';
    const isPastor = hasRole('Pastor') || hasRole('Pastora') || hasRole('Admin');
    const baseButtons = [
        { title: 'Lámparas Familiares', subtitle: 'Volviendo a la mesa', icon: 'fas fa-home', action: 'initFamiliasRegistration()' },
        { title: 'Encendido Semanal', subtitle: 'Enciende tu lámpara cada semana', icon: 'fas fa-fire', link: '/app/encender_lampara.php' },
        { title: 'Registro Alcance', subtitle: 'Gánate un alma para Cristo', icon: 'fas fa-file-alt', link: '/app/registro/index.php' },
        { title: 'Diezmos y Ofrendas', subtitle: 'Queremos orar por tu semilla', icon: 'fas fa-hand-holding-heart', link: 'app/ofrendas/' },
        { title: 'Escuela', subtitle: 'Pagos, Consultas y Soporte', icon: 'fas fa-graduation-cap', link: 'https://escueladondivino.com/index.html', target: '_blank' },
        { title: 'Plataforma Sion', subtitle: 'Registrate aquí', icon: 'fas fa-map-marker-alt', link: 'https://plataformasion.org/discipulos.php', target: '_blank' },
        { title: 'Predicas Online', subtitle: 'Accesa a nuestro canal', icon: 'fab fa-youtube', link: 'https://youtube.com/@dondivinointernacional', target: '_blank' }
    ];

    baseButtons.forEach(btn => {
        const el = document.createElement(btn.link ? 'a' : 'button');
        el.className = 'nav-button';
        if (btn.link) {
            el.href = btn.link;
            if (btn.target) {
                el.target = btn.target;
                el.rel = 'noopener noreferrer';
            }
        } else {
            el.setAttribute('onclick', btn.action);
        }
        el.innerHTML = `
            <i class="${btn.icon}"></i>
            <div class="btn-content">
                <span class="btn-title">${btn.title}</span>
                <span class="btn-subtitle">${btn.subtitle}</span>
            </div>
        `;
        container.appendChild(el);
    });
}

// --- RENDER BANNERS ---
function renderBanners(banners) {
    const slider = document.getElementById('mainSlider');
    if (!slider) return;

    slider.innerHTML = ''; // Limpiar

    banners.forEach(b => {
        const isVerse = b.is_verse ? 'verse-slide' : '';
        const titleId = b.is_verse ? 'id="verse-title"' : '';
        const textId = b.is_verse ? 'id="verse-text"' : '';
        const citationId = b.is_verse ? `<span class="citation" id="verse-citation">${b.referencia || ''}</span>` : '';

        const slideHtml = `
            <div class="slide ${isVerse} ${b.is_verse ? 'loading-scratch scratching' : ''}" style="position: relative;">
                <img src="${b.fondo}" alt="Banner">
                <div class="slide-content">
                    ${b.is_verse ? '' : `<h3 ${titleId}>${b.titulo}</h3>`}
                    <p ${textId}>${b.is_verse ? `"${b.detalle}"` : b.detalle}</p>
                    ${citationId}
                </div>
                ${b.is_verse ? '<canvas class="scratch-canvas"></canvas>' : ''}
            </div>
        `;
        slider.innerHTML += slideHtml;
    });

    // Inicializar Raspaditos de forma inmediata
    initScratchCards();

    // Iniciar Auto-Slider
    let currentSlide = 0;
    const totalSlides = banners.length;
    let sliderTimeout;

    function startSlider() {
        if (totalSlides <= 1) return;

        // Si es un versículo y tiene el raspadito activo, NO MOVER hasta que se limpie
        const isVerse = banners[currentSlide].is_verse;
        const hasScratch = document.querySelector('.scratch-canvas');

        if (isVerse && hasScratch) return;

        // Tiempo según tipo: 10s para versículo (ya revelado), 5s para resto
        const delay = isVerse ? 10000 : 5000;

        sliderTimeout = setTimeout(() => {
            currentSlide = (currentSlide + 1) % totalSlides;
            slider.style.transform = `translateX(-${currentSlide * 100}%)`;
            startSlider();
        }, delay);
    }

    function stopSlider() {
        clearTimeout(sliderTimeout);
    }

    startSlider();

    // Exportar para que initScratchCards pueda usarlo
    window.pausePortalSlider = stopSlider;
    window.resumePortalSlider = () => {
        stopSlider();
        startSlider();
    };
}

function initScratchCards() {
    const canvases = document.querySelectorAll('.scratch-canvas');
    canvases.forEach(canvas => {
        const ctx = canvas.getContext('2d');
        const container = canvas.parentElement;
        const mainContainer = document.querySelector('.slider-container');
        if (mainContainer) {
            mainContainer.classList.add('has-scratch');
        }

        let isDrawing = false;

        function drawCanvasContent(w, h) {
            const dpr = window.devicePixelRatio || 1;
            ctx.setTransform(1, 0, 0, 1, 0, 0); // Restablecer transformación
            ctx.scale(dpr, dpr); // Soporte Retina

            // Limpiar todo el canvas para pintar la transparencia de los cortes del ticket
            ctx.clearRect(0, 0, w, h);

            // Función para dibujar el contorno exterior del ticket con dientes y cortes circulares
            function drawOuterTicketPath(margin, cutoutRadius, toothSize) {
                ctx.beginPath();
                const x = margin;
                const y = margin;
                const width = w - margin * 2;
                const height = h - margin * 2;

                const rX = x + width;
                const bY = y + height;
                const midY = y + height / 2;

                ctx.moveTo(x, y);
                ctx.lineTo(rX, y); // Borde superior recto

                // Borde derecho (con dientes y corte)
                const rightTopStart = y;
                const rightTopEnd = midY - cutoutRadius;
                const numTeethTop = Math.round((rightTopEnd - rightTopStart) / (toothSize * 2));
                const stepTop = (rightTopEnd - rightTopStart) / Math.max(1, numTeethTop);
                for (let i = 0; i < numTeethTop; i++) {
                    const currY = rightTopStart + i * stepTop;
                    ctx.lineTo(rX - toothSize, currY + stepTop / 2);
                    ctx.lineTo(rX, currY + stepTop);
                }
                ctx.lineTo(rX, rightTopEnd);

                // Corte circular derecho hacia adentro
                ctx.arc(rX, midY, cutoutRadius, -Math.PI / 2, Math.PI / 2, true);

                // Dientes inferiores derechos
                const rightBottomStart = midY + cutoutRadius;
                const rightBottomEnd = bY;
                const numTeethBottom = Math.round((rightBottomEnd - rightBottomStart) / (toothSize * 2));
                const stepBottom = (rightBottomEnd - rightBottomStart) / Math.max(1, numTeethBottom);
                for (let i = 0; i < numTeethBottom; i++) {
                    const currY = rightBottomStart + i * stepBottom;
                    ctx.lineTo(rX - toothSize, currY + stepBottom / 2);
                    ctx.lineTo(rX, currY + stepBottom);
                }
                ctx.lineTo(rX, bY);
                ctx.lineTo(x, bY); // Borde inferior recto

                // Borde izquierdo (con dientes y corte, de abajo hacia arriba)
                const leftBottomStart = bY;
                const leftBottomEnd = midY + cutoutRadius;
                const numTeethLeftBottom = Math.round((leftBottomStart - leftBottomEnd) / (toothSize * 2));
                const stepLeftBottom = (leftBottomStart - leftBottomEnd) / Math.max(1, numTeethLeftBottom);
                for (let i = 0; i < numTeethLeftBottom; i++) {
                    const currY = leftBottomStart - i * stepLeftBottom;
                    ctx.lineTo(x + toothSize, currY - stepLeftBottom / 2);
                    ctx.lineTo(x, currY - stepLeftBottom);
                }
                ctx.lineTo(x, leftBottomEnd);

                // Corte circular izquierdo hacia adentro
                ctx.arc(x, midY, cutoutRadius, Math.PI / 2, -Math.PI / 2, true);

                // Dientes superiores izquierdos
                const leftTopStart = midY - cutoutRadius;
                const leftTopEnd = y;
                const numTeethLeftTop = Math.round((leftTopStart - leftTopEnd) / (toothSize * 2));
                const stepLeftTop = (leftTopStart - leftTopEnd) / Math.max(1, numTeethLeftTop);
                for (let i = 0; i < numTeethLeftTop; i++) {
                    const currY = leftTopStart - i * stepLeftTop;
                    ctx.lineTo(x + toothSize, currY - stepLeftTop / 2);
                    ctx.lineTo(x, currY - stepLeftTop);
                }
                ctx.lineTo(x, y);
                ctx.closePath();
            }

            // Función para dibujar el borde interior del ticket de forma concéntrica al corte circular
            function drawInnerTicketPath(margin, outerMargin, outerRadius) {
                ctx.beginPath();
                const x = margin;
                const y = margin;
                const width = w - margin * 2;
                const height = h - margin * 2;

                const rX = x + width;
                const bY = y + height;
                const midY = y + height / 2;

                // Parámetros concéntricos para que la línea interna dibuje un arco paralelo al corte circular exterior
                const padding = margin - outerMargin; // Distancia entre el borde externo e interno (e.g. 10 - 4 = 6)
                const innerRadius = outerRadius + padding; // Para bordear el corte por dentro, el radio debe ser mayor (e.g. 14 + 6 = 20)

                // dy es la distancia vertical desde midY hasta la intersección de la línea recta vertical y el arco concéntrico
                const dy = Math.sqrt(innerRadius * innerRadius - padding * padding); // sqrt(20^2 - 6^2) = sqrt(364) ≈ 19.08

                // Ángulo para el arco lateral derecho
                const angleRightStart = Math.atan2(-dy, -padding); // Tercer cuadrante (curva hacia la izquierda, inward)
                const angleRightEnd = Math.atan2(dy, -padding);   // Segundo cuadrante

                // Ángulos para el arco lateral izquierdo
                const angleLeftStart = Math.atan2(-dy, padding);  // Cuarto cuadrante
                const angleLeftEnd = Math.atan2(dy, padding);    // Primer cuadrante

                ctx.moveTo(x, y);
                ctx.lineTo(rX, y); // Superior

                // Lateral derecho (va de arriba a abajo)
                ctx.lineTo(rX, midY - dy);
                ctx.arc(w - outerMargin, midY, innerRadius, angleRightStart, angleRightEnd, true);
                ctx.lineTo(rX, bY);

                ctx.lineTo(x, bY); // Inferior

                // Lateral izquierdo (va de abajo a arriba)
                ctx.lineTo(x, midY + dy);
                ctx.arc(outerMargin, midY, innerRadius, angleLeftEnd, angleLeftStart, true);
                ctx.lineTo(x, y);

                ctx.closePath();
            }

            // 1. Gradiente diagonal de oro que replica de forma súper suave y elegante el ticket de referencia
            const goldGrad = ctx.createLinearGradient(0, h * 0.15, w, h * 0.85); // Ligera inclinación diagonal
            goldGrad.addColorStop(0.0, '#cda759');  // Oro medio satinado
            goldGrad.addColorStop(0.2, '#c19c4e');  // Oro de transición suave
            goldGrad.addColorStop(0.38, '#f5e4b7'); // Rampa ascendente del destello (oro muy claro)
            goldGrad.addColorStop(0.48, '#ffffff'); // Destello metálico blanco principal (brillo suave y ancho)
            goldGrad.addColorStop(0.58, '#f4e3b3'); // Rampa descendente del destello
            goldGrad.addColorStop(0.75, '#cca659'); // Oro rico
            goldGrad.addColorStop(0.9, '#dfbd72');  // Destello secundario suave a la derecha
            goldGrad.addColorStop(1.0, '#b08a3d');  // Oro profundo al final

            // Dibujar fondo del ticket con sombra arrojada suave
            ctx.save();
            ctx.shadowColor = 'rgba(0, 0, 0, 0.4)';
            ctx.shadowBlur = 8;
            ctx.shadowOffsetX = 0;
            ctx.shadowOffsetY = 4;
            drawOuterTicketPath(4, 14, 3);
            ctx.fillStyle = goldGrad;
            ctx.fill();
            ctx.restore();

            // Recortar dibujo interno al área del ticket
            ctx.save();
            drawOuterTicketPath(4, 14, 3);
            ctx.clip();

            // A. Cepillado metálico satinado horizontal ultra fino
            ctx.lineWidth = 0.5;
            for (let i = 0; i < h; i += 1.2) {
                ctx.strokeStyle = `rgba(255, 250, 230, ${Math.random() * 0.045 + 0.005})`;
                ctx.beginPath();
                ctx.moveTo(0, i);
                ctx.lineTo(w, i);
                ctx.stroke();
            }

            // B. Ruido / Grano metálico fino (blanco y negro)
            for (let i = 0; i < 1500; i++) {
                const px = Math.random() * w;
                const py = Math.random() * h;
                const size = Math.random() * 0.8 + 0.2;
                const opacity = Math.random() * 0.045 + 0.005;
                ctx.fillStyle = `rgba(255, 255, 255, ${opacity})`;
                ctx.fillRect(px, py, size, size);
            }
            for (let i = 0; i < 1000; i++) {
                const px = Math.random() * w;
                const py = Math.random() * h;
                const size = Math.random() * 0.8 + 0.2;
                const opacity = Math.random() * 0.03 + 0.005;
                ctx.fillStyle = `rgba(0, 0, 0, ${opacity})`;
                ctx.fillRect(px, py, size, size);
            }

            // C. Reflejo/Destello diagonal de luz pulida
            const shineGrad = ctx.createLinearGradient(0, 0, w, h);
            shineGrad.addColorStop(0.0, 'rgba(255, 255, 255, 0.0)');
            shineGrad.addColorStop(0.32, 'rgba(255, 255, 255, 0.0)');
            shineGrad.addColorStop(0.45, 'rgba(255, 255, 255, 0.12)');
            shineGrad.addColorStop(0.48, 'rgba(255, 255, 255, 0.25)');
            shineGrad.addColorStop(0.51, 'rgba(255, 255, 255, 0.12)');
            shineGrad.addColorStop(0.65, 'rgba(255, 255, 255, 0.0)');
            shineGrad.addColorStop(1.0, 'rgba(255, 255, 255, 0.0)');
            ctx.fillStyle = shineGrad;
            ctx.fillRect(0, 0, w, h);

            ctx.restore(); // Salir del clip

            // 2. Trazo del borde exterior del ticket (línea delgada dorada vibrante)
            drawOuterTicketPath(4, 14, 3);
            ctx.strokeStyle = '#dfba73';
            ctx.lineWidth = 1;
            ctx.stroke();

            // 3. Trazo del borde interior del ticket (línea en bajorrelieve negro)
            // A. Brillo inferior del relieve (blanco translúcido)
            ctx.save();
            ctx.translate(0.5, 0.5);
            drawInnerTicketPath(10, 4, 14);
            ctx.strokeStyle = 'rgba(255, 255, 255, 0.45)';
            ctx.lineWidth = 1.0;
            ctx.stroke();
            ctx.restore();

            // B. Línea principal en negro puro (grabado)
            drawInnerTicketPath(10, 4, 14);
            ctx.strokeStyle = '#000000';
            ctx.lineWidth = 1.0;
            ctx.stroke();

            // Nota: las fuentes ya están cargadas porque measureAndDraw espera document.fonts.ready
            ctx.save();

            // --- TEXTO 1: DESCUBRE UNA ---
            ctx.font = 'bold 11px "Inter", sans-serif';
            ctx.textAlign = 'center';
            ctx.textBaseline = 'middle';
            const yDescubre = h / 2 - 15;

            // Relieve/Bisel
            ctx.fillStyle = 'rgba(255, 255, 255, 0.45)';
            ctx.fillText('DESCUBRE TU', w / 2 + 0.5, yDescubre + 0.5);
            ctx.fillStyle = '#000000';
            ctx.fillText('DESCUBRE TU', w / 2, yDescubre);

            // --- TEXTO 2: PROMESA (Estilo Cinzel) ---
            ctx.font = 'bold 28px "Cinzel", serif';
            ctx.textAlign = 'center';
            ctx.textBaseline = 'middle';
            const yPromesa = h / 2 + 13;

            // Relieve/Bisel
            ctx.fillStyle = 'rgba(255, 255, 255, 0.45)';
            ctx.fillText('PROMESA', w / 2 + 0.6, yPromesa + 0.6);
            ctx.fillStyle = 'rgba(0, 0, 0, 0.15)';
            ctx.fillText('PROMESA', w / 2 - 0.6, yPromesa - 0.6);
            ctx.fillStyle = '#000000';
            ctx.fillText('PROMESA', w / 2, yPromesa);

            ctx.restore();
        }

        // Función centralizada para medir y dibujar el canvas (espera fuentes primero)
        let _drawPending = false;
        function measureAndDraw(sourceW, sourceH) {
            if (_drawPending) return;
            _drawPending = true;
            document.fonts.ready.then(() => {
                _drawPending = false;
                const width = sourceW;
                const height = sourceH;
                if (width <= 0 || height <= 0) return;

                const dpr = window.devicePixelRatio || 1;
                const canvasW = width;
                const canvasH = height;

                // Evitar bucle infinito de ResizeObserver verificando si el tamaño real cambió antes de redibujar
                const currentStyleW = parseFloat(canvas.style.width) || 0;
                const currentStyleH = parseFloat(canvas.style.height) || 0;
                if (Math.abs(currentStyleW - canvasW) < 2 && Math.abs(currentStyleH - canvasH) < 2) return;

                canvas.width = canvasW * dpr;
                canvas.height = canvasH * dpr;
                canvas.style.width = canvasW + 'px';
                canvas.style.height = canvasH + 'px';
                canvas.style.left = '0px';
                canvas.style.top = '0px';
                canvas.style.position = 'absolute';

                drawCanvasContent(canvasW, canvasH);

                requestAnimationFrame(() => {
                    if (container) container.classList.remove('loading-scratch');
                });
            });
        }

        // Usar ResizeObserver para esperar a que el contenedor sea visible y tenga dimensiones reales en pantalla
        let _roTimer = null;
        const resizeObserver = new ResizeObserver(entries => {
            // Debounce: en iOS el ResizeObserver puede disparar antes de que el layout esté estable
            clearTimeout(_roTimer);
            _roTimer = setTimeout(() => {
                for (let entry of entries) {
                    const width = mainContainer ? mainContainer.clientWidth : (entry.contentRect.width || container.offsetWidth);
                    const height = mainContainer ? mainContainer.clientHeight : (entry.contentRect.height || container.offsetHeight);
                    if (width > 0 && height > 0) {
                        measureAndDraw(width, height);
                        break;
                    }
                }
            }, 80); // 80ms de gracia para que iOS termine de pintar el layout
        });
        resizeObserver.observe(mainContainer || container);

        // Seguro adicional: re-medir tras 300ms por si el ResizeObserver no disparó en iOS
        setTimeout(() => {
            const el = mainContainer || container;
            const w = el.clientWidth;
            const h = el.clientHeight;
            if (w > 0 && h > 0) measureAndDraw(w, h);
        }, 300);

        function scratch(e) {
            if (!isDrawing) return;
            if (window.pausePortalSlider) window.pausePortalSlider();

            const rect = canvas.getBoundingClientRect();
            const x = (e.clientX || (e.touches && e.touches[0] ? e.touches[0].clientX : 0)) - rect.left;
            const y = (e.clientY || (e.touches && e.touches[0] ? e.touches[0].clientY : 0)) - rect.top;

            ctx.globalCompositeOperation = 'destination-out';
            ctx.shadowBlur = 10;
            ctx.shadowColor = 'rgba(0,0,0,1)';
            ctx.beginPath();
            ctx.arc(x, y, 22, 0, Math.PI * 2);
            ctx.fill();

            // Verificar porcentaje raspado
            checkScratchPercent(canvas);
        }

        function checkScratchPercent(can) {
            const pix = ctx.getImageData(0, 0, can.width, can.height).data;
            let transparent = 0;
            for (let i = 0; i < pix.length; i += 4) {
                if (pix[i + 3] < 128) transparent++;
            }
            if (transparent > (pix.length / 4) * 0.9) { // 90% raspado
                can.style.transition = 'opacity 1s ease';
                can.style.opacity = '0';

                const slide = can.parentElement;
                if (slide) slide.classList.remove('scratching');

                const mainContainer = document.querySelector('.slider-container');
                if (mainContainer) mainContainer.classList.remove('has-scratch');

                setTimeout(() => {
                    can.remove();
                    if (window.resumePortalSlider) window.resumePortalSlider();
                }, 1000);
            }
        }

        canvas.addEventListener('mousedown', () => isDrawing = true);
        canvas.addEventListener('touchstart', (e) => { isDrawing = true; scratch(e); });
        window.addEventListener('mouseup', () => {
            if (isDrawing && window.resumePortalSlider) window.resumePortalSlider();
            isDrawing = false;
        });
        window.addEventListener('touchend', () => {
            if (isDrawing && window.resumePortalSlider) window.resumePortalSlider();
            isDrawing = false;
        });
        canvas.addEventListener('mousemove', scratch);
        canvas.addEventListener('touchmove', scratch);
    });
}



// --- UPDATE STATIC CONTENT ---
function updateStaticContent(config) {
    // Si queremos actualizar dinámicamente títulos de botones, lo haríamos aquí.
    // Ejemplo:
    // document.getElementById('btn1-title').innerText = config.buttons[1].title;
    // document.getElementById('btn2-link').href = config.buttons[2].lnk;

    // Actualización de enlaces externos dinámicos

    document.getElementById('link-pagos').href = config.general.link_pagos || 'https://escuela.dondivino.org/semillas.html';
    document.getElementById('link-pagos').target = '_blank';
    document.getElementById('link-pagos').rel = 'noopener noreferrer';

    document.getElementById('link-materias').href = config.general.link_materias || 'https://escueladondivino.com/consulta.php';
    document.getElementById('link-materias').target = '_blank';
    document.getElementById('link-materias').rel = 'noopener noreferrer';

    document.getElementById('link-apelaciones').href = config.general.link_apelaciones || 'https://escueladondivino.com/apelaciones.php';
    document.getElementById('link-apelaciones').target = '_blank';
    document.getElementById('link-apelaciones').rel = 'noopener noreferrer';

    // Escuela horario 1
    const escBtn = document.getElementById('btn-esc-hor1');
    if (escBtn) {
        escBtn.onclick = () => openFullscreen(
            config.general.esc_hor1_txt || 'DOMINGOS 9 AM',
            config.general.esc_hor1_sub || 'Domingos 9 AM',
            config.general.escuela_img || 'https://images.unsplash.com/photo-1555898862-23c34eb358a9?q=80&w=1920',
            config.general.esc_hor1_maps || ''
        );
    }
}

// --- Lámparas Congregacionales ---
function setupCongregationalLamps(congData) {
    const container = document.getElementById('lamparas-container');
    if (!container) return;

    container.innerHTML = '';

    congData.forEach(cong => {
        const btn = document.createElement('button');
        btn.className = 'nav-button';
        btn.onclick = () => openFullscreen(cong.titulo, cong.detalle, cong.fondo, cong.maps, {
            isLamp: true,
            dia_hora: cong.dia_hora,
            mentor_nombre: cong.mentor_nombre,
            mentor_telefono: cong.mentor_telefono
        });

        btn.innerHTML = `
            <i class="fas fa-map-marker-alt"></i>
            <div class="btn-content">
                <span class="btn-title">${cong.titulo}</span>
                <span class="btn-subtitle">${cong.detalle}</span>
            </div>
        `;
        container.appendChild(btn);
    });
}

// --- NAVEGACIÓN SPA ---
let previousView = 'view-home';

window.goTo = function (viewId) {
    if (!viewId) return;
    const target = document.getElementById(viewId);

    if (!target) {
        console.error('View not found:', viewId);
        const home = document.getElementById('view-home');
        if (home) home.classList.add('active');
        return;
    }

    const currentActive = document.querySelector('.view.active');
    if (currentActive && currentActive.id !== viewId) {
        previousView = currentActive.id;
    }

    document.querySelectorAll('.view').forEach(el => {
        el.classList.remove('active');
        void el.offsetWidth;
    });

    target.classList.add('active');

    // Sincronización de Icono de Cabecera
    const iconContainer = document.getElementById('nav-icon-container');
    if (iconContainer) {
        iconContainer.innerHTML = ICON_MENU;
    }

    const mainBanner = document.querySelector('.slider-wrapper');
    const btnBack = document.getElementById('btn-back-global');

    if (viewId === 'view-home') {
        if (mainBanner) mainBanner.style.display = 'flex';
        if (btnBack) btnBack.style.display = 'none';
        window.scrollTo(0, 0);
    } else {
        // En sub-vistas escondemos el botón de atrás viejo (si existiera) 
        // y confiamos en la cabecera dinámica
        if (btnBack) btnBack.style.display = 'none';
    }
}

window.openFullscreen = function (title, subtitle, bgImage, locationData, extraData = null) {
    let activeView = document.querySelector('.view.active');
    if (activeView && activeView.id !== 'view-fullscreen') previousView = activeView.id;

    const fsView = document.getElementById('view-fullscreen');
    const label = document.getElementById('fs-label');
    const infoBox = document.getElementById('fs-info-box');
    const titleEl = document.getElementById('fs-title');
    const mainBanner = document.querySelector('.slider-wrapper');

    // Reset components and classes
    if (fsView) fsView.classList.remove('lamp-view');
    if (label) label.style.display = 'none';
    if (infoBox) infoBox.style.display = 'none';
    if (mainBanner) mainBanner.style.display = 'flex'; // Reset by default

    titleEl.innerText = title;
    const fsSubtitle = document.getElementById('fs-subtitle');
    if (fsSubtitle) {
        fsSubtitle.innerText = subtitle;
        fsSubtitle.style.display = 'block';
    }
    document.getElementById('fs-bg').style.backgroundImage = `url('${bgImage}')`;

    const btnBack = document.getElementById('btn-back-global');
    if (btnBack) btnBack.style.display = 'inline-flex';

    // Lamp specific display
    if (extraData && extraData.isLamp) {
        if (fsView) fsView.classList.add('lamp-view');
        if (fsSubtitle) fsSubtitle.style.display = 'none';
        if (label) label.style.display = 'block';
        if (infoBox) {
            infoBox.style.display = 'block';
            document.getElementById('fs-dia-hora').innerText = extraData.dia_hora || 'No especificado';
            document.getElementById('fs-mentor-nombre').innerText = extraData.mentor_nombre || 'No especificado';
            document.getElementById('fs-mentor-telefono').innerText = extraData.mentor_telefono || 'No especificado';
        }
        if (mainBanner) mainBanner.style.display = 'none'; // Hide when showing a lamp
    }

    const btn = document.getElementById('fs-btn-maps');
    if (locationData && locationData.trim() !== '') {
        btn.style.display = 'inline-flex';
        btn.onclick = function () {
            let url = locationData.trim();
            if (!url.startsWith('http') && url.includes(',')) {
                url = `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(url)}`;
            }
            window.open(url, '_blank');
        };
    } else {
        btn.style.display = 'none';
    }

    goTo('view-fullscreen');
}

window.closeFullscreen = function () {
    const fsView = document.getElementById('view-fullscreen');
    const mainBanner = document.querySelector('.slider-wrapper');
    const btnBack = document.getElementById('btn-back-global');

    if (fsView) fsView.classList.remove('lamp-view');
    if (mainBanner) mainBanner.style.display = 'flex'; // Always restore

    goTo(previousView);
}

window.initFamiliasRegistration = function () {
    const portal = document.getElementById('main-portal');
    if (portal) {
        portal.style.transition = 'opacity 0.4s ease';
        portal.style.opacity = '0';
        setTimeout(() => {
            window.location.href = '/app/familias.html';
        }, 350);
    } else {
        window.location.href = '/app/familias.html';
    }
};


// --- SERVICE WORKER Y NOTIFICACIONES ---
function initServiceWorker() {
    if ('serviceWorker' in navigator) {
        // Solo recargar si detectamos una actualización crítica solicitada por el modal
        window.addEventListener('message', (event) => {
            if (event.data && event.data.type === 'RELOAD_PAGE') {
                window.location.reload();
            }
        });

        const publicVapidKey = 'BClMcHw5X5N6Ygnuy_-vfYSsqJwwTWXe1YWZmf2vnCSifIbLSdcH8h_iCixMbT0g00kPBp6-OwtzuI5Scr-VaZY';
        const base64urlToBuffer = (base64url) => {
            const padding = '='.repeat((4 - base64url.length % 4) % 4);
            const base64 = (base64url + padding).replace(/-/g, '+').replace(/_/g, '/');
            const rawData = atob(base64);
            const outputArray = new Uint8Array(rawData.length);
            for (let i = 0; i < rawData.length; ++i) outputArray[i] = rawData.charCodeAt(i);
            return outputArray.buffer;
        };

        const registerServiceWorker = async () => {
            try {
                const registration = await navigator.serviceWorker.register('/service-worker.js');
                console.log('Service Worker registrado:', registration.scope);

                const invokeUpdate = () => {
                    const modal = document.getElementById('update-modal');
                    const btn = document.getElementById('btn-update-app');
                    if (!modal || !btn) return;
                    modal.classList.add('show');
                    btn.addEventListener('click', () => {
                        if (registration.waiting) {
                            registration.waiting.postMessage({ type: 'SKIP_WAITING' });
                            btn.disabled = true;
                            btn.textContent = 'Actualizando...';
                        }
                    }, { once: true });
                };

                if (registration.waiting) { invokeUpdate(); }
                registration.addEventListener('updatefound', () => {
                    const newWorker = registration.installing;
                    newWorker.addEventListener('statechange', () => {
                        if (newWorker.state === 'installed' && navigator.serviceWorker.controller) {
                            invokeUpdate();
                        }
                    });
                });

                // Sincronizar notificaciones push usando la lógica unificada
                if (typeof checkAndEnsureNotifications === 'function') {
                    await checkAndEnsureNotifications(registration);
                }
            } catch (error) {
                console.error('Fallo SW:', error);
            }
        };

        // registerServiceWorker(); // DESACTIVADO PARA LOCAL

    }
}

// --- PULL TO REFRESH (Portal) ---
let touchStartPtr = 0;
let pullDistancePtr = 0;
const ptrLoaderEl = document.getElementById('ptr-loader');
const pullThresholdPtr = 80;

document.addEventListener('touchstart', (e) => {
    if (window.scrollY > 0) return;
    touchStartPtr = e.touches[0].pageY;
}, { passive: true });

document.addEventListener('touchmove', (e) => {
    if (!touchStartPtr || !ptrLoaderEl) return;
    pullDistancePtr = Math.max(0, (e.touches[0].pageY - touchStartPtr) * 0.5);
    if (pullDistancePtr > 10) {
        ptrLoaderEl.classList.add('pulling');
        ptrLoaderEl.style.transform = `translateY(${Math.min(pullDistancePtr - 80, 0)}px)`;
        ptrLoaderEl.style.opacity = Math.min(pullDistancePtr / pullThresholdPtr, 1);
    }
}, { passive: true });

document.addEventListener('touchend', async () => {
    if (!touchStartPtr || !ptrLoaderEl) return;
    ptrLoaderEl.classList.remove('pulling');
    if (pullDistancePtr >= pullThresholdPtr) {
        ptrLoaderEl.classList.add('loading');
        ptrLoaderEl.style.transform = `translateY(40px)`;

        // Simular o ejecutar recarga de datos
        setTimeout(() => {
            window.location.reload();
        }, 800);
    } else {
        ptrLoaderEl.style.transform = `translateY(-100%)`;
    }
    touchStartPtr = 0;
});
