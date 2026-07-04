// --- GLOBAL VARIABLES ---
let currentDragItem = null;
let isEditingUser = false;
let isEditingObrero = false;
window.allTerritories = []; // Store territories globally

function showToast(message, type = 'info') {
    let container = document.getElementById('toast-container');
    if (!container) {
        container = document.createElement('div');
        container.id = 'toast-container';
        container.className = 'toast-container';
        document.body.appendChild(container);
    }
    const toast = document.createElement('div');
    toast.className = `toast ${type}`;
    toast.textContent = message;
    container.appendChild(toast);
    setTimeout(() => toast.classList.add('show'), 10);
    setTimeout(() => { toast.classList.remove('show'); toast.addEventListener('transitionend', () => toast.remove()); }, 3000);
}

// --- FILTER LOGIC ---
window.filterTable = function (input) {
    const table = input.closest('table');
    const tbody = table.querySelector('tbody');
    const rows = tbody.querySelectorAll('tr');
    const filterInputs = table.querySelectorAll('.filter-row input');

    rows.forEach(row => {
        let show = true;
        filterInputs.forEach((inp) => {
            if (!show) return;
            const th = inp.closest('th');
            const index = Array.from(th.parentNode.children).indexOf(th);
            const term = inp.value.toLowerCase();
            if (term) {
                const cell = row.children[index];
                if (cell) {
                    // Use data-value if present (clean value), otherwise textContent
                    let text = cell.getAttribute('data-value');
                    if (text === null) text = cell.textContent;
                    text = text.toLowerCase();

                    // Exact match for dropdown hidden inputs (check parent class), partial for text inputs
                    if (inp.type === 'hidden' && inp.parentElement.classList.contains('header-filter-dropdown')) {
                        if (text !== term) show = false;
                    } else {
                        if (!text.includes(term)) show = false;
                    }
                }
            }
        });
        row.style.display = show ? '' : 'none';
    });
};

document.getElementById('toggleFilterBtn').addEventListener('click', function () {
    this.classList.toggle('active');
    const isActive = this.classList.contains('active');
    document.querySelectorAll('.filter-row').forEach(row => {
        if (isActive) row.classList.add('visible');
        else row.classList.remove('visible');
    });
});

// --- TABS ---
function switchTab(tabId) {
    document.querySelectorAll('.tab').forEach(t => t.classList.remove('active'));
    document.querySelectorAll('.tab-content').forEach(c => c.classList.remove('active'));

    document.querySelector(`.tab[data-tab="${tabId}"]`).classList.add('active');
    document.getElementById(`tab-${tabId}`).classList.add('active');

    localStorage.setItem('gestion_active_tab', tabId);

    // Update Header Button
    const btn = document.getElementById('header-add-btn');
    if (tabId === 'obreros') {
        btn.style.display = 'block';
        btn.innerText = '+Obrero';
        btn.onclick = () => openCreateObreroModal();
        document.getElementById('obreros-header-actions').style.display = 'inline-flex';
    } else {
        document.getElementById('obreros-header-actions').style.display = 'none';
        if (tabId === 'territorios') {
            btn.style.display = 'block';
            btn.innerText = '+Territorio';
            btn.onclick = () => openTerritoryModal();
        } else if (tabId === 'pastores') {
            btn.style.display = 'block';
            btn.innerText = '+Pastor';
            btn.onclick = () => openPastorModal();
        } else if (tabId === 'coordinaciones') {
            btn.style.display = 'block';
            btn.innerText = '+Coordinador';
            btn.onclick = () => openCoordinatorModal();
        } else if (tabId === 'usuarios') {
            btn.style.display = 'block';
            btn.innerText = '+Usuario';
            btn.onclick = () => openUserModal('', '', 'Usuario'); // Generic user creation
        } else if (tabId === 'enlaces') {
            btn.style.display = 'block';
            btn.innerText = '+ Enlace';
            btn.onclick = () => openUserModal('', '', 'Enlace');
        } else {
            btn.style.display = 'none';
        }
    }

    if (tabId === 'territorios') loadTerritories();
    if (tabId === 'enlaces') loadEnlaces();
    if (tabId === 'pastores') loadPastores();
    if (tabId === 'obreros') loadObreros();
    if (tabId === 'coordinaciones') loadCoordinators();
    if (tabId === 'usuarios') loadUsers();
}

// --- API CALLS ---
async function api(action, params = {}, method = 'GET') {
    let url = `gestion.php?ajax_action=${action}`;
    let options = { method };

    if (method === 'GET') {
        const qs = new URLSearchParams(params).toString();
        // Add timestamp to prevent caching
        url += `&${qs}&_=${new Date().getTime()}`;
    } else {
        const formData = new FormData();
        for (const key in params) {
            if (Array.isArray(params[key])) {
                params[key].forEach(value => formData.append(key, value));
            } else {
                formData.append(key, params[key]);
            }
        }
        options.body = formData;
    }

    try {
        const res = await fetch(url, options);
        if (res.status === 401) {
            showToast('Sesión expirada. Redirigiendo al inicio de sesión...', 'error');
            setTimeout(() => {
                window.location.href = '/login.php';
            }, 2000);
            return { status: 'error', message: 'Sesión expirada.' };
        }
        const text = await res.text();
        return JSON.parse(text);
    } catch (e) {
        console.error("API Error (Respuesta no válida):", e);
        // Retornar un objeto de error seguro para evitar crashes
        return { status: 'error', message: 'Error de comunicación con el servidor.' };
    }
}

function updateAllTerritoryFilters() {
    if (!window.allTerritories) return;
    const territories = window.allTerritories.map(t => t.territorio).sort((a, b) => a.localeCompare(b));

    const selects = [
        document.getElementById('dropdown-terr-territorios'),
        document.getElementById('dropdown-terr-obreros'),
        document.getElementById('dropdown-terr-usuarios'),
        ...document.querySelectorAll('.dropdown-terr-enlaces')
    ];

    selects.forEach(dropdown => {
        if (!dropdown) return;
        const optionsContainer = dropdown.querySelector('.header-filter-options');
        const hiddenInput = dropdown.querySelector('input[type="hidden"]');

        let html = '<div class="header-filter-option" data-value="">Todos</div>';
        territories.forEach(t => {
            html += `<div class="header-filter-option" data-value="${t}">${t}</div>`;
        });
        optionsContainer.innerHTML = html;
        // Mantener valor seleccionado si existe y es válido, si no resetear visualmente
    });
}

// --- TERRITORIES ---
async function loadTerritories() {
    const res = await api('get_territories');
    if (res.status !== 'success' || !res.data) return console.error(res.message);

    document.getElementById('badge-territorios').innerText = res.data.length;
    window.allTerritories = res.data; // Store for dropdowns

    const tbody = document.getElementById('territories-list');
    tbody.innerHTML = '';
    res.data.forEach(t => {
        const tr = document.createElement('tr');
        const infoIcon = t.ubicacion ? `<span class="info-tooltip-trigger" data-tooltip="${t.ubicacion}">ⓘ</span>` : '';
        tr.innerHTML = `
            <td style="text-align: left;" data-value="${t.territorio}">${t.territorio}${infoIcon}</td>
            <td style="text-align: left;">${t.mayordomo_nombre || '<span style="color:#ccc">Sin Asignar</span>'}</td>
            <td>${t.enlace_alcance_nombre || '-'}</td>
            <td>${t.enlace_acompanamiento_nombre || '-'}</td>
            <td>${t.enlace_formacion_nombre || '-'}</td>
            <td class="actions">
                <button class="btn-small btn-info" onclick="event.stopPropagation(); openTerritoryObreros(${t.id_territorio}, '${t.territorio}', '${t.mayordomo_nombre || 'Sin Asignar'}')">OBREROS</button>
                <button class="btn-small btn-delete" onclick="event.stopPropagation(); deleteTerritory(${t.id_territorio})">BORRAR</button>
            </td>
        `;
        // Store data for edit
        tr.dataset.json = JSON.stringify(t);
        tr.onclick = () => openTerritoryModal(tr.dataset);
        tbody.appendChild(tr);
    });
    updateAllTerritoryFilters();
}
let currentStep = 1;

window.goToStep = function (step) {
    if (step > currentStep) {
        // Validate preceding step requirements
        if (currentStep === 1) {
            const nameVal = document.getElementById('terr-name').value.trim();
            if (!nameVal) {
                showToast('El nombre del territorio es obligatorio.', 'error');
                return;
            }
        }
    }
    
    currentStep = step;
    updateWizardUI();
};

window.nextStep = function () {
    if (currentStep < 6) {
        goToStep(currentStep + 1);
    }
};

window.prevStep = function () {
    if (currentStep > 1) {
        goToStep(currentStep - 1);
    }
};

