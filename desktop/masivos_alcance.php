<?php
require_once '../includes/auth_check.php';

// Roles permitidos para esta página
$allowed_roles = ['Admin', 'Pastor', 'Coordinador Toma de Datos', 'Coordinador de Alcance','Coordinador de Enlace']; // Adjust roles as needed
if (!isset($_SESSION['role']) || !in_array($_SESSION['role'], $allowed_roles)) {
    header("location: dashboard.php");
    exit;
}

ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once '../includes/db_connection.php';

$page_title = 'REGISTRO MASIVO PARA ALCANCE';
$mensaje = '';
$error = '';
$back_link = 'dashboard.php';

// Lógica para obtener datos para los dropdowns
$dropdown_data = [];

try {
    // ***** CORRECTED QUERY *****
    // Obtener los hacedores para el dropdown
    $stmt_obreros = $conn->prepare("SELECT O.cedula, CONCAT(SUBSTRING_INDEX(A.nombre, ' ', 1), IF(LOCATE(' ', A.nombre) > 0, CONCAT(' ', SUBSTR(TRIM(SUBSTR(A.nombre, LOCATE(' ', A.nombre) + 1)), 1, 1)), ''), ' ', IF(LENGTH(SUBSTRING_INDEX(A.apellido, ' ', 1)) <= 3, SUBSTRING_INDEX(A.apellido, ' ', 2), SUBSTRING_INDEX(A.apellido, ' ', 1))) AS nombre_completo 
                                    FROM OBREROS O JOIN ALMAS A ON O.cedula = A.cedula 
                                    WHERE O.hacedor = 1 AND O.Activo = 1 ORDER BY nombre_completo");
     if (!$stmt_obreros) throw new Exception("Error preparing hacedores: " . $conn->error);
    $stmt_obreros->execute();
    $result_obreros = $stmt_obreros->get_result();
    $dropdown_data['hacedores_list'] = $result_obreros->fetch_all(MYSQLI_ASSOC);
    $stmt_obreros->close();
    // ***** END CORRECTION *****

    // Obtener los rangos de edad para el dropdown
    $stmt_rangos_edad = $conn->prepare("SELECT id, rango FROM RANGO_EDAD ORDER BY id");
    if (!$stmt_rangos_edad) throw new Exception("Error preparing rangos edad: " . $conn->error);
    $stmt_rangos_edad->execute();
    $result_rangos_edad = $stmt_rangos_edad->get_result();
    $dropdown_data['rangos_edad_list'] = $result_rangos_edad->fetch_all(MYSQLI_ASSOC);
    $stmt_rangos_edad->close();

    // Obtener las vías de llegada para el dropdown
    $stmt_vias_llegada = $conn->prepare("SELECT id, nombre FROM VIA_LLEGADA_ALCANCE ORDER BY nombre");
    if (!$stmt_vias_llegada) throw new Exception("Error preparing vias llegada: " . $conn->error);
    $stmt_vias_llegada->execute();
    $result_vias_llegada = $stmt_vias_llegada->get_result();
    $dropdown_data['vias_llegada_list'] = $result_vias_llegada->fetch_all(MYSQLI_ASSOC);
    $stmt_vias_llegada->close();

} catch (Exception $e) {
    $error = "Error al cargar los datos: " . $e->getMessage();
     error_log("Error loading dropdown data for masivos_alcance: " . $e->getMessage()); // Log error
}

require_once '../includes/sidebar.php';
?>
<link rel="stylesheet" href="../assets/css/tablas.css">

<style>
  .toast-container {
        position: fixed;
        top: 20px;
        right: 20px;
        z-index: 1055;
        display: flex;
        flex-direction: column;
        gap: 10px;
    }
    .toast {
        background-color: #333;
        color: #fff;
        padding: 15px 20px;
        border-radius: 5px;
        box-shadow: 0 2px 10px rgba(0,0,0,0.2);
        opacity: 0;
        transition: opacity 0.3s, transform 0.3s;
        transform: translateY(-20px);
    }
    .toast.show {
        opacity: 1;
        transform: translateY(0);
    }
    .toast.exito { background-color: #28a745; }
    .toast.error { background-color: #dc3545; }
    .toast.info { background-color: #17a2b8; }
    .content-area { padding: 0px; }
 /* --- */

/* Estilos para la Modal (Diseño de 3 Columnas) */
#contactModal .modal-content {
    max-width: 1100px;
    width: 95%;
    max-height: 95vh;
    overflow-y: auto;
    padding: 1.5rem;
    border-radius: 12px;
    box-shadow: 0 4px 15px rgba(0, 0, 0, 0.15);
    background-color: #ffffff;
    text-align: left;
}

.modal-header {
    text-align: center;
    margin-bottom: 1rem;
}

.modal-header h2 {
    font-size: 1.4rem;
    color: #333;
    border-bottom: 2px solid #eee;
    padding-bottom: 0.5rem;
}

.modal-body {
    display: flex;
    flex-direction: column;
    gap: 1rem;
}

.modal-grid-3 {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 2rem;
    align-items: start;
}

@media (max-width: 900px) {
    .modal-grid-3 {
        grid-template-columns: 1fr;
        gap: 1.5rem;
    }
    #contactModal .modal-content {
        max-height: 90vh;
    }
    .modal-column:not(:last-child) {
        border-right: none !important;
        padding-right: 0 !important;
        border-bottom: 1px solid #d7d7d7;
        padding-bottom: 1rem;
    }
}

.modal-column {
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
}

.modal-column:not(:last-child) {
    border-right: 1px solid #d7d7d7;
    padding-right: 1rem;
}

.modal-section-title {
    font-size: 1.05rem;
    font-weight: 600;
    color: #007bff;
    border-bottom: 2px solid #eef2f5;
    padding-bottom: 0.25rem;
    margin-bottom: 0.5rem;
    text-align: left;
}

.form-row {
    display: flex;
    flex-direction: row;
    flex-wrap: nowrap;
    gap: 0.75rem;
    margin-bottom: 0px !important;
    justify-content: flex-start;
}

.form-group {
    display: flex;
    flex-direction: column;
    flex: 1 1 calc(50% - 0.375rem);
    margin-bottom: 0px !important;
}

.form-group.w-100 {
    flex: 1 1 100%;
}

.form-group label {
    margin-bottom: 0.25rem;
    font-size: 0.8rem;
    color: #555;
    font-weight: 500;
    text-align: left;
}

.form-group input[type="text"],
.form-group input[type="date"],
.form-group input[type="email"],
.form-group select,
.form-group textarea {
    width: 100%;
    padding: 0.45rem 0.6rem;
    border: 1px solid #ddd;
    border-radius: 4px;
    font-size: 0.85rem;
    transition: border-color 0.3s;
    box-sizing: border-box;
    height: 36px;
}

.form-group input:focus,
.form-group select:focus,
.form-group textarea:focus {
    outline: none;
    border-color: #007bff;
}

.modal-footer {
    display: flex;
    justify-content: flex-end;
    gap: 0.75rem;
    margin-top: 1.25rem;
    border-top: 1px solid #eee;
    padding-top: 0.75rem;
}

.modal-footer .btn {
    padding: 0.5rem 1.2rem;
    border: none;
    border-radius: 4px;
    font-weight: 600;
    cursor: pointer;
    transition: background-color 0.3s, color 0.3s;
    font-size: 0.85rem;
}

.btn-cancel {
    background-color: #ccc;
    color: #333;
}

.btn-cancel:hover {
    background-color: #bbb;
}

.btn-primary {
    background-color: #007bff;
    color: white;
}

.btn-primary:hover {
    background-color: #0056b3;
}

.btn-cancel {
    background-color: #ccc;
    color: #333;
}

.btn-cancel:hover {
    background-color: #bbb;
}

.btn-primary {
    background-color: #007bff;
    color: white;
}

.btn-primary:hover {
    background-color: #0056b3;
}
</style>

<div class="container container--compact">
    <div class="page-header">
        <a href="<?php echo $back_link; ?>" class="btn-back">⬅</a>
        <div class="page-title-container">
            <h1><?php echo htmlspecialchars($page_title); ?></h1>
            <p id="record-count" class="record-counter"></p>
        </div>
        <div class="button-header">
             <button id="add-contact-btn" class="btn btn-secondary">➕ Añadir Contacto</button> <button id="submit-all-btn" class="btn btn-primary" style="display:none;">Guardar Registros</button>
        </div>
    </div>

    <?php if (!empty($error)): ?><div class="mensaje error"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>
    <?php if (!empty($mensaje)): ?><div class="mensaje exito"><?php echo htmlspecialchars($mensaje); ?></div><?php endif; ?>

    <div class="table-container">
        <form id="bulk-entry-form">
            <table class="excel-style" id="bulk-entry-table">
                 <thead>
                    <tr>
                        <th style="width: 40px;"></th>
                        <th>Cédula</th>
                        <th>Nombre</th>
                        <th>Apellido</th>
                        <th>Teléfono</th>
                        <th>Vía de Llegada</th>
                        <th>Hacedor</th>
                        <th>Petición</th> 
                    </tr>
                </thead>
                <tbody id="table-body">
                </tbody>
            </table>
        </form>
    </div>
</div>

<div id="contactModal" class="modal-overlay">
    <div class="modal-content">
        <form id="contactForm">
            <div class="modal-header">
                <h2>Añadir Contacto (Alcance)</h2>
            </div>
            <div class="modal-body">
                <div class="modal-grid-3">
                    <!-- Columna 1: Datos Personales -->
                    <div class="modal-column">
                        <div class="modal-section-title">Datos Personales</div>
                        <div class="form-row">
                            <div class="form-group">
                                <label for="modal_cedula">Cédula</label>
                                <input type="text" id="modal_cedula" name="cedula">
                            </div>
                            <div class="form-group">
                                <label for="modal_sexo">Sexo</label>
                                <select id="modal_sexo" name="sexo" required>
                                    <option value="" disabled selected>Seleccione</option>
                                    <option value="Masculino">Masculino</option>
                                    <option value="Femenino">Femenino</option>
                                </select>
                            </div>
                        </div>
                        <div class="form-row">
                            <div class="form-group">
                                <label for="modal_nombre">Nombre</label>
                                <input type="text" id="modal_nombre" name="nombre" required>
                            </div>
                            <div class="form-group">
                                <label for="modal_apellido">Apellido</label>
                                <input type="text" id="modal_apellido" name="apellido" required>
                            </div>
                        </div>
                        <div class="form-row">
                            <div class="form-group">
                                <label for="modal_edad">Edad (Rango)</label>
                                <select id="modal_edad" name="edad">
                                    <option value="" disabled selected>Seleccione</option>
                                    <?php foreach ($dropdown_data['rangos_edad_list'] as $rango): ?>
                                        <option value="<?php echo htmlspecialchars($rango['id']); ?>"><?php echo htmlspecialchars($rango['rango']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="form-group">
                                <label for="modal_fecha_nacimiento">F. Nacimiento</label>
                                <input type="date" id="modal_fecha_nacimiento" name="fecha_nacimiento">
                            </div>
                        </div>
                        <div class="form-row">
                            <div class="form-group">
                                <label for="modal_telefono">Teléfono</label>
                                <input type="text" id="modal_telefono" name="telefono">
                            </div>
                            <div class="form-group">
                                <label for="modal_correo">Correo Electrónico</label>
                                <input type="email" id="modal_correo" name="correo">
                            </div>
                        </div>
                        <div class="form-row">
                            <div class="form-group">
                                <label for="modal_nivel_de_estudio">Nivel de Estudio</label>
                                <input type="text" id="modal_nivel_de_estudio" name="nivel_de_estudio">
                            </div>
                            <div class="form-group">
                                <label for="modal_oficio_emprendimiento">Oficio / Emprendimiento</label>
                                <input type="text" id="modal_oficio_emprendimiento" name="oficio_emprendimiento">
                            </div>
                        </div>
                        <input type="hidden" id="modal_profesion" name="profesion" value="">
                    </div>

                    <!-- Columna 2: Ubicación / Dirección -->
                    <div class="modal-column">
                        <div class="modal-section-title">Dirección y Ubicación</div>
                        <div class="form-row">
                            <div class="form-group">
                                <label for="modal_estado">Estado</label>
                                <input type="text" id="modal_estado" name="estado" value="Aragua">
                            </div>
                            <div class="form-group">
                                <label for="modal_municipio">Municipio</label>
                                <input type="text" id="modal_municipio" name="municipio">
                            </div>
                        </div>
                        <div class="form-row">
                            <div class="form-group">
                                <label for="modal_domicilio">Domicilio</label>
                                <input type="text" id="modal_domicilio" name="domicilio">
                            </div>
                            <div class="form-group">
                                <label for="modal_sector">Sector</label>
                                <input type="text" id="modal_sector" name="sector">
                            </div>
                        </div>
                        <div class="form-row">
                            <div class="form-group">
                                <label for="modal_barrio_urb">Barrio / Urb.</label>
                                <input type="text" id="modal_barrio_urb" name="barrio_urb">
                            </div>
                            <div class="form-group">
                                <label for="modal_av_calle">Av / Calle</label>
                                <input type="text" id="modal_av_calle" name="av_calle">
                            </div>
                        </div>
                        <div class="form-row">
                            <div class="form-group">
                                <label for="modal_casa_apto">Casa / Apto</label>
                                <select id="modal_casa_apto" name="casa_apto">
                                    <option value="" disabled selected>Seleccione</option>
                                    <option value="Casa">Casa</option>
                                    <option value="Apto">Apto</option>
                                </select>
                            </div>
                            <div class="form-group">
                                <label for="modal_nro_casa_apto">Nro. Casa/Apto</label>
                                <input type="text" id="modal_nro_casa_apto" name="nro_casa_apto">
                            </div>
                        </div>
                    </div>

                    <!-- Columna 3: Iglesia y Asignación -->
                    <div class="modal-column">
                        <div class="modal-section-title">Iglesia y Asignación</div>
                        <input type="hidden" id="modal_congregacion" name="congregacion" value="">
                        <input type="hidden" id="modal_sede" name="sede" value="">
                        <div class="form-row">
                            <div class="form-group">
                                <label for="modal_via_llegada">Vía de Llegada</label>
                                <select id="modal_via_llegada" name="via_llegada" required>
                                    <option value="" disabled selected>Seleccione</option>
                                    <?php foreach ($dropdown_data['vias_llegada_list'] as $via): ?>
                                        <option value="<?php echo htmlspecialchars($via['id']); ?>"><?php echo htmlspecialchars($via['nombre']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="form-group">
                                <label for="modal_hacedor">Hacedor</label>
                                <select id="modal_hacedor" name="cedula_hacedor" required>
                                    <option value="" disabled selected>Seleccione</option>
                                    <?php foreach ($dropdown_data['hacedores_list'] as $hacedor): ?>
                                        <option value="<?php echo htmlspecialchars($hacedor['cedula']); ?>" data-nombre="<?php echo htmlspecialchars($hacedor['nombre_completo']); ?>"><?php echo htmlspecialchars($hacedor['nombre_completo']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <input type="hidden" id="nombre_hacedor_hidden" name="nombre_hacedor">
                            </div>
                        </div>
                        <div class="form-row">
                            <div class="form-group w-100">
                                <label for="modal_necesidad">Petición / Necesidad Inmediata</label>
                                <input type="text" id="modal_necesidad" name="necesidad_inmediata">
                            </div>
                        </div>
                        <div class="form-row">
                            <div class="form-group w-100">
                                <label for="modal_notas">Notas / Observaciones</label>
                                <input type="text" id="modal_notas" name="notas">
                            </div>
                        </div>
                        <input type="hidden" id="modal_whatsapp_opt_out" name="whatsapp_opt_out" value="0">
                    </div>
                </div>
            </div>
            <div class="modal-footer modal-buttons">
                 <button type="button" class="btn btn-cancel modal-close-btn">Cancelar</button>
                 <button type="submit" class="btn btn-primary">Guardar Contacto</button>
            </div>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Listas de datos para los dropdowns y la tabla (Consistent Naming)
    const hacedoresList = <?php echo json_encode($dropdown_data['hacedores_list'] ?? []); ?>; // Specific to this file
    const viasLlegadaList = <?php echo json_encode($dropdown_data['vias_llegada_list'] ?? []); ?>;
    const tableBody = document.getElementById('table-body');
    const addContactBtn = document.getElementById('add-contact-btn');
    const submitAllBtn = document.getElementById('submit-all-btn');
    const modal = document.getElementById('contactModal');
    const modalForm = document.getElementById('contactForm');
    const recordCounter = document.getElementById('record-count');

    let registrosPendientes = [];

    function updateRecordCount() {
        if (recordCounter) {
            const count = registrosPendientes.length;
            recordCounter.textContent = `${count} registro${count === 1 ? '' : 's'} pendiente${count === 1 ? '' : 's'}`;
        }
    }

    function openModal() {
        if (modal) {
            modal.classList.add('show');
        }
    }

    function closeModal() {
        if (modal) {
            modal.classList.remove('show');
        }
        if (modalForm) {
            modalForm.reset();
            // CORREGIDO: ID del hidden input
            const nombreHacedorHidden = document.getElementById('nombre_hacedor_hidden'); 
            if(nombreHacedorHidden) nombreHacedorHidden.value = '';
        }
    }

    modal.querySelectorAll('.modal-close-btn').forEach(btn => {
        btn.addEventListener('click', closeModal);
    });
    modal.addEventListener('click', (event) => {
        if (event.target === modal) {
            closeModal();
        }
    });

    function addRowToTable(record) {
        const newRow = document.createElement('tr');
        // CORREGIDO: Usar record.cedula_hacedor y record.nombre_hacedor
        const hacedor = hacedoresList.find(h => h.cedula == record.cedula_hacedor)?.nombre_completo || record.nombre_hacedor || '';
        const viaLlegada = viasLlegadaList.find(v => v.id == record.via_llegada)?.nombre || '';

        // Ensure innerHTML matches the <thead> (including 'Petición')
        newRow.innerHTML = `
            <td><button type="button" class="btn-remove-row">✖</button></td>
            <td>${record.cedula || ''}</td>
            <td>${record.nombre || ''}</td>
            <td>${record.apellido || ''}</td>
            <td>${record.telefono || ''}</td>
            <td>${viaLlegada}</td>
            <td>${hacedor}</td>
            <td>${record.necesidad_inmediata || ''}</td>
        `;
        tableBody.appendChild(newRow);

        newRow.querySelector('.btn-remove-row').addEventListener('click', () => {
            const index = registrosPendientes.findIndex(r => r === record);
            if (index > -1) {
                registrosPendientes.splice(index, 1);
            }
            newRow.remove();
            updateRecordCount();
            if (registrosPendientes.length === 0) {
                submitAllBtn.style.display = 'none';
            }
        });
        updateRecordCount();
    }

    // Listener para el select de Hacedor (Captador) (Specific)
    // CORREGIDO: IDs alineados con el HTML
    const hacedorSelect = document.getElementById('modal_hacedor');
    const nombreHacedorHidden = document.getElementById('nombre_hacedor_hidden');

    if (hacedorSelect && nombreHacedorHidden) {
        hacedorSelect.addEventListener('change', () => {
            // CORREGIDO: Lógica para guardar el nombre, igual que en los otros archivos
            const selectedOption = hacedorSelect.options[hacedorSelect.selectedIndex];
            nombreHacedorHidden.value = selectedOption?.dataset.nombre || '';
        });
    }

    // Listener para el submit del formulario modal
    if (modalForm) {
        modalForm.addEventListener('submit', (e) => {
            e.preventDefault();
            // CORREGIDO: Variables alineadas con el HTML
            const selectedHacedorOption = hacedorSelect.options[hacedorSelect.selectedIndex]; 
            if (nombreHacedorHidden) {
                 nombreHacedorHidden.value = selectedHacedorOption?.dataset.nombre || '';
            }

            const formData = new FormData(modalForm);
            const record = {};
            formData.forEach((value, key) => {
                 // Esto ahora recogerá 'cedula_hacedor' y 'nombre_hacedor' del form
                record[key] = value;
            });
            record['whatsapp_opt_out'] = modalForm.querySelector('#modal_whatsapp_opt_out')?.checked ? 1 : 0;
            
            registrosPendientes.push(record);
            addRowToTable(record);
            closeModal();
            if (submitAllBtn) {
                 submitAllBtn.style.display = 'inline-block';
            }
            updateRecordCount();
        });
    }

    // Listener para el botón de añadir contacto
    if (addContactBtn) {
        addContactBtn.addEventListener('click', openModal);
    }

    function showToast(type, message) {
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
        setTimeout(() => toast.classList.add('show'), 100);
        setTimeout(() => {
            toast.classList.remove('show');
            toast.addEventListener('transitionend', () => toast.remove());
        }, 5000);
    }

    // Listener para el botón de guardar todos los registros
    if (submitAllBtn) {
        submitAllBtn.addEventListener('click', async () => {
            if (registrosPendientes.length === 0) {
                showToast('info', 'No hay registros para guardar.');
                return;
            }
            submitAllBtn.disabled = true;
            submitAllBtn.textContent = 'Guardando...';
            try {
                 // ***** CORRECTED API URL *****
                const response = await fetch('/desktop/api/api_masivos_alcance.php', {
                    method: 'POST',
                    headers: {'Content-Type': 'application/json'},
                    body: JSON.stringify(registrosPendientes)
                });
                 // ***** END CORRECTION *****

                if (!response.ok) {
                     let errorBody = 'No details available.';
                     try { errorBody = await response.text(); } catch (err) {}
                    throw new Error(`Error HTTP ${response.status}: ${response.statusText}. Body: ${errorBody}`);
                }
                 let result;
                 try {
                     result = await response.json();
                 } catch (jsonError) {
                      showToast('error', 'Error al procesar la respuesta del servidor (formato inválido). Revisa la consola.');
                      console.error("JSON Parsing Error:", jsonError);
                      response.text().then(text => console.error("Raw Response Text:", text));
                      result = { status: 'error', message: 'Respuesta inválida del servidor.' };
                 }

                if (result.status === 'success') {
                    showToast('exito', result.message || 'Registros guardados con éxito.');
                    if (tableBody) tableBody.innerHTML = '';
                    registrosPendientes = [];
                    submitAllBtn.style.display = 'none';
                    updateRecordCount();
                } else {
                     const errorMsg = result.message || 'Ocurrió un error desconocido.';
                     const errorDetails = result.errors ? ` Detalles: ${result.errors.join(', ')}` : '';
                    showToast('error', `Error al guardar: ${errorMsg}${errorDetails}`);
                    console.error("API Error:", result);
                }
            } catch (e) {
                showToast('error', 'Ocurrió un error al enviar los datos. Revisa la consola.');
                console.error("Error en fetch:", e);
            } finally {
                 submitAllBtn.disabled = false;
                 submitAllBtn.textContent = 'Guardar Registros';
            }
        });
    }
    updateRecordCount();
});
</script>

<?php
require_once '../includes/footer.php';
?>