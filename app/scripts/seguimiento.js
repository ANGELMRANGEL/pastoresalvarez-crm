
// --- LÓGICA DE LA NUEVA VISTA DE JERARQUÍA ---






// --- Lógica de Login (Modificada) ---


// --- Lógica de Sesión (Modificada para nuevo login) ---


// --- Lógica para determinar el modo de vista ---


// --- NUEVA LÓGICA DE NAVEGACIÓN Y HOME VIEW ---

// --- Fin de funciones de renderizado principal (Ahora en render.js) ---

function addPersonListClickListener() {
    if (personList) {
        personList.addEventListener('click', async (event) => {
            const card = event.target.closest('.person-card');
            if (!card) return;

            if (event.target.classList.contains('btn-911')) {
                const itemData = card.dataset.item ? JSON.parse(card.dataset.item) : {};
                const emergencyModal = document.getElementById('emergency-confirm-modal');
                emergencyModal.dataset.almaId = itemData.alma_id;
                emergencyModal.classList.add('show');
                return; 
            }

            const currentState = navigationStack[navigationStack.length - 1];
            
            // Si hace clic en una lámpara (que no usa dataset.item)
            if (currentState && currentState.apiType === 'lamparas_reporte' && currentState.level === 'lamparas_territorio') {
                // El clic ya lo maneja card.onclick directamente en lamparas_reporte.js
                return;
            }

            if (!card.dataset.item) return;
            const itemData = JSON.parse(card.dataset.item);

            if (currentState.level === 'obrero') {
                showDetailModal(itemData);
            } else {
                let nextState = {}; 
                
                if (currentState.level === 'pastor') { 
                    // Verificar si estamos en la vista de Mayordomos o Coordinadores
                    if (currentState.apiType === 'mayordomos') {
                        nextState = {
                            level: 'mayordomo',
                            title: `Enlaces::${itemData.subtext || itemData.nombre}`,
                            mayordomo_id: itemData.id, 
                            apiType: 'mayordomos',
                            etapa: currentEtapa,
                            reforma_filter: currentState.reforma_filter,
                            is_reforma_terminology: currentState.is_reforma_terminology
                        };
                    } else if (itemData.type === 'reforma_coordinator') {
                        // Solo saltar a carpetas si NO es vista de Mayordomos (Territorios)
                        nextState = {
                            level: 'reforma_root',
                            title: `Coordinaciones::${itemData.nombre}`,
                            coordinador_id: itemData.id,
                            reforma_filter: itemData.nombre.includes('Kids') ? 'kids' : 'reforma',
                            territorio_id: null,
                            is_reforma_terminology: true
                        };
                        document.querySelectorAll('.footer-btn').forEach(btn => btn.classList.remove('active'));
                    } else {
                            // Lógica estándar para otros coordinadores
                            const clickedEtapa = itemData.etapa; 
                            currentEtapa = clickedEtapa; 
                            
                            if (clickedEtapa === 'alcance') updateActiveFooterButton('alcance-btn');
                            else if (clickedEtapa === 'acompanamiento') updateActiveFooterButton('acompanamiento-btn');
                            else if (clickedEtapa === 'formacion') updateActiveFooterButton('formacion-btn');
    
                            nextState = {
                                level: 'coordinador',
                                title: `Enlaces de ${capitalize(clickedEtapa)}::${itemData.nombre}`,
                                coordinador_id: itemData.id,
                                reforma_filter: currentState.reforma_filter,
                                territorio_id: currentState.territorio_id,
                                is_reforma_terminology: currentState.is_reforma_terminology
                            };
                        }
                } else if (currentState.level === 'reforma_root') { // Clic en una de las 3 coordinaciones de Reforma
                    // Si es vista de TERRITORIO, saltamos directo a los obreros del enlace
                    if (currentState.territorio_id && itemData.enlace_id) {
                        nextState = {
                            level: 'enlace',
                            title: `Obreros en ${capitalize(itemData.etapa_target)}::${itemData.nombre}`,
                            enlace_id: itemData.enlace_id,
                            coordinador_id: currentState.coordinador_id,
                            etapa: itemData.etapa_target,
                            reforma_filter: currentState.reforma_filter,
                            territorio_id: currentState.territorio_id,
                            is_reforma_terminology: false 
                        };
                    } else {
                        nextState = {
                            level: 'coordinador',
                            title: `Enlaces de ${capitalize(itemData.etapa_target)}::${itemData.nombre}`,
                            coordinador_id: currentState.coordinador_id,
                            etapa: itemData.etapa_target,
                            reforma_filter: currentState.reforma_filter,
                            territorio_id: currentState.territorio_id,
                            is_reforma_terminology: false // 2do Nivel: Mostrar como Enlaces, no Coordinadores
                        };
                    }
                    currentEtapa = itemData.etapa_target;
                    updateActiveFooterButton(currentEtapa.replace('ó', 'o') + '-btn');
                } else if (currentState.level === 'mayordomo') { // Clic en un Enlace dentro de Mayordomo
                    // Actualizar la etapa global si el ítem tiene una etapa específica
                    if (itemData.etapa) {
                        currentEtapa = itemData.etapa;
                        // Actualizar visualmente el footer
                        const btnId = currentEtapa === 'formacion' ? 'formacion-btn' : (currentEtapa === 'acompanamiento' ? 'acompanamiento-btn' : 'alcance-btn');
                        updateActiveFooterButton(btnId);
                    }

                    let titleContext = `Obreros en ${capitalize(currentEtapa)}`;
                    let titleOwner = itemData.nombre_territorio || itemData.nombre;

                    nextState = {
                        level: 'enlace',
                        title: `${titleContext}::${titleOwner}`,
                        enlace_id: itemData.id,
                        mayordomo_id: currentState.mayordomo_id, 
                        apiType: 'mayordomos', 
                        reforma_filter: currentState.reforma_filter,
                        territorio_id: currentState.territorio_id,
                        is_reforma_terminology: currentState.is_reforma_terminology
                    };
                } else if (currentState.level === 'coordinador') { 
                    let titleContext = `Obreros en ${capitalize(currentEtapa)}`;
                    let titleOwner = itemData.nombre_territorio || itemData.nombre;

                    nextState = {
                        level: 'enlace',
                        title: `${titleContext}::${titleOwner}`,
                        enlace_id: itemData.id, 
                        coordinador_id: currentState.coordinador_id,
                        etapa: currentEtapa, 
                        reforma_filter: currentState.reforma_filter,
                        territorio_id: currentState.territorio_id,
                        is_reforma_terminology: currentState.is_reforma_terminology
                    };
                    
                    // Activar footer para navegación de etapas del obrero
                    const footer = document.querySelector('.app-footer');
                    if (footer) footer.classList.add('active-footer');
                } else if (currentState.level === 'enlace') { 
                    let subtitle = itemData.nombre;
                    if (itemData.nombre_territorio) {
                        subtitle = `${itemData.nombre_territorio} - ${itemData.nombre}`;
                    }

                    nextState = {
                        level: 'obrero',
                        title: `Almas en ${capitalize(currentEtapa)}::${subtitle}`,
                        obrero_id: itemData.id, 
                        enlace_id: currentState.enlace_id, 
                        coordinador_id: currentState.coordinador_id,
                        mayordomo_id: currentState.mayordomo_id, // Mantener contexto
                        apiType: currentState.apiType, // Mantener tipo de API
                        reforma_filter: currentState.reforma_filter, // Propagar filtro Reforma
                        is_reforma: currentState.is_reforma
                    };
                    
                    // Activar footer para navegación de etapas del obrero
                    const footer = document.querySelector('.app-footer');
                    if (footer) footer.classList.add('active-footer');
                } else if (currentState.level === 'all_obreros') {
                    // Lógica inteligente: ir a la pestaña con datos (alcance > acompañamiento > formación)
                    const stageTotals = (itemData.counts && itemData.counts.by_stage) ? itemData.counts.by_stage : {};
                    if (stageTotals.alcance > 0) currentEtapa = 'alcance';
                    else if (stageTotals.acompanamiento > 0) currentEtapa = 'acompanamiento';
                    else if (stageTotals.formacion > 0) currentEtapa = 'formacion';
                    else currentEtapa = 'alcance'; // Default
                    
                    updateActiveFooterButton(`${currentEtapa.replace('ó', 'o')}-btn`);

                    nextState = {
                        level: 'obrero',
                        title: `Almas en ${capitalize(currentEtapa)}::${itemData.nombre}`,
                        obrero_id: itemData.id, // Es la cédula
                        apiType: 'mayordomos',
                        reforma_filter: currentState.reforma_filter
                    };
                    
                    // Activar footer para navegación de etapas del obrero
                    const footer = document.querySelector('.app-footer');
                    if (footer) footer.classList.add('active-footer');
                } else if (currentState.level === 'enlaces_coordinacion') {
                    let titleContext = `Obreros en ${capitalize(currentEtapa)}`;
                    let titleOwner = itemData.nombre_territorio || itemData.nombre;

                    nextState = {
                        level: 'enlace',
                        title: `${titleContext}::${titleOwner}`,
                        enlace_id: itemData.id,
                        etapa: currentEtapa
                    };
                    
                    // Activar footer para navegación de etapas del obrero
                    const footer = document.querySelector('.app-footer');
                    if (footer) footer.classList.add('active-footer');
                }

                // --- ¡ESTA ES LA CORRECCIÓN! ---
                // Solo avanzamos si 'nextState' se ha llenado correctamente.
                if (Object.keys(nextState).length > 0) {
                    navigationStack.push(nextState);
                    // Actualización proactiva del título (fase 1: solo texto)
                    if (typeof updateHeader === 'function') updateHeader(false); 
                    await fetchAndRenderData();
                } else {
                    // Opcional: Registrar un error si el estado no se pudo determinar
                    console.error("Error de navegación: No se pudo determinar el siguiente estado.", currentState);
                }
                // --- FIN DE LA CORRECCIÓN ---
            }
        });
    }
}

