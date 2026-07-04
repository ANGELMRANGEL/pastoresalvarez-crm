// --- FUNCIONES DE UTILIDAD (Reutilizadas de seguimiento.js) ---
let currentActiveView = 'login-view';
// ELIMINADA la declaración: const footer = document.querySelector('.app-footer');
let allAgeRanges = [];

function setupAdvancedBackButton(config) {
    const smartHashChangeHandler = function() {
        if (config.detailModal.classList.contains('show')) {
            config.closeDetailModal();
            location.hash = "app";
            return;
        }
        if (config.editPersonModal.classList.contains('show')) {
            config.closeEditModal();
            location.hash = "app";
            return;
        }
        if (navigationStack.length > 1) {
            config.backNavBtn.click();
            location.hash = "app";
            return;
        }
        if (location.hash !== "#app") {
            if (confirm("¿Quieres salir?")) {
                window.removeEventListener('hashchange', smartHashChangeHandler);
                history.back();
            } else {
                location.hash = "app";
            }
        }
    };
    if (location.hash !== "#app") location.hash = "app";
    window.addEventListener('hashchange', smartHashChangeHandler);
}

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

async function fetchData(url, options = {}) {
    try {
        const response = await fetch(url, options);
        if (!response.ok) {
            if (response.status === 401) {
                const errorData = await response.json();
                showToast(errorData.message || 'Sesión expirada. Inicia sesión de nuevo.', 'error');
                setTimeout(() => window.location.href = 'mayordomos.html', 1500);
                throw new Error('Unauthorized');
            }
            let errorText = await response.text();
            try {
                const errorJson = JSON.parse(errorText);
                if (errorJson.message) errorText = errorJson.message;
            } catch (e) {}
            throw new Error(`HTTP error! status: ${response.status}, message: ${errorText}`);
        }
        return await response.json();
    } catch (error) {
        console.error('Error fetching data:', error);
        throw error;
    }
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

function getInitials(name) {
    if (!name) return '';
    const words = name.split(' ');
    let initials = '';
    if (words.length > 0 && words[0]) {
        initials += words[0][0];
        if (words.length > 1 && words[words.length - 1]) {
            initials += words[words.length - 1][0];
        }
    }
    return initials.toUpperCase();
}

function getColorForName(name) {
    if (!name) name = 'Default';
    const colors = ['#1abc9c', '#2ecc71', '#3498db', '#9b59b6', '#34495e', '#16a085', '#27ae60', '#2980b9', '#8e44ad', '#f1c40f', '#e67e22'];
    let hash = 0;
    for (let i = 0; i < name.length; i++) {
        hash = name.charCodeAt(i) + ((hash << 5) - hash);
    }
    return colors[Math.abs(hash) % colors.length];
}

function formatDateToDDMMYY(dateString) {
    if (!dateString || dateString === '0000-00-00') return '';
    try {
        const date = new Date(dateString + 'T00:00:00');
        if (isNaN(date.getTime())) return '';
        const day = String(date.getDate()).padStart(2, '0');
        const month = String(date.getMonth() + 1).padStart(2, '0');
        const year = String(date.getFullYear()).slice(-2);
        return `${day}/${month}/${year}`;
    } catch (e) {
        console.error("Error formatting date:", dateString, e);
        return '';
    }
}

// --- LÓGICA DE LA VISTA DE MAYORDOMOS ---

let currentUser = { id: null, nombre: null, rol: null, cedula: null };
let allStatuses = { alcance: [], acompanamiento: [], formacion: [] };
let currentEtapa = 'alcance';
let navigationStack = [];
let cachedData = {};

const loginForm = document.getElementById('login-form');
const personList = document.getElementById('person-list');
const listTitle = document.getElementById('list-title');
const backNavBtn = document.getElementById('back-nav-btn');
const editPersonModal = document.getElementById('edit-person-modal');
const closeEditModalBtn = document.getElementById('close-edit-modal');
const editPersonForm = document.getElementById('edit-person-form');

async function handleLogin(event) {
    event.preventDefault();
    clearError('login-error');
    const userInput = document.getElementById('userInput').value;
    const pin = document.getElementById('pin').value;

    try {
        const result = await fetchData('/app/api/auth/login.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ userInput, pin })
        });

        if (result.success && result.user) {
            currentUser = result.user;
            document.getElementById('user-greeting').textContent = `¡Hola, ${currentUser.nombre}!`;
            document.getElementById('calendar-user-greeting').textContent = `¡Hola, ${currentUser.nombre}!`;
            showView('data-view');
            // ELIMINADA la línea: footer.style.display = 'none';

            const backButtonConfig = {
                backNavBtn: document.getElementById('back-nav-btn'),
                detailModal: document.getElementById('detail-modal'),
                editPersonModal: document.getElementById('edit-person-modal'),
                closeDetailModal: closeDetailModal,
                closeEditModal: closeEditModal
            };
            setupAdvancedBackButton(backButtonConfig);

            await fetchStatuses();
            await fetchAgeRanges();
            initializeNavigation(currentUser.rol);
            await fetchAndRenderData();
        } else {
            showError('login-error', result.message || 'Usuario o PIN incorrectos.');
        }
    } catch (error) {
        showError('login-error', error.message.includes("HTTP error") ? "Error de conexión." : error.message);
        console.error('Error en handleLogin:', error);
    }
}

