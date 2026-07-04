<?php
require_once '../includes/auth_check.php';
require_once '../includes/db_connection.php';

// Título y enlace de retorno estándar
$page_title = 'MAPA DE LA RED';
$back_link = 'dashboard.php';

// Consultar familias para el mapa
$familias = [];
try {
    // Consultar familias y sus supervisores (Obreros) según la jerarquía de etapas + Territorio
    $sql = "SELECT 
                F.id, 
                F.apellido_familia, 
                F.representante_nombre, 
                F.representante_telefono, 
                F.latitud, 
                F.longitud, 
                F.es_mayordomo,
                F.es_familiar,
                F.es_congregacional,
                -- Obtener el territorio_id dinámico de las tablas de etapa
                COALESCE(
                    (SELECT ea.territorio_id FROM ETAPA_ALCANCE ea JOIN ALMAS a ON ea.alma_id = a.alma_id WHERE a.cedula = F.representante_cedula AND ea.estatus_alcance_id NOT IN (4,5) LIMIT 1),
                    (SELECT eac.territorio_id FROM ETAPA_ACOMPANAMIENTO eac JOIN ALMAS a ON eac.alma_id = a.alma_id WHERE a.cedula = F.representante_cedula AND eac.estatus_acompanamiento_id NOT IN (5,6,7,8) LIMIT 1),
                    (SELECT ef.territorio_id FROM ETAPA_FORMACION ef JOIN ALMAS a ON ef.alma_id = a.alma_id WHERE a.cedula = F.representante_cedula AND ef.estatus_formacion_id NOT IN (3,4,5) LIMIT 1),
                    F.territorio_id
                ) AS territorio_id,
                -- Obtener el nombre del territorio dinámico
                (SELECT T.territorio FROM TERRITORIOS T WHERE T.id_territorio = COALESCE(
                    (SELECT ea.territorio_id FROM ETAPA_ALCANCE ea JOIN ALMAS a ON ea.alma_id = a.alma_id WHERE a.cedula = F.representante_cedula AND ea.estatus_alcance_id NOT IN (4,5) LIMIT 1),
                    (SELECT eac.territorio_id FROM ETAPA_ACOMPANAMIENTO eac JOIN ALMAS a ON eac.alma_id = a.alma_id WHERE a.cedula = F.representante_cedula AND eac.estatus_acompanamiento_id NOT IN (5,6,7,8) LIMIT 1),
                    (SELECT ef.territorio_id FROM ETAPA_FORMACION ef JOIN ALMAS a ON ef.alma_id = a.alma_id WHERE a.cedula = F.representante_cedula AND ef.estatus_formacion_id NOT IN (3,4,5) LIMIT 1),
                    F.territorio_id
                )) AS nombre_territorio,
                -- El vínculo va estrictamente al Mayordomo del Territorio activo
                TMAY.latitud as supervisor_lat,
                TMAY.longitud as supervisor_lng,
                TMAY.representante_nombre as supervisor_nombre
            FROM LAMPARAS F
            -- Búsqueda del Mayordomo usando el territorio_id dinámico y activo
            LEFT JOIN LAMPARAS TMAY ON TMAY.es_mayordomo = 1 AND TMAY.territorio_id = COALESCE(
                (SELECT ea.territorio_id FROM ETAPA_ALCANCE ea JOIN ALMAS a ON ea.alma_id = a.alma_id WHERE a.cedula = F.representante_cedula AND ea.estatus_alcance_id NOT IN (4,5) LIMIT 1),
                (SELECT eac.territorio_id FROM ETAPA_ACOMPANAMIENTO eac JOIN ALMAS a ON eac.alma_id = a.alma_id WHERE a.cedula = F.representante_cedula AND eac.estatus_acompanamiento_id NOT IN (5,6,7,8) LIMIT 1),
                (SELECT ef.territorio_id FROM ETAPA_FORMACION ef JOIN ALMAS a ON ef.alma_id = a.alma_id WHERE a.cedula = F.representante_cedula AND ef.estatus_formacion_id NOT IN (3,4,5) LIMIT 1),
                F.territorio_id
            )
            WHERE F.latitud IS NOT NULL AND F.longitud IS NOT NULL";

    $result = $conn->query($sql);
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $familias[] = $row;
        }
    }

    // Obtener lista de todos los Mayordomos para el selector
    $mayordomos_list = [];
    $sql_m = "SELECT id, representante_nombre, territorio_id FROM LAMPARAS WHERE es_mayordomo = 1 ORDER BY representante_nombre ASC";
    $res_m = $conn->query($sql_m);
    while ($m = $res_m->fetch_assoc()) {
        $mayordomos_list[] = $m;
    }

} catch (Exception $e) {
    error_log("Error en familias_mesa: " . $e->getMessage());
}