function addHomeGridClickListener() {
    const homeGrid = document.querySelector('.home-grid');
    if (homeGrid) {
        homeGrid.addEventListener('click', (event) => {
            const item = event.target.closest('.home-item');
            if (!item) return;
            const action = item.dataset.action;
            if (action) {
                handleMenuNavigation(action);
            }
        });
    }
}

function addBackNavBtnListener() {
    if (backNavBtn) {
        backNavBtn.addEventListener('click', async (e) => {
            e.preventDefault();
            if (navigationStack.length > 1) { 
                navigationStack.pop();
                const newCurrentState = navigationStack[navigationStack.length - 1];

                if (newCurrentState.level === 'pastor' || newCurrentState.level === 'mayordomo') {
                    if (!['alcance', 'acompanamiento', 'formacion'].includes(currentEtapa)) {
                        currentEtapa = 'alcance';
                    }
                    updateActiveFooterButton(currentEtapa.replace('ó', 'o') + '-btn');
                } else if (newCurrentState.level === 'reforma_root') {
                     document.querySelectorAll('.footer-btn').forEach(btn => btn.classList.remove('active'));
                }
                if (typeof updateHeader === 'function') updateHeader(false); // Fase 1: Actualizar texto inmediatamente
                await fetchAndRenderData();
            } else if (navigationStack.length === 1 && getAppNavigationOptions().length > 1) {
                navigationStack = [];
                renderHomeView(getAppNavigationOptions());
                const footer = document.querySelector('.app-footer');
                if (footer) footer.classList.remove('active-footer');
            } else {
                // Root level or only one navigation option
                if (confirm('¿Desea salir de la aplicación?')) {
                    window.location.href = '/app/api/logout.php';
                }
            }
        });
    }
}

// ----------------------------------------------------------------------
// --- INICIO DE LA FUNCIÓN CORREGIDA (updateHeader) --------------------
// ----------------------------------------------------------------------

// --- Fin de updateHeader ---
// ----------------------------------------------------------------------
// --- FIN DE LA FUNCIÓN CORREGIDA (updateHeader) ----------------------
// ----------------------------------------------------------------------

async function fetchStatuses() {
    try {
        const result = await fetchData(`/app/api/metadata/statuses.php?_=${new Date().getTime()}`);
        if (result.status === 'success') {
            allStatuses = result.data;
        }
    } catch (error) {
        console.error('Error de conexión al obtener estatus:', error);
    }
}

