/**
 * modules/render.js
 * 
 * Lógica de renderizado de vistas, listas y componentes del DOM.
 */

function renderHomeView(options) {
    const grid = document.getElementById('home-grid');
    const greeting = document.getElementById('home-greeting');
    if (!grid) return;

    if (greeting && currentUser.nombre) {
        const firstName = currentUser.nombre.split(' ')[0];
        greeting.textContent = `¡Hola, ${firstName}!`;
    }

    grid.innerHTML = '';

    options.forEach(opt => {
        const card = document.createElement('div');
        card.className = 'home-card' + (opt.fullWidth ? ' full-width' : '');

        card.innerHTML = `
            <img src="../assets/images/${opt.icon}" alt="${opt.text}">
            <span>${opt.text}</span>
        `;
        card.onclick = () => {
            handleMenuNavigation(opt.target);
        };
        grid.appendChild(card);
    });

    showView('home-view');
    const footer = document.querySelector('.app-footer');
    if (footer) {
        footer.style.display = 'none';
        footer.classList.remove('active-footer');
    }
}

function addMenuItem(container, text, icon, onClick) {
    const a = document.createElement('a');
    a.href = '#';
    a.className = 'menu-item';
    
    if (icon) {
        const img = document.createElement('img');
        img.src = `../assets/images/${icon}`;
        img.className = 'menu-item-icon';
        a.appendChild(img);
    }
    
    const span = document.createElement('span');
    span.textContent = text;
    a.appendChild(span);
    
    a.onclick = (e) => {
        e.preventDefault();
        const menu = document.getElementById('side-menu');
        const overlay = document.getElementById('side-menu-overlay');
        if (menu) menu.classList.remove('show');
        if (overlay) overlay.classList.remove('show');
        onClick();
    };
    container.appendChild(a);
}

