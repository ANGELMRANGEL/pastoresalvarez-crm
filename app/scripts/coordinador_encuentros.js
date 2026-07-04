document.addEventListener('DOMContentLoaded', () => {
    let currentEncuentro = null;
    let selectedTerritorioId = null;
    let selectedTerritorioNombre = '';
    let almasData = [];

    const territorioListContainer = document.getElementById('territorio-list-container');
    const almasListContainer = document.getElementById('almas-list-container');
    const territorioListDiv = document.getElementById('territorio-list');
    const almasListDiv = document.getElementById('almas-list');
    const backBtn = document.getElementById('back-btn');
    const sectionTitle = document.getElementById('titulo-seccion');
    const detailModal = document.getElementById('detail-modal');
    const modalCloseBtn = detailModal.querySelector('.modal-close-btn');

    function showView(view) {
        territorioListContainer.classList.remove('active');
        almasListContainer.classList.remove('active');
        if (view === 'territorios') {
            territorioListContainer.classList.add('active');
            backBtn.style.display = 'none';
            sectionTitle.textContent = 'Territorios';
        } else if (view === 'almas') {
            almasListContainer.classList.add('active');
            backBtn.style.display = 'block';
            sectionTitle.textContent = selectedTerritorioNombre;
        }
    }

    async function loadTerritorios() {
        territorioListDiv.innerHTML = '<div class="loader"></div>';
        try {
            const res = await fetch('/app/api/modules/api_encuentro_coordinador.php?action=get_territorios');
            const data = await res.json();
            if (data.status === 'error') {
                territorioListDiv.innerHTML = `<p class="error-message">${data.message}</p>`;
                return;
            }

            currentEncuentro = data.encuentro;
            if (!currentEncuentro) {
                territorioListDiv.innerHTML = '<p class="no-data-message">No hay un encuentro activo en este momento.</p>';
                return;
            }

            renderTerritorioList(data.territorios);
        } catch (error) {
            territorioListDiv.innerHTML = '<p class="error-message">Error al conectar con el servidor.</p>';
        }
    }

    function renderTerritorioList(territorios) {
        territorioListDiv.innerHTML = '';
        if (territorios.length === 0) {
            territorioListDiv.innerHTML = '<p class="no-data-message">No hay candidatos en ningún territorio.</p>';
            return;
        }

        territorios.forEach(t => {
            const card = document.createElement('div');
            card.className = 'person-card';
            const inicialTerritorio = t.nombre_territorio ? t.nombre_territorio.charAt(0).toUpperCase() : 'T';
            card.innerHTML = `
                <div class="avatar" style="background-color: #007bff;">${inicialTerritorio}</div>
                <div class="card-info">
                    <div class="name">${t.nombre_territorio}</div>
                    <div class="status">
                        <div class="dots-summary">
                            <span class="dot-item" style="color:#4b6b94;"><span class="dot" style="background-color:#4b6b94;"></span> ${t.count_candidatos}</span>
                            <span class="dot-item" style="color:#007bff;"><span class="dot" style="background-color:#007bff;"></span> ${t.count_participantes}</span>
                            <span class="dot-item" style="color:#2ecc71;"><span class="dot" style="background-color:#2ecc71;"></span> ${t.count_pagados}</span>
                            <span class="dot-item" style="color:#800080;"><span class="dot" style="background-color:#800080;"></span> ${t.count_bautizados}</span>
                        </div>
                    </div>
                </div>
            `;
            card.addEventListener('click', () => {
                selectedTerritorioId = parseInt(t.id_territorio);
                selectedTerritorioNombre = t.nombre_territorio;
                loadAlmasTerritorio();
            });
            territorioListDiv.appendChild(card);
        });
    }

    async function loadAlmasTerritorio() {
        almasListDiv.innerHTML = '<div class="loader"></div>';
        showView('almas');
        try {
            const res = await fetch(`/app/api/modules/api_encuentro_coordinador.php?action=get_almas_territorio&territorio_id=${selectedTerritorioId}`);
            const data = await res.json();
            if (data.status === 'error') {
                almasListDiv.innerHTML = `<p class="error-message">${data.message}</p>`;
                return;
            }
            almasData = data.almas;
            renderAlmasList(almasData);
        } catch (error) {
            almasListDiv.innerHTML = '<p class="error-message">Error al cargar almas.</p>';
        }
    }

    function renderAlmasList(almas) {
        almasListDiv.innerHTML = '';
        if (almas.length === 0) {
            almasListDiv.innerHTML = '<p class="no-data-message">No hay personas registradas para este encuentro.</p>';
            return;
        }

        almas.forEach(alma => {
            const card = document.createElement('div');
            card.className = 'person-card';

            const iniciales = (alma.nombre ? alma.nombre[0] : '') + (alma.apellido ? alma.apellido[0] : '');
            let colorStatus = '#4b6b94'; // Candidato por defecto (Azul grisáceo claro)
            if (alma.confirma == 1) {
                colorStatus = '#007bff'; // Confirmado / Participante
                if (alma.pago && alma.pago !== '') {
                    colorStatus = '#2ecc71'; // Pagado
                }
                if (alma.bautizado == 1) {
                    colorStatus = '#800080'; // Bautizado
                }
            }

            card.innerHTML = `
                <div class="avatar" style="background-color: ${colorStatus};">${iniciales.toUpperCase()}</div>
                <div class="card-info">
                    <div class="name">${alma.nombre} ${alma.apellido}</div>
                    <div class="status">
                        ${alma.confirma == 1 ? 'Participante' : 'Candidato'} 
                        ${alma.pago ? ' | Pago: ' + alma.pago : ''}
                        ${alma.bautizado == 1 ? ' | Bautizado' : ''}
                    </div>
                </div>
            `;

            card.addEventListener('click', () => showAlmaEditModal(alma));
            almasListDiv.appendChild(card);
        });
    }

    function showAlmaEditModal(alma) {
        document.getElementById('modal-name').textContent = `${alma.nombre} ${alma.apellido}`;
        document.getElementById('modal-phone').textContent = alma.telefono || 'No disponible';
        document.getElementById('modal-sexo').textContent = alma.sexo || 'No disponible';
        document.getElementById('modal-edad').textContent = alma.edad ? alma.edad + ' años' : 'No disponible';
        document.getElementById('modal-sector').textContent = alma.sector || 'No disponible';

        // Vincular teléfonos
        const callLink = document.getElementById('call-link');
        const whatsappLink = document.getElementById('whatsapp-link');
        const cleanPhone = alma.telefono ? String(alma.telefono).replace(/[^0-9]/g, '') : '';
        if (cleanPhone) {
            callLink.href = `tel:${cleanPhone}`;
            whatsappLink.href = `https://wa.me/58${cleanPhone.replace(/^0/, '')}`;
            callLink.style.display = 'inline-block';
            whatsappLink.style.display = 'inline-block';
        } else {
            callLink.style.display = 'none';
            whatsappLink.style.display = 'none';
        }

        // Llenar formulario editable
        const selectConfirma = document.getElementById('edit-confirma');
        const selectPago = document.getElementById('edit-pago');
        const inputReferencia = document.getElementById('edit-referencia');
        const selectAsistio = document.getElementById('edit-asistio');
        const selectBautizado = document.getElementById('edit-bautizado');

        selectConfirma.value = alma.confirma;
        selectPago.value = alma.pago;
        inputReferencia.value = alma.referencia;
        selectAsistio.value = alma.asistio;
        selectBautizado.value = alma.bautizado;

        // Toggle referencia visible según pago
        const toggleReferencia = () => {
            const rowRef = document.getElementById('row-referencia');
            if (selectPago.value === 'Transferencia' || selectPago.value === 'Pago Móvil') {
                rowRef.style.display = 'block';
            } else {
                rowRef.style.display = 'none';
            }
        };
        selectPago.onchange = toggleReferencia;
        toggleReferencia();

        // Guardar al enviar
        const btnSave = document.getElementById('btn-save-alma');
        btnSave.onclick = async () => {
            btnSave.disabled = true;
            btnSave.textContent = 'Guardando...';

            const formData = new FormData();
            formData.append('action', 'guardar_alma');
            formData.append('alma_id', alma.alma_id);
            formData.append('confirma', selectConfirma.value);
            formData.append('pago', selectPago.value);
            formData.append('referencia', inputReferencia.value);
            formData.append('asistio', selectAsistio.value);
            formData.append('bautizado', selectBautizado.value);
            formData.append('mentor_cedula', alma.mentor_cedula);

            try {
                const res = await fetch('/app/api/modules/api_encuentro_coordinador.php', {
                    method: 'POST',
                    body: formData
                });
                const result = await res.json();
                if (result.status === 'success') {
                    detailModal.classList.remove('show');
                    // Recargar datos
                    await loadAlmasTerritorio();
                } else {
                    alert('Error al guardar: ' + result.message);
                }
            } catch (error) {
                alert('Error de conexión.');
            } finally {
                btnSave.disabled = false;
                btnSave.textContent = 'GUARDAR CAMBIOS';
            }
        };

        detailModal.classList.add('show');
    }

    backBtn.addEventListener('click', () => {
        showView('territorios');
        loadTerritorios();
    });

    modalCloseBtn.addEventListener('click', () => detailModal.classList.remove('show'));
    detailModal.addEventListener('click', (e) => {
        if (e.target === detailModal) detailModal.classList.remove('show');
    });

    const logoutBtn = document.getElementById('logout-btn');
    if (logoutBtn) {
        logoutBtn.addEventListener('click', () => {
            window.location.href = '/app/api/logout.php';
        });
    }

    const nombreUsuario = sessionStorage.getItem('user_name') || "Coordinador";
    const saludoEl = document.getElementById('saludo-usuario');
    if (saludoEl) saludoEl.textContent = `¡Hola, ${nombreUsuario}!`;

    loadTerritorios();
    showView('territorios');
});
