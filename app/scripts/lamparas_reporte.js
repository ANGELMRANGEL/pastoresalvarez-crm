/**
 * scripts/lamparas_reporte.js
 * 
 * Lógica de renderizado para el reporte de Lámparas.
 */

(function () {
    function renderLamparasReport(data, level) {
        const personList = document.getElementById('person-list');
        if (!personList) return;

        personList.innerHTML = '';
        personList.style.opacity = '1';

        data.forEach(item => {
            const card = document.createElement('div');
            card.className = 'person-card';

            const iniciales = getInitials(item.nombre);
            const color = getColorForName(item.nombre);

            if (level === 'lamparas_root') {
                // Vista de territorios con sumatorio de semáforos
                const chevron = '<div class="chevron-right">&rsaquo;</div>';
                let pointsSummaryHtml = '';
                let totalPointsHtml = '';

                if (item.counts) {
                    pointsSummaryHtml = `
                        <div class="points-summary-dots">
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

                card.innerHTML = `
                    <div class="avatar" style="background-color: ${color};">${iniciales}</div>
                    <div class="card-info">
                        <div>
                            <div class="name">${item.nombre}</div>
                            <div class="subtext">${item.subtext || 'Territorio'}</div>
                            ${pointsSummaryHtml}
                        </div>
                        ${totalPointsHtml}
                    </div>
                    ${chevron}
                `;

                card.onclick = () => {
                    if (typeof navigationStack !== 'undefined') {
                        navigationStack.push({
                            level: 'lamparas_territorio',
                            title: `Lámparas::${item.nombre}`,
                            apiType: 'lamparas_reporte',
                            territorio_id: item.id_territorio
                        });
                        if (typeof fetchAndRenderData === 'function') {
                            fetchAndRenderData();
                        }
                    }
                };
            } else if (level === 'lamparas_territorio') {
                // Vista de lámparas individuales
                card.className = 'person-card alma-card';
                const dotClass = item.dot_color ? `dot-${item.dot_color}` : 'dot-red';
                const dotHtml = `<span class="dot ${dotClass}"></span>`;

                // Usar nombre del representante de forma principal de forma inteligente (Nombre / Apellido en 2 líneas)
                const repName = item.representante_nombre || 'Sin Representante';
                const listInitials = getInitials(repName);
                const listColor = getColorForName(repName);

                // Aplicar el sistema inteligente (Nombre, Inicial, Apellido con conteo de letras)
                let firstName = '';
                let lastName = '';
                const words = repName.trim().split(/\s+/);
                
                if (words.length <= 2) {
                    firstName = words[0] || '';
                    lastName = words[1] || '';
                } else {
                    firstName = words[0];
                    if (words[1]) {
                        firstName += ' ' + words[1][0].toUpperCase() + '.';
                    }
                    const lastNameWords = words.slice(2);
                    if (lastNameWords[0] && lastNameWords[0].length <= 3) {
                        lastName = lastNameWords.join(' ');
                    } else {
                        lastName = lastNameWords[0] || '';
                    }
                }

                card.innerHTML = `
                    <div class="avatar" style="background-color: ${listColor};">${listInitials}</div>
                    <div class="card-info">
                        <div>
                            <div class="name" style="font-weight: 700;">
                                <span>${firstName}</span>
                                <span>${lastName}${dotHtml}</span>
                            </div>
                            <div class="subtext">${item.nombre}</div>
                        </div>
                    </div>
                `;

                // Almacenar metadatos en dataset para la modal
                card.dataset.latitud = item.latitud || '';
                card.dataset.longitud = item.longitud || '';
                card.dataset.fecha_ultimo_encendido = item.fecha_ultimo_encendido || '';
                card.dataset.representante_nombre = item.representante_nombre || '';
                card.dataset.apellido_familia = item.apellido_familia || '';
                card.dataset.representante_telefono = item.representante_telefono || '';
                card.dataset.id = item.id || '';

                card.onclick = () => {
                    // Mapear datos de lámpara a la estructura que espera la modal de detalle
                    const dummyPerson = {
                        Nombre: item.representante_nombre || item.apellido_familia || 'Lámpara',
                        Apellido: item.apellido_familia ? `Familia ${item.apellido_familia}` : 'Sin apellido',
                        Telefono: item.representante_telefono || '',
                        alma_id: 'lamp_' + item.id,
                        latitud: item.latitud,
                        longitud: item.longitud,
                        fecha_ultimo_encendido: item.fecha_ultimo_encendido,
                        promedio_dias: item.promedio_dias,
                        Estatus: 'Lámpara',
                        is_lampara: true
                    };

                    if (typeof showDetailModal === 'function') {
                        showDetailModal(dummyPerson);
                    }
                };
            }

            personList.appendChild(card);
        });

        // Asegurar que la cabecera actualice el título y conteos correspondientes
        if (typeof updateHeader === 'function') {
            updateHeader(true);
        }
    }

    // Exponer la función globalmente para que render.js la invoque
    window.renderLamparasReport = renderLamparasReport;
})();