async function fetchAgeRanges() {
    const expectedRanges = []; 
    
    try {
        const result = await fetchData(`/app/api/metadata/ages.php?_=${new Date().getTime()}`); 
        
        if (result.success && result.data && Array.isArray(result.data)) {
            allAgeRanges = result.data; 
            console.log("Rangos de edad cargados desde la tabla RANGO_EDAD.");
        } else {
             allAgeRanges = expectedRanges;
             console.error("API de rangos de edad falló. Verifique el JSON devuelto por get_rangos_edad.php.");
        }
    } catch (error) {
        console.error('Error FATAL al obtener rangos. El servidor (get_rangos_edad.php) NO FUNCIONA. Lista vacía.');
        allAgeRanges = expectedRanges;
    }
    
    populateAgeRangeSelect(allAgeRanges);
}

// --- Fin de populateAgeRangeSelect ---

// --- Lógica de Pestañas (Footer) (Sin Cambios) ---

function handleFooterClick(etapa, buttonId) {
    if (etapa === 'calendario') {
        showView('calendario-view');
        fetchUpcomingEvents();
    } else {
        showView('data-view');
        
        // Verificar si estamos en modo supervisión (Pastor/Admin viendo un Obrero)
        const currentState = navigationStack.length > 0 ? navigationStack[navigationStack.length - 1] : null;
        const isSupervising = currentState && currentState.level === 'obrero' && currentUser.rol !== 'Obrero';

        if (isSupervising) {
            // MODO SUPERVISIÓN: Cambiar etapa solo para el obrero actual sin resetear navegación
            if (etapa !== currentEtapa) {
                currentEtapa = etapa;
                cachedData = {};
                
                // Actualizar título en el stack para reflejar la nueva etapa
                if (currentState.title.includes('::')) {
                    const parts = currentState.title.split('::');
                    currentState.title = `Almas en ${capitalize(currentEtapa)}::${parts[1]}`;
                }
                
                updateHeader();
                fetchAndRenderData();
            }
        } else {
            // MODO NORMAL: Navegación principal
            if (etapa !== currentEtapa || navigationStack.length > 1) {
                currentEtapa = etapa;
                cachedData = {};
                
                const isAlmasView = navigationStack.length > 0 && navigationStack[0].level === 'obrero';
    
                if (isAlmasView) {
                    initializeNavigation('Obrero');
                } else {
                    initializeNavigation(currentUser.rol); 
                }
                
                // Solo forzar la etapa por rol si NO estamos en la vista de Almas
                if(currentUser.rol !== 'Pastor' && !isAlmasView) {
                    if (currentUser.rol.includes('Alcance')) currentEtapa = 'alcance';
                    else if (currentUser.rol.includes('Acompañamiento')) currentEtapa = 'acompanamiento';
                    else if (currentUser.rol.includes('Formación')) currentEtapa = 'formacion';
                }
                
                fetchAndRenderData();
            }
        }
    }
    
    // Actualizar botón activo siempre
    updateActiveFooterButton(buttonId);
    
    // Si es un rol fijo (Enlace/Coordinador específico), forzar su botón si no es calendario
    if (userViewMode === 'COORDINATOR' || userViewMode === 'ENLACE') {
        if (etapa !== 'calendario') {
            const expectedBtn = `${currentEtapa.replace('ó', 'o')}-btn`;
            updateActiveFooterButton(expectedBtn);
        }
    }
}


function addFooterButtonListeners() {
    document.getElementById('alcance-btn').addEventListener('click', () => handleFooterClick('alcance', 'alcance-btn'));
    document.getElementById('acompanamiento-btn').addEventListener('click', () => handleFooterClick('acompanamiento', 'acompanamiento-btn'));
    document.getElementById('formacion-btn').addEventListener('click', () => handleFooterClick('formacion', 'formacion-btn'));
    document.getElementById('calendario-btn').addEventListener('click', () => handleFooterClick('calendario', 'calendario-btn'));
}

// --- LÓGICA DE MODALES (Sin Cambios Relevantes) ---

const detailModal = document.getElementById('detail-modal');
const modalCloseBtn = detailModal ? detailModal.querySelector('.modal-close-btn') : null;
const saveSeguimientoBtn = document.getElementById('save-seguimiento-btn');
const seguimientoSection = document.getElementById('seguimiento-section');

function addDetailModalListeners() {
    if (modalCloseBtn) {
        modalCloseBtn.addEventListener('click', closeDetailModal);
    }
    if (saveSeguimientoBtn) {
        saveSeguimientoBtn.addEventListener('click', () => {
            const almaId = document.getElementById('seguimiento-alma-id').value;
            saveSeguimiento(almaId);
        });
    }
}