function updateWizardUI() {
    // Show/Hide panels
    document.querySelectorAll('.wizard-panel').forEach(panel => {
        panel.classList.toggle('active', parseInt(panel.dataset.step) === currentStep);
    });

    // Update progress steps
    document.querySelectorAll('.wizard-step').forEach(stepDiv => {
        const stepNum = parseInt(stepDiv.dataset.step);
        stepDiv.classList.toggle('active', stepNum === currentStep);
        stepDiv.classList.toggle('completed', stepNum < currentStep);
    });

    // Update progress bar width
    const totalSteps = 6;
    const progressPercent = ((currentStep - 1) / (totalSteps - 1)) * 100;
    const progressEl = document.getElementById('wizard-progress');
    if (progressEl) progressEl.style.width = `${progressPercent}%`;

    // Navigation buttons visibility
    const btnPrev = document.getElementById('wizard-btn-prev');
    const btnNext = document.getElementById('wizard-btn-next');
    const btnSubmit = document.getElementById('wizard-btn-submit');
    
    if (btnPrev) btnPrev.style.display = currentStep === 1 ? 'none' : 'inline-block';
    if (btnNext) btnNext.style.display = currentStep === 6 ? 'none' : 'inline-block';
    if (btnSubmit) btnSubmit.style.display = currentStep === 6 ? 'inline-block' : 'none';

    // Summary rendering
    if (currentStep === 6) {
        document.getElementById('summary-name').innerText = document.getElementById('terr-name').value.trim() || '-';
        document.getElementById('summary-location').innerText = document.getElementById('terr-location').value.trim() || 'Sin Ubicación';
        
        const mayName = document.getElementById('search-mayordomo').value.trim();
        const summaryMay = document.getElementById('summary-mayordomo');
        summaryMay.innerText = mayName || 'Sin Asignar';
        summaryMay.classList.toggle('empty', !mayName);

        const alcName = document.getElementById('search-enlace-alc').value.trim();
        const summaryAlc = document.getElementById('summary-enlace-alc');
        summaryAlc.innerText = alcName || 'Sin Asignar';
        summaryAlc.classList.toggle('empty', !alcName);

        const acoName = document.getElementById('search-enlace-aco').value.trim();
        const summaryAco = document.getElementById('summary-enlace-aco');
        summaryAco.innerText = acoName || 'Sin Asignar';
        summaryAco.classList.toggle('empty', !acoName);

        const forName = document.getElementById('search-enlace-for').value.trim();
        const summaryFor = document.getElementById('summary-enlace-for');
        summaryFor.innerText = forName || 'Sin Asignar';
        summaryFor.classList.toggle('empty', !forName);
    }
}

function openTerritoryModal(data = null) {
    const form = document.getElementById('form-territory');
    form.reset();
    document.getElementById('territory-modal-title').innerText = data ? 'Editar Territorio' : 'Nuevo Territorio';

    if (data && data.json) {
        // If coming from dataset
        data = JSON.parse(data.json);
    }

    if (data && data.id_territorio) {
        document.getElementById('terr-id').value = data.id_territorio;
        document.getElementById('terr-name').value = data.territorio;
        document.getElementById('terr-location').value = data.ubicacion;

        // Pre-fill search inputs (visual only)
        document.getElementById('search-mayordomo').value = data.mayordomo_nombre || '';
        document.getElementById('val-mayordomo').value = data.mayordomo_id || '';

        document.getElementById('search-enlace-alc').value = data.enlace_alcance_nombre || '';
        document.getElementById('val-enlace-alc').value = data.enlace_alcance_cedula || '';
        if (data.enlace_alcance_id) document.getElementById('val-enlace-alc').dataset.userId = data.enlace_alcance_id;
        else delete document.getElementById('val-enlace-alc').dataset.userId;

        document.getElementById('search-enlace-aco').value = data.enlace_acompanamiento_nombre || '';
        document.getElementById('val-enlace-aco').value = data.enlace_acompanamiento_cedula || '';
        if (data.enlace_acompanamiento_id) document.getElementById('val-enlace-aco').dataset.userId = data.enlace_acompanamiento_id;
        else delete document.getElementById('val-enlace-aco').dataset.userId;

        document.getElementById('search-enlace-for').value = data.enlace_formacion_nombre || '';
        document.getElementById('val-enlace-for').value = data.enlace_formacion_cedula || '';
        if (data.enlace_formacion_id) document.getElementById('val-enlace-for').dataset.userId = data.enlace_formacion_id;
        else delete document.getElementById('val-enlace-for').dataset.userId;
    } else {
        document.getElementById('terr-id').value = '';
        // Clear hidden values
        ['val-mayordomo', 'val-enlace-alc', 'val-enlace-aco', 'val-enlace-for'].forEach(id => {
            const el = document.getElementById(id);
            if (el) {
                el.value = '';
                delete el.dataset.userId;
            }
        });
    }

    goToStep(1); // Start at Step 1
    openModal('modal-territory');
}

document.getElementById('form-territory').onsubmit = async (e) => {
    e.preventDefault();
    const formData = new FormData(e.target);
    const data = Object.fromEntries(formData.entries());

    data['enlace_alcance_id'] = document.getElementById('val-enlace-alc').dataset.userId || '';
    data['enlace_acompanamiento_id'] = document.getElementById('val-enlace-aco').dataset.userId || '';
    data['enlace_formacion_id'] = document.getElementById('val-enlace-for').dataset.userId || '';
    data['mayordomo_id'] = document.getElementById('val-mayordomo').value || '';

    const res = await api('save_territory', data, 'POST');
    if (res.status === 'success') {
        closeModal('modal-territory');
        loadTerritories();
        loadEnlaces();
        loadUsers();
        showToast('Territorio guardado correctamente.', 'success');
    } else {
        showToast(res.message, 'error');
    }
};
async function deleteTerritory(id) {
    showConfirm('¿Estás seguro de eliminar este territorio? Se desvincularán los usuarios.', async () => {
        const res = await api('delete_territory', { id }, 'POST');
        if (res.status === 'success') {
            loadTerritories();
            loadEnlaces();
            loadUsers();
            showToast('Territorio eliminado correctamente.', 'success');
        }
        else showToast(res.message, 'error');
    });
}


// --- ENLACES ---
async function loadEnlaces() {
    const res = await api('get_enlaces');
    if (res.status !== 'success') return console.error(res.message);

    let totalEnlaces = 0;
    const stages = [
        { key: 'alcance', badgeId: 'badge-enlace-alcance', contentId: 'enlaces-content-alcance' },
        { key: 'acompanamiento', badgeId: 'badge-enlace-acompanamiento', contentId: 'enlaces-content-acompanamiento' },
        { key: 'formacion', badgeId: 'badge-enlace-formacion', contentId: 'enlaces-content-formacion' }
    ];

    stages.forEach(s => {
        const container = document.getElementById(s.contentId);
        container.innerHTML = '';

        const list = (res.data && res.data[s.key]) ? res.data[s.key] : [];
        const count = list.length;
        totalEnlaces += count;

        // Update sub-badge
        const badge = document.getElementById(s.badgeId);
        if (badge) badge.innerText = count;

        if (list.length === 0) {
            container.innerHTML = '<p style="color:#999; padding:15px;">No hay enlaces en esta etapa.</p>';
        } else {
            const tableDiv = document.createElement('div');
            tableDiv.className = 'table-responsive-container';

            const table = document.createElement('table');
            table.className = 'user-list-table';
            const isFilterActive = document.getElementById('toggleFilterBtn').classList.contains('active');
            table.innerHTML = `<thead>
                <tr><th>Cédula</th><th>Nombre</th><th>Usuario</th><th>Territorio</th><th class="actions">Acciones</th></tr>
                <tr class="filter-row ${isFilterActive ? 'visible' : ''}">
                    <th><input type="text" onkeyup="filterTable(this)"></th>
                    <th><input type="text" onkeyup="filterTable(this)"></th>
                    <th><input type="text" onkeyup="filterTable(this)"></th>
                    <th>
                        <div class="header-filter-dropdown dropdown-terr-enlaces">
                            <div class="header-filter-trigger">Todos</div><div class="header-filter-options"></div><input type="hidden" value="">
                        </div>
                    </th>
                    <th></th>
                </tr>
            </thead><tbody></tbody>`;

            const tbody = table.querySelector('tbody');
            list.forEach(e => {
                const tr = document.createElement('tr');
                tr.innerHTML = `
                    <td>${e.cedula}</td>
                    <td style="text-align: left;">${e.nombre_completo}</td>
                    <td>${e.nombre_usuario || ''}</td>
                    <td data-value="${e.territorio || 'Sin territorio'}">${e.territorio || 'Sin territorio'}</td>
                    <td class="actions">
                        <button class="btn-small btn-delete" onclick="event.stopPropagation(); removeRole(${e.id}, 'Enlace')">QUITAR ROL</button>
                    </td>`;
                tr.onclick = () => openEnlaceManage(e);
                tbody.appendChild(tr);
            });

            tableDiv.appendChild(table);
            container.appendChild(tableDiv);
        }
    });
    document.getElementById('badge-enlaces').innerText = totalEnlaces;
    ensureTerritoriesLoaded().then(updateAllTerritoryFilters);
}

function switchEnlaceSubTab(stage) {
    document.querySelectorAll('#tab-enlaces .sub-tab').forEach(t => t.classList.remove('active'));
    const activeTab = document.querySelector(`#tab-enlaces .sub-tab[data-stage="${stage}"]`);
    if (activeTab) activeTab.classList.add('active');

    document.querySelectorAll('.enlace-sub-content').forEach(c => c.style.display = 'none');
    document.getElementById(`enlaces-content-${stage}`).style.display = 'block';

    localStorage.setItem('gestion_active_subtab_enlace', stage);
}

async function openEnlaceManage(enlace) {
    // Determine stage key from role
    let stage = 'alcance';
    if (enlace.rol.toLowerCase().includes('acompañamiento') || enlace.rol.toLowerCase().includes('acompanamiento')) stage = 'acompanamiento';
    if (enlace.rol.toLowerCase().includes('formación') || enlace.rol.toLowerCase().includes('formacion')) stage = 'formacion';

    document.getElementById('enlace-manage-title').innerText = `Gestionar Enlace`;
    document.getElementById('manage-enlace-id').value = enlace.id;
    document.getElementById('manage-enlace-stage').value = stage;

    // Populate Form
    document.getElementById('manage-enlace-search').value = enlace.nombre_completo;
    document.getElementById('manage-enlace-cedula').value = enlace.cedula;

    // Populate Roles
    const roleSelect = document.getElementById('manage-enlace-role-select');
    roleSelect.innerHTML = `
        <option value="Enlace Alcance">Enlace Alcance</option>
        <option value="Enlace Acompañamiento">Enlace Acompañamiento</option>
        <option value="Enlace Formación">Enlace Formación</option>
    `;
    roleSelect.value = enlace.rol;

    // Populate Territories
    const terrSelect = document.getElementById('manage-enlace-territory-select');
    terrSelect.innerHTML = '<option value="">Cargando...</option>';

    const terrRes = await api('get_territories');
    terrSelect.innerHTML = '<option value="">Seleccione Territorio...</option>';
    terrRes.data.forEach(t => {
        const option = document.createElement('option');
        option.value = t.id_territorio;
        option.innerText = t.territorio;
        if (enlace.id_territorio && t.id_territorio == enlace.id_territorio) {
            option.selected = true;
        }
        terrSelect.appendChild(option);
    });

    // Load Obreros
    const res = await api('get_obreros_for_enlace', { enlace_id: enlace.id, stage });

    renderDragList('list-assigned', res.assigned);
    renderDragList('list-unassigned', res.unassigned);

    openModal('modal-enlace-manage');
}