async function fetchAndRenderData() {
    if (navigationStack.length === 0) return; 

    const currentState = navigationStack[navigationStack.length - 1]; 
    
    // Feedback visual: Fade out total para evitar el parpadeo de datos viejos
    if (typeof personList !== 'undefined' && personList) {
        personList.style.transition = 'opacity 0.15s ease-in-out';
        personList.style.opacity = '0';
    }
    
    const startTime = Date.now();
    
    // Control de visibilidad del footer (Botonera)
    const footer = document.querySelector('.app-footer');
    if (footer) {
        const rootState = navigationStack[0];
        // Solo mostrar footer en nivel 'obrero' (Almas) si venimos de ruta global, personal o es el aterrizaje directo para obreros
        let isObreroLevel = currentState.level === 'obrero';
        let isDirectObreroAccess = (rootState && rootState.level === 'obrero' && navigationStack.length === 1);
        let showFooter = isObreroLevel && (isDirectObreroAccess || (rootState && (rootState.level === 'all_obreros' || rootState.level === 'mayordomo' || rootState.level === 'enlace')));

        if (showFooter) {
            footer.classList.add('active-footer');
        } else {
            footer.classList.remove('active-footer');
        }
    }

    let apiUrl = '/app/api/tree/pastor.php';
    const isHighLevelUser = (currentUser.rol === 'Pastor' || currentUser.rol === 'Pastora' || currentUser.rol === 'Admin');
    
    if (currentState.apiType === 'lamparas_reporte') {
        apiUrl = '/app/api/tree/lamparas_reporte.php';
    } else if (currentState.apiType === 'mayordomos' || currentState.apiType === 'obreros') {
        apiUrl = '/app/api/tree/mayordomo.php';
    } else if (['mayordomo', 'all_obreros'].includes(currentState.level)) {
        apiUrl = '/app/api/tree/mayordomo.php';
    } else if (currentState.level === 'enlace' && currentState.mayordomo_id) {
        apiUrl = '/app/api/tree/mayordomo.php';
    } else if (currentState.level === 'obrero' && !isHighLevelUser && !currentState.coordinador_id) {
        apiUrl = '/app/api/tree/mayordomo.php';
    }


    let actionParam = 'get_data';
    if (currentState.apiType === 'lamparas_reporte') {
        actionParam = (currentState.level === 'lamparas_root') ? 'get_territories' : 'get_lamps';
    }

    let url = `${apiUrl}?action=${actionParam}&level=${currentState.level}&etapa=${currentEtapa}`;
    if (currentState.mayordomo_id) url += `&mayordomo_id=${currentState.mayordomo_id}`;
    if (currentState.coordinador_id) url += `&coordinador_id=${currentState.coordinador_id}`;
    if (currentState.enlace_id) url += `&enlace_id=${currentState.enlace_id}`;
    if (currentState.obrero_id) url += `&obrero_id=${currentState.obrero_id}`;
    if (currentState.reforma_filter) url += `&reforma_filter=${currentState.reforma_filter}`;
    if (currentState.territorio_id) url += `&territorio_id=${currentState.territorio_id}`;
    if (currentState.api_mode) url += `&api_mode=${currentState.api_mode}`;

    const cacheKey = url;
    try {
        let result;
        if (cachedData[cacheKey]) {
            result = cachedData[cacheKey]; 
        } else {
            result = await fetchData(url + `&_=${new Date().getTime()}`); 
            if (result.success) {
                cachedData[cacheKey] = result; 
            }
        }


        if (result.success) {
            // Sincronizar título personalizado si viene de la API (Baipás de Red)
            if (result.custom_title) {
                currentState.title = result.custom_title;
            }

            if (result.data && result.data.length > 0) {
                if (currentState.apiType === 'lamparas_reporte' && typeof window.renderLamparasReport === 'function') {
                    window.renderLamparasReport(result.data, currentState.level);
                } else {
                    renderList(result.data, currentState.level, result.user_first_name);
                }
            } else {
                personList.innerHTML = currentState.apiType === 'lamparas_reporte' ? `<p>No se encontraron lámparas.</p>` : `<p>No se encontraron personas.</p>`;
            }
        } else {
            personList.innerHTML = `<p class="error-message">Error: ${result.message || 'No se pudieron cargar los datos.'}</p>`;
        }
    } catch (error) {
        console.error('Error de conexión al obtener datos:', error);
        personList.innerHTML = `<p class="error-message">Error de conexión al obtener datos.</p><p style="color: #888; font-size: 0.8em; text-align: center;">${error.message}</p>`;
    } finally {
        if (typeof personList !== 'undefined' && personList) {
            personList.style.opacity = '1';
        }
        updateHeader();
    }
}