function showDetailModal(person) {
    const nombreCompleto = `${person.Nombre || ''} ${person.Apellido || ''}`.trim();
    const iniciales = getInitials(nombreCompleto);
    const color = getColorForName(nombreCompleto);
    
    const rawPhone = person.Telefono ? String(person.Telefono) : '';
    let hasPlus = rawPhone.startsWith('+');
    const cleanPhone = rawPhone.replace(/[^0-9]/g, '');
    const emergencia = person.emergencia_911 === 1 || person.emergencia_911 === '1';

    const modalAvatar = document.getElementById('modal-avatar');
    const newModalAvatar = modalAvatar.cloneNode(true); 
    modalAvatar.parentNode.replaceChild(newModalAvatar, modalAvatar);

    if (emergencia) {
        newModalAvatar.textContent = '911';
        newModalAvatar.style.backgroundColor = '#e74c3c';
        newModalAvatar.style.color = 'white';
        newModalAvatar.style.fontWeight = 'bold';
        newModalAvatar.style.cursor = 'pointer';
        
        newModalAvatar.onclick = () => {
            const emergencyModal = document.getElementById('emergency-confirm-modal');
            emergencyModal.dataset.almaId = person.alma_id;
            emergencyModal.classList.add('show');
        };
    } else {
        newModalAvatar.textContent = iniciales;
        newModalAvatar.style.backgroundColor = color;
        newModalAvatar.style.color = '';
        newModalAvatar.style.fontWeight = '';
        newModalAvatar.onclick = null;
    }
    const editLink = document.getElementById('edit-alma-link');
    if (person.is_lampara) {
        if (editLink) editLink.style.display = 'none';
    } else {
        if (editLink) {
            editLink.style.display = 'block';
            const newEditLink = editLink.cloneNode(true);
            editLink.parentNode.replaceChild(newEditLink, editLink); 
            newEditLink.addEventListener('click', (e) => {
                e.preventDefault();
                openEditModal(person); 
            });
        }
    }

    document.getElementById('modal-nombre').textContent = person.Nombre || '';
    document.getElementById('modal-apellido').textContent = person.Apellido || '';
    
    // Debug helper to inspect the object properties
    console.log("DEBUG: person object", person);

    let phoneIcons = '';
    const hasWA = person.whatsapp == 1 || person.Whatsapp == 1 || person.whatsapp == '1' || person.Whatsapp == '1' || 
                  (typeof person.whatsapp === 'string' && (person.whatsapp.toLowerCase() === 'si' || person.whatsapp.toLowerCase() === 'sí')) ||
                  (typeof person.Whatsapp === 'string' && (person.Whatsapp.toLowerCase() === 'si' || person.Whatsapp.toLowerCase() === 'sí'));
                  
    const isProp = person.propio == 1 || person.Propio == 1 || person.propio == '1' || person.Propio == '1' || 
                   (typeof person.propio === 'string' && (person.propio.toLowerCase() === 'si' || person.propio.toLowerCase() === 'sí')) ||
                   (typeof person.Propio === 'string' && (person.Propio.toLowerCase() === 'si' || person.Propio.toLowerCase() === 'sí'));

    if (hasWA) {
        phoneIcons += '<i class="fab fa-whatsapp" style="color: #25D366; font-size: 1rem; margin-left: 8px;" title="Tiene Whatsapp"></i>';
    }
    if (isProp) {
        phoneIcons += '<i class="fas fa-user-check" style="color: #007bff; font-size: 0.9rem; margin-left: 8px;" title="Es Propio"></i>';
    }
    document.getElementById('modal-phone').innerHTML = (person.Telefono || 'No disponible') + phoneIcons;

    const callLink = document.getElementById('call-link');
    const whatsappLink = document.getElementById('whatsapp-link');

    // (NUEVO) Referencia al nuevo botón de contacto personal
    const personalLink = document.getElementById('personal-link');
    
    // Lógica para mostrar/ocultar el icono de la bitácora y la sección de seguimiento
    const notesLink = document.getElementById('notes-link');
    const isPersonalObreroView = navigationStack.length > 0 && navigationStack[0].level === 'obrero';
    const isPastor = currentUser.rol === 'Pastor' || currentUser.rol === 'Pastora' || currentUser.rol === 'Admin';

    if (cleanPhone) {
            let formattedWhatsappNumber = cleanPhone.replace(/^0+/, '');
            if (formattedWhatsappNumber.length === 10) {
                formattedWhatsappNumber = '58' + formattedWhatsappNumber;
            }

        callLink.href = `tel:${cleanPhone}`;
        whatsappLink.href = `https://wa.me/${formattedWhatsappNumber}`;
        
        callLink.style.display = 'block';
        if (person.is_lampara) {
            personalLink.style.display = 'none';
        } else {
            personalLink.style.display = 'block';
        }
        whatsappLink.style.display = 'block';

        // Reemplazamos la llamada a handleContactClick por la nueva lógica de confirmación
        callLink.onclick = (e) => { e.preventDefault(); handleDigitalContactClick(person, 'call'); };
        whatsappLink.onclick = (e) => { e.preventDefault(); handleDigitalContactClick(person, 'whatsapp'); };
        personalLink.onclick = (e) => { e.preventDefault(); handlePersonalContactClick(person); };

    } else {
        callLink.style.display = 'none';
        whatsappLink.style.display = 'none';
        if (person.is_lampara) {
            personalLink.style.display = 'none';
        } else {
            personalLink.style.display = 'block';
            personalLink.onclick = (e) => { e.preventDefault(); handlePersonalContactClick(person); };
        }
    }

    document.getElementById('modal-last-contact').textContent = person.fecha_ultimo_contacto_real ? formatDateToDDMMYY(person.fecha_ultimo_contacto_real) : 'Por contactar';
    
    const statusContainer = document.getElementById('modal-status-container');
    statusContainer.innerHTML = '';
    const statusSelect = document.createElement('select');
    statusSelect.className = 'status-select';
    
    const statuses = allStatuses[currentEtapa] || [];
    
    statuses.forEach(status => {
        const option = document.createElement('option');
        option.value = status;
        option.textContent = status;
        if (status === person.Estatus) { 
            option.selected = true;
        }
        statusSelect.appendChild(option);
    });

    const oldStatus = person.Estatus;
    statusSelect.addEventListener('change', (event) => {
        const newStatus = event.target.value;
        handleStatusChangeConfirmation(person.alma_id, newStatus, oldStatus, statusSelect);
    });
    statusContainer.appendChild(statusSelect);

    document.getElementById('modal-date').textContent = person.fecha_estatus ? formatDateToDDMMYY(person.fecha_estatus) : 'No definida';

    const statusContainerElement = document.getElementById('modal-status-container').parentNode;
    const dateContainerElement = document.getElementById('modal-date').parentNode;
    const alcanceFields = document.getElementById('alcance-fields');
    const alcanceFields2 = document.getElementById('alcance-fields-2');
    const acompanamientoFields = document.getElementById('acompanamiento-fields');
    const acompanamientoFields2 = document.getElementById('acompanamiento-fields-2');
    const formacionFields = document.getElementById('formacion-fields');
    const formacionFields2 = document.getElementById('formacion-fields-2');
    
    // Nuevos campos de lámpara
    const lampLocField = document.getElementById('lamp-location-field');
    const lampLitField = document.getElementById('lamp-last-lit-field');
    const lampAvgField = document.getElementById('lamp-avg-lit-field');

    // Resetear visibilidad por defecto
    [alcanceFields, alcanceFields2, acompanamientoFields, acompanamientoFields2, formacionFields, formacionFields2].forEach(el => { if (el) el.style.display = 'none'; });
    if (lampLocField) lampLocField.style.display = 'none';
    if (lampLitField) lampLitField.style.display = 'none';
    if (lampAvgField) lampAvgField.style.display = 'none';
    statusContainerElement.style.display = 'none';
    dateContainerElement.style.display = 'none';

    if (person.is_lampara) {
        // Mostrar ubicación con enlace a Google Maps
        if (lampLocField && person.latitud && person.longitud) {
            const mapLink = document.getElementById('lamp-map-link');
            if (mapLink) {
                mapLink.href = `https://www.google.com/maps/search/?api=1&query=${person.latitud},${person.longitud}`;
            }
            lampLocField.style.display = 'flex';
        }
        
        // Mostrar último encendido y días transcurridos
        if (lampLitField) {
            let lastLitVal = 'Nunca';
            if (person.fecha_ultimo_encendido) {
                // Formatear fecha
                let formattedDate = formatDateToDDMMYY(person.fecha_ultimo_encendido);
                if (!formattedDate) {
                    const parts = person.fecha_ultimo_encendido.split(' ')[0].split('-');
                    if (parts.length === 3) {
                        formattedDate = `${parts[2]}/${parts[1]}/${parts[0].slice(-2)}`;
                    } else {
                        formattedDate = person.fecha_ultimo_encendido;
                    }
                }
                
                // Calcular días desde el último encendido
                try {
                    const lastDate = new Date(person.fecha_ultimo_encendido.replace(/-/g, '/'));
                    const today = new Date();
                    lastDate.setHours(0, 0, 0, 0);
                    today.setHours(0, 0, 0, 0);
                    
                    const diffTime = today - lastDate;
                    const diffDays = Math.floor(diffTime / (1000 * 60 * 60 * 24));
                    
                    if (diffDays === 0) {
                        lastLitVal = `${formattedDate} (Hoy)`;
                    } else if (diffDays < 0) {
                        lastLitVal = formattedDate; // Fecha futura / error de fecha
                    } else {
                        lastLitVal = `${formattedDate} (Hace ${diffDays} día${diffDays !== 1 ? 's' : ''})`;
                    }
                } catch (e) {
                    lastLitVal = formattedDate;
                }
            }
            const modalLampLastLit = document.getElementById('modal-lamp-last-lit');
            if (modalLampLastLit) {
                modalLampLastLit.textContent = lastLitVal;
            }
            lampLitField.style.display = 'flex';
        }

        // Mostrar promedio de encendido
        if (lampAvgField) {
            const avgVal = parseFloat(person.promedio_dias);
            let avgText = 'Sin historial suficiente';
            if (avgVal > 0) {
                avgText = `Cada ${avgVal} día${avgVal !== 1 ? 's' : ''}`;
            }
            const modalLampAvgLit = document.getElementById('modal-lamp-avg-lit');
            if (modalLampAvgLit) {
                modalLampAvgLit.textContent = avgText;
            }
            lampAvgField.style.display = 'flex';
        }
    } else {
        if (currentEtapa === 'formacion') {
            formacionFields.style.display = 'flex';
            formacionFields2.style.display = 'flex';
            document.getElementById('modal-fecha-ingreso-formacion').textContent = person.fecha_ingreso_formacion ? formatDateToDDMMYY(person.fecha_ingreso_formacion) : 'No definida';
            document.getElementById('modal-via-llegada-formacion').textContent = person.via_llegada_formacion || 'No definida';
            
            // Habilitar visualización y edición del estatus en Formación para los roles correspondientes (Pastor, Pastora, Mayordomo, Admin, Obrero)
            const rolLower = currentUser.rol ? currentUser.rol.toLowerCase() : '';
            const canEditFormacion = ['pastor', 'pastora', 'mayordomo', 'admin', 'enlace', 'coordinador', 'obrero'].some(r => rolLower.includes(r));
            if (canEditFormacion) {
                statusContainerElement.style.display = '';
                dateContainerElement.style.display = '';
            }
        } else {
            statusContainerElement.style.display = '';
            dateContainerElement.style.display = '';
            if (currentEtapa === 'alcance') {
                alcanceFields.style.display = 'flex';
                alcanceFields2.style.display = 'flex';
                document.getElementById('modal-fecha-ingreso-alcance').textContent = person.fecha_ingreso_alcance ? formatDateToDDMMYY(person.fecha_ingreso_alcance) : 'No definida';
                document.getElementById('modal-via-llegada-alcance').textContent = person.via_llegada_alcance || 'No definida';
            } else if (currentEtapa === 'acompanamiento') {
                acompanamientoFields.style.display = 'flex';
                acompanamientoFields2.style.display = 'flex';
                document.getElementById('modal-fecha-ingreso-acompanamiento').textContent = person.fecha_ingreso_acompanamiento ? formatDateToDDMMYY(person.fecha_ingreso_acompanamiento) : 'No definida';
                document.getElementById('modal-via-llegada-acompanamiento').textContent = person.via_llegada_acompanamiento || 'No definida';
            }
        }
    }

    const necesidadContainer = document.getElementById('modal-necesidad-container');
    if (!person.is_lampara && currentEtapa === 'alcance' && person.necesidad_inmediata) {
        document.getElementById('modal-necesidad').textContent = person.necesidad_inmediata;
        necesidadContainer.style.display = 'flex';
    } else {
        necesidadContainer.style.display = 'none';
    }

    if (person.is_lampara) {
        if (notesLink) notesLink.style.display = 'none';
        if (seguimientoSection) seguimientoSection.style.display = 'none';
    } else {
        if (notesLink) notesLink.style.display = 'block';
        if (seguimientoSection) seguimientoSection.style.display = 'block';
    }

    document.getElementById('seguimiento-alma-id').value = person.alma_id;
    document.getElementById('activity-status-checkboxes').style.display = 'none'; 
    document.getElementById('modal-observaciones-input').value = person.Observaciones || '';
    
    sessionStorage.setItem('previousView', currentActiveView);
    detailModal.classList.add('show');
}