document.getElementById('form-manage-enlace-details').onsubmit = async (e) => {
    e.preventDefault();
    const user_id = document.getElementById('manage-enlace-id').value;
    const cedula = document.getElementById('manage-enlace-cedula').value;
    const rol = document.getElementById('manage-enlace-role-select').value;
    const territorio_id = document.getElementById('manage-enlace-territory-select').value;

    const data = {
        user_id,
        cedula,
        rol,
        territorio_id
    };

    try {
        if (cedula) {
            const resDetails = await api('get_obrero_details', { cedula });
            if (resDetails.status === 'success' && resDetails.info) {
                const currentTerrId = resDetails.info.territorio_id;
                const totalAlmas = resDetails.alcance.length + resDetails.acompanamiento.length + resDetails.formacion.length;
                const targetTerrId = territorio_id ? parseInt(territorio_id) : 18;
                
                if (targetTerrId != currentTerrId && totalAlmas > 0) {
                    territoryChangeOrigin = 'enlace';
                    currentUserTerritoryChangeData = {
                        user_id,
                        cedula,
                        rol,
                        territorio_id: targetTerrId
                    };
                    document.getElementById('mig-tab-btn-alcance').innerHTML = `Alcance (${resDetails.alcance.length})`;
                    document.getElementById('mig-tab-btn-acompanamiento').innerHTML = `Acompañamiento (${resDetails.acompanamiento.length})`;
                    document.getElementById('mig-tab-btn-formacion').innerHTML = `Formación (${resDetails.formacion.length})`;
                    renderMigrateAlmasList('mig-tab-alcance', resDetails.alcance);
                    renderMigrateAlmasList('mig-tab-acompanamiento', resDetails.acompanamiento);
                    renderMigrateAlmasList('mig-tab-formacion', resDetails.formacion);
                    switchMigrateTab('alcance');
                    openModal('modal-migrate-almas-on-territory-change');
                    return;
                }
            }
        }

        const res = await api('update_enlace_full', data, 'POST');
        if (res.status === 'success') {
            closeModal('modal-enlace-manage');
            showToast('Datos actualizados correctamente', 'success');
            loadEnlaces();
            loadTerritories();
            loadUsers();
            loadObreros();
        } else {
            showToast('Error: ' + res.message, 'error');
        }
    } catch (err) {
        showToast('Error al actualizar datos del enlace', 'error');
    }
};

function renderDragList(elementId, items) {
    const el = document.getElementById(elementId);
    el.innerHTML = '';
    items.forEach(item => {
        const div = document.createElement('div');
        div.className = 'draggable-item';
        div.dataset.cedula = item.cedula; // Store cedula for DOM retrieval
        div.draggable = true;
        div.ondragstart = (e) => drag(e, item.cedula);
        div.innerHTML = `<span>${item.nombre}</span>`;
        el.appendChild(div);
    });
}

function drag(ev, cedula) {
    currentDragItem = cedula;
}

function allowDrop(ev) {
    ev.preventDefault();
}

async function drop(ev, targetType) {
    ev.preventDefault();
    const cedula = currentDragItem;
    // Find the element in either list
    const item = document.querySelector(`.draggable-item[data-cedula="${cedula}"]`);
    if (!item) return;

    const targetListId = targetType === 'assigned' ? 'list-assigned' : 'list-unassigned';
    document.getElementById(targetListId).appendChild(item);
}

async function saveEnlaceObreros() {
    const enlaceId = document.getElementById('manage-enlace-id').value;
    const stage = document.getElementById('manage-enlace-stage').value;

    // Get all cedulas from assigned list
    const assignedList = document.getElementById('list-assigned');
    const obreros = Array.from(assignedList.children).map(div => div.dataset.cedula);

    const res = await api('save_obreros_list', {
        target_type: 'enlace',
        target_id: enlaceId,
        stage: stage,
        'obreros[]': obreros
    }, 'POST');

    if (res.status === 'success') {
        showToast('Cambios guardados correctamente', 'success');
        closeModal('modal-enlace-manage');
        loadEnlaces();
        loadObreros();
    } else {
        showToast('Error al guardar: ' + res.message, 'error');
    }
}

// --- OBREROS POR TERRITORIO ---
async function openTerritoryObreros(territorioId, territorioNombre, mayordomoNombre) {
    document.getElementById('manage-obrero-territorio-id').value = territorioId;
    document.getElementById('manage-obrero-mayordomo').value = mayordomoNombre;
    document.getElementById('manage-obrero-territorio').value = territorioNombre;

    // Load Obreros
    const res = await api('get_obreros_for_territory', { territorio_id: territorioId });

    // Guardar lista original
    window.originalAssignedObreros = (res.assigned || []).map(o => o.cedula);

    renderDragList('list-obrero-assigned', res.assigned);
    renderDragList('list-obrero-unassigned', res.unassigned);

    openModal('modal-obrero-manage');
}

async function dropObrero(ev, targetType) {
    ev.preventDefault();
    const cedula = currentDragItem;
    const item = document.querySelector(`.draggable-item[data-cedula="${cedula}"]`);
    if (!item) return;

    const targetListId = targetType === 'assigned' ? 'list-obrero-assigned' : 'list-obrero-unassigned';
    document.getElementById(targetListId).appendChild(item);
}

window.pendingTerritorySave = null;

async function checkNextPendingObreroChangeOrSave() {
    const pending = window.pendingTerritorySave;
    if (!pending) return;

    if (pending.changedObreros && pending.changedObreros.length > 0) {
        const change = pending.changedObreros[0];
        pending.changedObreros = pending.changedObreros.slice(1);

        const resDetails = await api('get_obrero_details', { cedula: change.cedula });
        if (resDetails.status === 'success' && resDetails.info) {
            const currentTerrId = resDetails.info.territorio_id;
            if (change.newTerritoryId != currentTerrId) {
                if (resDetails.es_enlace_de) {
                    showAlert(`Este obrero es enlace del territorio ${resDetails.es_enlace_de}, primero debe remover el rol para poder cambiarlo de territorio.`);
                    if (change.newTerritoryId !== 18) {
                        pending.obreros = pending.obreros.filter(ced => ced !== change.cedula);
                    } else {
                        if (!pending.obreros.includes(change.cedula)) {
                            pending.obreros.push(change.cedula);
                        }
                    }
                    await checkNextPendingObreroChangeOrSave();
                    return;
                }
                if (resDetails.es_mayordomo_de) {
                    showAlert(`Este obrero es mayordomo del territorio ${resDetails.es_mayordomo_de}, primero debe remover el rol para poder cambiarlo de territorio.`);
                    if (change.newTerritoryId !== 18) {
                        pending.obreros = pending.obreros.filter(ced => ced !== change.cedula);
                    } else {
                        if (!pending.obreros.includes(change.cedula)) {
                            pending.obreros.push(change.cedula);
                        }
                    }
                    await checkNextPendingObreroChangeOrSave();
                    return;
                }
                const totalAlmas = resDetails.alcance.length + resDetails.acompanamiento.length + resDetails.formacion.length;
                if (totalAlmas > 0) {
                    territoryChangeOrigin = 'obrero_drag_remove';
                    currentObreroTerritoryChangeData = {
                        cedula: change.cedula,
                        pin: resDetails.info.pin || '',
                        territorio_id: change.newTerritoryId
                    };

                    document.getElementById('mig-tab-btn-alcance').innerHTML = `Alcance (${resDetails.alcance.length})`;
                    document.getElementById('mig-tab-btn-acompanamiento').innerHTML = `Acompañamiento (${resDetails.acompanamiento.length})`;
                    document.getElementById('mig-tab-btn-formacion').innerHTML = `Formación (${resDetails.formacion.length})`;
                    renderMigrateAlmasList('mig-tab-alcance', resDetails.alcance);
                    renderMigrateAlmasList('mig-tab-acompanamiento', resDetails.acompanamiento);
                    renderMigrateAlmasList('mig-tab-formacion', resDetails.formacion);
                    switchMigrateTab('alcance');
                    openModal('modal-migrate-almas-on-territory-change');
                    return;
                }
            }
        }
        await checkNextPendingObreroChangeOrSave();
        return;
    }

    // Guardar final
    const res = await api('save_obreros_list', {
        target_type: 'territorio',
        target_id: pending.territorioId,
        'obreros[]': pending.obreros
    }, 'POST');

    if (res.status === 'success') {
        showToast('Cambios guardados correctamente', 'success');
        window.pendingTerritorySave = null;
        loadTerritories();
        loadObreros();
    } else {
        showToast('Error al guardar: ' + res.message, 'error');
    }
}

async function checkNextPendingRemovedObreroOrSave() {
    await checkNextPendingObreroChangeOrSave();
}

async function saveTerritoryObreros() {
    const territorioId = document.getElementById('manage-obrero-territorio-id').value;

    const assignedList = document.getElementById('list-obrero-assigned');
    const obreros = Array.from(assignedList.children).map(div => div.dataset.cedula);

    const originalAssigned = window.originalAssignedObreros || [];
    
    // Obreros que se quitaron (van al territorio 18)
    const removedObreros = originalAssigned.filter(ced => !obreros.includes(ced));
    // Obreros que se agregaron (van al territorioId)
    const addedObreros = obreros.filter(ced => !originalAssigned.includes(ced));

    const changedObreros = [];
    removedObreros.forEach(ced => changedObreros.push({ cedula: ced, newTerritoryId: 18 }));
    addedObreros.forEach(ced => changedObreros.push({ cedula: ced, newTerritoryId: territorioId }));

    if (changedObreros.length > 0) {
        window.pendingTerritorySave = {
            territorioId: territorioId,
            obreros: obreros,
            changedObreros: changedObreros
        };
        
        closeModal('modal-obrero-manage');
        await checkNextPendingObreroChangeOrSave();
    } else {
        const res = await api('save_obreros_list', {
            target_type: 'territorio',
            target_id: territorioId,
            'obreros[]': obreros
        }, 'POST');

        if (res.status === 'success') {
            showToast('Cambios guardados correctamente', 'success');
            closeModal('modal-obrero-manage');
            loadTerritories();
            loadObreros();
        } else {
            showToast('Error al guardar: ' + res.message, 'error');
        }
    }
}