function renderList(data, level, userFirstName = '') {
    personList.innerHTML = '';
    if (!data || data.length === 0) {
        personList.innerHTML = '<p>No se encontraron personas.</p>';
        return;
    }

    if (level === 'obrero') {
        const colorPriority = { 'blue': 1, 'red': 2, 'yellow': 3, 'green': 4 };
        data.sort((a, b) => (colorPriority[a.dot_color] || 99) - (colorPriority[b.dot_color] || 99));
    }

    data.forEach((item, index) => {
        const card = document.createElement('div');
        card.className = 'person-card fade-in-card';
        card.style.animationDelay = `${index * 0.02}s`; // Entrada escalonada más rápida
        card.dataset.item = JSON.stringify(item); 
        const currentState = navigationStack[navigationStack.length - 1] || {};
        let displaySubtext = item.subtext || '';

        const isReformaContext = !!currentState.reforma_filter;
        if (isReformaContext) {
            if (currentState.is_reforma_terminology) {
                // Vista Global: Todo se ve como Coordinador
                if (displaySubtext.includes('Enlace')) {
                    displaySubtext = displaySubtext.replace(/Enlace/g, 'Coordinador');
                }
            } else {
                // Vista Local (Territorio): Todo se ve como Enlace
                if (displaySubtext.includes('Coordinador')) {
                    displaySubtext = displaySubtext.replace(/Coordinador/g, 'Enlace');
                }
            }
        }

        let cardContent = '';
        const iniciales = getInitials(item.nombre);
        const color = getColorForName(item.nombre);
        const chevron = level !== 'obrero' ? '<div class="chevron-right">&rsaquo;</div>' : '';

        let pointsSummaryHtml = '';
        let totalPointsHtml = '';
        if (level !== 'obrero' && item.counts) {
            pointsSummaryHtml = `
                <div class="points-summary-dots">
                    ${item.counts.blue > 0 ? `<span class="dot-group"><span class="dot dot-blue"></span> ${item.counts.blue}</span>` : ''}
                    ${item.counts.green > 0 ? `<span class="dot-group"><span class="dot dot-green"></span> ${item.counts.green}</span>` : ''}
                    ${item.counts.yellow > 0 ? `<span class="dot-group"><span class="dot dot-yellow"></span> ${item.counts.yellow}</span>` : ''}
                    ${item.counts.red > 0 ? `<span class="dot-group"><span class="dot dot-red"></span> ${item.counts.red}</span>` : ''}
                </div>
            `;
            totalPointsHtml = `
                <div class="points-container">
                    <div class="total-points-circle">${item.counts.total}</div>
                </div>
            `;
        }

        let dotClass = '';
        if (level === 'obrero') {
            dotClass = item.dot_color ? `dot-${item.dot_color}` : '';
        }
        const dotHtml = (level === 'obrero' && dotClass) ? `<span class="dot ${dotClass}"></span>` : '';
        const statusHtml = (displaySubtext) ? `<div class="status">${displaySubtext}</div>` : ''; 
        const emergencia = item.emergencia_911 === 1 || item.emergencia_911 === '1';

        switch(level) {
            case 'pastor': 
            case 'coordinador': 
            case 'enlace': 
            case 'mayordomo':
            case 'reforma_root':
            case 'all_obreros':
            case 'enlaces_coordinacion':
                let whatsappBtnHtml = '';
                if (level === 'enlace' && item.telefono) {
                    let cleanPhone = item.telefono.replace(/[^0-9]/g, '');
                    cleanPhone = cleanPhone.replace(/^0+/, '');
                    if (cleanPhone.length === 10) cleanPhone = '58' + cleanPhone;
                    
                    const primerNombreObrero = item.primer_nombre || item.nombre.split(' ')[0];
                    const primerNombreUsuario = userFirstName || 'Coordinador';
                    
                    let identityPart = `${primerNombreUsuario}`;
                    if (currentUser.rol) {
                        if (currentUser.rol === 'Pastor') identityPart = `el Pastor ${primerNombreUsuario}`;
                        else if (currentUser.rol === 'Pastora') identityPart = `la Pastora ${primerNombreUsuario}`;
                        else if (currentUser.rol === 'Admin') identityPart = `${primerNombreUsuario}, Admin`;
                        else if (currentUser.rol.includes('Coordinador')) identityPart = `${primerNombreUsuario}, ${currentUser.rol}`;
                        else if (currentUser.rol === 'Mayordomo' || currentUser.rol.includes('Enlace')) {
                            let tName = currentUser.territorio_nombre || '';
                            const tId = parseInt(currentUser.territorio_id);
                            if (tId === 1) tName = 'Reforma';
                            else if (tId === 8) tName = 'Reforma Kids';
                            
                            if (tName) identityPart = `${primerNombreUsuario}, ${currentUser.rol} de ${tName}`;
                            else identityPart = `${primerNombreUsuario}, ${currentUser.rol}`;
                        }
                    }
                    
                    const message = `Hola ${primerNombreObrero}, soy ${identityPart}, estoy verificando y tienes discipulos por actualizar en la app. Entra aquí https://www.pastoresalvarez.com/app/seguimiento.php`;
                    const waLink = `https://wa.me/${cleanPhone}?text=${encodeURIComponent(message)}`;
                    whatsappBtnHtml = `<button class="btn-whatsapp-reminder" onclick="event.stopPropagation(); window.open('${waLink}', '_blank');" title="Enviar recordatorio">
                        <img src="../assets/images/wicon.svg" alt="WhatsApp">
                    </button>`;
                }

                const hasEmergencyCount = item.counts && item.counts.total_911 > 0;

                let avatarContent = iniciales;
                let avatarColor = color;
                if (hasEmergencyCount) {
                    avatarContent = '911';
                    avatarColor = '#dc3545';
                }

                cardContent = `
                    <div class="avatar ${hasEmergencyCount ? 'avatar-emergency-911' : ''}" style="background-color: ${avatarColor}; color: #ffffff;">${avatarContent}</div>
                    <div class="card-info">
                        <div>
                            <div class="name" style="display: flex; align-items: center;">${item.nombre}${whatsappBtnHtml}</div>
                            <div class="subtext">${displaySubtext}</div>
                            ${pointsSummaryHtml}
                        </div>
                        ${totalPointsHtml}
                    </div>
                    ${chevron}
                `;
                break;
            case 'obrero': {
                card.classList.add('alma-card'); 
                const nombreCompleto = `${item.Nombre || ''} ${item.Apellido || ''}`.trim();
                const inicialesAlma = getInitials(nombreCompleto);
                const colorAlma = getColorForName(nombreCompleto);                
                const isAlma = true;

                // Aplicar el sistema inteligente para las almas / obreros en la lista
                let smartFirstName = '';
                let smartLastName = '';
                const nameWords = (item.Nombre || '').trim().split(/\s+/);
                const lastNameWords = (item.Apellido || '').trim().split(/\s+/);

                if (nameWords.length >= 2) {
                    smartFirstName = nameWords[0] + ' ' + nameWords[1][0].toUpperCase() + '.';
                } else {
                    smartFirstName = nameWords[0] || '';
                }

                if (lastNameWords[0] && lastNameWords[0].length <= 3) {
                    smartLastName = lastNameWords.join(' ');
                } else {
                    smartLastName = lastNameWords[0] || '';
                }

                let avatarHtml = `<div class="avatar" style="background-color: ${colorAlma};">${inicialesAlma}</div>`;
                if (emergencia) {
                    avatarHtml = `<div class="avatar avatar-emergency-911" style="background-color: #dc3545; color: #ffffff;">911</div>`;
                }
                if (currentUser.rol === 'Obrero' && item.Telefono) {
                    let cleanPhone = item.Telefono.replace(/[^0-9]/g, '');
                    cleanPhone = cleanPhone.replace(/^0+/, '');
                    if (cleanPhone.length === 10) cleanPhone = '58' + cleanPhone;
                    const obreroId = currentUser.cedula;
                    if (obreroId) {
                        const payload = { aid: item.alma_id, oid: obreroId, ts: Date.now() };
                        const token = btoa(JSON.stringify(payload));
                        const updateLink = `${window.location.origin}/app/api/actualizar_datos.php?token=${token}`;
                        const waMsg = encodeURIComponent(`¡Queremos saber más de ti!, ¿Te gustaría contarnos? ${updateLink} (El enlace vence en 72 horas)`);
                        const avatarText = emergencia ? '911' : inicialesAlma;
                        const avatarBg = emergencia ? '#dc3545' : colorAlma;
                        avatarHtml = `<a href="https://wa.me/${cleanPhone}?text=${waMsg}" target="_blank" onclick="event.stopPropagation();" class="avatar ${emergencia ? 'avatar-emergency-911' : ''}" style="background-color: ${avatarBg}; text-decoration: none; color: white; display: flex; align-items: center; justify-content: center;">${avatarText}</a>`;
                    }
                }

                const completeness = item.data_completeness || 0;
                const completenessHtml = `
                    <div class="completeness-bar-container">
                        <div class="completeness-bar" style="width: ${completeness}%;"></div>
                    </div>`;

                cardContent = `
                    ${avatarHtml}
                    <div class="card-info">
                        <div>
                            <div class="name" style="display:flex; flex-direction:row; align-items:center; gap: 4px;">
                                <span>${smartFirstName} ${smartLastName}${dotHtml}</span>
                            </div>
                            ${statusHtml} 
                        </div>
                        <div class="age-range">${(item.rango_edad || '').replace('(', '<br>(')}</div>
                    </div>
                    ${completenessHtml}
                `;
                break;
            }
        }
        card.innerHTML = cardContent;
        personList.appendChild(card);
    });
}