async function checkSession() {
    // ¡CORRECCIÓN! Añadimos un pequeño retraso para evitar la condición de carrera durante el login.
    setTimeout(async () => {
        try {
            const response = await fetchData(`/app/api/auth/session.php?_=${new Date().getTime()}`);
            if (response.loggedIn && response.user) {
                currentUser = response.user;
                document.getElementById('user-greeting').textContent = `¡Hola, ${currentUser.nombre}!`;
                document.getElementById('calendar-user-greeting').textContent = `¡Hola, ${currentUser.nombre}!`;

                const lastActiveButtonId = localStorage.getItem('lastActiveFooterButton') || 'alcance-btn';
                currentEtapa = lastActiveButtonId.replace('-btn', '');
                let viewToShow = (currentEtapa === 'calendario') ? 'calendario-view' : 'data-view';
                
                showView(viewToShow);

                const backButtonConfig = {
                    backNavBtn: document.getElementById('back-nav-btn'),
                    detailModal: document.getElementById('detail-modal'),
                    editPersonModal: document.getElementById('edit-person-modal'),
                    closeDetailModal: closeDetailModal,
                    closeEditModal: closeEditModal
                };
                setupAdvancedBackButton(backButtonConfig);

                await fetchStatuses();
                await fetchAgeRanges();
                updateActiveFooterButton(lastActiveButtonId);

                if (viewToShow === 'data-view') {
                    initializeNavigation(currentUser.rol);
                    await fetchAndRenderData();
                } else {
                    fetchUpcomingEvents();
                }
            } else {
                // Si no hay sesión, redirigir a la página de login principal.
                window.location.href = 'seguimiento.php';
            }
        } catch (error) {
            // Si fetchData lanza 'Unauthorized', también redirigimos.
            if (error.message !== 'Unauthorized') {
                console.error('Session check error:', error);
                showView('login-view');
            }
        }
    }, 300); // Retraso de 300ms
}

function initializeNavigation(rol) {
    navigationStack = [];
    let initialState = {};

    if (rol === 'Pastor') {
        initialState = { level: 'pastor', title: 'Mayordomos' };
    } else if (rol === 'Mayordomo') {
        initialState = { level: 'mayordomo', title: `Mis Enlaces`, mayordomo_id: currentUser.id };
    } else if (rol.startsWith('Enlace')) {
        if (rol.includes('Alcance')) currentEtapa = 'alcance';
        else if (rol.includes('Acompañamiento')) currentEtapa = 'acompanamiento';
        else if (rol.includes('Formación')) currentEtapa = 'formacion';
        initialState = { level: 'enlace', title: `Mis Obreros`, enlace_id: currentUser.id };
        updateActiveFooterButton(`${currentEtapa.replace('ó', 'o')}-btn`); // Asegura que el botón de pie de página esté activo
    } else if (rol === 'Obrero') {
        initialState = { level: 'obrero', title: 'Mis Almas', obrero_id: currentUser.cedula };
    }
    
    // Asegura que la etapa actual siempre se guarde en el estado inicial
    initialState.etapa = currentEtapa;
    navigationStack.push(initialState);
    updateHeader();
}