// --- PASTORES ---
async function loadPastores() {
    const res = await api('get_pastores');
    if (res.status !== 'success' || !res.data) return console.error(res.message);
    document.getElementById('badge-pastores').innerText = res.data.length;
    const tbody = document.getElementById('pastores-list');
    tbody.innerHTML = '';
    res.data.forEach(p => {
        let rolesDisplay = [];
        if (p.rol && (p.rol === 'Pastor' || p.rol === 'Pastora')) rolesDisplay.push(p.rol);
        if (p.rol_secundario && (p.rol_secundario === 'Pastor' || p.rol_secundario === 'Pastora')) rolesDisplay.push(p.rol_secundario);
        if (p.rol_terciario && (p.rol_terciario === 'Pastor' || p.rol_terciario === 'Pastora')) rolesDisplay.push(p.rol_terciario);
        if (rolesDisplay.length === 0) rolesDisplay.push(p.rol);

        const tr = document.createElement('tr');
        tr.innerHTML = `
            <td>${p.cedula}</td>
            <td style="text-align: left;">${p.nombre_completo}</td>
            <td>${p.nombre_usuario}</td>
            <td>${rolesDisplay.join(', ')}</td>
            <td class="actions"><button class="btn-small btn-delete" onclick="event.stopPropagation(); removeRole(${p.id}, 'Pastor')">QUITAR ROL</button></td>
        `;
        tr.onclick = () => openEditUserModal(p.id);
        tbody.appendChild(tr);
    });
}

function openPastorModal() {
    document.getElementById('form-pastor').reset();
    document.getElementById('val-pastor-cedula').value = '';
    openModal('modal-pastor');
}

async function processPastor() {
    const cedula = document.getElementById('val-pastor-cedula').value;
    const name = document.getElementById('search-pastor').value;
    const role = document.getElementById('pastor-role').value;

    if (!cedula) return showToast('Seleccione una persona', 'error');

    await processRoleAssignment(cedula, name, role, 'modal-pastor', loadPastores);
}

// --- OBREROS ---
async function loadObreros() {
    const res = await api('get_obreros');
    if (res.status !== 'success' || !res.data) return console.error(res.message);
    document.getElementById('badge-obreros').innerText = res.data.length;
    const tbody = document.getElementById('obreros-list');
    tbody.innerHTML = '';
    const showInactive = document.getElementById('chk-show-inactive').checked;

    res.data.forEach(o => {
        // Exclusión total de Cédula 0 y filtrado de inactivos
        if (o.cedula == '0') return;
        if (!showInactive && o.activo == 0) return;

        const tr = document.createElement('tr');

        const btnActivo = `<button class="btn-small ${o.activo == 1 ? 'btn-success' : 'btn-secondary'}" onclick="event.stopPropagation(); toggleObreroRole('${o.cedula}', 'activo', ${o.activo == 1 ? 0 : 1})">ACTIVO</button>`;
        const btnHacedor = `<button class="btn-small ${o.hacedor == 1 ? 'btn-primary' : 'btn-secondary'}" onclick="event.stopPropagation(); toggleObreroRole('${o.cedula}', 'hacedor', ${o.hacedor == 1 ? 0 : 1})">HACEDOR</button>`;
        const btnAcompanante = `<button class="btn-small ${o.acompanante == 1 ? 'btn-primary' : 'btn-secondary'}" onclick="event.stopPropagation(); toggleObreroRole('${o.cedula}', 'acompanante', ${o.acompanante == 1 ? 0 : 1})">ACOMPAÑANTE</button>`;
        const btnMentor = `<button class="btn-small ${o.mentor == 1 ? 'btn-primary' : 'btn-secondary'}" onclick="event.stopPropagation(); toggleObreroRole('${o.cedula}', 'mentor', ${o.mentor == 1 ? 0 : 1})">MENTOR</button>`;

        const badge = o.total_almas > 0 ? `<span class="badge-pill" title="Total de almas asignadas">${o.total_almas}</span>` : '';

        const valActivo = o.activo == 1 ? 'Activo' : 'No Activo';
        const valHacedor = o.hacedor == 1 ? 'Hacedor' : 'No Hacedor';
        const valAcompanante = o.acompanante == 1 ? 'Acompañante' : 'No Acompañante';
        const valMentor = o.mentor == 1 ? 'Mentor' : 'No Mentor';

        tr.innerHTML = `
            <td>${o.cedula}</td>
            <td style="text-align: left;">${o.nombre_completo}${badge}</td>
            <td data-value="${o.nombre_territorio || 'Sin territorio'}">${o.nombre_territorio || 'Sin territorio'}</td>
            <td data-value="${valActivo}">${btnActivo}</td>
            <td data-value="${valHacedor}">${btnHacedor}</td>
            <td data-value="${valAcompanante}">${btnAcompanante}</td>
            <td data-value="${valMentor}">${btnMentor}</td>
            <td class="actions"><button class="btn-small btn-delete" onclick="event.stopPropagation(); deleteObreroFromGestion('${o.cedula}')">BORRAR</button></td>
        `;
        // Store data for edit
        tr.dataset.json = JSON.stringify(o);
        tr.onclick = () => openEditObreroModal(tr.dataset.json);
        tbody.appendChild(tr);
    });
}

async function toggleObreroRole(cedula, field, value) {
    const res = await api('toggle_obrero_role', { cedula, field, value }, 'POST');
    if (res.status === 'success') {
        loadObreros();
        showToast('Rol actualizado correctamente.', 'success');
    } else {
        showToast(res.message, 'error');
    }
}

async function deleteObreroFromGestion(cedula) {
    showConfirm('¿Estás seguro de eliminar este obrero?', async () => {
        const res = await api('delete_obrero_from_gestion', { cedula }, 'POST');
        if (res.status === 'success') {
            loadObreros();
            showToast('Obrero eliminado correctamente.', 'success');
        } else {
            showToast(res.message, 'error');
        }
    });
}

async function openEditObreroModal(json) {
    const data = JSON.parse(json);
    const cedula = data.cedula;

    // Load full details
    const res = await api('get_obrero_details', { cedula });
    if (res.status !== 'success') return showToast('Error al cargar datos', 'error');

    const info = res.info;

    // Populate Right Side
    document.getElementById('edit-obrero-cedula-full').value = info.cedula;
    document.getElementById('info-obrero-nombre').innerText = info.nombre_completo || 'Sin Nombre';
    document.getElementById('info-obrero-sexo').innerText = info.sexo || '-';
    document.getElementById('info-obrero-telefono').innerText = info.telefono || '-';
    document.getElementById('info-obrero-sector').innerText = info.sector || '-';

    document.getElementById('edit-obrero-pin').value = info.pin || '';

    // Populate Territories
    await ensureTerritoriesLoaded();
    const terrSelect = document.getElementById('edit-obrero-territorio');
    terrSelect.innerHTML = '<option value="">Seleccione Territorio...</option>';
    window.allTerritories.forEach(t => {
        const option = document.createElement('option');
        option.value = t.id_territorio;
        option.innerText = t.territorio;
        if (info.territorio_id && t.id_territorio == info.territorio_id) {
            option.selected = true;
        }
        terrSelect.appendChild(option);
    });

    // Update Tab Badges
    document.getElementById('tab-btn-alcance').innerHTML = `Alcance <span class="tab-badge">${res.alcance.length}</span>`;
    document.getElementById('tab-btn-acompanamiento').innerHTML = `Acompañamiento <span class="tab-badge">${res.acompanamiento.length}</span>`;
    document.getElementById('tab-btn-formacion').innerHTML = `Formación <span class="tab-badge">${res.formacion.length}</span>`;

    // Populate Lists
    renderObreroAlmasList('obrero-tab-alcance', res.alcance, 'alcance');
    renderObreroAlmasList('obrero-tab-acompanamiento', res.acompanamiento, 'acompanamiento');
    renderObreroAlmasList('obrero-tab-formacion', res.formacion, 'formacion');

    // Reset Tabs
    switchObreroTab('alcance');

    openModal('modal-edit-obrero-full');
}

function renderObreroAlmasList(containerId, list, stage) {
    const container = document.getElementById(containerId);
    container.innerHTML = '';
    if (!list || list.length === 0) {
        container.innerHTML = '<div style="padding:10px; color:#999; text-align:center;">Sin asignaciones</div>';
        return;
    }
    list.forEach(item => {
        const div = document.createElement('div');
        div.className = 'obrero-list-item';
        div.innerHTML = `
            <div style="display: flex; flex-direction: column; flex-grow: 1;">
                <span style="font-weight: 500;">${item.nombre}</span>
                <span style="font-size: 0.8em; color: #007bff;">${item.estatus || 'Sin Estatus'}</span>
            </div>
            <button class="btn-unassign" onclick="unassignAlma(${item.alma_id}, '${stage}')" title="Desasignar">&times;</button>
        `;
        container.appendChild(div);
    });
}

function switchObreroTab(stage) {
    // Tabs UI
    document.querySelectorAll('.obrero-tab').forEach(t => t.classList.remove('active'));
    document.querySelector(`.obrero-tab[onclick="switchObreroTab('${stage}')"]`).classList.add('active');

    // Content UI
    document.querySelectorAll('.obrero-list-container').forEach(c => c.style.display = 'none');
    document.getElementById(`obrero-tab-${stage}`).style.display = 'block';
}

