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
window.filterTable = function(input) {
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

document.getElementById('toggleFilterBtn').addEventListener('click', function() {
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
    
    document.querySelector(`.tab[onclick="switchTab('${tabId}')"]`).classList.add('active');
    document.getElementById(`tab-${tabId}`).classList.add('active');
    
    localStorage.setItem('gestion_active_tab', tabId);

    // Update Header Button
    const btn = document.getElementById('header-add-btn');
    if (tabId === 'territorios') {
        btn.style.display = 'block';
        btn.innerText = '+Territorio';
        btn.onclick = () => openTerritoryModal();
    } else if (tabId === 'pastores') {
        btn.style.display = 'block';
        btn.innerText = '+Pastor';
        btn.onclick = () => openPastorModal();
    } else if (tabId === 'obreros') {
        btn.style.display = 'block';
        btn.innerText = '+Crear Obrero';
        btn.onclick = () => openCreateObreroModal();
    } else if (tabId === 'coordinaciones') {
        btn.style.display = 'block';
        btn.innerText = '+Coordinador';
        btn.onclick = () => openCoordinatorModal();
    } else if (tabId === 'usuarios') {
        btn.style.display = 'block';
        btn.innerText = '+Usuario';
        btn.onclick = () => openUserModal('', '', 'Usuario'); // Generic user creation
    } else {
        btn.style.display = 'none';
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
            el.value = '';
            delete el.dataset.userId;
        });
    }
    
    openModal('modal-territory');
}

document.getElementById('form-territory').onsubmit = async (e) => {
    e.preventDefault();
    const formData = new FormData(e.target);
    const data = Object.fromEntries(formData.entries());
    
    const rolesMap = {
        'enlace_alcance_id': 'Enlace Alcance',
        'enlace_acompanamiento_id': 'Enlace Acompañamiento',
        'enlace_formacion_id': 'Enlace Formación'
    };

    // Let's iterate fields and check users
    const fields = [
        { key: 'enlace_alcance_id', role: 'Enlace Alcance', inputId: 'val-enlace-alc', nameId: 'search-enlace-alc' },
        { key: 'enlace_acompanamiento_id', role: 'Enlace Acompañamiento', inputId: 'val-enlace-aco', nameId: 'search-enlace-aco' },
        { key: 'enlace_formacion_id', role: 'Enlace Formación', inputId: 'val-enlace-for', nameId: 'search-enlace-for' }
    ];

    for (let f of fields) {
        const hiddenInput = document.getElementById(f.inputId);
        const cedula = hiddenInput.value;
        const name = document.getElementById(f.nameId).value;
        const existingUserId = hiddenInput.dataset.userId;
        
        if (existingUserId) {
            data[f.key] = existingUserId;
        } else if (cedula && cedula.length > 0) {
            // Check if user exists
            const check = await api('check_user', { cedula });
            if (!check.exists) {
                // Open create user modal and WAIT
                const userId = await openUserModal(cedula, name, f.role);
                if (!userId) {
                    data[f.key] = ''; // Si se cancela la creación, dejar vacío y continuar
                    continue;
                }
                data[f.key] = userId; // Update data with new User ID
            } else {
                data[f.key] = check.user_id; // Update data with existing User ID
            }
        } else {
            data[f.key] = '';
        }
    }

    // Mayordomo just needs cedula
    data['mayordomo_id'] = document.getElementById('val-mayordomo').value;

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
                    <td data-value="${e.territorio || 'Sin Territorio'}">${e.territorio || '<span style="color:#ccc">Sin Territorio</span>'}</td>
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
    const activeTab = document.querySelector(`#tab-enlaces .sub-tab[onclick*="'${stage}'"]`);
    if(activeTab) activeTab.classList.add('active');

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
    terrSelect.innerHTML = '<option value="">Sin Territorio</option>';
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
    const formData = new FormData(e.target);
    formData.append('user_id', document.getElementById('manage-enlace-id').value);
    
    const res = await fetch('gestion.php?ajax_action=update_enlace_full', { method: 'POST', body: formData }).then(r => r.json());
    if (res.status === 'success') {
        closeModal('modal-enlace-manage');
        showToast('Datos actualizados correctamente', 'success');
        loadEnlaces(); // Refresh list in background
        loadTerritories();
        loadUsers();
    } else {
        showToast('Error: ' + res.message, 'error');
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

async function saveTerritoryObreros() {
    const territorioId = document.getElementById('manage-obrero-territorio-id').value;
    
    const assignedList = document.getElementById('list-obrero-assigned');
    const obreros = Array.from(assignedList.children).map(div => div.dataset.cedula);
    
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
    res.data.forEach(o => {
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
            <td data-value="${o.nombre_territorio || 'Sin Territorio'}">${o.nombre_territorio || '<span style="color:#ccc">Sin Territorio</span>'}</td>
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
    terrSelect.innerHTML = '<option value="">Sin Territorio</option>';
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
            <td data-value="${u.nombre_territorio || 'Sin Territorio'}">${u.nombre_territorio || '<span style="color:#ccc">Sin Territorio</span>'}</td>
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
function setupAutocomplete(inputId, hiddenId, resultsId, action = 'search_almas') {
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
                
                if (item.is_obrero == 1) {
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
                };
                results.appendChild(div);
            });
            results.style.display = 'block';
        } else {
            results.style.display = 'none';
        }
    });
}

