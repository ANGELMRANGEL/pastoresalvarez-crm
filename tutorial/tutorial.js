/**
 * Controlador de Tutorial Interactivo - Red Álvarez
 * Creado por Antigravity AI
 */

(function () {
    // 1. INTERCEPTOR Y PARCHEADOR DE ACTIVOS (Para garantizar que el Slider y Raspadito funcionen sin 404)
    (function patchAssetsAndEndpoints() {
        // MutationObserver para interceptar y corregir al vuelo imágenes inyectadas por innerHTML en portal.js
        const observer = new MutationObserver((mutations) => {
            for (const mutation of mutations) {
                for (const node of mutation.addedNodes) {
                    if (node.nodeType === Node.ELEMENT_NODE) {
                        const imgs = node.tagName === 'IMG' ? [node] : node.querySelectorAll('img');
                        imgs.forEach(img => {
                            const src = img.getAttribute('src');
                            if (src && src.includes('assets/') && !src.includes('../') && !src.startsWith('/') && !src.startsWith('http')) {
                                img.setAttribute('src', '../' + src);
                            }
                        });
                    }
                }
            }
        });
        observer.observe(document.documentElement, { childList: true, subtree: true });

        // Redirigir dinámicamente cualquier carga de imagen a través del setter src
        const originalSrcDescriptor = Object.getOwnPropertyDescriptor(HTMLImageElement.prototype, 'src');
        if (originalSrcDescriptor && originalSrcDescriptor.set) {
            Object.defineProperty(HTMLImageElement.prototype, 'src', {
                set: function (val) {
                    if (typeof val === 'string') {
                        if (val.includes('/tutorial/assets/')) {
                            val = val.replace('/tutorial/assets/', '/assets/');
                        } else if (!val.startsWith('/') && !val.startsWith('..') && !val.startsWith('http') && val.includes('assets/')) {
                            val = '../' + val;
                        }
                    }
                    originalSrcDescriptor.set.call(this, val);
                },
                get: function () {
                    return originalSrcDescriptor.get.call(this);
                }
            });
        }

        // Interceptar setAttribute para reescribir src relativos de imágenes al vuelo
        const originalSetAttribute = Element.prototype.setAttribute;
        Element.prototype.setAttribute = function (name, value) {
            if (name === 'src' && typeof value === 'string') {
                if (value.includes('/tutorial/assets/')) {
                    value = value.replace('/tutorial/assets/', '/assets/');
                } else if (!value.startsWith('/') && !value.startsWith('..') && !value.startsWith('http') && value.includes('assets/')) {
                    value = '../' + value;
                }
            }
            return originalSetAttribute.call(this, name, value);
        };

        // Interceptar la inyección por innerHTML para corregir rutas de recursos relativos antes de que el navegador los descargue
        const originalInnerHTMLDescriptor = Object.getOwnPropertyDescriptor(Element.prototype, 'innerHTML');
        if (originalInnerHTMLDescriptor && originalInnerHTMLDescriptor.set) {
            Object.defineProperty(Element.prototype, 'innerHTML', {
                set: function (val) {
                    if (typeof val === 'string') {
                        val = val.replace(/(src|href)=(['"])assets\/([^'"]+)\2/g, (match, p1, q, p2) => {
                            if (!p2.startsWith('../') && !p2.startsWith('/') && !p2.startsWith('http')) {
                                return `${p1}=${q}../assets/${p2}${q}`;
                            }
                            return match;
                        });
                    }
                    originalInnerHTMLDescriptor.set.call(this, val);
                },
                get: function () {
                    return originalInnerHTMLDescriptor.get.call(this);
                }
            });
        }

        // Mockear las APIs para asegurar que el tutorial siempre cargue banners y simule sesión activa
        const originalFetch = window.fetch;
        window.fetch = async function (url, options) {
            const urlStr = typeof url === 'string' ? url : (url && url.url) || '';

            if (urlStr.includes('/app/api/metadata/portal.php')) {
                return new Response(JSON.stringify({
                    success: true,
                    banners: [
                        {
                            is_verse: true,
                            fondo: '../assets/images/descubre.png',
                            detalle: 'Lámpara es a mis pies tu palabra, y lumbrera a mi camino.',
                            referencia: 'Salmos 119:105'
                        },
                        {
                            is_verse: false,
                            fondo: '../assets/images/logosidemenu.png',
                            titulo: '¡Bienvenidos!',
                            detalle: 'Explora todas las funciones de nuestra aplicación a través de este tutorial interactivo.'
                        }
                    ],
                    cong_data: [],
                    general: {
                        link_pagos: 'https://escuela.dondivino.org/semillas.html',
                        link_materias: 'https://escueladondivino.com/consulta.php',
                        link_apelaciones: 'https://escueladondivino.com/apelaciones.php'
                    },
                    is_admin: true
                }), {
                    status: 200,
                    headers: { 'Content-Type': 'application/json' }
                });
            }

            if (urlStr.includes('/app/api/auth/session.php')) {
                return new Response(JSON.stringify({
                    loggedIn: true,
                    user: {
                        nombre: 'Obrero de Prueba',
                        rol: 'Líder',
                        roles_raw: ['Líder']
                    }
                }), {
                    status: 200,
                    headers: { 'Content-Type': 'application/json' }
                });
            }

            return originalFetch.apply(this, arguments);
        };
    })();

    // Definición de Pasos del Tour (Ordenados según las preferencias del usuario)
    const tutorialSteps = [
        {
            title: 'Notificaciones',
            description: 'Esta campana te permite activar notificaciones al instante. Recibe avisos oficiales en tu móvil.',
            selector: '.btn-manual-notify'
        },
        {
            title: 'Versículo del Día',
            description: '¡Nuestra sección interactiva diaria! Aquí verás una tarjeta que oculta un versículo bíblico. Pasa el dedo o cursor por encima y descubre la palabra del día. ¡Además, podrás copiar y compartir el versículo!',
            selector: '.slider-wrapper'
        },
        {
            title: 'Lámparas Familiares',
            description: 'Si no has registrado tu familia, no dudes en hacerlo, tenemos un grupo con contenido especial para llevar la presencia de Dios a tu hogar.',
            selector: 'familias'
        },
        {
            title: 'Enciende tu Lámpara',
            description: '¡Enciende tu lámpara cada semana! Aquí puede registrar tu reunión familiar semanal.',
            selector: 'encendido'
        },
        {
            title: 'Registro Alcance',
            description: '¿Estás predicándole a alguien? Regístralo Aquí, te acompañaremos en oración.',
            selector: 'alcance'
        },
        {
            title: 'Diezmos y Ofrendas',
            description: 'Envía de forma segura tus reportes ofrendas y tus peticiones, así podemos orar por ti.',
            selector: 'ofrendas'
        },
        {
            title: 'Escuela de Líderes',
            description: 'Accede a la plataforma de la Escuela Don Divino para crecer en el conocimiento de Cristo.',
            selector: 'escuela'
        },
        {
            title: 'Plataforma Sion',
            description: 'Sion es una plataforma dedicada a la atención en casos de contingencia, y tú eres parte fundamental.',
            selector: 'sion'
        },
        {
            title: 'Prédicas Online',
            description: 'Conéctate con la palabra de Dios. Te lleva directo a nuestro canal oficial de YouTube.',
            selector: 'online'
        },
        {
            title: 'Soporte WhatsApp',
            description: '¿Tienes dudas? Envíanos un mensaje aquí.',
            selector: '.float-wa'
        },
        {
            title: 'Menú de Navegación',
            description: 'Abre el panel de navegación para acceder a las opciones exclusivas de líderes y obreros.',
            selector: '#portal-nav-btn'
        },
        {
            title: 'Módulos de Seguimiento',
            description: 'Si estás involucrado en la labor de seguimiento, aquí tendrás acceso con tu cédula y contraseña.',
            selector: 'menu-obrero'
        },
        {
            title: 'Módulo Administrativo',
            description: 'Acceso restringido para pastores y coordinadores.',
            selector: 'menu-admin'
        }
    ];

    let currentStepIndex = -1;
    let isGuidedMode = false;
    let isSwipePhase = false;
    let tutorialBlocker = null;
    let activeTooltip = null;
    const discoveredElements = new Set();

    // Buscar elementos robustamente en el DOM actual
    function findElement(step) {
        if (!step) return null;
        if (step.selector === 'menu-obrero') {
            // Buscar un elemento dentro de #side-menu-nav que contenga "Obrero" o apunte a "seguimiento"
            const navItems = document.querySelectorAll('#side-menu-nav .menu-item, .side-menu-nav .menu-item');
            for (const item of navItems) {
                const text = item.textContent.toLowerCase();
                const href = item.getAttribute('href') || '';
                if (text.includes('obrero') || text.includes('app') || text.includes('seguimiento') || href.includes('seguimiento')) {
                    return item;
                }
            }
            return document.querySelector('#side-menu-nav') || document.querySelector('.side-menu-nav');
        }
        if (step.selector === 'menu-admin') {
            // Retornar el botón de Admin dentro de la barra lateral o su fallback flotante
            return document.querySelector('#side-menu-fixed-options .menu-item') || 
                   document.querySelector('a[href*="login.php"]') || 
                   document.getElementById('admin-menu');
        }
        if (step.selector.startsWith('#') || step.selector.startsWith('.')) {
            return document.querySelector(step.selector);
        }

        // Buscar en la grilla de botones por palabra clave
        const navButtons = document.querySelectorAll('.nav-button');
        for (const btn of navButtons) {
            const text = btn.textContent.toLowerCase();
            const html = btn.innerHTML.toLowerCase();
            if (step.selector === 'familias' && (text.includes('familiar') || html.includes('fa-home') || html.includes('initfamilias'))) return btn;
            if (step.selector === 'encendido' && (text.includes('encendido') || html.includes('fa-fire') || html.includes('encender_lampara'))) return btn;
            if (step.selector === 'alcance' && (text.includes('alcance') || text.includes('registro') || html.includes('fa-file-alt') || html.includes('registro/'))) return btn;
            if (step.selector === 'ofrendas' && (text.includes('diezmo') || text.includes('ofrenda') || html.includes('fa-hand-holding-heart') || html.includes('ofrendas'))) return btn;
            if (step.selector === 'escuela' && (text.includes('escuela') || html.includes('fa-graduation-cap') || html.includes('escueladondivino'))) return btn;
            if (step.selector === 'sion' && (text.includes('sion') || html.includes('fa-map-marker-alt') || html.includes('plataformasion'))) return btn;
            if (step.selector === 'online' && (text.includes('online') || text.includes('youtube') || html.includes('fa-youtube'))) return btn;
        }
        return null;
    }

    // Inicializar elementos de UI del Tutorial
    function initTutorialUI() {
        // Crear blocker para clicks de fondo
        tutorialBlocker = document.createElement('div');
        tutorialBlocker.id = 'tutorial-blocker';
        tutorialBlocker.style.display = 'none';
        document.body.appendChild(tutorialBlocker);

        // Crear Modal de bienvenida
        const welcomeModal = document.createElement('div');
        welcomeModal.id = 'tutorial-welcome-modal';
        welcomeModal.innerHTML = `
            <div class="tutorial-card">
                <span class="welcome-close-btn" title="Volver">&times;</span>
                <img src="../assets/images/logosidemenu.png" class="logo" alt="Red Alvarez">
                <h2>¡Bienvenido al Tutorial!</h2>
                <p>Aprende a usar la App Red Álvarez. Explora libremente la pantalla o sigue nuestro tour interactivo paso a paso.</p>
                <div class="tutorial-btn-container">
                    <button id="btn-start-guided" class="tutorial-btn">Iniciar Tour</button>
                    <button id="btn-start-free" class="tutorial-btn secondary">Explorar</button>
                </div>
            </div>
        `;
        document.body.appendChild(welcomeModal);

        const welcomeCloseBtn = welcomeModal.querySelector('.welcome-close-btn');
        if (welcomeCloseBtn) {
            welcomeCloseBtn.onclick = () => {
                window.location.href = '../index.html';
            };
        }

        // Ocultar splash screen e inicializar portal difuminado al instante
        const splash = document.getElementById('splash-screen');
        if (splash) splash.style.display = 'none';

        const portal = document.getElementById('main-portal');
        if (portal) {
            portal.style.display = 'block';
            portal.style.opacity = '0.35'; // Difuminado en segundo plano
        }

        // Mostrar modal de bienvenida inmediatamente
        requestAnimationFrame(() => {
            welcomeModal.classList.add('show');
        });

        // Eventos del Modal (Restauran la opacidad del portal al iniciar el tutorial)
        document.getElementById('btn-start-guided').onclick = () => {
            welcomeModal.classList.remove('show');
            if (portal) portal.style.opacity = '1';
            startGuidedTour();
        };
        document.getElementById('btn-start-free').onclick = () => {
            welcomeModal.classList.remove('show');
            if (portal) portal.style.opacity = '1';
            startFreeExploration();
        };
    }

    // Limpiar highlights y tooltips anteriores
    function clearTutorialState() {
        document.querySelectorAll('.tutorial-highlight').forEach(el => {
            el.classList.remove('tutorial-highlight');
            if (el.style.position === 'relative') {
                el.style.position = '';
            }
        });
        if (activeTooltip) {
            activeTooltip.remove();
            activeTooltip = null;
        }
    }

    // Posicionamiento dinámico premium del Tooltip (Soporta elementos fijos y esquinas)
    function positionTooltip(tooltip, target) {
        const targetRect = target.getBoundingClientRect();
        const tooltipRect = tooltip.getBoundingClientRect();
        const viewportWidth = window.innerWidth;
        const viewportHeight = window.innerHeight;

        // Determinar si el elemento de destino tiene posición fija en pantalla
        const isFixed = window.getComputedStyle(target).position === 'fixed' || 
                        target.classList.contains('float-wa') || 
                        target.id === 'admin-menu';

        let top = 0;
        let left = 0;
        let arrowClass = 'arrow-bottom';

        // Intento 1: Posicionarlo ARRIBA del botón
        top = targetRect.top - tooltipRect.height - 12;
        left = targetRect.left + (targetRect.width - tooltipRect.width) / 2;
        arrowClass = 'arrow-bottom';

        // Si se sale de la pantalla por arriba, posicionar ABAJO
        if (top < 10) {
            top = targetRect.bottom + 12;
            arrowClass = 'arrow-top';
        }

        // Si el elemento está muy en la esquina derecha (ej. WhatsApp flotante),
        // recorremos el tooltip a la izquierda y alineamos la flecha a la derecha.
        if (left + tooltipRect.width > viewportWidth - 10) {
            left = viewportWidth - tooltipRect.width - 15;
            if (target.classList.contains('float-wa') || target.id === 'admin-menu') {
                arrowClass = 'arrow-bottom-right';
            }
        }

        // Evitar desborde a la izquierda y alinear flecha en esquinas izquierdas
        if (left < 10) {
            left = 10;
            if (targetRect.left < 80) {
                if (arrowClass === 'arrow-bottom') {
                    arrowClass = 'arrow-bottom-left';
                } else if (arrowClass === 'arrow-top') {
                    arrowClass = 'arrow-top-left';
                }
            }
        }

        // Si es una pantalla móvil muy pequeña, centrar en la pantalla abajo
        if (viewportWidth < 350) {
            tooltip.style.position = 'fixed';
            tooltip.style.bottom = '20px';
            tooltip.style.left = '5%';
            tooltip.style.width = '90%';
            tooltip.style.top = 'auto';
            tooltip.className = 'tutorial-tooltip show';
            return;
        }

        // Aplicar posicionamiento según comportamiento de scroll (fijo vs absoluto)
        if (isFixed) {
            tooltip.style.position = 'fixed';
            tooltip.style.top = `${top}px`;
            tooltip.style.left = `${left}px`;
        } else {
            tooltip.style.position = 'absolute';
            tooltip.style.top = `${top + window.scrollY}px`;
            tooltip.style.left = `${left + window.scrollX}px`;
        }

        tooltip.className = `tutorial-tooltip show ${arrowClass}`;
    }

    // Mostrar Tooltip para un elemento dado
    function showTooltip(step, target, isGuided = false) {
        clearTutorialState();

        // Destacar elemento (Spotlight)
        if (window.getComputedStyle(target).position === 'static') {
            target.style.position = 'relative';
        }
        target.classList.add('tutorial-highlight');
        target.scrollIntoView({ behavior: 'smooth', block: 'center' });

        // Crear Tooltip
        const tooltip = document.createElement('div');
        tooltip.className = 'tutorial-tooltip';

        const stepNum = tutorialSteps.indexOf(step) + 1;
        const totalSteps = tutorialSteps.length;
        
        const footerBtnHtml = isGuided
            ? `<button id="tutorial-next-btn" class="tutorial-tooltip-btn">${stepNum === totalSteps ? 'Finalizar <i class="fas fa-check-circle"></i>' : 'Siguiente <i class="fas fa-chevron-right"></i>'}</button>`
            : `<button id="tutorial-close-btn" class="tutorial-tooltip-btn close-btn">¡Entendido! <i class="fas fa-thumbs-up"></i></button>`;

        tooltip.innerHTML = `
            <h3><i class="fas fa-info-circle"></i> ${step.title}</h3>
            <p>${step.description}</p>
            <div class="tutorial-tooltip-footer">
                <span class="tutorial-step-counter">${isGuided ? `Paso ${stepNum} de ${totalSteps}` : 'Exploración'}</span>
                ${footerBtnHtml}
            </div>
        `;

        document.body.appendChild(tooltip);
        activeTooltip = tooltip;

        // Calcular posición
        setTimeout(() => positionTooltip(tooltip, target), 50);

        // Listeners del Tooltip
        if (isGuided) {
            document.getElementById('tutorial-next-btn').onclick = (e) => {
                e.stopPropagation();
                if (step.title === 'Versículo del Día' && document.querySelector('.scratch-canvas')) {
                    triggerSliderRevealedFlow(true, nextGuidedStep);
                } else {
                    nextGuidedStep();
                }
            };
        } else {
            document.getElementById('tutorial-close-btn').onclick = (e) => {
                e.stopPropagation();
                if (step.title === 'Versículo del Día' && document.querySelector('.scratch-canvas')) {
                    triggerSliderRevealedFlow(false, () => {
                        target.classList.add('tutorial-checked');
                        tutorialBlocker.style.display = 'none';
                    });
                } else if (step.title === 'Menú de Navegación') {
                    target.classList.add('tutorial-checked');
                    if (typeof window.toggleSideMenu === 'function') window.toggleSideMenu(true);
                    setTimeout(() => {
                        const nextStep = tutorialSteps.find(s => s.title === 'Módulos de Seguimiento');
                        const nextTarget = findElement(nextStep);
                        if (nextTarget) {
                            showTooltip(nextStep, nextTarget, false);
                        } else {
                            clearTutorialState();
                            tutorialBlocker.style.display = 'none';
                        }
                    }, 300);
                } else if (step.title === 'Módulos de Seguimiento') {
                    target.classList.add('tutorial-checked');
                    if (typeof window.toggleSideMenu === 'function') window.toggleSideMenu(true);
                    setTimeout(() => {
                        const nextStep = tutorialSteps.find(s => s.title === 'Módulo Administrativo');
                        const nextTarget = findElement(nextStep);
                        if (nextTarget) {
                            showTooltip(nextStep, nextTarget, false);
                        } else {
                            clearTutorialState();
                            tutorialBlocker.style.display = 'none';
                        }
                    }, 300);
                } else {
                    clearTutorialState();
                    if (step.title === 'Módulo Administrativo') {
                        if (typeof window.toggleSideMenu === 'function') window.toggleSideMenu(false);
                    }
                    target.classList.add('tutorial-checked');
                    tutorialBlocker.style.display = 'none';
                }
            };
        }
    }

    // --- FLUJO ESPECIAL: REVELACIÓN DE VERSÍCULO Y AGENDA DE ANUNCIOS ---
    function triggerSliderRevealedFlow(isGuided, callback) {
        // Habilitar la fase de swipe para permitir gestos en el slider
        isSwipePhase = true;
        if (tutorialBlocker) tutorialBlocker.style.display = 'none';

        // 1. Borrar descubre.png (.scratch-canvas) con fade out suave
        const canvas = document.querySelector('.scratch-canvas');
        if (canvas) {
            canvas.style.transition = 'opacity 0.8s ease-in-out';
            canvas.style.opacity = '0';
            setTimeout(() => {
                canvas.remove();
                // Quitar estados de raspado para revelar botones de copiar y compartir
                const slide = canvas.parentElement;
                if (slide) slide.classList.remove('scratching');
                const mainContainer = document.querySelector('.slider-container');
                if (mainContainer) mainContainer.classList.remove('has-scratch');
                if (window.resumePortalSlider) window.resumePortalSlider();
            }, 800);
        }

        // 2. Crear y añadir la flecha a la derecha en .slider-wrapper
        const sliderWrapper = document.querySelector('.slider-wrapper');
        let arrow = document.getElementById('tutorial-swipe-arrow');
        if (sliderWrapper && !arrow) {
            arrow = document.createElement('div');
            arrow.id = 'tutorial-swipe-arrow';
            arrow.innerHTML = '<span>Conoce nuestra agenda</span> <i class="fas fa-chevron-right"></i>';
            sliderWrapper.appendChild(arrow);
        }

        // 3. Actualizar el tooltip para invitar a deslizar y conocer la agenda
        clearTutorialState();

        const tooltip = document.createElement('div');
        tooltip.className = 'tutorial-tooltip';
        
        const nextBtnText = isGuided 
            ? 'Siguiente <i class="fas fa-chevron-right"></i>' 
            : '¡Entendido! <i class="fas fa-thumbs-up"></i>';
            
        tooltip.innerHTML = `
            <h3><i class="fas fa-calendar-alt"></i> ¡Conoce nuestra agenda!</h3>
            <p>Desliza la tarjeta hacia la izquierda para pasar al próximo banner y conocer nuestra agenda de actividades semanales.</p>
            <div class="tutorial-tooltip-footer">
                <span class="tutorial-step-counter">${isGuided ? 'Agenda' : 'Exploración'}</span>
                <button id="tutorial-swipe-next-btn" class="tutorial-tooltip-btn">${nextBtnText}</button>
            </div>
        `;
        document.body.appendChild(tooltip);
        activeTooltip = tooltip;

        // Destacar el slider-wrapper (Spotlight)
        if (sliderWrapper) {
            sliderWrapper.classList.add('tutorial-highlight');
            setTimeout(() => positionTooltip(tooltip, sliderWrapper), 50);
        }

        // Evento para limpiar la flecha y continuar
        document.getElementById('tutorial-swipe-next-btn').onclick = (e) => {
            e.stopPropagation();
            isSwipePhase = false;
            clearTutorialState();
            
            const arrowEl = document.getElementById('tutorial-swipe-arrow');
            if (arrowEl) arrowEl.remove();
            
            if (sliderWrapper) sliderWrapper.classList.add('tutorial-checked');
            
            if (callback) callback();
        };
    }

    // --- MODO TOUR GUIADO ---
    function startGuidedTour() {
        isGuidedMode = true;
        currentStepIndex = 0;
        tutorialBlocker.style.display = 'block';
        
        // Quitar efectos de exploración libre mientras se hace el tour
        document.querySelectorAll('.tutorial-pulsing').forEach(el => el.classList.remove('tutorial-pulsing'));
        
        runGuidedStep();
    }

    function runGuidedStep() {
        if (currentStepIndex >= tutorialSteps.length) {
            // Cerrar menú al finalizar
            if (typeof window.toggleSideMenu === 'function') window.toggleSideMenu(false);
            finishTutorial();
            return;
        }

        const step = tutorialSteps[currentStepIndex];
        
        // Abrir/Cerrar menú hamburguesa automáticamente según el paso del tour
        if (step.title === 'Módulos de Seguimiento' || step.title === 'Módulo Administrativo') {
            if (typeof window.toggleSideMenu === 'function') {
                window.toggleSideMenu(true);
            }
        } else {
            if (typeof window.toggleSideMenu === 'function') {
                window.toggleSideMenu(false);
            }
        }

        // Dar un brevísimo tiempo para que se complete la animación de apertura del menú si aplica
        setTimeout(() => {
            const target = findElement(step);
            if (target) {
                showTooltip(step, target, true);
            } else {
                console.log(`Tutorial: Elemento no visible '${step.title}', saltando...`);
                currentStepIndex++;
                runGuidedStep();
            }
        }, step.title === 'Modulo App' || step.title === 'Módulo Administrativo' ? 300 : 0);
    }

    function nextGuidedStep() {
        currentStepIndex++;
        runGuidedStep();
    }

    function finishTutorial() {
        clearTutorialState();
        tutorialBlocker.style.display = 'none';
        isGuidedMode = false;
        
        // Modal de Felicitaciones
        const endModal = document.createElement('div');
        endModal.id = 'tutorial-welcome-modal';
        endModal.className = 'show';
        endModal.innerHTML = `
            <div class="tutorial-card">
                <i class="fas fa-trophy" style="font-size: 50px; color: var(--accent-blue); margin-bottom: 20px; animation: tutorial-pulse 2s infinite;"></i>
                <h2>¡Excelente eres todo un experto!</h2>
                <p>Ahora conoces nuestra APP, Dios te bendiga.</p>
                <div class="tutorial-btn-container">
                    <button id="btn-end-tutorial" class="tutorial-btn">Volver a Inicio</button>
                    <button id="btn-explore-free" class="tutorial-btn secondary">Seguir Explorando</button>
                </div>
            </div>
        `;
        document.body.appendChild(endModal);

        document.getElementById('btn-end-tutorial').onclick = () => {
            window.location.href = '/index.html';
        };
        document.getElementById('btn-explore-free').onclick = () => {
            endModal.remove();
            startFreeExploration();
        };
    }

    // --- MODO EXPLORACIÓN LIBRE ---
    function startFreeExploration() {
        isGuidedMode = false;
        tutorialBlocker.style.display = 'none';
        clearTutorialState();

        // Agregar pulso sutil a los elementos que tienen explicación
        setTimeout(() => {
            tutorialSteps.forEach(step => {
                const target = findElement(step);
                if (target && !target.classList.contains('tutorial-checked')) {
                    if (window.getComputedStyle(target).position === 'static') {
                        target.style.position = 'relative';
                    }
                    target.classList.add('tutorial-pulsing');
                }
            });
        }, 500);
    }

    // --- INTERCEPTOR DE EVENTOS DE DIBUJO/RASPADO DEL CANVAS ---
    const blockScratchingEvents = (e) => {
        // Si estamos en la fase de deslizar para conocer la agenda, permitir todas las interacciones
        if (isSwipePhase) return;

        const sliderWrapper = document.querySelector('.slider-wrapper');
        const isSliderChecked = sliderWrapper && sliderWrapper.classList.contains('tutorial-checked');

        // Bloquear si estamos en modo guiado, o si en modo libre el slider no ha sido "descubierto" todavía
        if (isGuidedMode || !isSliderChecked) {
            if (e.target.closest('.slider-wrapper') || e.target.closest('.scratch-canvas')) {
                e.preventDefault();
                e.stopPropagation();

                // Si es un inicio de toque o click en exploración libre, disparar el tooltip del Versículo
                if (!isGuidedMode && (e.type === 'touchstart' || e.type === 'mousedown')) {
                    const matchedStep = tutorialSteps.find(step => step.selector === '.slider-wrapper');
                    if (matchedStep) {
                        const target = document.querySelector('.slider-wrapper');
                        if (target) {
                            tutorialBlocker.style.display = 'block';
                            target.classList.remove('tutorial-pulsing');
                            if (target.style.position === 'relative') {
                                target.style.position = '';
                            }
                            showTooltip(matchedStep, target, false);
                        }
                    }
                }
            }
        }
    };

    document.addEventListener('mousedown', blockScratchingEvents, true);
    document.addEventListener('touchstart', blockScratchingEvents, true);
    document.addEventListener('mousemove', blockScratchingEvents, true);
    document.addEventListener('touchmove', blockScratchingEvents, true);

    // --- CAPTURADOR GLOBAL DE CLICKS (INTERCEPTOR) ---
    document.addEventListener('click', function (e) {
        // En modo guiado, solo dejamos interactuar con los botones del tooltip
        if (isGuidedMode) {
            const isTooltipClick = e.target.closest('.tutorial-tooltip');
            if (!isTooltipClick) {
                e.preventDefault();
                e.stopPropagation();
            }
            return;
        }

        // En exploración libre, buscamos si el elemento clicado pertenece a algún paso
        const clickedButton = e.target.closest('.nav-button, #portal-nav-btn, .btn-manual-notify, #admin-menu, .float-wa, .slider-wrapper, .menu-item');
        if (clickedButton) {
            // Buscar cuál paso del tutorial corresponde al botón clicado
            let matchedStep = null;
            for (const step of tutorialSteps) {
                const target = findElement(step);
                // Si el clic ocurre en un enlace de menú, mapearlo al paso respectivo
                if (target === clickedButton || 
                    (step.selector === 'menu-obrero' && clickedButton.closest('#side-menu-nav') && !clickedButton.href.includes('login.php')) ||
                    (step.selector === 'menu-admin' && clickedButton.href && clickedButton.href.includes('login.php'))) {
                    matchedStep = step;
                    break;
                }
            }

            if (matchedStep) {
                // Detener navegación/acciones reales
                e.preventDefault();
                e.stopPropagation();

                // Si es el menú de obreros o de admin en exploración libre, abrir el menú lateral
                if (matchedStep.title === 'Módulos de Seguimiento' || matchedStep.title === 'Módulo Administrativo') {
                    if (typeof window.toggleSideMenu === 'function') {
                        window.toggleSideMenu(true);
                    }
                }

                setTimeout(() => {
                    // Mostrar tooltip de exploración libre
                    tutorialBlocker.style.display = 'block';
                    clickedButton.classList.remove('tutorial-pulsing');
                    if (clickedButton.style.position === 'relative') {
                        clickedButton.style.position = '';
                    }
                    showTooltip(matchedStep, clickedButton, false);
                }, matchedStep.title === 'Módulos de Seguimiento' || matchedStep.title === 'Módulo Administrativo' ? 300 : 0);
            }
        }
    }, true); // Usar capturación (true) para interceptar antes de portal.js

    // Observer para ocultar Inicio y cambiar Obrero por App en el menú lateral del tutorial
    const setupSideMenuObserver = () => {
        const sideMenuObserver = new MutationObserver(() => {
            const nav = document.getElementById('side-menu-nav');
            const fixedOptions = document.getElementById('side-menu-fixed-options');
            if (nav) {
                const items = nav.querySelectorAll('.menu-item');
                items.forEach(item => {
                    const textSpan = item.querySelector('span');
                    if (textSpan) {
                        const text = textSpan.textContent.trim().toLowerCase();
                        if (text === 'inicio') {
                            item.style.display = 'none';
                        } else if (text === 'obrero') {
                            textSpan.textContent = 'App';
                        }
                    }
                });

                // Mover Admin de fixedOptions a nav para que quede inmediatamente debajo de App
                if (fixedOptions) {
                    const adminItem = fixedOptions.querySelector('.menu-item');
                    if (adminItem) {
                        const img = adminItem.querySelector('img');
                        if (img && img.getAttribute('src') && !img.getAttribute('src').startsWith('../')) {
                            img.setAttribute('src', '../' + img.getAttribute('src'));
                        }
                        nav.appendChild(adminItem);
                        fixedOptions.innerHTML = '';
                    }
                }
            }
        });
        const navEl = document.getElementById('side-menu-nav');
        const fixedEl = document.getElementById('side-menu-fixed-options');
        if (navEl) {
            sideMenuObserver.observe(navEl, { childList: true, subtree: true });
        }
        if (fixedEl) {
            sideMenuObserver.observe(fixedEl, { childList: true, subtree: true });
        }
    };

    // Inicializar al cargar el DOM
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => {
            initTutorialUI();
            setupSideMenuObserver();
        });
    } else {
        initTutorialUI();
        setupSideMenuObserver();
    }
})();