// --- COORDINATORS ---
async function loadCoordinators() {
    const res = await api('get_coordinators');
    if (res.status !== 'success' || !res.data) return console.error(res.message);
    document.getElementById('badge-coordinaciones').innerText = res.data.length;
    const tbody = document.getElementById('coordinators-list');
    tbody.innerHTML = '';
    res.data.forEach(c => {
        let rolesDisplay = [];
        if (c.rol && c.rol.includes('Coordinador')) rolesDisplay.push(c.rol);
        if (c.rol_secundario && c.rol_secundario.includes('Coordinador')) rolesDisplay.push(c.rol_secundario);
        if (c.rol_terciario && c.rol_terciario.includes('Coordinador')) rolesDisplay.push(c.rol_terciario);
        if (rolesDisplay.length === 0) rolesDisplay.push(c.rol);

        const tr = document.createElement('tr');
        tr.innerHTML = `
            <td>${c.cedula}</td>
            <td style="text-align: left;">${c.nombre_completo}</td>
            <td>${c.nombre_usuario}</td>
            <td>${rolesDisplay.join(', ')}</td>
            <td class="actions"><button class="btn-small btn-delete" onclick="event.stopPropagation(); removeRole(${c.id}, 'Coordinador')">QUITAR ROL</button></td>
        `;
        tr.onclick = () => openEditUserModal(c.id);
        tbody.appendChild(tr);
    });
}

function openCoordinatorModal() {
    document.getElementById('form-coordinator').reset();
    document.getElementById('val-coord-cedula').value = '';
    openModal('modal-coordinator');
}

async function processCoordinator() {
    const cedula = document.getElementById('val-coord-cedula').value;
    const name = document.getElementById('search-coord').value;
    const role = document.getElementById('coord-role').value;

    if (!cedula) return showToast('Seleccione una persona', 'error');

    await processRoleAssignment(cedula, name, role, 'modal-coordinator', loadCoordinators);
}

async function processRoleAssignment(cedula, name, role, modalId, callback) {
    if (!cedula) return showToast('Seleccione una persona', 'error');

    const check = await api('check_user', { cedula });
    if (!check.exists) {
        const userId = await openUserModal(cedula, name, role);
        if (userId) {
            closeModal(modalId);
            callback();
        }
    } else {
        // User exists, assign role
        showConfirm(`Esta persona ya es usuario (${check.username}). ¿Deseas asignarle el rol de ${role}?`, async () => {
            const res = await api('assign_role', { user_id: check.user_id, rol: role }, 'POST');
            if (res.status === 'success') {
                closeModal(modalId);
                callback();
                showToast('Rol asignado correctamente.', 'success');
            } else {
                showToast('Error al asignar rol: ' + (res.message || 'Desconocido'), 'error');
            }
        });
    }
}

// --- USERS ---
async function loadUsers() {
    const res = await api('get_users');
    if (res.status !== 'success' || !res.data) return console.error(res.message);
    document.getElementById('badge-usuarios').innerText = res.data.length;
    const tbody = document.getElementById('users-list');
    tbody.innerHTML = '';
    res.data.forEach(u => {
        const tr = document.createElement('tr');
        tr.innerHTML = `
            <td>${u.cedula}</td>
            <td style="text-align: left;">${u.nombre_completo}</td>
            <td>${u.nombre_usuario}</td>
            <td data-value="${u.nombre_territorio || 'Sin territorio'}">${u.nombre_territorio || 'Sin territorio'}</td>
            <td>${u.rol}</td>
            <td>${u.rol_secundario || '-'}</td>
            <td>${u.rol_terciario || '-'}</td>
            <td class="actions"><button class="btn-small btn-delete" onclick="event.stopPropagation(); deleteUser(${u.id})">BORRAR</button></td>
        `;
        tr.onclick = () => openEditUserModal(u.id);
        tbody.appendChild(tr);
    });
}

// --- AUTOCOMPLETE ---
function setupAutocomplete(inputId, hiddenId, resultsId, action = 'search_almas', onSelectCallback = null) {
    const input = document.getElementById(inputId);
    const results = document.getElementById(resultsId);
    const hidden = document.getElementById(hiddenId);

    if (!input) return;

    input.addEventListener('input', async (e) => {
        const term = e.target.value;
        if (!term || term.length < 3) {
            if (results) results.style.display = 'none';
            return;
        }

        const res = await api(action, { term });
        if (!results) return;

        results.innerHTML = '';
        if (res && res.data && Array.isArray(res.data) && res.data.length > 0) {
            res.data.forEach(item => {
                const div = document.createElement('div');
                div.className = 'autocomplete-item';
                div.innerText = item.nombre_completo;

                if (item.is_obrero == 0) {
                    div.style.opacity = '0.45';
                }

                div.onclick = () => {
                    input.value = item.nombre_completo;
                    if (hidden) {
                        hidden.value = item.cedula;
                        if (item.id) hidden.dataset.userId = item.id;
                        else delete hidden.dataset.userId;
                    }
                    results.style.display = 'none';
                    if (onSelectCallback) {
                        onSelectCallback(item);
                    }
                };
                results.appendChild(div);
            });
            results.style.display = 'block';
        } else {
            results.style.display = 'none';
        }
    });
}

function generateUsername(nombre, apellido) {
    if (!nombre || !apellido) return '';
    const cleanStr = (str) => {
        return str.normalize("NFD")
                  .replace(/[\u0300-\u036f]/g, "")
                  .toLowerCase()
                  .trim();
    };
    const cleanNombre = cleanStr(nombre);
    const cleanApellido = cleanStr(apellido);
    const firstWordNombre = cleanNombre.split(/\s+/)[0];
    const firstWordApellido = cleanApellido.split(/\s+/)[0];
    const initial = firstWordNombre.charAt(0);
    return initial + firstWordApellido;
}

async function handleAssigneeSelect(item, role, hiddenId, inputId) {
    const hidden = document.getElementById(hiddenId);
    const input = document.getElementById(inputId);

    // Check if user exists
    const check = await api('check_user', { cedula: item.cedula });
    if (check.exists) {
        hidden.dataset.userId = check.user_id;
        showToast('Persona vinculada correctamente con su usuario existente.', 'success');
        return;
    }

    const username = generateUsername(item.nombre, item.apellido);
    
    // Determine PIN from birthdate
    let pin = '123456';
    if (item.fecha_nacimiento && item.fecha_nacimiento !== '0000-00-00') {
        const parts = item.fecha_nacimiento.split('-');
        if (parts.length === 3) {
            pin = `${parts[2]}/${parts[1]}/${parts[0]}`;
        }
    }

    showConfirm(`¿Quieres crear el usuario "${username}" para esta persona?`, async () => {
        const territory_id = document.getElementById('terr-id').value || 18;
        const res = await api('create_user', {
            cedula: item.cedula,
            nombre_usuario: username,
            pin: pin,
            rol: role,
            territorio_id: territory_id
        }, 'POST');

        if (res.status === 'success') {
            hidden.dataset.userId = res.user_id;
            showToast(`Usuario "${username}" creado y asignado con éxito.`, 'success');
        } else {
            showToast(`Error al crear usuario: ${res.message}`, 'error');
            if (role.startsWith('Enlace')) {
                input.value = '';
                hidden.value = '';
                delete hidden.dataset.userId;
            }
        }
    }, () => {
        if (role.startsWith('Enlace')) {
            input.value = '';
            hidden.value = '';
            delete hidden.dataset.userId;
            showToast('Asignación cancelada porque los enlaces requieren una cuenta de usuario.', 'info');
        } else {
            showToast('Asignado sin crear cuenta de usuario.', 'info');
        }
    });
}

setupAutocomplete('search-mayordomo', 'val-mayordomo', 'res-mayordomo', 'search_almas', (item) => handleAssigneeSelect(item, 'Mayordomo', 'val-mayordomo', 'search-mayordomo'));
setupAutocomplete('search-enlace-alc', 'val-enlace-alc', 'res-enlace-alc', 'search_almas', (item) => handleAssigneeSelect(item, 'Enlace Alcance', 'val-enlace-alc', 'search-enlace-alc'));
setupAutocomplete('search-enlace-aco', 'val-enlace-aco', 'res-enlace-aco', 'search_almas', (item) => handleAssigneeSelect(item, 'Enlace Acompañamiento', 'val-enlace-aco', 'search-enlace-aco'));
setupAutocomplete('search-enlace-for', 'val-enlace-for', 'res-enlace-for', 'search_almas', (item) => handleAssigneeSelect(item, 'Enlace Formación', 'val-enlace-for', 'search-enlace-for'));
setupAutocomplete('search-coord', 'val-coord-cedula', 'res-coord');
setupAutocomplete('search-pastor', 'val-pastor-cedula', 'res-pastor');
setupAutocomplete('search-user-person', 'new-user-cedula', 'res-user-person', 'search_almas', (item) => {
    const usernameInput = document.getElementById('input-username-search');
    if (usernameInput && (!usernameInput.value || usernameInput.value === '')) {
        usernameInput.value = generateUsername(item.nombre, item.apellido);
        usernameInput.dispatchEvent(new Event('input'));
    }
    const pinInput = document.querySelector('#form-create-user input[name="pin"]');
    if (pinInput) {
        let pin = '123456';
        if (item.fecha_nacimiento && item.fecha_nacimiento !== '0000-00-00') {
            const parts = item.fecha_nacimiento.split('-');
            if (parts.length === 3) {
                pin = `${parts[2]}/${parts[1]}/${parts[0]}`;
            }
        }
        pinInput.value = pin;
    }
});
setupAutocomplete('manage-enlace-search', 'manage-enlace-cedula', 'res-manage-enlace');
setupAutocomplete('search-obrero-alma', 'val-obrero-cedula', 'res-obrero-alma');


function openCreateObreroModal() {
    document.getElementById('form-create-obrero').reset();
    openModal('modal-create-obrero');
}

