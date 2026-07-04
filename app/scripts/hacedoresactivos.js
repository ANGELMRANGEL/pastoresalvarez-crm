document.addEventListener('DOMContentLoaded', () => {

    function getInitials(name) {
        if (!name) return '';
        const words = name.split(' ');
        let initials = words.length > 0 && words[0] ? words[0][0] : '';
        if (words.length > 1 && words[words.length - 1]) {
            initials += words[words.length - 1][0];
        }
        return initials.toUpperCase();
    }

    function getColorForName(name) {
        if (!name) return '#ccc';
        const colors = ['#1abc9c', '#2ecc71', '#3498db', '#9b59b6', '#34495e', '#16a085', '#27ae60', '#2980b9', '#8e44ad', '#f1c40f', '#e67e22'];
        let hash = 0;
        for (let i = 0; i < name.length; i++) {
            hash = name.charCodeAt(i) + ((hash << 5) - hash);
        }
        return colors[Math.abs(hash) % colors.length];
    }
    
    async function fetchData(url) {
        const response = await fetch(url);
        if (!response.ok) throw new Error(`Error HTTP: ${response.status}`);
        return await response.json();
    }

    const hacedorListDiv = document.getElementById('hacedor-list');
    const sectionTitle = document.getElementById('titulo-seccion');
    const detailModal = document.getElementById('detail-modal');
    const modalCloseBtn = detailModal.querySelector('.modal-close-btn');

    function showObreroDetailModal(hacedor) {
        const iniciales = getInitials(hacedor.nombre_completo);
        const color = getColorForName(hacedor.nombre_completo);

        document.getElementById('modal-avatar').textContent = iniciales;
        document.getElementById('modal-avatar').style.backgroundColor = color;
        document.getElementById('modal-name').textContent = hacedor.nombre_completo;
        
        const callLink = document.querySelector('#detail-modal #call-link');
        const whatsappLink = document.querySelector('#detail-modal #whatsapp-link');
        const cleanPhone = hacedor.telefono ? String(hacedor.telefono).replace(/[^0-9]/g, '') : '';

        if (cleanPhone) {
            callLink.href = `tel:${cleanPhone}`;
            whatsappLink.href = `https://wa.me/58${cleanPhone.replace(/^0/, '')}`;
            callLink.style.display = 'block';
            whatsappLink.style.display = 'block';
        } else {
            callLink.style.display = 'none';
            whatsappLink.style.display = 'none';
        }
        
        document.getElementById('modal-phone').textContent = hacedor.telefono || 'No disponible';
        document.getElementById('modal-sexo').textContent = hacedor.Sexo || 'No disponible';
        document.getElementById('modal-edad').textContent = hacedor.Edad ? hacedor.Edad + ' años' : 'No disponible';
        document.getElementById('modal-sector').textContent = hacedor.Sector || 'No disponible';

        detailModal.classList.add('show');
    }

    function renderHacedorList(hacedores) {
        hacedorListDiv.innerHTML = '';
        if (!hacedores || hacedores.length === 0) {
            hacedorListDiv.innerHTML = '<p class="no-data-message">No hay hacedores activos.</p>';
            return;
        }

        hacedores.forEach(hacedor => {
            const card = document.createElement('div');
            card.className = 'person-card'; 
            card.dataset.cedula = hacedor.cedula; 

            const iniciales = getInitials(hacedor.nombre_completo);
            const color = getColorForName(hacedor.nombre_completo);
            
            const dots = hacedor.dots || {};
            let summaryHTML = '<div class="dots-summary">';
            if (dots.green > 0) summaryHTML += `<span class="dot-item"><span class="dot dot-green"></span> ${dots.green}</span>`;
            if (dots.yellow > 0) summaryHTML += `<span class="dot-item"><span class="dot dot-yellow"></span> ${dots.yellow}</span>`;
            if (dots.orange > 0) summaryHTML += `<span class="dot-item"><span class="dot dot-orange"></span> ${dots.orange}</span>`;
            if (dots.blue > 0) summaryHTML += `<span class="dot-item"><span class="dot dot-blue"></span> ${dots.blue}</span>`;
            if (dots.red > 0) summaryHTML += `<span class="dot-item"><span class="dot dot-red"></span> ${dots.red}</span>`;
            summaryHTML += '</div>';

            card.innerHTML = `
                <div class="avatar" style="background-color: ${color};">${iniciales}</div>
                <div class="card-info">
                    <div class="name">${hacedor.nombre_completo}</div>
                    <div class="status">${summaryHTML}</div>
                </div>
            `;

            card.addEventListener('click', (e) => {
                e.preventDefault();
                e.stopPropagation();
                showObreroDetailModal(hacedor);
            });

            hacedorListDiv.appendChild(card);
        });
    }

    async function fetchAndRenderHacedores() {
        hacedorListDiv.innerHTML = '<div class="loader"></div>';
        try {
            const hacedores = await fetchData('/app/api/tree/hacedores.php');
            const activeHacedores = hacedores.filter(h => {
                if (h.nombre_completo.toLowerCase().includes('por asignar')) return false;
                const dots = h.dots || {};
                const total = (dots.green || 0) + (dots.yellow || 0) + (dots.orange || 0) + (dots.blue || 0) + (dots.red || 0);
                return total > 0;
            });
            renderHacedorList(activeHacedores);
            sectionTitle.textContent = `Hacedores (${activeHacedores.length})`;
        } catch (error) {
            hacedorListDiv.innerHTML = '<p class="error-message">No se pudo cargar la lista de hacedores.</p>';
            console.error('Error:', error);
        }
    }

    modalCloseBtn.addEventListener('click', () => detailModal.classList.remove('show'));
    detailModal.addEventListener('click', (event) => {
        if (event.target === detailModal) {
            detailModal.classList.remove('show');
        }
    });

    const logoutBtn = document.getElementById('logout-btn');
    if (logoutBtn) {
        logoutBtn.addEventListener('click', () => {
            window.location.href = '../index.html'; 
        });
    }

    const nombreUsuario = sessionStorage.getItem('user_name') || "Coordinador";
    const saludoEl = document.getElementById('saludo-usuario');
    if (saludoEl) saludoEl.textContent = `¡Hola, ${nombreUsuario}!`;

    fetchAndRenderHacedores();
});