async function fetchAndRenderData() {
    if (navigationStack.length === 0) return;

    const currentState = navigationStack[navigationStack.length - 1];
    personList.innerHTML = '<div class="loader"></div>';

    const etapaParam = `&etapa=${currentState.etapa}`;
        let url = `/app/api/tree/mayordomo.php?action=get_data&level=${currentState.level}${etapaParam}`;
    if (currentState.mayordomo_id) url += `&mayordomo_id=${currentState.mayordomo_id}`;
    if (currentState.enlace_id) url += `&enlace_id=${currentState.enlace_id}`;
    if (currentState.obrero_id) url += `&obrero_id=${currentState.obrero_id}`;
    if (currentState.territorio_id) url += `&territorio_id=${currentState.territorio_id}`;

    const cacheKey = url;
    try {
        const response = await fetch(url + `&_=${new Date().getTime()}`);
        const rawText = await response.text();

        try {
            const result = JSON.parse(rawText);
            if (result.success) {
                cachedData[cacheKey] = result;
                if (result.data && result.data.length > 0) {
                    renderList(result.data, currentState.level);
                } else {
                    // Data is empty, show debug info
                    const debugMessage = `DEBUG: La API funcionó pero no devolvió datos.\n\nURL Solicitada:\n${url}\n\nRespuesta del Servidor:\n${rawText}`;
                    alert(debugMessage);
                    personList.innerHTML = `<p>No se encontraron personas (ver alerta para detalles).</p>`;
                }
                updateHeader();
            } else {
                // API returned success: false
                const debugMessage = `DEBUG: La API devolvió un error.\n\nURL Solicitada:\n${url}\n\nRespuesta del Servidor:\n${rawText}`;
                alert(debugMessage);
                personList.innerHTML = `<p class="error-message">Error: ${result.message || 'No se pudieron cargar los datos.'}</p>`;
            }
        } catch (jsonError) {
            // JSON parsing failed
            const debugMessage = `DEBUG: La respuesta del servidor no es un JSON válido.\n\nURL Solicitada:\n${url}\n\nRespuesta del Servidor:\n${rawText}`;
            alert(debugMessage);
            personList.innerHTML = `<p class="error-message">Error: Respuesta inválida del servidor.</p>`;
        }
    } catch (error) {
        // Network error
        const debugMessage = `DEBUG: Error de conexión de red.\n\nURL Solicitada:\n${url}\n\nError:\n${error.message}`;
        alert(debugMessage);
        personList.innerHTML = `<p class="error-message">Error de conexión. ${error.message}</p>`;
    }
}

function renderList(data, level) {
    personList.innerHTML = '';
    if (!data || data.length === 0) {
        personList.innerHTML = '<p>No se encontraron personas.</p>';
        return;
    }

    // Ordenar Almas por color: Rojo > Amarillo > Verde > Azul
    if (level === 'obrero') {
        const colorPriority = {
            'blue': 1,
            'red': 2,
            'yellow': 3,
            'green': 4
        };
        data.sort((a, b) => (colorPriority[a.dot_color] || 99) - (colorPriority[b.dot_color] || 99));
    }

    data.forEach(item => {
        const card = document.createElement('div');
        card.className = 'person-card';
        card.dataset.item = JSON.stringify(item);

        const iniciales = getInitials(item.nombre);
        const color = getColorForName(item.nombre);
        const chevron = level !== 'obrero' ? '<div class="chevron-right">&rsaquo;</div>' : '';

        let pointsSummaryHtml = '';
        let totalPointsHtml = '';
        if (level !== 'obrero' && item.counts) {
            pointsSummaryHtml = `<div class="points-summary-dots" style="display: flex; align-items: center; gap: 5px;">
                ${item.counts.blue > 0 ? `<span class="dot-group"><span class="dot dot-blue"></span> ${item.counts.blue}</span>` : ''}
                ${item.counts.green > 0 ? `<span class="dot-group"><span class="dot dot-green"></span> ${item.counts.green}</span>` : ''}
                ${item.counts.yellow > 0 ? `<span class="dot-group"><span class="dot dot-yellow"></span> ${item.counts.yellow}</span>` : ''}
                ${item.counts.red > 0 ? `<span class="dot-group"><span class="dot dot-red"></span> ${item.counts.red}</span>` : ''}
            </div>`;
            totalPointsHtml = `<div class="points-container"><div class="total-points-circle">${item.counts.total}</div></div>`;
        }

        let dotClass = '';
        if (level === 'obrero') {
            dotClass = item.dot_color ? `dot-${item.dot_color}` : '';
        }
        const dotHtml = (level === 'obrero' && dotClass) ? `<span class="dot ${dotClass}"></span>` : '';
        const statusHtml = item.subtext ? `<div class="status">${item.subtext}</div>` : '';

        let cardContent = '';
        if (level === 'obrero') {
            card.classList.add('alma-card'); // <-- ¡ESTA ES LA CORRECCIÓN!
            const nombreCompleto = `${item.Nombre || ''} ${item.Apellido || ''}`.trim();
            const isAlma = true; // Asumimos que en el nivel 'obrero', siempre son almas.
            const emergencia = item.emergencia_911 === 1 || item.emergencia_911 === '1';
            const inicialesAlma = getInitials(nombreCompleto);
            const colorAlma = getColorForName(nombreCompleto);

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

            let avatarContent = inicialesAlma;
            let avatarColor = colorAlma;
            if (emergencia) {
                avatarContent = '911';
                avatarColor = '#dc3545';
            }

            const waIcon = item.whatsapp == 1 ? ' <i class="fab fa-whatsapp" style="color: #25D366; font-size: 1.2em; margin-left: 4px;" title="Tiene Whatsapp"></i>' : '';
            const propioIcon = item.propio == 1 ? ' <i class="fas fa-user-check" style="color: #007bff; font-size: 1.1em; margin-left: 4px;" title="Es Propio"></i>' : '';

            cardContent = `<div class="avatar ${emergencia ? 'avatar-emergency-911' : ''}" style="background-color: ${avatarColor}; color: #ffffff;">${avatarContent}</div>
                <div class="card-info">
                    <div><div class="name">${isAlma ?
                        `<span>${smartFirstName}</span>` +
                        `<span>${smartLastName}${dotHtml}</span>` :
                        `${smartFirstName} ${smartLastName}`
                    }</div>${statusHtml}</div>
                    <div class="age-range">${(item.rango_edad || '').replace('(', '<br>(')}</div>
                </div>`;
        } else {
            const hasEmergencyCount = item.counts && item.counts.total_911 > 0;

            let avatarContent = iniciales;
            let avatarColor = color;
            if (hasEmergencyCount) {
                avatarContent = '911';
                avatarColor = '#dc3545';
            }

            cardContent = `<div class="avatar ${hasEmergencyCount ? 'avatar-emergency-911' : ''}" style="background-color: ${avatarColor}; color: #ffffff;">${avatarContent}</div>
                <div class="card-info">
                    <div><div class="name">${item.nombre}</div><div class="subtext">
                        ${level === 'mayordomo' ? // Si es un mayordomo viendo enlaces
                            (item.subtext || '') : // Mostrar el rol del enlace (ej. "Enlace Alcance")
                            (item.nombre_territorio ? // Si no, mostrar el territorio si está disponible
                                `${item.nombre_territorio}` : // Ya no se muestra ubicacion_territorio
                                (item.subtext || ''))}
                    </div>
                    ${pointsSummaryHtml}</div>
                    ${totalPointsHtml}
                </div>${chevron}`;
        }
        card.innerHTML = cardContent;
        personList.appendChild(card);
    });
}