function updateHeader(showCount = true) {
    const currentState = navigationStack.length > 0 ? navigationStack[navigationStack.length - 1] : null;
    listTitle.style.display = 'block';
    
    if (navigationStack.length > 1 || (navigationStack.length === 1 && getAppNavigationOptions().length > 1)) {
        backNavBtn.style.display = 'block';
    } else {
        backNavBtn.style.display = 'none';
    }

    // Sincronización de Icono de Cabecera (Portal Style)
    const iconContainer = document.getElementById('nav-icon-container');
    if (iconContainer) {
        // En la PWA, siempre mostramos el icono de Hamburguesa (Menú) según solicitud del usuario.
        iconContainer.innerHTML = typeof ICON_MENU !== 'undefined' ? ICON_MENU : '';
    }
    
    if (listTitle && listTitle.style.display === 'block' && currentState) {
        const titleParts = (currentState.title || '').split('::');
        const count = showCount ? (personList ? personList.querySelectorAll('.person-card').length : 0) : null;
        const countDisplay = showCount ? ` (${count})` : '';

        if (userViewMode === 'OBRERO') {
            listTitle.textContent = `${titleParts[0]}${countDisplay}`;
        } else if (titleParts.length > 1) {
            listTitle.innerHTML = `${titleParts[0]}<br><span style="font-size: 0.8em; color: rgba(63,63,63,1); font-weight: 600;">${titleParts[1]}${countDisplay}</span>`;
        } else {
            listTitle.textContent = `${currentState.title}${countDisplay}`;
        }
    }
}