document.getElementById('form-create-obrero').onsubmit = async function (e) {
    e.preventDefault();
    const formData = new FormData(this);
    const data = Object.fromEntries(formData.entries());

    if (!data.cedula) {
        return showToast('Debe seleccionar una persona.', 'error');
    }

    const res = await api('create_obrero_from_alma', data, 'POST');
    if (res.status === 'success') {
        showToast('Obrero creado con éxito.', 'success');
        closeModal('modal-create-obrero');
        loadObreros();
    } else {
        showToast(res.message, 'error');
    }
};

// --- CREATE/EDIT USER MODAL LOGIC ---
let userCreationResolve = null;

// Helper to ensure territories are loaded
async function ensureTerritoriesLoaded() {
    if (window.allTerritories && window.allTerritories.length > 0) return;
    const res = await api('get_territories');
    if (res.status === 'success') {
        window.allTerritories = res.data;
    }
}

function populateTerritorySelect(selectId, selectedValue = null) {
    const select = document.getElementById(selectId);
    if (!select) return;

    select.innerHTML = '<option value="">Seleccione Territorio...</option>';
    if (window.allTerritories) {
        window.allTerritories.forEach(t => {
            const option = document.createElement('option');
            option.value = t.id_territorio;
            option.innerText = t.territorio;
            if (selectedValue && t.id_territorio == selectedValue) {
                option.selected = true;
            }
            select.appendChild(option);
        });
    }
}

async function openUserModal(cedula, nombre, rol, options = {}) {
    isEditingUser = false;
    if (rol !== 'Obrero') isEditingObrero = false; // Reset if not obrero
    const form = document.getElementById('form-create-user');
    if (form) form.dataset.userId = '';

    await ensureTerritoriesLoaded();
    populateTerritorySelect('new-user-territory', options.territorio_id || null);

    return new Promise((resolve) => {
        userCreationResolve = resolve;
        document.getElementById('user-modal-title').innerText = 'Crear Usuario';
        if (isEditingObrero) document.getElementById('user-modal-title').innerText = 'Editar Obrero';
        document.getElementById('btn-save-user').innerText = 'Crear Usuario';

        const searchInput = document.getElementById('search-user-person');
        if (searchInput) {
            searchInput.value = nombre || '';
            searchInput.readOnly = false;
        }

        // Reset username search/recycle state
        const recycleWarning = document.getElementById('recycle-warning');
        if (recycleWarning) recycleWarning.style.display = 'none';
        if (document.getElementById('res-username-search')) document.getElementById('res-username-search').style.display = 'none';

        const cedulaInput = document.getElementById('new-user-cedula');
        if (cedulaInput) cedulaInput.value = cedula || '';

        const roleInput = document.getElementById('new-user-role');
        if (roleInput) roleInput.value = rol || '';

        // Set hidden field for obrero editing
        const editingObreroInput = document.getElementById('editing-obrero-cedula');
        if (editingObreroInput) editingObreroInput.value = isEditingObrero ? cedula : '';

        // Reset fields
        if (form) {
            const userInput = form.querySelector('input[name="nombre_usuario"]');
            if (userInput) userInput.value = '';
            const pinInput = form.querySelector('input[name="pin"]');
            if (pinInput) pinInput.value = options.pin || '123456';
        }

        // UI Adjustments for Obrero
        if (isEditingObrero) {
            document.getElementById('input-username-search').closest('.form-group').style.display = 'none'; // Hide username
            document.getElementById('input-username-search').required = false; // Remove required to allow submit
            document.getElementById('role-field-group').style.display = 'none'; // Hide role
            document.getElementById('btn-save-user').innerText = 'Guardar Cambios';
        } else {
            document.getElementById('input-username-search').closest('.form-group').style.display = 'block';
            document.getElementById('input-username-search').required = true; // Restore required
            document.getElementById('role-field-group').style.display = 'block';

            // If generic user creation, allow role edit
            if (rol === 'Usuario') {
                if (roleInput) roleInput.style.display = 'none';
                document.getElementById('edit-user-role-select').style.display = 'block';
                document.getElementById('edit-enlace-role-select').style.display = 'none';
            } else if (rol === 'Enlace') {
                if (roleInput) roleInput.style.display = 'none';
                document.getElementById('edit-user-role-select').style.display = 'none';
                document.getElementById('edit-enlace-role-select').style.display = 'block';
                document.getElementById('user-modal-title').innerText = 'Crear Enlace';
                document.getElementById('btn-save-user').innerText = 'Crear Enlace';
            } else {
                if (roleInput) roleInput.style.display = 'block';
                document.getElementById('edit-user-role-select').style.display = 'none';
                document.getElementById('edit-enlace-role-select').style.display = 'none';
            }
        }
        openModal('modal-create-user');
    });
}

async function openEditUserModal(userId) {
    isEditingUser = true;
    const res = await api('get_user', { id: userId });
    const user = res.data;

    await ensureTerritoriesLoaded();
    populateTerritorySelect('new-user-territory', user.territorio_id);

    document.getElementById('user-modal-title').innerText = 'Editar Usuario';
    document.getElementById('btn-save-user').innerText = 'Guardar Cambios';

    const cedulaInput = document.getElementById('new-user-cedula');
    if (cedulaInput) cedulaInput.value = user.cedula || '';

    const searchInput = document.getElementById('search-user-person');
    if (searchInput) {
        searchInput.value = user.nombre_completo || '';
        searchInput.readOnly = false;
    }

    // Reset warning when editing specific user
    const recycleWarning = document.getElementById('recycle-warning');
    if (recycleWarning) recycleWarning.style.display = 'none';

    const roleInput = document.getElementById('new-user-role');
    if (roleInput) {
        roleInput.value = user.rol || '';
        roleInput.style.display = 'block';
    }
    document.getElementById('edit-user-role-select').style.display = 'none';
    document.getElementById('edit-enlace-role-select').style.display = 'none';

    // Ensure fields are visible
    document.getElementById('input-username-search').closest('.form-group').style.display = 'block';
    document.getElementById('input-username-search').required = true;
    document.getElementById('role-field-group').style.display = 'block';

    const form = document.getElementById('form-create-user');
    if (form) {
        const userInput = form.querySelector('input[name="nombre_usuario"]');
        if (userInput) userInput.value = user.nombre_usuario || '';
        const pinInput = form.querySelector('input[name="pin"]');
        if (pinInput) pinInput.value = user.pin || '';

        form.dataset.userId = userId;
    }

    openModal('modal-create-user');
}

// Setup Username Autocomplete for Recycling
const usernameInput = document.getElementById('input-username-search');
const usernameResults = document.getElementById('res-username-search');
const recycleWarning = document.getElementById('recycle-warning');

if (usernameInput) {
    usernameInput.addEventListener('input', async (e) => {
        const term = e.target.value;

        // Si estamos en modo creación (no edición forzada), resetear estado si el usuario escribe
        if (document.getElementById('user-modal-title').innerText === 'Crear Usuario') {
            document.getElementById('form-create-user').dataset.userId = '';
            document.getElementById('btn-save-user').innerText = 'Crear Usuario';
            recycleWarning.style.display = 'none';
            isEditingUser = false;
        }

        if (!term || term.length < 2) { if (usernameResults) usernameResults.style.display = 'none'; return; }

        const res = await api('search_users_assign', { term });
        if (!usernameResults) return;
        usernameResults.innerHTML = '';

        if (res && res.data && res.data.length > 0) {
            res.data.forEach(item => {
                const div = document.createElement('div');
                div.className = 'autocomplete-item';
                div.innerText = item.nombre_real;
                div.onclick = () => {
                    usernameInput.value = item.nombre_usuario;
                    document.getElementById('form-create-user').dataset.userId = item.id;

                    // Populate PIN to avoid overwriting with default
                    const pinInput = document.querySelector('#form-create-user input[name="pin"]');
                    if (pinInput) pinInput.value = item.pin || '';

                    isEditingUser = true; // Switch to update mode
                    document.getElementById('btn-save-user').innerText = 'Reciclar Usuario';
                    recycleWarning.style.display = 'block';
                    recycleWarning.innerText = `⚠️ Usuario existente: ${item.nombre_real}. Se actualizarán sus datos.`;
                    usernameResults.style.display = 'none';
                };
                usernameResults.appendChild(div);
            });
            usernameResults.style.display = 'block';
        } else {
            usernameResults.innerHTML = '<div class="autocomplete-item" style="color: #999; cursor: default;">No se encontraron coincidencias</div>';
            usernameResults.style.display = 'block';
        }
    });
    document.addEventListener('click', (e) => { if (e.target !== usernameInput && usernameResults) usernameResults.style.display = 'none'; });
}

// Variable para identificar si el flujo de migración viene desde edición de usuario
let territoryChangeOrigin = 'obrero'; // 'obrero' o 'usuario'
let currentUserTerritoryChangeData = null;
let currentObreroTerritoryChangeData = null;