function closeDetailModal() {
    detailModal.classList.remove('show');
}

async function saveSeguimiento(almaIdFromConfirmation = null, newStatusFromConfirmation = null) {
    const almaId = almaIdFromConfirmation || document.getElementById('seguimiento-alma-id').value;

    // Guardar la posición del scroll antes de la actualización
    const scrollPosition = window.scrollY;
    const observaciones = document.getElementById('modal-observaciones-input').value; 

    let bodyData = `alma_id=${almaId}&observaciones=${encodeURIComponent(observaciones)}&type=${currentEtapa}`;

    if (newStatusFromConfirmation) {
        bodyData += `&new_estatus=${encodeURIComponent(newStatusFromConfirmation)}`;
    }

    try {
        const response = await fetchData('/app/api/almas/process.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: bodyData
        });

        if (response.success) {
            showToast(response.message || 'Seguimiento guardado con éxito!', 'success');

            if (newStatusFromConfirmation) {
                const statusSelect = document.querySelector('#modal-status-container .status-select');
                if (statusSelect) {
                     let optionExists = Array.from(statusSelect.options).some(opt => opt.value === newStatusFromConfirmation);
                     if (!optionExists) {
                         const newOption = document.createElement('option');
                         newOption.value = newStatusFromConfirmation;
                         newOption.textContent = newStatusFromConfirmation;
                         statusSelect.appendChild(newOption);
                     }
                    statusSelect.value = newStatusFromConfirmation;
                }
                document.getElementById('modal-date').textContent = formatDateToDDMMYY(new Date());
            }

            document.getElementById('modal-observaciones-input').value = observaciones;

            setTimeout(() => {
                 closeDetailModal();
            }, 800); 

            cachedData = {}; 
            await fetchAndRenderData();

            // Restaurar la posición del scroll después de renderizar
            window.scrollTo(0, scrollPosition);

        } else {
            showToast('Error al guardar: ' + (response.message || 'Desconocido'), 'error');
        }
    } catch (error) {
        showToast('Error de conexión al guardar.', 'error');
        console.error('Save seguimiento error:', error);
    }
}