function addPersonListClickListener() {
    personList.addEventListener('click', async (event) => {
        const card = event.target.closest('.person-card');
        if (!card || !card.dataset.item) return;

        const itemData = JSON.parse(card.dataset.item);
        const currentState = navigationStack[navigationStack.length - 1];

        if (currentState.level === 'obrero') {
            showDetailModal(itemData);
        } else {
            let nextState = {};
            if (currentState.level === 'pastor') { // Clic en Mayordomo
                nextState = { level: 'mayordomo', title: `Enlaces de ${itemData.nombre}`, mayordomo_id: itemData.id, etapa: currentEtapa, territorio_id: itemData.id_territorio };
            } else if (currentState.level === 'mayordomo') { // Clic en un Enlace (de la lista de 3)
                nextState = { level: 'enlace', title: `Obreros de ${itemData.nombre}`, enlace_id: itemData.id, mayordomo_id: currentState.mayordomo_id, etapa: currentEtapa, territorio_id: currentState.territorio_id }; // Asegura que la etapa se propague
            } else if (currentState.level === 'enlace') { // Clic en Obrero
                nextState = { level: 'obrero', title: `Almas de ${itemData.nombre}`, obrero_id: itemData.id, enlace_id: currentState.enlace_id, mayordomo_id: currentState.mayordomo_id, etapa: currentEtapa, territorio_id: currentState.territorio_id }; // Añade la etapa al estado del obrero
            }

            if (Object.keys(nextState).length > 0) {
                navigationStack.push(nextState);
                if (typeof updateHeader === 'function') updateHeader(false); // Fase 1: Título instantáneo
                await fetchAndRenderData();
            }
        }
    });
}

function addBackNavBtnListener() {
    backNavBtn.addEventListener('click', async (e) => {
        e.preventDefault();
        if (navigationStack.length > 1) {
            navigationStack.pop();
            const newCurrentState = navigationStack[navigationStack.length - 1];
            // Al volver a la vista de mayordomo, la etapa vuelve a ser la del footer
            if (newCurrentState.level === 'mayordomo') {
                const activeFooter = document.querySelector('.footer-btn.active').id;
                currentEtapa = activeFooter.replace('-btn', '');
            }
            if (typeof updateHeader === 'function') updateHeader(false); // Fase 1: Título instantáneo
            await fetchAndRenderData();
        }
    });
}