window.confirmObreroTerritoryChange = async function() {
    let params = {};
    let actionTarget = 'update_obrero_data';

    // Recopilar almas y sus estados de mudanza
    const almasMigrar = [];
    const containerIds = ['mig-tab-alcance', 'mig-tab-acompanamiento', 'mig-tab-formacion'];
    const stages = ['alcance', 'acompanamiento', 'formacion'];

    stages.forEach((stage, idx) => {
        const container = document.getElementById(containerIds[idx]);
        const checks = container.querySelectorAll('.alma-migrate-chk');
        checks.forEach(chk => {
            almasMigrar.push({
                alma_id: chk.dataset.almaId,
                stage: stage,
                mudarse: chk.checked ? 1 : 0
            });
        });
    });

    if (territoryChangeOrigin === 'usuario' && currentUserTerritoryChangeData) {
        actionTarget = 'update_user';
        params = {
            id: currentUserTerritoryChangeData.id,
            nombre_usuario: currentUserTerritoryChangeData.nombre_usuario,
            rol: currentUserTerritoryChangeData.rol,
            territorio_id: currentUserTerritoryChangeData.territorio_id,
            pin: currentUserTerritoryChangeData.pin,
            cedula: currentUserTerritoryChangeData.cedula,
            almas_migrar: JSON.stringify(almasMigrar)
        };
    } else if (territoryChangeOrigin === 'enlace' && currentUserTerritoryChangeData) {
        actionTarget = 'update_enlace_full';
        params = {
            user_id: currentUserTerritoryChangeData.user_id,
            cedula: currentUserTerritoryChangeData.cedula,
            rol: currentUserTerritoryChangeData.rol,
            territorio_id: currentUserTerritoryChangeData.territorio_id,
            almas_migrar: JSON.stringify(almasMigrar)
        };
    } else if (currentObreroTerritoryChangeData) {
        actionTarget = 'update_obrero_data';
        params = {
            cedula: currentObreroTerritoryChangeData.cedula,
            pin: currentObreroTerritoryChangeData.pin,
            territorio_id: currentObreroTerritoryChangeData.territorio_id,
            almas_migrar: JSON.stringify(almasMigrar)
        };
    } else {
        return;
    }

    const res = await api(actionTarget, params, 'POST');
    if (res.status === 'success') {
        closeModal('modal-migrate-almas-on-territory-change');
        if (territoryChangeOrigin === 'usuario') {
            closeModal('modal-create-user');
            if (userCreationResolve) {
                userCreationResolve(currentUserTerritoryChangeData.id);
                userCreationResolve = null;
            }
            showToast('Obrero y reubicación de discípulos actualizados con éxito.', 'success');
            loadUsers();
            loadObreros();
            loadTerritories();
        } else if (territoryChangeOrigin === 'enlace') {
            closeModal('modal-enlace-manage');
            showToast('Enlace y reubicación de discípulos actualizados con éxito.', 'success');
            loadEnlaces();
            loadTerritories();
            loadUsers();
            loadObreros();
        } else if (territoryChangeOrigin === 'obrero_drag_remove') {
            showToast('Obrero y reubicación de discípulos actualizados con éxito.', 'success');
            await checkNextPendingRemovedObreroOrSave();
        } else {
            closeModal('modal-edit-obrero-full');
            showToast('Obrero y reubicación de discípulos actualizados con éxito.', 'success');
            loadUsers();
            loadObreros();
            loadTerritories();
        }
    } else {
        showToast('Error: ' + res.message, 'error');
    }
};

document.getElementById('form-create-user').onsubmit = async (e) => {
    e.preventDefault();
    const formData = new FormData(e.target);
    const data = Object.fromEntries(formData.entries());
    const userId = e.target.dataset.userId;

    // If role select is visible, use that
    if (document.getElementById('edit-user-role-select').style.display !== 'none') {
        data.rol = document.getElementById('edit-user-role-select').value;
    } else if (document.getElementById('edit-enlace-role-select').style.display !== 'none') {
        data.rol = document.getElementById('edit-enlace-role-select').value;
    }

    // Add territory_id from the new select
    const territorySelect = document.getElementById('new-user-territory');
    if (territorySelect) {
        data.territorio_id = territorySelect.value;
    }

    try {
        let res;
        if (isEditingObrero) {
            // Special handling for Obrero update from modal edit obrero data
            data.cedula = document.getElementById('editing-obrero-cedula').value;
            
            // Validar si cambió de territorio y tiene almas
            const resDetails = await api('get_obrero_details', { cedula: data.cedula });
            if (resDetails.status === 'success') {
                const currentTerrId = resDetails.info.territorio_id;
                const totalAlmas = resDetails.alcance.length + resDetails.acompanamiento.length + resDetails.formacion.length;
                if (data.territorio_id && data.territorio_id != currentTerrId && totalAlmas > 0) {
                    territoryChangeOrigin = 'obrero';
                    currentObreroTerritoryChangeData = {
                        cedula: data.cedula,
                        pin: data.pin,
                        territorio_id: data.territorio_id
                    };
                    document.getElementById('mig-tab-btn-alcance').innerHTML = `Alcance (${resDetails.alcance.length})`;
                    document.getElementById('mig-tab-btn-acompanamiento').innerHTML = `Acompañamiento (${resDetails.acompanamiento.length})`;
                    document.getElementById('mig-tab-btn-formacion').innerHTML = `Formación (${resDetails.formacion.length})`;
                    renderMigrateAlmasList('mig-tab-alcance', resDetails.alcance);
                    renderMigrateAlmasList('mig-tab-acompanamiento', resDetails.acompanamiento);
                    renderMigrateAlmasList('mig-tab-formacion', resDetails.formacion);
                    switchMigrateTab('alcance');
                    openModal('modal-migrate-almas-on-territory-change');
                    return;
                }
            }
            res = await api('update_obrero_data', data, 'POST');
        }
        else if (isEditingUser || (userId && userId !== '')) {
            data.id = userId;
            
            // Validar si es obrero y tiene almas en caso de cambio de territorio
            if (data.cedula) {
                const resDetails = await api('get_obrero_details', { cedula: data.cedula });
                if (resDetails.status === 'success' && resDetails.info) {
                    const currentTerrId = resDetails.info.territorio_id;
                    if (data.territorio_id && data.territorio_id != currentTerrId) {
                        if (resDetails.es_enlace_de) {
                            showAlert(`Este obrero es enlace del territorio ${resDetails.es_enlace_de}, primero debe remover el rol para poder cambiarlo de territorio.`);
                            return;
                        }
                        if (resDetails.es_mayordomo_de) {
                            showAlert(`Este obrero es mayordomo del territorio ${resDetails.es_mayordomo_de}, primero debe remover el rol para poder cambiarlo de territorio.`);
                            return;
                        }
                        const totalAlmas = resDetails.alcance.length + resDetails.acompanamiento.length + resDetails.formacion.length;
                        if (totalAlmas > 0) {
                            territoryChangeOrigin = 'usuario';
                            currentUserTerritoryChangeData = {
                                id: userId,
                                nombre_usuario: data.nombre_usuario,
                                rol: data.rol,
                                territorio_id: data.territorio_id,
                                pin: data.pin,
                                cedula: data.cedula
                            };
                            document.getElementById('mig-tab-btn-alcance').innerHTML = `Alcance (${resDetails.alcance.length})`;
                            document.getElementById('mig-tab-btn-acompanamiento').innerHTML = `Acompañamiento (${resDetails.acompanamiento.length})`;
                            document.getElementById('mig-tab-btn-formacion').innerHTML = `Formación (${resDetails.formacion.length})`;
                            renderMigrateAlmasList('mig-tab-alcance', resDetails.alcance);
                            renderMigrateAlmasList('mig-tab-acompanamiento', resDetails.acompanamiento);
                            renderMigrateAlmasList('mig-tab-formacion', resDetails.formacion);
                            switchMigrateTab('alcance');
                            openModal('modal-migrate-almas-on-territory-change');
                            return;
                        }
                    }
                }
            }
            res = await api('update_user', data, 'POST');
        } else {
            res = await api('create_user', data, 'POST');
        }

        if (res.status === 'success') {
            if (userCreationResolve) {
                userCreationResolve(res.user_id || userId);
                userCreationResolve = null;
            }
            closeModal('modal-create-user');
            loadUsers();
            loadEnlaces();
            loadPastores();
            loadObreros();
            loadCoordinators();
            loadTerritories();
            showToast('Usuario guardado correctamente.', 'success');
        } else {
            showToast(res.message, 'error');
        }
    } catch (err) {
        showToast('Error al guardar usuario', 'error');
    }
};

async function unassignAlma(almaId, stage) {
    showConfirm('¿Estás seguro de desasignar esta alma? Pasará a "Por Asignar" (Cédula 0).', async () => {
        const res = await api('unassign_alma_from_obrero', { alma_id: almaId, stage: stage }, 'POST');
        if (res.status === 'success') {
            // Refresh current modal data
            const cedula = document.getElementById('edit-obrero-cedula-full').value;
            // Close and reopen to refresh is easiest, or fetch and re-render
            const details = await api('get_obrero_details', { cedula });
            if (details.status === 'success') {
                renderObreroAlmasList('obrero-tab-alcance', details.alcance, 'alcance');
                renderObreroAlmasList('obrero-tab-acompanamiento', details.acompanamiento, 'acompanamiento');
                renderObreroAlmasList('obrero-tab-formacion', details.formacion, 'formacion');
            }
            loadObreros();
            showToast('Alma desasignada correctamente.', 'success');
        } else {
            showToast('Error: ' + res.message, 'error');
        }
    });
}

// Manejo de cambio de rol o eliminación de accesos
async function removeRole(id, type) {
    showConfirm(`¿Estás seguro de quitar el rol de ${type} a este usuario? El usuario NO será eliminado, solo perderá este acceso.`, async () => {
        const res = await api('remove_role', { id, type }, 'POST');
        if (res.status === 'success') {
            loadCoordinators();
            loadPastores();
            loadEnlaces();
            loadUsers(); // Para refrescar la vista general
            showToast('Rol quitado correctamente.', 'success');
        }
        else showToast(res.message, 'error');
    });
}

async function deleteUser(id) {
    showConfirm('¿Estás seguro de eliminar este usuario?', async () => {
        const res = await api('delete_user', { id }, 'POST');
        if (res.status === 'success') {
            loadUsers();
            loadEnlaces();
            loadPastores();
            loadCoordinators();
            loadTerritories();
            showToast('Usuario eliminado correctamente.', 'success');
        } else showToast(res.message, 'error');
    });
}

function openModal(id) {
    const modal = document.getElementById(id);
    modal.classList.add('show');
}

function closeModal(id) {
    const modal = document.getElementById(id);
    modal.classList.remove('show');

    setTimeout(() => {
        // Optional cleanup if needed
    }, 300);

    if (id === 'modal-create-user' && userCreationResolve) {
        userCreationResolve(null); // Resolve with null if cancelled
        userCreationResolve = null;
    }
}

let confirmCallback = null;
let confirmCancelCallback = null;

function showConfirm(message, callback, cancelCallback = null) {
    document.getElementById('confirmMessage').textContent = message;
    document.getElementById('confirmModal').classList.add('show');
    confirmCallback = callback;
    confirmCancelCallback = cancelCallback;
}