const statusConfirmModal = document.getElementById('status-confirm-modal');
const confirmQuestion = document.getElementById('confirm-question');
const confirmYesBtn = document.getElementById('confirm-yes-btn');
const confirmNoBtn = document.getElementById('confirm-no-btn');

let currentPersonIdForStatusChange = null;
let newStatusForConfirmation = null;
let oldStatusForConfirmation = null;
let statusSelectElement = null;

function getConfirmationQuestion(status) {
    let question = '¿Confirmas el cambio de estatus?';
    if (currentEtapa === 'alcance') {
        switch (status.toLowerCase()) {
            case 'contactándolo': question = '¿Esta persona ha sido contactada al menos una vez vía telefónica?'; break;
            case 'contactado': question = '¿Esta persona ha sido contactado más de una vez?'; break;
            case 'atendiéndolo': question = '¿Esta persona pide ayuda y comparte sus problemas?'; break;
            case 'alcanzado': question = '¿Esta persona ya se congrega en un servicio o una lámpara frecuentemente?'; break;
            case 'no alcanzado': question = 'Esta persona manifiesta explícitamente que no desea seguir siendo contactado.'; break;
        }
    } else if (currentEtapa === 'acompanamiento') {
        switch (status.toLowerCase()) {
            case 'ganado': question = '¿Esta persona oye la voz de su pastor y lo sigue?'; break;
            case 'desistió': question = '¿Esta persona no tiene interés en ir a la iglesia?'; break;
            case 'en acompañamiento': question = '¿Esta persona acepta ser acompañada por alguien?'; break;
            case 'pre-encuentro': question = '¿Esta persona empezó a recibir pre-encuentro?'; break;
            case 'encuentrista': question = '¿Esta persona fue al encuentro?'; break;
            case 'bautizado': question = '¿Esta persona se bautizó en aguas públicamente?'; break;
            case 'otra red': question = '¿Esta persona está en otra red?'; break;
            case 'otra iglesia': question = '¿Esta persona asiste a otra iglesia?'; break;
        }
    } else if (currentEtapa === 'formacion') {
        switch (status.toLowerCase()) {
            case 'otra red': question = '¿Esta persona está en otra red?'; break;
            case 'otra iglesia': question = '¿Esta persona asiste a otra iglesia?'; break;
            case 'desistió': question = '¿Esta persona no tiene interés en continuar la formación?'; break;
        }
    }
    return question;
}

function handleStatusChangeConfirmation(personId, newStatus, oldStatus, selectElement) {
    currentPersonIdForStatusChange = personId;
    newStatusForConfirmation = newStatus;
    oldStatusForConfirmation = oldStatus;
    statusSelectElement = selectElement;
    confirmQuestion.textContent = getConfirmationQuestion(newStatus);
    statusConfirmModal.classList.add('show');
}

function addStatusConfirmListeners() {
    if (confirmYesBtn) {
        confirmYesBtn.addEventListener('click', async () => {
            statusConfirmModal.classList.remove('show');
            if (currentPersonIdForStatusChange && newStatusForConfirmation) {
                await saveSeguimiento(currentPersonIdForStatusChange, newStatusForConfirmation); // Esta función ya cierra la modal al final
            }
        });
    }

    if (confirmNoBtn) {
        confirmNoBtn.addEventListener('click', () => {
            statusConfirmModal.classList.remove('show');
            if (statusSelectElement && oldStatusForConfirmation) {
                statusSelectElement.value = oldStatusForConfirmation;
            }
        });
    }
}

const emergencyConfirmModal = document.getElementById('emergency-confirm-modal');
const emergencyConfirmYesBtn = document.getElementById('emergency-confirm-yes-btn');
const emergencyConfirmNoBtn = document.getElementById('emergency-confirm-no-btn');

function addEmergencyConfirmListeners() {
    if (emergencyConfirmNoBtn) {
        emergencyConfirmNoBtn.addEventListener('click', () => emergencyConfirmModal.classList.remove('show'));
    }

    if (emergencyConfirmYesBtn) {
        emergencyConfirmYesBtn.addEventListener('click', async () => {
            const almaId = emergencyConfirmModal.dataset.almaId;
            if (!almaId) return;
            try {
                const response = await fetchData('/app/api/fin_911.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: `alma_id=${almaId}`
                });
                if (response.success) {
                    showToast('Emergencia marcada como concluida.', 'success');
                    emergencyConfirmModal.classList.remove('show');
                    closeDetailModal();
                    cachedData = {}; 
                    await fetchAndRenderData(); 
                } else {
                    showToast('Error: ' + (response.message || 'No se pudo actualizar.'), 'error');
                }
            } catch (error) {
                showToast('Error de conexión.', 'error');
            }
        });
    }
}