// ----------------------------------------------------------------------
// --- (NUEVO) FUNCIÓN updateHeader MODIFICADA --------------------------
// ----------------------------------------------------------------------
function updateHeader(showCount = true) {
    const viewSwitch = document.getElementById('view-switch');
    const currentState = navigationStack.length > 0 ? navigationStack[navigationStack.length - 1] : null;

    if (!listTitle || !viewSwitch) return;

    // 1. Visibilidad por defecto
    viewSwitch.style.display = 'none';
    listTitle.style.display = 'block';
    backNavBtn.style.display = (navigationStack.length > 1) ? 'block' : 'none';

    // 2. Lógica del Switch (Solo Pastor en nivel inicial)
    if (currentUser && currentUser.rol === 'Pastor' && navigationStack.length <= 1) {
        viewSwitch.style.display = 'flex';
        listTitle.style.display = 'none'; // Ocultar título para mostrar switch
    }
    
    // 3. Lógica del Título
    if (listTitle.style.display === 'block' && currentState) {
        const titleParts = (currentState.title || '').split('::');
        
        let count = 0;
        if (showCount) {
            const etapaParam = `&etapa=${currentState.etapa}`;
            let url = `/app/api/get_mayordomos_tree.php?action=get_data&level=${currentState.level}${etapaParam}`;
            if (currentState.mayordomo_id) url += `&mayordomo_id=${currentState.mayordomo_id}`;
            if (currentState.enlace_id) url += `&enlace_id=${currentState.enlace_id}`;
            if (currentState.obrero_id) url += `&obrero_id=${currentState.obrero_id}`;

            const cachedResult = cachedData[url] || { data: [] };
            count = cachedResult.data ? cachedResult.data.length : 0;
        }

        const countText = showCount ? ` (${count})` : '';
        
        // Usar formato inconsistente con seguimiento para mantener estética vieja de mayo
        if (titleParts.length > 1) {
             listTitle.innerHTML = `${titleParts[0]}<br><span style="font-size: 0.8em; color: rgba(63,63,63,1); font-weight: 600;">${titleParts[1]}${countText}</span>`;
        } else {
             // Fallback a "Tienes X ..." si es el formato antiguo o nombre simple
             if (currentState.title.includes('Mis') || currentState.title.includes('Enlaces')) {
                  const plural = count !== 1 ? 's' : '';
                  let titlePrefix = "";
                  if (currentState.level === 'pastor') titlePrefix = 'Mayordomo';
                  else if (currentState.level === 'mayordomo') titlePrefix = 'Enlace';
                  else if (currentState.level === 'enlace') titlePrefix = 'Obrero';
                  else if (currentState.level === 'obrero') titlePrefix = 'Alma';
                  listTitle.textContent = showCount ? `Tienes ${count} ${titlePrefix}${plural}` : titlePrefix;
             } else {
                  listTitle.textContent = `${currentState.title}${countText}`;
             }
        }
    }
}

async function fetchStatuses() {
    try {
        const result = await fetchData(`/app/api/metadata/statuses.php?_=${new Date().getTime()}`);
        if (result.status === 'success') allStatuses = result.data;
    } catch (error) {
        console.error('Error de conexión al obtener estatus:', error);
    }
}