function showAlert(message) {
    document.getElementById('confirmMessage').textContent = message;
    document.getElementById('confirmModal').classList.add('show');
    const cancelBtn = document.querySelector('.btn-modal-cancel');
    const confirmBtn = document.getElementById('confirmActionBtn');
    if (cancelBtn) cancelBtn.style.display = 'none';
    if (confirmBtn) confirmBtn.textContent = 'Aceptar';
    confirmCallback = () => {
        if (cancelBtn) cancelBtn.style.display = 'inline-block';
        if (confirmBtn) confirmBtn.textContent = 'Confirmar';
    };
}

function closeConfirmModal() {
    document.getElementById('confirmModal').classList.remove('show');
    const cancelBtn = document.querySelector('.btn-modal-cancel');
    const confirmBtn = document.getElementById('confirmActionBtn');
    if (cancelBtn) cancelBtn.style.display = 'inline-block';
    if (confirmBtn) confirmBtn.textContent = 'Confirmar';
    const ccb = confirmCancelCallback;
    confirmCallback = null;
    confirmCancelCallback = null;
    if (ccb) ccb();
}

document.getElementById('confirmActionBtn').onclick = function () {
    const cb = confirmCallback;
    confirmCallback = null;
    confirmCancelCallback = null; // Clear so it doesn't run on close
    closeConfirmModal();
    if (cb) cb();
};

// Init
const savedTab = localStorage.getItem('gestion_active_tab') || 'territorios';
switchTab(savedTab);

if (savedTab === 'enlaces') {
    const savedSubTab = localStorage.getItem('gestion_active_subtab_enlace') || 'alcance';
    switchEnlaceSubTab(savedSubTab);
}
// Cargar datos de otras pestañas para actualizar badges
loadEnlaces();
loadPastores();
loadObreros();
loadCoordinators();
loadUsers();
loadTerritories();

// --- EVENT DELEGATION FOR CUSTOM DROPDOWNS ---
document.addEventListener('click', function (e) {
    // Toggle Dropdown
    if (e.target.closest('.header-filter-trigger')) {
        e.stopPropagation();
        const trigger = e.target.closest('.header-filter-trigger');
        const dropdown = trigger.closest('.header-filter-dropdown');
        const options = dropdown.querySelector('.header-filter-options');

        document.querySelectorAll('.header-filter-options').forEach(el => { if (el !== options) el.classList.remove('show'); });

        if (options.classList.contains('show')) {
            options.classList.remove('show');
        } else {
            const rect = trigger.getBoundingClientRect();
            options.style.position = 'fixed';
            options.style.top = (rect.bottom + 2) + 'px';
            options.style.left = rect.left + 'px';
            options.style.width = rect.width + 'px';
            options.style.zIndex = '11000';
            options.classList.add('show');
        }
    }
    // Select Option
    else if (e.target.closest('.header-filter-option')) {
        const option = e.target.closest('.header-filter-option');
        const dropdown = option.closest('.header-filter-dropdown');
        const trigger = dropdown.querySelector('.header-filter-trigger');
        const hiddenInput = dropdown.querySelector('input[type="hidden"]');

        hiddenInput.value = option.dataset.value;
        trigger.textContent = option.dataset.value || 'Todos';
        trigger.classList.toggle('active', option.dataset.value !== '');
        dropdown.querySelector('.header-filter-options').classList.remove('show');

        filterTable(hiddenInput);
    }
    // Close all
    else {
        document.querySelectorAll('.header-filter-options').forEach(el => el.classList.remove('show'));
    }

    // Global Autocomplete Close Logic
    if (!e.target.classList.contains('search-input')) {
        document.querySelectorAll('.autocomplete-results').forEach(el => el.style.display = 'none');
    }
});

// Close dropdowns on scroll to prevent floating issues
window.addEventListener('scroll', () => {
    document.querySelectorAll('.header-filter-options.show').forEach(el => el.classList.remove('show'));
}, true);

// --- GLOBAL TOOLTIP LOGIC ---
const globalTooltip = document.createElement('div');
globalTooltip.id = 'global-tooltip';
document.body.appendChild(globalTooltip);

document.addEventListener('mouseover', (e) => {
    if (e.target.classList.contains('info-tooltip-trigger')) {
        const text = e.target.dataset.tooltip;
        if (!text) return;

        globalTooltip.textContent = text;
        globalTooltip.style.display = 'block';

        // Calcular posición
        const rect = e.target.getBoundingClientRect();
        const tooltipRect = globalTooltip.getBoundingClientRect();

        let top = rect.top - tooltipRect.height - 8; // Por defecto arriba
        let left = rect.left + (rect.width / 2) - (tooltipRect.width / 2); // Centrado

        if (top < 0) top = rect.bottom + 8; // Si no cabe arriba, poner abajo
        if (left < 10) left = 10; // No salir por la izquierda
        if (left + tooltipRect.width > window.innerWidth - 10) left = window.innerWidth - tooltipRect.width - 10; // No salir por la derecha

        globalTooltip.style.top = `${top}px`;
        globalTooltip.style.left = `${left}px`;
        requestAnimationFrame(() => globalTooltip.classList.add('show'));
    }
});

document.addEventListener('mouseout', (e) => {
    if (e.target.classList.contains('info-tooltip-trigger')) {
        globalTooltip.classList.remove('show');
        globalTooltip.style.display = 'none';
    }
});
function renderMigrateAlmasList(containerId, list) {
    const container = document.getElementById(containerId);
    if (!container) return;
    container.innerHTML = '';
    if (!list || list.length === 0) {
        container.innerHTML = '<div style="padding: 10px; color: #999; text-align: center;">No hay discípulos en esta etapa</div>';
        return;
    }
    list.forEach(item => {
        const div = document.createElement('div');
        div.style.display = 'flex';
        div.style.alignItems = 'center';
        div.style.justifyContent = 'space-between';
        div.style.padding = '8px 12px';
        div.style.borderBottom = '1px solid #eee';
        
        div.innerHTML = `
            <div style="display: flex; align-items: center; gap: 8px;">
                <input type="checkbox" class="alma-migrate-chk" data-alma-id="${item.alma_id}" checked style="width:16px; height:16px; cursor:pointer;">
                <span style="font-weight: 500; color: #333;">${item.nombre}</span>
            </div>
            <span style="font-size: 0.85em; background: #e0e0e0; padding: 2px 6px; border-radius: 4px; color: #555;">${item.estatus || 'Sin estado'}</span>
        `;
        container.appendChild(div);
    });
}

window.switchMigrateTab = function(stage) {
    const tabs = ['alcance', 'acompanamiento', 'formacion'];
    tabs.forEach(t => {
        const btn = document.getElementById(`mig-tab-btn-${t}`);
        const content = document.getElementById(`mig-tab-${t}`);
        if (btn) btn.classList.toggle('active', t === stage);
        if (content) {
            content.style.display = t === stage ? 'block' : 'none';
            if (t === stage) {
                content.classList.add('active');
            } else {
                content.classList.remove('active');
            }
        }
    });
};

// --- EVENT DELEGATION FOR TABS ---
document.addEventListener('click', (e) => {
    const tab = e.target.closest('.tab');
    if (tab && tab.dataset.tab) {
        switchTab(tab.dataset.tab);
    }

    const subTab = e.target.closest('.sub-tab');
    if (subTab && subTab.dataset.stage) {
        switchEnlaceSubTab(subTab.dataset.stage);
    }
});
document.getElementById('chk-show-inactive').addEventListener('change', () => {
    loadObreros();
});

document.getElementById('form-edit-obrero-data').onsubmit = async (e) => {
    e.preventDefault();
    const formData = new FormData(e.target);
    const data = Object.fromEntries(formData.entries());
    
    try {
        const resDetails = await api('get_obrero_details', { cedula: data.cedula });
        if (resDetails.status === 'success' && resDetails.info) {
            const currentTerrId = resDetails.info.territorio_id;
            const targetTerrId = data.territorio_id ? parseInt(data.territorio_id) : 18;
            
            if (targetTerrId != currentTerrId) {
                if (resDetails.es_enlace_de) {
                    showAlert(`Este obrero es enlace del territorio ${resDetails.es_enlace_de}, primero debe remover el rol para poder cambiarlo de territorio.`);
                    return;
                }
                if (resDetails.es_mayordomo_de) {
                    showAlert(`Este obrero es mayordomo del territorio ${resDetails.es_mayordomo_de}, primero debe remover el rol para poder cambiarlo de territorio.`);
                    return;
                }
                const totalAlmas = resDetails.alcance.length + resDetails.acompanamiento.length + resDetails.formacion.length;
                if (totalAlmas > 0) {
                    territoryChangeOrigin = 'obrero';
                    currentObreroTerritoryChangeData = {
                        cedula: data.cedula,
                        pin: data.pin,
                        territorio_id: targetTerrId
                    };
                    document.getElementById('mig-tab-btn-alcance').innerHTML = `Alcance (${resDetails.alcance.length})`;
                    document.getElementById('mig-tab-btn-acompanamiento').innerHTML = `Acompañamiento (${resDetails.acompanamiento.length})`;
                    document.getElementById('mig-tab-btn-formacion').innerHTML = `Formación (${resDetails.formacion.length})`;
                    renderMigrateAlmasList('mig-tab-alcance', resDetails.alcance);
                    renderMigrateAlmasList('mig-tab-acompanamiento', resDetails.acompanamiento);
                    renderMigrateAlmasList('mig-tab-formacion', resDetails.formacion);
                    switchMigrateTab('alcance');
                    openModal('modal-migrate-almas-on-territory-change');
                    return;
                }
            }
        }
        
        const res = await api('update_obrero_data', data, 'POST');
        if (res.status === 'success') {
            closeModal('modal-edit-obrero-full');
            loadObreros();
            showToast('Datos del obrero actualizados con éxito.', 'success');
        } else {
            showToast(res.message, 'error');
        }
    } catch (err) {
        showToast('Error al actualizar datos del obrero', 'error');
    }
};