function populateAgeRangeSelect(ranges) {
    const select = document.getElementById('edit-rango-edad');
    if (!select) return; 

    select.innerHTML = '<option value="">Seleccione Rango</option>'; 
    ranges.forEach(range => {
        const option = document.createElement('option');
        option.value = range;
        option.textContent = range;
        select.appendChild(option);
    });
}

function renderUpcomingEvents(events) {
    upcomingEventsList.innerHTML = '';
    if (!events || events.length === 0) {
        upcomingEventsList.innerHTML = '<p class="no-data-message">Por ahora no hay fechas.</p>';
        return;
    }
    events.forEach(event => {
        if (!event || !event.date) return;
        const eventCard = document.createElement('div');
        eventCard.classList.add('event-card');
        const eventDateTime = new Date(event.date.replace(' ', 'T'));
        if (isNaN(eventDateTime.getTime())) return;
        const day = eventDateTime.getDate();
        const monthNames = ["Ene", "Feb", "Mar", "Abr", "May", "Jun", "Jul", "Ago", "Sep", "Oct", "Nov", "Dic"];
        const month = monthNames[eventDateTime.getMonth()];
        const year = eventDateTime.getFullYear();
        let formattedTime = '';
        if (event.date.includes(' ')) {
            let hours = eventDateTime.getHours();
            const minutes = eventDateTime.getMinutes();
            if (hours !== 0 || minutes !== 0) {
                const ampm = hours >= 12 ? 'PM' : 'AM';
                hours = hours % 12;
                hours = hours ? hours : 12;
                const minutesStr = minutes < 10 ? '0' + minutes : minutes;
                formattedTime = `${hours}:${minutesStr} ${ampm}`;
            }
        }
        eventCard.innerHTML = `
            <div class="event-date-box">
                <span class="event-day">${day}</span>
                <span class="event-month-year">${month} ${year}</span>
                <span class="event-time">${formattedTime}</span>
            </div>
            <div class="event-content">
                <div class="event-header"><h3>${event.title}</h3></div>
                <div class="event-details"><p>${event.description}</p></div>
            </div>
        `;
        upcomingEventsList.appendChild(eventCard);
    });
}

// --- EXPOSICIÓN AL OBJETO WINDOW ---
window.renderHomeView = renderHomeView;
window.addMenuItem = addMenuItem;
window.fetchAndRenderData = fetchAndRenderData;
window.renderList = renderList;
window.updateHeader = updateHeader;
window.populateAgeRangeSelect = populateAgeRangeSelect;
window.renderUpcomingEvents = renderUpcomingEvents;