async function fetchAgeRanges() {
    try {
        const result = await fetchData(`/app/api/metadata/ages.php?_=${new Date().getTime()}`);
        if (result.success && Array.isArray(result.data)) {
            allAgeRanges = result.data;
        } else {
            console.error("API de rangos de edad falló.");
        }
    } catch (error) {
        console.error('Error fatal al obtener rangos de edad:', error);
    }
    populateAgeRangeSelect(allAgeRanges);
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

function handleFooterClick(etapa, buttonId) {
    if (etapa === 'calendario') {
        showView('calendario-view');
        fetchUpcomingEvents();
    } else {
        showView('data-view');
        if (etapa !== currentEtapa || navigationStack.length > 1) {
            currentEtapa = etapa;
            cachedData = {};
            // (MODIFICADO) Si el rol es Pastor, re-inicializa desde 'pastor'
            // Si es Mayordomo, re-inicializa desde 'mayordomo'
            if (currentUser.rol === 'Pastor') {
                 initializeNavigation('Pastor');
            } else {
                 initializeNavigation(currentUser.rol);
            }
            fetchAndRenderData();
        }
    }
    updateActiveFooterButton(buttonId);
}

function addFooterButtonListeners() {
    document.getElementById('alcance-btn').addEventListener('click', () => handleFooterClick('alcance', 'alcance-btn'));
    document.getElementById('acompanamiento-btn').addEventListener('click', () => handleFooterClick('acompanamiento', 'acompanamiento-btn'));
    document.getElementById('formacion-btn').addEventListener('click', () => handleFooterClick('formacion', 'formacion-btn'));
    document.getElementById('calendario-btn').addEventListener('click', () => handleFooterClick('calendario', 'calendario-btn'));
}

function updateActiveFooterButton(buttonId) {
    document.querySelectorAll('.footer-btn').forEach(btn => btn.classList.remove('active'));
    const buttonToActivate = document.getElementById(buttonId);
    if (buttonToActivate) {
        buttonToActivate.classList.add('active');
        if (buttonId !== 'calendario-btn') {
            localStorage.setItem('lastActiveFooterButton', buttonId);
        }
    }
}

// --- LÓGICA DE MODALES ---
const detailModal = document.getElementById('detail-modal');
const modalCloseBtn = detailModal ? detailModal.querySelector('.modal-close-btn') : null;
const saveSeguimientoBtn = document.getElementById('save-seguimiento-btn');
const seguimientoSection = document.getElementById('seguimiento-section'); // (Añadido)

function addDetailModalListeners() {
    if (modalCloseBtn) modalCloseBtn.addEventListener('click', closeDetailModal);
    if (saveSeguimientoBtn) {
        // Usamos .onclick para asegurarnos de que solo hay un listener
        saveSeguimientoBtn.onclick = () => {
            saveSeguimiento();
        };
    }
}

// (MODIFICADO) Código de showDetailModal Rellenado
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
        newModalAvatar.style.cursor = 'default';
        newModalAvatar.onclick = null;
    }

    const editLink = document.getElementById('edit-alma-link');
    const newEditLink = editLink.cloneNode(true);
    editLink.parentNode.replaceChild(newEditLink, editLink); 

    newEditLink.addEventListener('click', (e) => {
        e.preventDefault();
        openEditModal(person); 
    });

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
    const personalLink = document.getElementById('personal-link');
    
    // Lógica para mostrar/ocultar el icono de la bitácora y la sección de seguimiento (Idéntica a seguimiento.js)
    const notesLink = document.getElementById('notes-link');
    const isPersonalObreroView = navigationStack.length > 0 && navigationStack[0].level === 'obrero';
    const isPastor = currentUser.rol === 'Pastor' || currentUser.rol === 'Pastora' || currentUser.rol === 'Admin';

    if (notesLink) {
        if (isPersonalObreroView || isPastor) {
            notesLink.style.display = 'block';
        } else {
            notesLink.style.display = 'none';
        }
    }

    if (seguimientoSection) {
        if (isPersonalObreroView || isPastor) {
            seguimientoSection.style.display = 'block';
        } else {
            seguimientoSection.style.display = 'none';
        }
    }

    if (cleanPhone) {
        let formattedWhatsappNumber = cleanPhone.replace(/^0+/, '');
        if (formattedWhatsappNumber.length === 10) {
            formattedWhatsappNumber = '58' + formattedWhatsappNumber;
        }
        callLink.href = `tel:${cleanPhone}`;
        whatsappLink.href = `https://wa.me/${formattedWhatsappNumber}`;
        
        callLink.style.display = 'block';
        personalLink.style.display = 'block';
        whatsappLink.style.display = 'block';
        // Reemplazamos la llamada a handleContactClick por la nueva lógica de confirmación
        callLink.onclick = (e) => { e.preventDefault(); handleDigitalContactClick(person, 'call'); };
        whatsappLink.onclick = (e) => { e.preventDefault(); handleDigitalContactClick(person, 'whatsapp'); };
        personalLink.onclick = (e) => { e.preventDefault(); handlePersonalContactClick(person); };

    } else {
        callLink.style.display = 'none';
        whatsappLink.style.display = 'none';
        personalLink.style.display = 'block';
        personalLink.onclick = (e) => { e.preventDefault(); handlePersonalContactClick(person); };
    }

    document.getElementById('modal-last-contact').textContent = person.fecha_ultimo_contacto_real ? formatDateToDDMMYY(person.fecha_ultimo_contacto_real) : 'Por contactar';
    
    const statusContainer = document.getElementById('modal-status-container');
    statusContainer.innerHTML = '';
    const statusSelect = document.createElement('select');
    statusSelect.className = 'status-select';
    
    const statuses = allStatuses[currentEtapa];
    
    if (statuses) {
        let filteredStatuses = statuses;
        if (currentEtapa === 'acompanamiento') {
            filteredStatuses = statuses.filter(status => status.toLowerCase() !== 'desistió');
        } else if (currentEtapa === 'alcance') {
            filteredStatuses = statuses.filter(status => status.toLowerCase() !== 'no alcanzado');
        }

        filteredStatuses.forEach(status => {
            const option = document.createElement('option');
            option.value = status;
            option.textContent = status;
            if (status === person.Estatus) { 
                option.selected = true;
            }
            statusSelect.appendChild(option);
        });
    }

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

    [alcanceFields, alcanceFields2, acompanamientoFields, acompanamientoFields2, formacionFields, formacionFields2].forEach(el => el.style.display = 'none');
    statusContainerElement.style.display = 'none';
    dateContainerElement.style.display = 'none';

    if (currentEtapa === 'formacion') {
        formacionFields.style.display = 'flex';
        formacionFields2.style.display = 'flex';
        document.getElementById('modal-fecha-ingreso-formacion').textContent = person.fecha_ingreso_formacion ? formatDateToDDMMYY(person.fecha_ingreso_formacion) : 'No definida';
        document.getElementById('modal-via-llegada-formacion').textContent = person.via_llegada_formacion || 'No definida';
        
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

    const necesidadContainer = document.getElementById('modal-necesidad-container');
    if (currentEtapa === 'alcance' && person.necesidad_inmediata) {
        document.getElementById('modal-necesidad').textContent = person.necesidad_inmediata;
        necesidadContainer.style.display = 'flex';
    } else {
        necesidadContainer.style.display = 'none';
    }

    document.getElementById('seguimiento-alma-id').value = person.alma_id;
    // document.getElementById('activity-status-checkboxes').style.display = 'flex'; // Esto ya no existe
    document.getElementById('modal-observaciones-input').value = person.observaciones || person.Observaciones || '';
    
    sessionStorage.setItem('previousView', currentActiveView);
    detailModal.classList.add('show');
}


