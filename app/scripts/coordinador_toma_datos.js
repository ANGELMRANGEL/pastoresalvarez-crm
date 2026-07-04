(function() {
    let initialData = {
        dates: [],
        hacedores: [],
        rangos: [],
        vias: []
    };
    let currentRecords = [];
    let selectedRecord = null;

    document.addEventListener('DOMContentLoaded', () => {
        init();
    });

    async function init() {
        try {
            await fetchInitialData();
            setupEventListeners();
            if (initialData.dates.length > 0) {
                // Seleccionar automáticamente la última fecha
                const selectEl = document.getElementById('guardia-date-select');
                selectEl.value = initialData.dates[0];
                await fetchGuardiaRecords(initialData.dates[0]);
            } else {
                document.getElementById('candidatos-list').innerHTML = `<p style="text-align: center; color: #666; margin-top: 20px;">No hay guardias registradas.</p>`;
            }
        } catch (error) {
            console.error('Error al inicializar:', error);
            showToast('Error al cargar datos iniciales', 'error');
        }
    }

    async function fetchInitialData() {
        const response = await fetch('api/modules/api_toma_datos_coordinador.php?action=get_initial_data');
        const result = await response.json();
        if (result.status === 'success') {
            initialData = result;
            populateDropdowns();
        } else {
            throw new Error(result.message || 'Error desconocido');
        }
    }

    function populateDropdowns() {
        // 1. Selector de fechas
        const selectDates = document.getElementById('guardia-date-select');
        selectDates.innerHTML = initialData.dates.map(d => {
            const parts = d.split('-');
            const formatted = parts.length === 3 ? `${parts[2]}/${parts[1]}/${parts[0]}` : d;
            return `<option value="${d}">${formatted}</option>`;
        }).join('');

        // 2. Vías de llegada
        const selectVias = document.getElementById('edit-via-llegada');
        selectVias.innerHTML = '<option value="">Seleccione...</option>' + 
            initialData.vias.map(v => `<option value="${v.value}">${v.text}</option>`).join('');

        // 3. Rangos de edad
        const selectRangos = document.getElementById('edit-rango-edad');
        selectRangos.innerHTML = '<option value="">Seleccione...</option>' + 
            initialData.rangos.map(r => `<option value="${r.value}">${r.text}</option>`).join('');

        // 4. Hacedores
        const selectHacedores = document.getElementById('edit-hacedor');
        selectHacedores.innerHTML = '<option value="">Por asignar</option>' + 
            initialData.hacedores.map(h => `<option value="${h.value}">${h.text}</option>`).join('');
    }

    async function fetchGuardiaRecords(fecha) {
        const listContainer = document.getElementById('candidatos-list');
        listContainer.innerHTML = `<p style="text-align: center; color: #666; margin-top: 20px;">Cargando registros...</p>`;
        
        try {
            const response = await fetch(`api/modules/api_toma_datos_coordinador.php?action=get_guardia_records&fecha=${fecha}`);
            const result = await response.json();
            if (result.status === 'success') {
                currentRecords = result.records;
                renderRecords();
            } else {
                showToast(result.message || 'Error al obtener registros', 'error');
            }
        } catch (e) {
            showToast('Error de red al cargar registros', 'error');
        }
    }

    function renderRecords() {
        const listContainer = document.getElementById('candidatos-list');
        if (currentRecords.length === 0) {
            listContainer.innerHTML = `<p style="text-align: center; color: #666; margin-top: 20px;">No hay personas registradas en esta guardia.</p>`;
            return;
        }

        const hacedoresMap = Object.fromEntries(initialData.hacedores.map(h => [h.value, h.text]));

        listContainer.innerHTML = currentRecords.map(item => {
            let colorStatus = '#4b6b94'; // Aún no (azul grisáceo)
            let statusText = 'Aún no';
            const statusVal = parseInt(item.pasa_alcance || 0);
            
            if (statusVal === 1) {
                colorStatus = '#2ecc71'; // Pasó a Alcance (verde)
                statusText = 'Pasó a Alcance';
            } else if (statusVal === 2) {
                colorStatus = '#dc3545'; // No pasa (rojo)
                statusText = 'No pasa';
            }

            const hacedorNombre = hacedoresMap[item.hacedor_cedula] || 'Sin asignar';
            const initials = (item.nombre ? item.nombre[0] : '') + (item.apellido ? item.apellido[0] : '');

            return `
                <div class="person-card" data-id="${item.id}">
                    <div class="avatar" style="background-color: ${colorStatus};">${initials.toUpperCase()}</div>
                    <div class="card-info">
                        <div class="name">${item.nombre} ${item.apellido}</div>
                        <div class="status">
                            Estatus: ${statusText} | Hacedor: ${hacedorNombre}
                        </div>
                    </div>
                </div>
            `;
        }).join('');

        // Añadir listeners a las tarjetas
        listContainer.querySelectorAll('.person-card').forEach(card => {
            card.addEventListener('click', () => {
                const id = parseInt(card.dataset.id);
                const record = currentRecords.find(r => r.id === id);
                if (record) {
                    openModal(record);
                }
            });
        });
    }

    function openModal(record) {
        selectedRecord = record;
        
        document.getElementById('edit-cedula').value = record.cedula || '';
        document.getElementById('edit-nombre').value = record.nombre || '';
        document.getElementById('edit-apellido').value = record.apellido || '';
        document.getElementById('edit-telefono').value = record.telefono || '';
        document.getElementById('edit-sector').value = record.sector || '';
        
        // Mapear vía de llegada
        const viaSelect = document.getElementById('edit-via-llegada');
        // Buscar el valor correcto (puede ser ID o texto en BD)
        let matchedVia = '';
        if (record.via_de_llegada) {
            const found = initialData.vias.find(v => v.value == record.via_de_llegada || v.text.toLowerCase() === record.via_de_llegada.toLowerCase());
            if (found) matchedVia = found.value;
        }
        viaSelect.value = matchedVia;

        document.getElementById('edit-rango-edad').value = record.rango_edad_id || '';
        document.getElementById('edit-hacedor').value = record.hacedor_cedula || '';
        document.getElementById('edit-pasa-alcance').value = record.pasa_alcance || '0';

        // Configurar enlaces telefónicos
        const callLink = document.getElementById('call-link');
        const waLink = document.getElementById('whatsapp-link');

        if (record.telefono) {
            callLink.href = `tel:${record.telefono}`;
            callLink.style.display = 'inline-block';

            let cleanPhone = record.telefono.replace(/\D/g, '');
            if (cleanPhone.startsWith('0')) {
                cleanPhone = '58' + cleanPhone.substring(1);
            }
            waLink.href = `https://wa.me/${cleanPhone}`;
            waLink.style.display = 'inline-block';
        } else {
            callLink.style.display = 'none';
            waLink.style.display = 'none';
        }

        document.getElementById('detail-modal').classList.add('show');
    }

    function closeModal() {
        document.getElementById('detail-modal').classList.remove('show');
        selectedRecord = null;
    }

    function setupEventListeners() {
        // Selector de fechas
        document.getElementById('guardia-date-select').addEventListener('change', (e) => {
            fetchGuardiaRecords(e.target.value);
        });

        // Botón de cerrar modal
        const closeBtn = document.querySelector('.modal-close-btn');
        if (closeBtn) {
            closeBtn.addEventListener('click', closeModal);
        }

        // Overlay cerrar modal
        document.getElementById('detail-modal').addEventListener('click', (e) => {
            if (e.target.id === 'detail-modal') {
                closeModal();
            }
        });

        // Guardar cambios
        document.getElementById('btn-save-td').addEventListener('click', saveChanges);
    }

    async function saveChanges() {
        if (!selectedRecord) return;

        const btn = document.getElementById('btn-save-td');
        const oldText = btn.textContent;
        btn.disabled = true;
        btn.textContent = 'GUARDANDO...';

        const formData = new FormData();
        formData.append('id', selectedRecord.id);
        formData.append('cedula', document.getElementById('edit-cedula').value);
        formData.append('nombre', document.getElementById('edit-nombre').value);
        formData.append('apellido', document.getElementById('edit-apellido').value);
        formData.append('telefono', document.getElementById('edit-telefono').value);
        formData.append('sector', document.getElementById('edit-sector').value);
        formData.append('via_de_llegada', document.getElementById('edit-via-llegada').value);
        formData.append('rango_edad_id', document.getElementById('edit-rango-edad').value);
        formData.append('hacedor_cedula', document.getElementById('edit-hacedor').value);
        formData.append('pasa_alcance', document.getElementById('edit-pasa-alcance').value);

        try {
            const response = await fetch('api/modules/api_toma_datos_coordinador.php?action=guardar_cambios', {
                method: 'POST',
                body: formData
            });
            const result = await response.json();
            
            if (result.status === 'success') {
                showToast(result.message || 'Cambios guardados exitosamente', 'success');
                closeModal();
                // Recargar registros de la guardia actual
                const activeDate = document.getElementById('guardia-date-select').value;
                await fetchGuardiaRecords(activeDate);
            } else {
                showToast(result.message || 'Error al guardar cambios', 'error');
            }
        } catch (e) {
            showToast('Error de red al guardar cambios', 'error');
        } finally {
            btn.disabled = false;
            btn.textContent = oldText;
        }
    }

    function showToast(message, type = 'info') {
        // Reutilizar la función toast global de la app si existe
        if (window.utils && typeof window.utils.showToast === 'function') {
            window.utils.showToast(message, type);
            return;
        }
        
        let container = document.querySelector('.toast-container');
        if (!container) {
            container = document.createElement('div');
            container.className = 'toast-container';
            document.body.appendChild(container);
        }
        const toast = document.createElement('div');
        toast.className = `toast ${type === 'success' ? 'exito' : 'error'} show`;
        toast.textContent = message;
        container.appendChild(toast);
        
        setTimeout(() => {
            toast.classList.remove('show');
            toast.addEventListener('transitionend', () => toast.remove());
        }, 3000);
    }
})();