async function handleContactClick(person, contactType) {
    // Guardar la posición del scroll antes de la actualización
    const scrollPosition = window.scrollY;

    const almaId = person.alma_id;
    const currentStatus = person.Estatus; 
    let statusUpdated = false;
    let newStatus = null;
    
    if (currentEtapa === 'alcance' && (currentStatus === 'Por Contactar' || currentStatus === 'Contactandolo')) {
        newStatus = 'Contactándolo'; 
    }


    if (newStatus && newStatus !== currentStatus) {
        try {
            const response = await fetchData('/app/api/almas/process.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: `alma_id=${almaId}&new_estatus=${newStatus}&type=alcance&observaciones=`
            });
            if (response.success) {
                showToast('Estatus actualizado a "Contactándolo"', 'success');
                statusUpdated = true;
            } else {
                showToast('Error al actualizar estatus: ' + (response.message || 'Desconocido'), 'error');
                return;
            }
        } catch (error) {
            showToast('Error de conexión al actualizar estatus.', 'error');
            return;
        }
    }

    const today = new Date();
    const formattedDate = `${today.getUTCFullYear()}-${String(today.getUTCMonth() + 1).padStart(2, '0')}-${String(today.getUTCDate()).padStart(2, '0')}`;

    try {
        const response = await fetchData('/app/api/almas/contact.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: `alma_id=${almaId}&fecha_ultimo_contacto=${formattedDate}&tipo_ultimo_contacto=${contactType}&type=${currentEtapa}`
        });

        if (response.success) {
            if (!statusUpdated) { 
                showToast('Fecha de contacto actualizada', 'success');
            }
            
            cachedData = {}; 
            await fetchAndRenderData();

            // Restaurar la posición del scroll después de renderizar
            window.scrollTo(0, scrollPosition);

            document.getElementById('modal-last-contact').textContent = formatDateToDDMMYY(formattedDate);
            if (statusUpdated) {
                const statusSelect = document.querySelector('#modal-status-container .status-select');
                if (statusSelect) {
                    let optionExists = Array.from(statusSelect.options).some(opt => opt.value === newStatus);
                    if (!optionExists) {
                        const newOption = document.createElement('option');
                        newOption.value = newStatus;
                        newOption.textContent = newStatus;
                        statusSelect.appendChild(newOption);
                    }
                    statusSelect.value = newStatus;
                }
                document.getElementById('modal-date').textContent = formatDateToDDMMYY(new Date());
            }

        } else {
            showToast('Error al actualizar contacto: ' + (response.message || 'Desconocido'), 'error');
        }
    } catch (error) {
        showToast('Error de conexión al actualizar contacto.', 'error');
    }

    // Finalmente, abrir la app externa si corresponde
    if (contactType === 'Llamada') {
        window.location.href = document.getElementById('call-link').href;
    } else if (contactType === 'Mensaje') {
        window.open(document.getElementById('whatsapp-link').href, '_blank');
    }
}

async function handleDigitalContactClick(person, contactType) {
    if (person.is_lampara || (person.alma_id && String(person.alma_id).startsWith('lamp_'))) {
        // Direct bypass for lamp contacts to open their dialers without tracking logs
        if (contactType === 'whatsapp') {
            window.location.href = document.getElementById('whatsapp-link').href;
        } else if (contactType === 'call') {
            window.location.href = document.getElementById('call-link').href;
        }
        return;
    }

    const modal = document.getElementById('contact-confirm-modal');
    const questionEl = document.getElementById('contact-confirm-question');
    const yesBtn = document.getElementById('contact-confirm-yes-btn');
    const noBtn = document.getElementById('contact-confirm-no-btn');

    const personName = person.Nombre || '';
    questionEl.textContent = contactType === 'whatsapp' 
        ? `¿Lograste contactar a ${personName} vía mensajes?`
        : `¿Lograste contactar a ${personName} vía llamada?`;

    const scrollPosition = window.scrollY;
    const closeModal = () => modal.classList.remove('show');

    const handleYes = async () => {
        closeModal();
        
        const today = new Date();
        const formattedDate = `${today.getFullYear()}-${String(today.getMonth() + 1).padStart(2, '0')}-${String(today.getDate()).padStart(2, '0')}`;

        const formData = new FormData();
        formData.append('alma_id', person.alma_id);
        formData.append('fecha_ultimo_contacto', formattedDate);
        formData.append('tipo_ultimo_contacto', contactType === 'call' ? 'Llamada' : 'Mensaje');
        formData.append('type', currentEtapa);

        try {
            const response = await fetchData('/app/api/update_last_contact.php', { method: 'POST', body: formData });
            if (response.success) {
                showToast('Fecha de contacto actualizada', 'success');
                cachedData = {}; 
                await fetchAndRenderData();
                window.scrollTo(0, scrollPosition);
                closeDetailModal();
            } else { throw new Error(response.message || 'Error desconocido'); }
        } catch (error) { showToast(`Error al registrar: ${error.message}`, 'error'); }
    }

    yesBtn.onclick = handleYes;
    noBtn.onclick = closeModal;
    modal.classList.add('show');

    // Usar un breve retardo para asegurar que el modal se renderice antes de cambiar de aplicación
    setTimeout(() => {
        if (contactType === 'whatsapp') {
            window.location.href = document.getElementById('whatsapp-link').href;
        } else if (contactType === 'call') {
            // Para 'tel:', no es necesario '_blank' y puede causar comportamiento inesperado.
            window.location.href = document.getElementById('call-link').href;
        }
    }, 100); // 100ms de retardo
}