function closeDetailModal() {
    detailModal.classList.remove('show');
}

// (MODIFICADO) Código de saveSeguimiento Rellenado
async function saveSeguimiento(almaIdFromConfirmation = null, newStatusFromConfirmation = null) {
    const almaId = almaIdFromConfirmation || document.getElementById('seguimiento-alma-id').value;    

    // Guardar la posición del scroll antes de la actualización
    const scrollPosition = window.scrollY;
    const observaciones = document.getElementById('modal-observaciones-input').value;

    let bodyData = `alma_id=${almaId}&observaciones=${encodeURIComponent(observaciones)}&type=${currentEtapa}`;

    if (newStatusFromConfirmation) {
        bodyData += `&new_estatus=${encodeURIComponent(newStatusFromConfirmation)}`;
    }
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

            cachedData = {}; 
            await fetchAndRenderData();

            // Restaurar la posición del scroll después de renderizar
            window.scrollTo(0, scrollPosition);

            closeDetailModal(); // ¡CORRECCIÓN! Cerrar la modal DESPUÉS de recargar y restaurar el scroll.

        } else {
            showToast('Error al guardar: ' + (response.message || 'Desconocido'), 'error');
        }
}

// (MODIFICADO) Código de StatusConfirm Rellenado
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
        confirmYesBtn.onclick = async () => { // Usar .onclick para sobreescribir
            statusConfirmModal.classList.remove('show');
            if (currentPersonIdForStatusChange && newStatusForConfirmation) {
                await saveSeguimiento(currentPersonIdForStatusChange, newStatusForConfirmation); // Esta función ya cierra la modal al final
            }
        };
    }

    if (confirmNoBtn) {
        confirmNoBtn.onclick = () => { // Usar .onclick para sobreescribir
            statusConfirmModal.classList.remove('show');
            if (statusSelectElement && oldStatusForConfirmation) {
                statusSelectElement.value = oldStatusForConfirmation;
            }
        };
    }
}

// (MODIFICADO) Código de EmergencyConfirm Rellenado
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
                // (OJO) Asegúrate que esta API (fin_911.php) funciona para mayordomos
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