$familias_json = json_encode($familias);
$mayordomos_json = json_encode($mayordomos_list);

require_once '../includes/sidebar.php';
?>

<link rel="stylesheet" href="../assets/css/tablas.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.css" />

<link rel="stylesheet" href="assets/css/gestion.css">
<style>
    /* Estilos específicos para integrar el mapa en el layout estándar */
    #map-wrapper {
        flex: 1;
        display: flex;
        flex-direction: column;
        margin-top: 10px;
    }

    #map-container {
        flex: 1;
        min-height: 500px;
        height: calc(100vh - 180px);
        width: 100%;
        border: 1px solid #ccc;
        border-radius: 8px;
        box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
    }


    /* --- CLONACIÓN EXACTA ESTILO PLATAFORMASION --- */
    .leaflet-popup-content-wrapper {
        padding: 5px !important;
        border-radius: 8px !important;
    }
    .leaflet-popup-content {
        margin: 12px !important;
        font-family: 'Inter', sans-serif;
        font-size: 0.9em;
        line-height: 1.4;
    }
    .popup-clon {
        min-width: 220px;
    }
    .popup-header-clon {
        display: flex; 
        justify-content: space-between; 
        align-items: center; 
        margin-bottom: 4px;
    }
    .popup-header-clon strong {
        font-size: 1.0rem;
        color: #1a202c;
        flex-grow: 1;
    }
    .badge-clon {
        display: inline-block;
        padding: 2px 8px;
        border-radius: 4px;
        font-size: 10px;
        font-weight: 800;
        text-transform: uppercase;
        color: white;
        background: #3182ce;
        margin-bottom: 5px;
    }
    .badge-mayordomo-clon { background: #3182ce; } /* Azul */
    .badge-lampara-clon { background: #ecc94b; color: #744210; } /* Amarillo/Oro */
    .badge-familia-clon { background: #e53e3e; } /* Rojo */

    .popup-body-clon {
        margin-bottom: 8px;
    }
    .popup-body-clon small {
        color: #555;
        display: block;
    }

    .popup-footer-clon {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-top: 8px;
        border-top: 1px solid #eee;
        padding-top: 8px;
    }
    .btn-ir-clon {
        font-weight: bold;
        color: white !important;
        background-color: #007bff;
        padding: 4px 12px;
        border-radius: 5px;
        text-decoration: none;
    }
    .btn-ir-clon:hover { background-color: #0056b3; }

    .btn-delete-clon {
        color: #e53e3e !important;
        font-size: 0.8em;
        text-decoration: none;
        cursor: pointer;
        background: none;
        border: none;
        padding: 4px 8px;
        font-weight: bold;
    }
    .btn-delete-clon:hover {
        text-decoration: underline;
    }

    .tel-link-clon {
        color: #007bff;
        text-decoration: none;
    }

    /* Selector dentro del popup */
    .mayordomo-selector-clon {
        padding: 4px;
        border-radius: 5px;
        border: 1px solid #ccc;
        width: 100%;
        margin-top: 5px;
        font-size: 0.85em;
    }

    /* Alineación a la derecha para los controles del mapa */
    .leaflet-control-layers-list {
        text-align: right;
    }
    .leaflet-control-layers-overlays label {
        display: flex;
        flex-direction: row-reverse;
        justify-content: flex-end;
        align-items: center;
        gap: 10px;
        cursor: pointer;
    }
    .leaflet-control-layers-overlays input {
        margin: 0;
    }

    /* Estilos para los indicadores de la leyenda */
    .legend-icon {
        display: inline-block;
        width: 12px;
        height: 12px;
        border-radius: 50%;
        border: 1px solid rgba(0,0,0,0.2);
    }
    .legend-icon.blue { background: #3182ce; }
    .legend-icon.yellow { background: #ecc94b; }
    .legend-icon.red { background: #e53e3e; }
    .legend-line {
        display: inline-block;
        width: 20px;
        height: 0px;
        border-top: 2px dashed #e53e3e;
        vertical-align: middle;
    }
</style>

<div class="container container--compact">
    <div class="page-header">
        <a href="<?php echo $back_link; ?>" class="btn-back">⬅</a>
        <div class="page-title-wrapper">
            <h1><?php echo mb_strtoupper($page_title); ?></h1>
            <span class="record-counter">
                <?php echo count($familias); ?> LOCALIZADAS
            </span>
        </div>
            <button id="btnSyncTerritorios" class="btn-action" style="background: #2b6cb0; color: white; border: none; padding: 10px 15px; border-radius: 8px; font-weight: bold; cursor: pointer; display: flex; align-items: center; gap: 8px;">
                <i class="fas fa-sync-alt"></i> Sincronizar Territorios
            </button>
    </div>

    <div id="map-wrapper">
        <div id="map-container"></div>
    </div>
</div>

<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"
    integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
<script>
    document.addEventListener('DOMContentLoaded', () => {
        const familias = <?php echo $familias_json; ?>;
        const mayordomos = <?php echo $mayordomos_json; ?>;

        const MayordomoIcon = new L.Icon({
            iconUrl: 'https://raw.githubusercontent.com/pointhi/leaflet-color-markers/master/img/marker-icon-2x-blue.png',
            shadowUrl: null,
            iconSize: [25, 41],
            iconAnchor: [12, 41],
            popupAnchor: [1, -34]
        });

        const LamparaIcon = new L.Icon({
            iconUrl: 'https://raw.githubusercontent.com/pointhi/leaflet-color-markers/master/img/marker-icon-2x-gold.png',
            shadowUrl: null,
            iconSize: [19, 31],
            iconAnchor: [9, 31],
            popupAnchor: [1, -34]
        });

        const FamiliaIcon = new L.Icon({
            iconUrl: 'https://raw.githubusercontent.com/pointhi/leaflet-color-markers/master/img/marker-icon-2x-red.png',
            shadowUrl: null,
            iconSize: [12, 20],
            iconAnchor: [6, 20],
            popupAnchor: [1, -34]
        });

        // Coordenadas base
        let center = [10.247, -67.595];
        let zoom = 13;

        const map = L.map('map-container').setView(center, zoom);

        // Capas para marcadores y líneas
        const layerMayordomos = L.layerGroup().addTo(map);
        const layerLamparas = L.layerGroup().addTo(map);
        const layerFamilias = L.layerGroup().addTo(map);
        const connectionLines = L.layerGroup().addTo(map);

        // Usar servidor estándar de OSM (más robusto globalmente)
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 19,
            attribution: '© OpenStreetMap contributors'
        }).addTo(map);

        const markers = [];

        familias.forEach(f => {
            const lat = parseFloat(f.latitud);
            const lng = parseFloat(f.longitud);
            const isMayordomo = parseInt(f.es_mayordomo) === 1;
            const isLampara = parseInt(f.es_congregacional) === 1;
            const isFamiliar = parseInt(f.es_familiar) === 1;

            if (isNaN(lat) || isNaN(lng)) return;

            let markerOptions = {};
            let rolText = 'Hogar Familiar';
            let badgeClass = 'badge-familia-clon';

            let currentLayer = layerFamilias;

            if (isMayordomo) {
                markerOptions.icon = MayordomoIcon;
                rolText = 'Mayordomo: ' + (f.nombre_territorio || 'Coordinador');
                badgeClass = 'badge-mayordomo-clon';
                currentLayer = layerMayordomos;
            } else if (isLampara) {
                markerOptions.icon = LamparaIcon;
                rolText = 'Lámpara Congregacional';
                badgeClass = 'badge-lampara-clon';
                currentLayer = layerLamparas;
            } else {
                markerOptions.icon = FamiliaIcon;
            }

            const marker = L.marker([lat, lng], markerOptions).addTo(currentLayer);

            // Dibujar línea si tiene supervisor con coordenadas (y no es el Pastor Juan para evitar saturar el mapa)
            const isPastorSupervisor = f.supervisor_nombre && (f.supervisor_nombre.includes('Juan') || f.supervisor_nombre.includes('Luís'));
            if (f.supervisor_lat && f.supervisor_lng && !isMayordomo && !isPastorSupervisor) {
                const sLat = parseFloat(f.supervisor_lat);
                const sLng = parseFloat(f.supervisor_lng);

                if (!isNaN(sLat) && !isNaN(sLng)) {
                    // console.log(`Dibujando vínculo: ${f.representante_nombre} -> ${f.supervisor_nombre}`);
                    L.polyline([
                        [lat, lng],
                        [sLat, sLng]
                    ], {
                        color: '#e53e3e',
                        weight: 1,
                        opacity: 0.7,
                        dashArray: '5, 5',
                        interactive: false
                    }).addTo(connectionLines);
                }
            }


            const popupContent = `
                <div class="popup-clon">
                    <div class="popup-header-clon">
                        <div class="badge-clon ${badgeClass}">${rolText}</div>
                    </div>
                    <strong>${f.apellido_familia}</strong>
                    <div class="popup-body-clon">
                        <small>Rep: ${f.representante_nombre}</small>
                        
                        ${!isMayordomo ? `
                            <label style="font-size: 0.8em; margin-top: 5px; display: block;">Asignar Coordinador Territorial:</label>
                            <select class="mayordomo-selector-clon" data-familia-id="${f.id}">
                                <option value="">-- Sin Mayordomo --</option>
                                ${mayordomos.map(m => `
                                    <option value="${m.territorio_id}" ${parseInt(m.territorio_id) === parseInt(f.territorio_id) ? 'selected' : ''}>
                                        ${m.representante_nombre} (T-${m.territorio_id})
                                    </option>
                                `).join('')}
                            </select>
                        ` : ''}
                    </div>
                    <div class="popup-footer-clon">
                        <button class="btn-delete-clon" data-id="${f.id}">Borrar</button>
                        <a href="https://www.google.com/maps/dir/?api=1&destination=${lat},${lng}" target="_blank" class="btn-ir-clon">
                            Ir
                        </a>
                    </div>
                </div>
            `;

            marker.bindPopup(popupContent);
            markers.push(marker);
        });

        // Manejar cambio de Mayordomo vía AJAX
        document.addEventListener('change', async (e) => {
            if (e.target.classList.contains('mayordomo-selector-clon')) {
                const familiaId = e.target.dataset.familiaId;
                const territorioId = e.target.value;
                const selectElement = e.target;

                selectElement.disabled = true;

                try {
                    const formData = new FormData();
                    formData.append('familia_id', familiaId);
                    formData.append('territorio_id', territorioId);

                    const response = await fetch('api/api_update_familia_territorio.php', {
                        method: 'POST',
                        body: formData
                    });

                    const result = await response.json();
                    if (result.success) {
                        // Recargar la página para ver los cambios en las líneas
                        // (Podríamos mover la línea dinámicamente, pero recargar es más seguro para los datos)
                        location.reload();
                    } else {
                        alert('Error: ' + result.message);
                        selectElement.disabled = false;
                    }
                } catch (error) {
                    console.error('Error al actualizar:', error);
                    alert('Error de conexión.');
                    selectElement.disabled = false;
                }
            }
        });

        // Manejar Borrado de Registro
        document.addEventListener('click', async (e) => {
            if (e.target.classList.contains('btn-delete-clon')) {
                const id = e.target.dataset.id;
                if (!confirm('¿Estás seguro de que deseas eliminar este registro permanentemente?')) return;

                e.target.disabled = true;
                e.target.innerText = '...';

                try {
                    const formData = new FormData();
                    formData.append('id', id);

                    const response = await fetch('api/api_delete_lampara.php', {
                        method: 'POST',
                        body: formData
                    });

                    const result = await response.json();
                    if (result.success) {
                        location.reload();
                    } else {
                        alert('Error: ' + result.message);
                        e.target.disabled = false;
                        e.target.innerText = 'Borrar';
                    }
                } catch (error) {
                    console.error('Error:', error);
                    alert('Error de conexión.');
                    e.target.disabled = false;
                    e.target.innerText = 'Borrar';
                }
            }
        });

        if (markers.length > 0) {
            const group = new L.featureGroup(markers);
            map.fitBounds(group.getBounds().pad(0.1));
        }

        // Añadir control de capas para pines y líneas con indicadores visuales
        const overlays = {
            'Mayordomos <span class="legend-icon blue"></span>': layerMayordomos,
            'Lámparas <span class="legend-icon yellow"></span>': layerLamparas,
            'Familias <span class="legend-icon red"></span>': layerFamilias,
            'Vínculos <span class="legend-line"></span>': connectionLines
        };

        L.control.layers(null, overlays, { collapsed: false, position: 'topleft' }).addTo(map);

        // Manejar Sincronización Masiva de Territorios
        const btnSync = document.getElementById('btnSyncTerritorios');
        if (btnSync) {
            btnSync.addEventListener('click', async () => {
                if (!confirm('¿Deseas sincronizar los territorios de todas las lámparas basándote en la jerarquía de obreros?')) return;

                const originalContent = btnSync.innerHTML;
                btnSync.disabled = true;
                btnSync.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Sincronizando...';

                try {
                    const response = await fetch('api/api_sync_lamparas_territorios.php');
                    const result = await response.json();
                    
                    if (result.success) {
                        alert(result.message);
                        location.reload();
                    } else {
                        alert('Error: ' + result.message);
                        btnSync.disabled = false;
                        btnSync.innerHTML = originalContent;
                    }
                } catch (error) {
                    console.error('Error:', error);
                    alert('Error de conexión al servidor.');
                    btnSync.disabled = false;
                    btnSync.innerHTML = originalContent;
                }
            });
        }

        // Forzar recalcular tamaño para evitar áreas grises
        setTimeout(() => { map.invalidateSize(); }, 400);
    });
</script>

<?php
require_once '../includes/footer.php';
?>