setupAutocomplete('search-mayordomo', 'val-mayordomo', 'res-mayordomo');
setupAutocomplete('search-enlace-alc', 'val-enlace-alc', 'res-enlace-alc');
setupAutocomplete('search-enlace-aco', 'val-enlace-aco', 'res-enlace-aco');
setupAutocomplete('search-enlace-for', 'val-enlace-for', 'res-enlace-for');
setupAutocomplete('search-coord', 'val-coord-cedula', 'res-coord');
setupAutocomplete('search-pastor', 'val-pastor-cedula', 'res-pastor');
setupAutocomplete('search-user-person', 'new-user-cedula', 'res-user-person');
setupAutocomplete('manage-enlace-search', 'manage-enlace-cedula', 'res-manage-enlace');
setupAutocomplete('search-obrero-alma', 'val-obrero-cedula', 'res-obrero-alma');


function openCreateObreroModal() {
    document.getElementById('form-create-obrero').reset();
    openModal('modal-create-obrero');
}

document.getElementById('form-create-obrero').onsubmit = async function(e) {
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
    
    select.innerHTML = '<option value="">Sin Territorio</option>';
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
        } else {
            if (roleInput) roleInput.style.display = 'block';
            document.getElementById('edit-user-role-select').style.display = 'none';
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

document.getElementById('form-create-user').onsubmit = async (e) => {
    e.preventDefault();
    const formData = new FormData(e.target);
    const data = Object.fromEntries(formData.entries());
    const userId = e.target.dataset.userId;
    
    // If role select is visible, use that
    if (document.getElementById('edit-user-role-select').style.display !== 'none') {
        data.rol = document.getElementById('edit-user-role-select').value;
    }
    
    // Add territory_id from the new select
    const territorySelect = document.getElementById('new-user-territory');
    if (territorySelect) {
        data.territorio_id = territorySelect.value;
    }

    try {
        let res;
        if (isEditingObrero) {
            // Special handling for Obrero update
            data.cedula = document.getElementById('editing-obrero-cedula').value;
            res = await api('update_obrero_data', data, 'POST');
        }
        else if (isEditingUser || (userId && userId !== '')) {
            data.id = userId;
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
            
            // Refresh all relevant lists to maintain reactivity across tabs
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

document.getElementById('form-edit-obrero-data').onsubmit = async (e) => {
    e.preventDefault();
    const formData = new FormData(e.target);
    const data = Object.fromEntries(formData.entries());
    
    const res = await api('update_obrero_data', data, 'POST');
    if (res.status === 'success') {
        closeModal('modal-edit-obrero-full');
        showToast('Datos actualizados', 'success');
        loadObreros();
        loadTerritories();
    } else showToast('Error: ' + res.message, 'error');
};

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
function showConfirm(message, callback) {
    document.getElementById('confirmMessage').textContent = message;
    document.getElementById('confirmModal').classList.add('show');
    confirmCallback = callback;
}
function closeConfirmModal() {
    document.getElementById('confirmModal').classList.remove('show');
    confirmCallback = null;
}
document.getElementById('confirmActionBtn').onclick = function() {
    if (confirmCallback) confirmCallback();
    closeConfirmModal();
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
document.addEventListener('click', function(e) {
    // Toggle Dropdown
    if (e.target.closest('.header-filter-trigger')) {
        e.stopPropagation();
        const trigger = e.target.closest('.header-filter-trigger');
        const dropdown = trigger.closest('.header-filter-dropdown');
        const options = dropdown.querySelector('.header-filter-options');
        
        document.querySelectorAll('.header-filter-options').forEach(el => { if(el !== options) el.classList.remove('show'); });
        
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