// (MODIFICADO) Código de handleContactClick Rellenado
async function handleContactClick(person, contactType) {
    // Guardar la posición del scroll antes de la actualización
    const scrollPosition = window.scrollY;

    const almaId = person.alma_id;
    const currentStatus = person.Estatus; 
    let statusUpdated = false;
    let newStatus = null;
    let typeForAPI = currentEtapa; // Usar la etapa actual por defecto
    
    if (currentEtapa === 'alcance' && (currentStatus === 'Por Contactar' || currentStatus === 'Contactandolo')) {
        newStatus = 'Contactándolo'; 
        typeForAPI = 'alcance'; // Asegurar que el tipo es 'alcance' para esta lógica específica
    } else if (currentEtapa === 'formacion' || currentEtapa === 'acompanamiento') {
        // Si está en formación y no tiene estatus o es 'Sin Estatus', lo cambia a 'Contactado'
        if (!currentStatus || currentStatus === 'Sin Estatus' || currentStatus === 'Formación') {
            newStatus = 'Contactado';
        }
    }

    if (newStatus && newStatus !== currentStatus) {
        try {
            const response = await fetchData('/app/api/almas/process.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: `alma_id=${almaId}&new_estatus=${newStatus}&type=${typeForAPI}&observaciones=`
            });
            if (response.success) {
                showToast('Estatus actualizado a "Contactándolo"', 'success');
                statusUpdated = true;
                person.Estatus = newStatus; // Actualizar el objeto local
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
            showToast(statusUpdated ? 'Estatus y fecha actualizados' : 'Fecha de contacto actualizada', 'success');
            person.fecha_ultimo_contacto_real = formattedDate; // Actualizar el objeto local
            if (statusUpdated) person.Estatus = newStatus;
            if (statusUpdated) person.fecha_estatus = formattedDate;

            document.getElementById('modal-last-contact').textContent = formatDateToDDMMYY(formattedDate);
            if (statusUpdated) {
                person.fecha_estatus = formattedDate;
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
            showToast('Error al actualizar fecha: ' + (response.message || 'Desconocido'), 'error');
        }
    } catch (error) {
        showToast('Error de conexión al actualizar la fecha.', 'error');
    }

    // Finalmente, abrir la app externa si corresponde
    if (contactType === 'Llamada') {
        window.location.href = document.getElementById('call-link').href;
    } else if (contactType === 'Mensaje') {
        window.open(document.getElementById('whatsapp-link').href, '_blank');
    }
}

async function handleDigitalContactClick(person, contactType) {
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

// (NUEVO) Función para manejar el clic en el botón de contacto personal
function handlePersonalContactClick(person) {
    const modal = document.getElementById('personal-contact-modal');
    const questionEl = document.getElementById('personal-confirm-question');
    const yesBtn = document.getElementById('personal-confirm-yes-btn');
    const noBtn = document.getElementById('personal-confirm-no-btn');

    // Guardar la posición del scroll antes de la actualización
    const scrollPosition = window.scrollY;

    questionEl.textContent = `¿Confirmas que tuviste un contacto personal con ${person.Nombre}?`;

    const handleYes = async () => {
        modal.classList.remove('show');
        
        const today = new Date();
        const formattedDate = `${today.getUTCFullYear()}-${String(today.getUTCMonth() + 1).padStart(2, '0')}-${String(today.getUTCDate()).padStart(2, '0')}`;

        try {
                const response = await fetchData('/app/api/almas/contact.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: `alma_id=${person.alma_id}&fecha_ultimo_contacto=${formattedDate}&tipo_ultimo_contacto=Personal&type=${currentEtapa}`
            });

            if (response.success) {
                showToast('Fecha de contacto actualizada', 'success');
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
    if (editPersonModal) editPersonModal.classList.remove('show');
}

function addEditModalListeners() {
    if (closeEditModalBtn) closeEditModalBtn.addEventListener('click', closeEditModal);
    if (editPersonForm) editPersonForm.addEventListener('submit', handleEditFormSubmit);
}

async function handleEditFormSubmit(event) {
    event.preventDefault();
    // ¡CORRECCIÓN! Guardar la posición del scroll antes de hacer nada.
    const scrollPosition = window.scrollY;

    const data = {
        alma_id: document.getElementById('edit-alma-id').value,
        nombre: document.getElementById('edit-nombre').value,
        apellido: document.getElementById('edit-apellido').value,
        cedula: document.getElementById('edit-cedula').value,
        fecha_nacimiento: document.getElementById('edit-fecha-nacimiento').value,
        telefono: document.getElementById('edit-telefono').value,
        sexo: document.getElementById('edit-sexo').value,
        rango_edad: document.getElementById('edit-rango-edad').value
    };

    try {
        // (OJO) API
        const response = await fetchData('/app/api/almas/update.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(data)
        });
        if (response.success) {
            showToast('Datos personales actualizados', 'success');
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
        showToast('Error de conexión al guardar.', 'error');
    }
}

// (MODIFICADO) Código de Calendario Rellenado
const upcomingEventsList = document.getElementById('upcoming-events-list');
async function fetchUpcomingEvents() {
    upcomingEventsList.innerHTML = '<p class="loading-message">Cargando fechas...</p>';
    try {
        // (OJO) API
        const events = await fetchData(`/app/api/modules/events.php?_=${new Date().getTime()}`);
        const now = new Date();
        const futureEvents = events.filter(event => {
            const eventDate = new Date(event.date.replace(' ', 'T'));
            return eventDate >= now;
        });
        renderUpcomingEvents(futureEvents);
    } catch (error) {
        upcomingEventsList.innerHTML = '<p class="error-message">Por ahora no hay fechas.</p>';
        console.error('Error fetching events:', error);
    }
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

function addLogoutButtonListeners() {
    document.getElementById('logout-btn').addEventListener('click', () => window.location.href = '/app/api/logout.php');
    document.getElementById('calendar-logout-btn').addEventListener('click', () => window.location.href = '/app/api/logout.php');
}

// ----------------------------------------------------------------------
// --- (NUEVO) FUNCIÓN PARA EL SWITCH DEL PASTOR ------------------------
// ----------------------------------------------------------------------
function addViewSwitchListeners() {
    const coordinadoresBtn = document.getElementById('coordinadores-view-btn');
    if (coordinadoresBtn) {
        coordinadoresBtn.addEventListener('click', () => {
            // Redirige de vuelta a la página de coordinadores (seguimiento.php)
            window.location.href = 'seguimiento.php';
            return false; 
        });
    }
}

// (MODIFICADO) DOMContentLoaded
document.addEventListener('DOMContentLoaded', () => {
    if (loginForm) loginForm.addEventListener('submit', handleLogin);
    addPersonListClickListener();
    addBackNavBtnListener();
    addFooterButtonListeners();
    addDetailModalListeners();
    addStatusConfirmListeners();
    addEmergencyConfirmListeners();
    addEditModalListeners();
    addLogoutButtonListeners();
    addViewSwitchListeners(); // <-- (NUEVO) Añadido el listener del switch
    checkSession();
});

if ('serviceWorker' in navigator) {
    window.addEventListener('load', () => {
        navigator.serviceWorker.register('/service-worker.js')
            .then(reg => console.log('Service Worker registrado.', reg))
            .catch(err => console.log('Error registro Service Worker:', err));
    });
}