// (NUEVO) Función exclusiva para el botón de contacto personal
function handlePersonalContactClick(person) {
    if (person.is_lampara || (person.alma_id && String(person.alma_id).startsWith('lamp_'))) {
        return; // No tracking for lamp personal contact
    }
    const modal = document.getElementById('personal-contact-modal');
    const questionEl = document.getElementById('personal-confirm-question');
    const yesBtn = document.getElementById('personal-confirm-yes-btn');
    const noBtn = document.getElementById('personal-confirm-no-btn');

    // Guardar la posición del scroll antes de la actualización
    const scrollPosition = window.scrollY;

    questionEl.textContent = `¿Confirmas que tuviste un contacto personal con ${person.Nombre}?`;

    const handleYes = async () => {
        modal.classList.remove('show');
        showToast('info');
        
        const today = new Date();
        const formattedDate = `${today.getUTCFullYear()}-${String(today.getUTCMonth() + 1).padStart(2, '0')}-${String(today.getUTCDate()).padStart(2, '0')}`;

        try {
            const response = await fetchData('/app/api/almas/contact.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: `alma_id=${person.alma_id}&fecha_ultimo_contacto=${formattedDate}&tipo_ultimo_contacto=Personal&type=${currentEtapa}`
            });

            if (response.success) {
                showToast('Contacto personal registrado.', 'success');
                cachedData = {}; 
                await fetchAndRenderData(); // ¡CORRECCIÓN! Esperar a que la lista se renderice.
                // Ahora sí, restaurar la posición del scroll.
                window.scrollTo(0, scrollPosition);
                closeDetailModal(); // Cerrar la modal DESPUÉS de restaurar el scroll
            } else { throw new Error(response.message || 'Error desconocido'); }
        } catch (error) { showToast(`Error al registrar: ${error.message}`, 'error'); }
    }

    yesBtn.onclick = handleYes;
    noBtn.onclick = () => modal.classList.remove('show');
    modal.classList.add('show');
}

// --- LÓGICA DE MODAL DE EDICIÓN (Sin Cambios) ---

function openEditModal(person) {
    if (!editPersonModal) return;

    document.getElementById('edit-alma-id').value = person.alma_id || '';
    document.getElementById('edit-nombre').value = person.Nombre || '';
    document.getElementById('edit-apellido').value = person.Apellido || '';
    document.getElementById('edit-cedula').value = person.cedula || ''; 
    document.getElementById('edit-fecha-nacimiento').value = person.fecha_nacimiento || ''; 
    document.getElementById('edit-telefono').value = person.Telefono || '';
    const rawSexo = person.Sexo || person.sexo || '';
    let mappedSexo = '';
    if (rawSexo) {
        const firstLetter = rawSexo.toString().trim().toUpperCase().charAt(0);
        if (firstLetter === 'M' || firstLetter === 'F') mappedSexo = firstLetter;
    }
    document.getElementById('edit-sexo').value = mappedSexo;
    document.getElementById('edit-rango-edad').value = person.rango_edad || '';
    
    editPersonModal.classList.add('show');
}

function closeEditModal() {
    if (editPersonModal) {
        editPersonModal.classList.remove('show');
    }
}

function addEditModalListeners() {
    if (closeEditModalBtn) {
        closeEditModalBtn.addEventListener('click', closeEditModal);
    }

    if (editPersonForm) {
        editPersonForm.addEventListener('submit', handleEditFormSubmit);
    }
}

async function handleEditFormSubmit(event) {
    event.preventDefault();
    // ¡CORRECCIÓN! Guardar la posición del scroll antes de hacer nada.
    const scrollPosition = window.scrollY;

    const almaId = document.getElementById('edit-alma-id').value;
    const nombre = document.getElementById('edit-nombre').value;
    const apellido = document.getElementById('edit-apellido').value;
    const cedula = document.getElementById('edit-cedula').value;
    const fechaNacimiento = document.getElementById('edit-fecha-nacimiento').value;
    const telefono = document.getElementById('edit-telefono').value;
    const sexo = document.getElementById('edit-sexo').value;
    const rangoEdad = document.getElementById('edit-rango-edad').value;

    const data = {
        alma_id: almaId,
        nombre: nombre,
        apellido: apellido,
        cedula: cedula, 
        fecha_nacimiento: fechaNacimiento, 
        telefono: telefono,
        sexo: sexo,
        rango_edad: rangoEdad
    };

    try {
        const response = await fetchData('/app/api/almas/update.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(data)
        });

        if (response.success) {
            showToast('Datos personales actualizados con éxito', 'success');
            
            closeEditModal();
            closeDetailModal(); 

            cachedData = {}; 
            await fetchAndRenderData();

            // ¡CORRECCIÓN! Restaurar la posición del scroll después de recargar la lista.
            window.scrollTo(0, scrollPosition);

        } else {
            showToast('Error al actualizar: ' + (response.message || 'Desconocido'), 'error');
        }
    } catch (error) {
        showToast('Error de conexión al guardar cambios. (Revisa el archivo update_alma_data.php)', 'error');
        console.error('Edit form submit error:', error);
    }
}


// --- Lógica de Calendario (Sin Cambios) ---
const upcomingEventsList = document.getElementById('upcoming-events-list');

async function fetchUpcomingEvents() {
    upcomingEventsList.innerHTML = '<p class="loading-message">Cargando fechas...</p>';
    try {
        const events = await fetchData(`/app/api/modules/events.php?_=${new Date().getTime()}`);
        // El backend ya filtra por fecha y hora (incluyendo zona horaria correcta)
        renderUpcomingEvents(events);
    } catch (error) {
        upcomingEventsList.innerHTML = '<p class="error-message">Por ahora no hay fechas.</p>';
        console.error('Error fetching events:', error);
    }
}

// --- Fin de renderUpcomingEvents ---


// --- Inicialización y Service Worker (MODIFICADO AQUÍ) ---

function addLogoutButtonListeners() {
    if (calendarLogoutBtn) calendarLogoutBtn.addEventListener('click', () => window.location.href = '/app/api/logout.php');
}



// --- INICIALIZACIÓN DE LA APP ---
async function initApp() {
    console.log("Inicializando aplicación Seguimiento...");
    
    // Asocia el evento 'submit' al formulario de login
    const localLoginForm = document.getElementById('login-form');
    if (localLoginForm) {
        localLoginForm.addEventListener('submit', handleLogin);
    }
    
    // Añadir todos los listeners de la aplicación
    addHomeGridClickListener();
    addPersonListClickListener();
    addBackNavBtnListener();
    addFooterButtonListeners();
    addDetailModalListeners();
    addStatusConfirmListeners();
    addEmergencyConfirmListeners();
    addEditModalListeners();
    addLogoutButtonListeners();
    
    // Comprobar la sesión al cargar la página (esto llamará a setupSideMenu internamente si hay éxito)
    await checkSession();
}

// Ejecutar inicialización de forma robusta
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initApp);
} else {
    initApp();
}