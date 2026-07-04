    
        // --- INICIO: Lógica del Formulario Unificado ---

        // --- Lógica para asegurar que el input esté visible cuando el teclado virtual aparece ---
        document.addEventListener('focusin', (event) => {
            const target = event.target;
            // Check if the focused element is an input, select, or textarea
            if (target.tagName === 'INPUT' || target.tagName === 'SELECT' || target.tagName === 'TEXTAREA') {
                // Add a small delay to allow the virtual keyboard to appear first
                setTimeout(() => {
                    target.scrollIntoView({ behavior: 'smooth', block: 'center' });
                }, 100); // Adjust delay as needed
            }
        });

        function showToast(message, type = 'default') {
            const toast = document.getElementById('toast');
            if (!toast) return;
            toast.innerHTML = message;
            toast.className = `toast show ${type}`;
            setTimeout(() => { toast.className = toast.className.replace("show", ""); }, 3000);
        }

        function hideAllModals() {
            const modals = document.querySelectorAll('.modal, .modal-add-hacedor');
            modals.forEach(modal => {
                modal.style.display = 'none';
            });
        }

        // Datos Dinámicos (SPA)
        let viasLlegadaData = [];
        let rangosEdadData = [];
        let obrerosData = [];
        let redesData = [];
        let telefonoCoordinador = "";

        let sessionData = {};

        async function initRegistro() {
            try {
                // Fetch Data and Session in parallel
                const [dataRes, sessionRes] = await Promise.all([
                    fetch('api/get_registro_form_data.php'),
                    fetch('api/get_session.php')
                ]);
                
                const data = await dataRes.json();
                sessionData = await sessionRes.json();
                
                if (data.success) {
                    viasLlegadaData = data.vias_llegada;
                    rangosEdadData = data.rangos_edad;
                    obrerosData = data.obreros;
                    redesData = data.redes;
                    telefonoCoordinador = data.telefono_coordinador;

                    // Ordenar Rangos de Edad de menor a mayor
                    const ageOrder = [
                        'Reforma Kids (3 a 12)',
                        'Pre-adolescente (13 a 15)',
                        'Adolescente (16 a 18)',
                        'Joven (19 a 25)',
                        'Joven Adulto (26 a 35)',
                        'Adulto (36 a 50)',
                        'Adulto Maduro (51 a 80)',
                        'Adulto Mayor (mayor a 80)'
                    ];
                    rangosEdadData.sort((a, b) => {
                        const indexA = ageOrder.indexOf(a.rango);
                        const indexB = ageOrder.indexOf(b.rango);
                        if (indexA === -1) return 1;
                        if (indexB === -1) return -1;
                        return indexA - indexB;
                    });

                    // Una vez cargados los datos, inicializar la primera vista
                    const savedState = sessionStorage.getItem('unifiedFormState');
                    if (savedState) {
                        const parsedState = JSON.parse(savedState);
                        formType = parsedState.formType;
                        currentStep = parsedState.currentStep;
                        formData = parsedState.formData;
                        if (formType) {
                            headerTitle.textContent = (formType === 'pir') ? 'Registro PIR' : 'Registro Alcance';
                            renderFormStep();
                        } else {
                            renderInitialStep();
                        }
                    } else {
                        renderInitialStep();
                    }
                }
            } catch (e) {
                console.error("Error inicializando registro:", e);
                showToast("Error al cargar datos del servidor.", "error");
            }
        }

        // Elementos del DOM
        const formContainer = document.getElementById('unified-form');
        const headerTitle = document.getElementById('header-title');
        const progressBarFill = document.querySelector('.progress-bar-fill');
        const progressText = document.querySelector('.progress-text');

        // Estado de la aplicación
        let formType = null;
        let currentStep = 1;
        let formData = {};
        let itiInstances = {}; // Para almacenar instancias de intl-tel-input

        // --- Funciones de utilidad ---
        function validateVenezuelanPhoneNumber(phone) {
            const clean = phone.replace(/\D/g, '');
            // Acepta 0412, 0414, 0424, 0416, 0426 y el nuevo 0422
            return /^(\+?58)?0?4(12|14|16|22|24|26)\d{7}$/.test(clean);
        }

        function initializeIntlTelInput(inputId) {
            const input = document.getElementById(inputId);
            if (!input) return;

            if (itiInstances[inputId]) {
                itiInstances[inputId].destroy();
            }

            const iti = window.intlTelInput(input, {
                initialCountry: "auto",
                geoIpLookup: callback => callback(""),
                separateDialCode: false,
                allowDropdown: false,
                utilsScript: "https://cdn.jsdelivr.net/npm/intl-tel-input@18.2.1/build/js/utils.js",
            });

            itiInstances[inputId] = iti;

            // Listener para validar sobre la marcha y detectar Venezuela
            input.addEventListener('input', () => {
                const val = input.value.replace(/\D/g, '');
                if (/^04(12|14|16|22|24|26)/.test(val) && iti.getSelectedCountryData().iso2 !== 've') {
                    iti.setCountry('ve');
                }
                validateCurrentStep();
            });
        }

        // --- Definiciones de Pasos para cada Formulario ---

        const pirStepContents = {
            2: `
                <fieldset>
                    <legend>Paso 2: Datos de la Guardia</legend>
                    <div class="form-group">
                        <label for="red_guardia">Red de Guardia</label>
                        <div class="select-wrapper">
                            <select id="red_guardia" name="red_guardia" required>
                                <option value="" disabled selected>Seleccione una red</option>
                                ${redesData.map(red => `<option value="${red.red}">${red.red}</option>`).join('')}
                            </select>
                        </div>
                    </div>
                    <div class="form-group">
                        <label for="captador">Nombre del Captador</label>
                        <input type="text" id="captador" name="captador" required>
                    </div>
                    <div class="form-group">
                        <label for="telefono_captador">Teléfono del Captador</label>
                        <input type="tel" id="telefono_captador" name="telefono_captador" placeholder="04121234567">
                        <span id="telefono_captador-error" style="color: red; font-size: 0.8em; display: none;"></span>
                    </div>
                </fieldset>
                <div class="button-group">
                    <button type="button" id="back-button" class="btn-submit" style="background-color: #6c757d;">Atrás</button>
                    <button type="button" id="next-button" class="btn-submit">Siguiente</button>
                </div>
            `,
            3: `
                <fieldset>
                    <legend>Paso 3: Datos del Pez</legend>
                    <div class="form-group"><label for="nombre">Nombre</label><input type="text" id="nombre" name="nombre" required></div>
                    <div class="form-group"><label for="apellido">Apellido</label><input type="text" id="apellido" name="apellido" required></div>
                    <div class="form-group"><label for="cedula">Cédula <span class="optional-label">(no obligatorio)</span></label><input type="text" id="cedula" name="cedula"></div>                    
                    <div class="form-group"><label for="telefono">Teléfono</label><input type="tel" id="telefono" name="telefono" placeholder="04121234567" required><span id="telefono-error" style="color: red; font-size: 0.8em; display: none;"></span></div>
                    <div class="form-row">
                        <div class="form-group" style="flex: 0 0 35%; max-width: 35%;"><label for="sexo">Sexo</label><div class="select-wrapper"><select id="sexo" name="sexo" required><option value="" disabled selected>Elegir</option><option value="Masculino">M</option><option value="Femenino">F</option></select></div></div>
                        <div class="form-group" style="flex: 0 0 59%; max-width: 59%;"><label for="rango_edad_id">Edad</label><div class="select-wrapper"><select id="rango_edad_id" name="rango_edad_id" required><option value="" disabled selected>Elegir un rango</option>${rangosEdadData.map(rango => `<option value="${rango.id}">${rango.rango}</option>`).join('')}</select></div></div>
                    </div>
                    <div class="form-group"><label for="sector">Domicilio (Sector) <span class="optional-label">(no obligatorio)</span></label><input type="text" id="sector" name="sector"></div>
                    <div class="form-group"><label for="peticion_oracion">Petición de Oración <span class="optional-label">(no obligatorio)</span></label><textarea id="peticion_oracion" name="peticion_oracion" rows="4"></textarea></div>
                </fieldset>
                <div class="button-group">
                    <button type="button" id="back-button" class="btn-submit" style="background-color: #6c757d;">Atrás</button>
                    <button type="button" id="next-button" class="btn-submit">Siguiente</button>
                </div>
            `,
            4: `
                <fieldset>
                    <legend>Paso 4: Datos del Hacedor</legend>
                    <div class="form-group"><label for="nombre_invito">Nombre completo del Hacedor <span class="optional-label">(no obligatorio)</span></label><input type="text" id="nombre_invito" name="nombre_invito"></div>
                    <div class="form-group"><label for="telefono_invito">Teléfono del Hacedor <span class="optional-label">(no obligatorio)</span></label><input type="tel" id="telefono_invito" name="telefono_invito" placeholder="04121234567"><span id="telefono_invito-error" style="color: red; font-size: 0.8em; display: none;"></span></div>
                    <div class="form-group"><label for="red_pastoral">Red Pastoral <span class="optional-label">(no obligatorio)</span></label><div class="select-wrapper"><select id="red_pastoral" name="red_pastoral"><option value="" disabled selected>Seleccione una red</option>${redesData.map(red => `<option value="${red.red}">${red.red}</option>`).join('')}</select></div></div>
                </fieldset>
                <div class="button-group">
                    <button type="button" id="back-button" class="btn-submit" style="background-color: #6c757d;">Atrás</button>
                    <button type="button" id="next-button" class="btn-submit">Siguiente</button>
                </div>
            `,
            5: `<!-- Verificación dinámica -->`
        };

        const alcanceStepContents = {
             2: `
                <fieldset>
                    <legend>Paso 2: Datos del Pez</legend>
                    <div class="form-group"><label for="nombre">Nombre</label><input type="text" id="nombre" name="nombre" required></div>
                    <div class="form-group"><label for="apellido">Apellido</label><input type="text" id="apellido" name="apellido" required></div>
                    <div class="form-row">
                         <div class="form-group" style="flex: 0 0 35%; max-width: 35%;"><label for="sexo">Sexo</label><div class="select-wrapper"><select id="sexo" name="sexo" required><option value="" disabled selected>Elegir</option><option value="Masculino">M</option><option value="Femenino">F</option></select></div></div>
                        <div class="form-group" style="flex: 0 0 59%; max-width: 59%;"><label for="rango_edad_id">Edad</label><div class="select-wrapper"><select id="rango_edad_id" name="rango_edad_id" required><option value="" disabled selected>Elegir un rango</option>${rangosEdadData.map(rango => `<option value="${rango.id}">${rango.rango}</option>`).join('')}</select></div></div>
                    </div>
                    <div class="form-group"><label for="telefono">Teléfono</label><input type="tel" id="telefono" name="telefono" placeholder="04121234567" required><span id="telefono-error" style="color: red; font-size: 0.8em; display: none;"></span></div>
                    <div class="form-group">
                        <label for="necesidad_inmediata">Necesidad Inmediata <span class="optional-label">(no obligatorio)</span></label>
                        <div class="need-group-container">
                            <div class="need-input-container">
                                <label for="necesidad_inmediata" style="display:none;">Necesidad Inmediata</label>
                                <input type="text" id="necesidad_inmediata" name="necesidad_inmediata">
                            </div>
                            <div class="need-button-container">
                                <button type="button" id="btn-911" class="btn-911">911</button>
                            </div>
                        </div>
                    </div>
                </fieldset>
                <div class="button-group">
                    <button type="button" id="back-button" class="btn-submit" style="background-color: #6c757d;">Atrás</button>
                    <button type="button" id="next-button" class="btn-submit">Siguiente</button>
                </div>
            `,
            3: `
                <fieldset>
                    <legend>Paso 3: Datos del Hacedor</legend>
                    <div class="form-group"><label for="red_pastoral">Red Pastoral</label><input type="text" id="red_pastoral" name="red_pastoral" value="Pastores Alvarez" style="background-color: #e9ecef;" readonly></div>
                    <div class="form-group">
                        <label for="cedula_hacedor">Cédula del Hacedor</label>
                        <input type="text" id="cedula_hacedor" name="cedula_hacedor" list="obreros-list" required>
                        <datalist id="obreros-list">${obrerosData.map(obrero => `<option value="${obrero.cedula}">${obrero.nombre_completo} (${obrero.telefono})</option>`).join('')}</datalist>
                    </div>
                    <div id="hacedor-name-group" class="form-group hacedor-name-group">
                        <label for="nombre_hacedor">Nombre del Hacedor<span id="hacedor-not-found-message" style="color: red; font-size: 0.8em; display: none;"></span></label>
                        <input type="text" id="nombre_hacedor" name="nombre_hacedor" style="background-color: #e9ecef;" readonly placeholder="Nombre del Hacedor">
                    </div>
                    <input type="hidden" id="estrategia_alcance" name="estrategia_alcance" value="Orando">
                </fieldset>
                <div class="button-group">
                    <button type="button" id="back-button" class="btn-submit" style="background-color: #6c757d;">Atrás</button>
                    <button type="submit" class="btn-submit">Guardar</button>
                </div>
            `,
            'add_hacedor_form': `
                <fieldset>
                    <legend>Añadir Nuevo Hacedor</legend>
                    <div class="form-group">
                        <label for="new_hacedor_cedula">Cédula</label>
                        <input type="text" id="new_hacedor_cedula" name="new_hacedor_cedula" required pattern="\d{7,8}" title="La cédula debe tener 7 u 8 dígitos numéricos.">
                        <span id="new-hacedor-cedula-error" style="color: red; font-size: 0.8em; display: none;">La cédula ya existe o es inválida.</span>
                    </div>
                    <div class="form-group">
                        <label for="new_hacedor_nombre">Nombre Completo</label>
                        <input type="text" id="new_hacedor_nombre" name="new_hacedor_nombre" required>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label for="new_hacedor_telefono">Teléfono</label>
                            <input type="tel" id="new_hacedor_telefono" name="new_hacedor_telefono" placeholder="04121234567" required>
                            <span id="new-hacedor-telefono-error" style="color: red; font-size: 0.8em; display: none;"></span>
                        </div>
                        <div class="form-group">
                            <label for="new_hacedor_sexo">Sexo</label>
                            <div class="select-wrapper">
                                <select id="new_hacedor_sexo" name="new_hacedor_sexo" required>
                                    <option value="" disabled selected>Seleccione</option>
                                    <option value="M">Masculino</option>
                                    <option value="F">Femenino</option>
                                </select>
                            </div>
                        </div>
                    </div>
                </fieldset>
                <div class="button-group">
                    <button type="button" id="cancel-add-hacedor" class="btn-submit" style="background-color: #6c757d;">Cancelar</button>
                    <button type="button" id="register-new-hacedor" class="btn-submit">Registrar</button>
                </div>
            `
        };

        // --- Lógica de Renderizado ---

        function renderInitialStep() {
            // Reset state and show PIN modal
            formType = null;
            currentStep = 1;
            formData = {};
            sessionStorage.removeItem('unifiedFormState');
            formContainer.innerHTML = '';
            hideAllModals();
            document.getElementById('pin-modal').style.display = 'flex';
            document.getElementById('pin-input').focus();
            headerTitle.textContent = 'Registro Unificado';
            progressText.textContent = '';
            progressBarFill.style.width = '0%';
            document.querySelector('.app-main').style.visibility = 'hidden';
        }

        function renderViaLlegadaStep() {
            headerTitle.textContent = 'Registro Unificado';
            progressText.textContent = 'Paso 1';
            progressBarFill.style.width = '25%';

            let filteredVias = viasLlegadaData;
            if (formType === 'pir') {
                // For PIR, only show 'Atalaya x1 (Ax1)' and 'Recinto'
                filteredVias = viasLlegadaData.filter(via => ['Atalaya x1 (Ax1)', 'Recinto', 'Redes Sociales'].includes(via.nombre));
            } else if (formType === 'alcance') {
                // For Alcance, hide 'Atalaya x1 (Ax1)', 'Recinto', and 'Reforma Rescate'
                const toHide = ['Atalaya x1 (Ax1)', 'Recinto', 'Reforma', 'Redes Sociales'];
                filteredVias = viasLlegadaData.filter(via => !toHide.includes(via.nombre));
            }

            const options = filteredVias.map(via => `<option value="${via.nombre}">${via.nombre}</option>`).join('');

            formContainer.innerHTML = `
                <fieldset>
                    <legend>Paso 1: Iniciar Registro</legend>
                    <div class="form-group">
                        <label for="via_llegada">Vía de Llegada</label>
                        <div class="select-wrapper">
                            <select id="via_llegada" name="via_llegada" required>
                                <option value="" disabled selected>-- Selecciona una opción --</option>
                                ${options}
                            </select>
                        </div>
                    </div>
                </fieldset>
                <div class="button-group">
                    <button type="button" id="back-to-pin-button" class="btn-submit" style="background-color: #6c757d;">Atrás</button>
                    <button type="button" id="start-button" class="btn-submit">Siguiente</button>
                </div>
            `;

            document.getElementById('start-button').addEventListener('click', startFormProcess);
            document.getElementById('back-to-pin-button').addEventListener('click', () => {
                formType = null;
                formData = {};
                currentStep = 1;
                sessionStorage.removeItem('unifiedFormState'); // Clear session state
                formContainer.innerHTML = '';
                document.getElementById('pin-modal').style.display = 'flex';
                document.getElementById('pin-input').focus();
                document.querySelector('.app-main').style.visibility = 'hidden';
            });
        }

        function startFormProcess() {
            const viaLlegadaSelect = document.getElementById('via_llegada');
            const viaLlegada = viaLlegadaSelect.value;
            if (!viaLlegada) {
                showToast('Por favor, selecciona una vía de llegada.', 'error');
                return;
            }

            formData = { via_llegada: viaLlegada };
            currentStep = 2;

            if (formType === 'pir') {
                headerTitle.textContent = 'Registro PIR';
            } else {
                headerTitle.textContent = 'Registro Alcance';
            }
            
            sessionStorage.setItem('unifiedFormState', JSON.stringify({ formType, currentStep, formData }));

            renderFormStep();
        }

        function renderFormStep() {
            // Hide all modals before rendering the current step's content
            hideAllModals();

            const stepDefs = (formType === 'pir') ? pirStepContents : alcanceStepContents;
            const totalSteps = Object.keys(stepDefs).length + 1;

            progressText.textContent = `Paso ${currentStep} de ${totalSteps}`;
            progressBarFill.style.width = `${(currentStep / totalSteps) * 100}%`;
            formContainer.innerHTML = stepDefs[currentStep];

            // --- Lógica específica para el paso 5 de PIR (Verificación) ---
            if (formType === 'pir' && currentStep === 5) {
                const rangoLabel = rangosEdadData.find(r => r.id == formData['rango_edad_id'])?.rango || 'No especificado';
                
                const verificationHtml = `
                    <fieldset>
                        <legend>Paso 5: Verificación de Datos</legend>
                        <div style="background: #f8f9fa; padding: 15px; border-radius: 8px; margin-bottom: 20px;">
                            <h4 style="margin-top: 0; color: #007bff; border-bottom: 1px solid #dee2e6; padding-bottom: 5px;">Datos del Pez</h4>
                            <p><strong>Nombre:</strong> ${formData['nombre'] || ''} ${formData['apellido'] || ''}</p>
                            <p><strong>Cédula:</strong> ${formData['cedula'] || 'N/A'}</p>
                            <p><strong>Teléfono:</strong> ${formData['telefono'] || ''}</p>
                            <p><strong>Sexo:</strong> ${formData['sexo'] || ''}</p>
                            <p><strong>Edad:</strong> ${rangoLabel}</p>
                            <p><strong>Sector:</strong> ${formData['sector'] || 'N/A'}</p>
                            <p><strong>Petición:</strong> ${formData['peticion_oracion'] || 'N/A'}</p>
                        </div>
                        <div style="background: #f8f9fa; padding: 15px; border-radius: 8px;">
                            <h4 style="margin-top: 0; color: #007bff; border-bottom: 1px solid #dee2e6; padding-bottom: 5px;">Datos del Hacedor</h4>
                            <p><strong>Nombre:</strong> ${formData['nombre_invito'] || 'N/A'}</p>
                            <p><strong>Teléfono:</strong> ${formData['telefono_invito'] || 'N/A'}</p>
                            <p><strong>Red Pastoral:</strong> ${formData['red_pastoral'] || 'N/A'}</p>
                        </div>
                    </fieldset>
                    <div class="button-group" style="flex-direction: column;">
                        <div style="display: flex; gap: 10px;">
                            <button type="button" id="back-button" class="btn-submit" style="background-color: #6c757d;">Atrás</button>
                            <button type="submit" class="btn-submit" style="background-color: #28a745;">Enviar</button>
                        </div>
                    </div>
                `;
                formContainer.innerHTML = verificationHtml;
            }

            loadFormData();

            // Asignar eventos a los botones
            const nextButton = document.getElementById('next-button');
            const backButton = document.getElementById('back-button');
            const submitButton = formContainer.querySelector('button[type="submit"]');

            if (nextButton) nextButton.addEventListener('click', saveAndNext);
            if (backButton) backButton.addEventListener('click', goBack);
            if (submitButton) submitButton.addEventListener('click', submitForm);

            // --- Lógica específica para el paso actual ---
            if (formType === 'pir' && currentStep === 2) {
                initializeIntlTelInput('telefono_captador');
            }
            if ((formType === 'pir' && currentStep === 3) || (formType === 'alcance' && currentStep === 2)) {
                initializeIntlTelInput('telefono');
            }
            if (formType === 'pir' && currentStep === 4) {
                initializeIntlTelInput('telefono_invito');
            }
            if (formType === 'alcance' && currentStep === 'add_hacedor_form') {
                initializeIntlTelInput('new_hacedor_telefono');
            }
            if (formType === 'alcance' && currentStep === 3) {
                const cedulaHacedorInput = document.getElementById('cedula_hacedor');
                const nombreHacedorInput = document.getElementById('nombre_hacedor');
                const hacedorNameGroup = document.getElementById('hacedor-name-group'); // Get the new group
                const cedulaConfirmModal = document.getElementById('cedula-confirm-modal');
                const confirmedCedulaNumberSpan = document.getElementById('confirmed-cedula-number');
                const confirmCedulaYesBtn = document.getElementById('confirm-cedula-yes');
                const confirmCedulaNoBtn = document.getElementById('confirm-cedula-no');
                const hacedorNotFoundMessage = document.getElementById('hacedor-not-found-message');

                // Initially hide the hacedor name group
                if (hacedorNameGroup) {
                    hacedorNameGroup.classList.add('hacedor-name-group');
                    hacedorNameGroup.classList.remove('hacedor-name-shown');
                }

                if (cedulaHacedorInput && nombreHacedorInput) {
                    cedulaHacedorInput.addEventListener('input', async (event) => {
                        const cedula = event.target.value.trim();
                        console.log('DEBUG: cedulaHacedorInput input event - cedula:', cedula); // DEBUG
                        console.log('DEBUG: obrerosData at start of input event:', obrerosData); // DEBUG

                        nombreHacedorInput.value = ''; // Clear name initially
                        nombreHacedorInput.classList.remove('input-error'); // Clear error styling
                        nombreHacedorInput.style.color = ''; // Reset color
                        nombreHacedorInput.style.fontWeight = ''; // Reset font weight
                        nombreHacedorInput.placeholder = 'Nombre del Hacedor'; // Reset placeholder

                        hacedorNotFoundMessage.style.display = 'none'; // Always hide initially

                        // If cedula is empty, hide the name group and return
                        if (cedula === '') {
                            if (hacedorNameGroup) {
                                hacedorNameGroup.classList.remove('hacedor-name-shown');
                                hacedorNameGroup.classList.add('hacedor-name-group');
                            }
                            return;
                        }

                        // Only proceed with AJAX check if cedula is 7 or 8 digits
                        if (!/^\d{7,8}$/.test(cedula)) {
                            nombreHacedorInput.placeholder = 'No se encuentra el nombre';
                            nombreHacedorInput.style.color = 'red';
                            nombreHacedorInput.style.fontWeight = 'bold';
                            cedulaHacedorInput.classList.add('input-error');
                            hacedorNotFoundMessage.style.display = 'inline'; // Show message
                            if (hacedorNameGroup) {
                                hacedorNameGroup.classList.remove('hacedor-name-shown');
                                hacedorNameGroup.classList.add('hacedor-name-group');
                            }
                            console.log('Input event: hacedorNotFoundMessage display set to inline. Current display:', hacedorNotFoundMessage.style.display);
                            return; // Exit if not 7 or 8 digits, no AJAX call
                        }

                        // Check if cedula exists in obrerosData (client-side check first)
                        const existingHacedor = obrerosData.find(o => o.cedula == cedula);
                        console.log('DEBUG: existingHacedor found in obrerosData:', existingHacedor); // DEBUG
                        if (existingHacedor) {
                            nombreHacedorInput.value = existingHacedor.nombre_completo;
                            cedulaHacedorInput.classList.remove('input-error'); // Remove error if found
                            hacedorNotFoundMessage.style.display = 'none'; // Hide message
                            nombreHacedorInput.style.color = ''; // Reset color
                            nombreHacedorInput.style.fontWeight = ''; // Reset font weight
                            if (hacedorNameGroup) {
                                hacedorNameGroup.classList.remove('hacedor-name-group');
                                hacedorNameGroup.classList.add('hacedor-name-shown');
                            }
                            return;
                        }

                        // If not found client-side, make an AJAX call to check server-side
                        try {
                            const response = await fetch('api/check_hacedor_cedula.php?cedula=' + cedula);
                            const result = await response.json();

                            // If the input has changed since the request was sent, ignore this response
                            if (cedulaHacedorInput.value.trim() !== cedula) {
                                return;
                            }

                            if (result.exists) {
                                nombreHacedorInput.value = result.hacedor.nombre_completo;
                                cedulaHacedorInput.classList.remove('input-error'); // Remove error if found
                                hacedorNotFoundMessage.style.display = 'none'; // Hide message
                                nombreHacedorInput.style.color = ''; // Reset color
                                nombreHacedorInput.style.fontWeight = ''; // Reset font weight
                                if (hacedorNameGroup) {
                                    hacedorNameGroup.classList.remove('hacedor-name-group');
                                    hacedorNameGroup.classList.add('hacedor-name-shown');
                                }
                                // Update obrerosData dynamically if it's a new hacedor found on server
                                if (!existingHacedor) {
                                    obrerosData.push(result.hacedor);
                                    console.log('DEBUG: obrerosData after AJAX push:', obrerosData); // DEBUG
                                    const datalist = document.getElementById('obreros-list');
                                    const option = document.createElement('option');
                                    option.value = result.hacedor.cedula;
                                    option.textContent = `${result.hacedor.nombre_completo} (${result.hacedor.telefono})`;
                                    datalist.appendChild(option);
                                }
                            } else {
                                // Cedula does not exist
                                nombreHacedorInput.value = ''; // Clear name
                                nombreHacedorInput.placeholder = 'No se encuentra el nombre';
                                nombreHacedorInput.style.color = 'red';
                                nombreHacedorInput.style.fontWeight = 'bold';
                                cedulaHacedorInput.classList.add('input-error'); // Add error styling to cedula input
                                hacedorNotFoundMessage.style.display = 'inline'; // Show message
                                if (hacedorNameGroup) {
                                    hacedorNameGroup.classList.remove('hacedor-name-shown');
                                    hacedorNameGroup.classList.add('hacedor-name-group');
                                }
                                console.log('Input event (error): hacedorNotFoundMessage display set to inline. Current display:', hacedorNotFoundMessage.style.display);
                            }
                        } catch (error) {
                            console.error('Error checking cedula:', error);
                            showToast('Error al verificar la cédula.', 'error');
                            nombreHacedorInput.value = ''; // Clear name on error
                            nombreHacedorInput.placeholder = 'No se encuentra el nombre';
                            nombreHacedorInput.style.color = 'red';
                            nombreHacedorInput.style.fontWeight = 'bold';
                            cedulaHacedorInput.classList.add('input-error'); // Add error styling on error
                            hacedorNotFoundMessage.style.display = 'inline'; // Show message on error
                            if (hacedorNameGroup) {
                                hacedorNameGroup.classList.remove('hacedor-name-shown');
                                hacedorNameGroup.classList.add('hacedor-name-group');
                            }
                            console.log('Input event (error): hacedorNotFoundMessage display set to inline. Current display:', hacedorNotFoundMessage.style.display);
                        }
                    });

                    // Manually trigger the input event if the field is already populated (e.g., from session data)
                    if (cedulaHacedorInput.value.trim() !== '') {
                        cedulaHacedorInput.dispatchEvent(new Event('input', { bubbles: true }));
                    }
                }

                // Event listeners for cedula confirmation modal
                if (cedulaConfirmModal) {
                    const closeCedulaConfirmModal = cedulaConfirmModal.querySelector('.modal-close-button');
                    closeCedulaConfirmModal.addEventListener('click', () => {
                        cedulaConfirmModal.style.display = 'none';
                        cedulaHacedorInput.classList.add('input-error');
                        hacedorNotFoundMessage.style.display = 'inline';
                        nombreHacedorInput.value = '';
                    });

                    window.addEventListener('click', (event) => {
                        if (event.target == cedulaConfirmModal) {
                            cedulaConfirmModal.style.display = 'none';
                            cedulaHacedorInput.classList.add('input-error');
                            hacedorNotFoundMessage.style.display = 'inline';
                            nombreHacedorInput.value = '';
                        }
                    });

                    confirmCedulaYesBtn.addEventListener('click', () => {
                        cedulaConfirmModal.style.display = 'none';
                        // Store the cedula to pre-fill the new form
                        formData['cedula_hacedor_to_add'] = cedulaHacedorInput.value;
                        currentStep = 'add_hacedor_form'; // Transition to the new step
                        renderFormStep();
                    });

                    confirmCedulaNoBtn.addEventListener('click', () => {
                        cedulaConfirmModal.style.display = 'none';
                        cedulaHacedorInput.classList.add('input-error');
                        hacedorNotFoundMessage.style.display = 'inline';
                        nombreHacedorInput.value = '';
                    });
                }

            } else if (formType === 'alcance' && currentStep === 'add_hacedor_form') {
                headerTitle.textContent = 'Nuevo Hacedor';
                progressText.textContent = 'Paso 3: Nuevo Hacedor';
                progressBarFill.style.width = '75%'; // Adjust progress bar for this new step

                const newHacedorCedulaInput = document.getElementById('new_hacedor_cedula');
                const newHacedorNombreInput = document.getElementById('new_hacedor_nombre');
                const newHacedorTelefonoInput = document.getElementById('new_hacedor_telefono');
                const newHacedorSexoSelect = document.getElementById('new_hacedor_sexo');
                const newHacedorCedulaError = document.getElementById('new-hacedor-cedula-error');
                const newHacedorTelefonoError = document.getElementById('new-hacedor-telefono-error');
                const cancelAddHacedorBtn = document.getElementById('cancel-add-hacedor');
                const registerNewHacedorBtn = document.getElementById('register-new-hacedor');

                // Pre-fill cedula if available from previous step
                if (formData['cedula_hacedor_to_add']) {
                    newHacedorCedulaInput.value = formData['cedula_hacedor_to_add'];
                    // Clear it from formData after pre-filling to avoid re-using it
                    delete formData['cedula_hacedor_to_add'];
                }

                // Event listener for new_hacedor_cedula input to check existence
                newHacedorCedulaInput.addEventListener('input', async (event) => {
                    const cedula = event.target.value.trim();
                    newHacedorCedulaError.style.display = 'none'; // Hide error initially
                    newHacedorCedulaInput.classList.remove('input-error');

                    if (!/^\d{7,8}$/.test(cedula)) {
                        newHacedorCedulaError.textContent = 'La cédula debe tener 7 u 8 dígitos numéricos.';
                        newHacedorCedulaError.style.display = 'inline';
                        newHacedorCedulaInput.classList.add('input-error');
                        return;
                    }

                    // Check if cedula exists via AJAX
                    try {
                        const response = await fetch('api/check_hacedor_cedula.php?cedula=' + cedula);
                        const result = await response.json();
                        if (result.exists) {
                            newHacedorCedulaError.textContent = 'Esta cédula ya está registrada.';
                            newHacedorCedulaError.style.display = 'inline';
                            newHacedorCedulaInput.classList.add('input-error');
                        }
                    } catch (error) {
                        console.error('Error checking new hacedor cedula:', error);
                        showToast('Error al verificar la cédula del nuevo hacedor.', 'error');
                    }
                });

                // Event listener for new_hacedor_telefono input validation
                newHacedorTelefonoInput.addEventListener('input', (event) => {
                    const telefono = event.target.value.trim();
                    newHacedorTelefonoError.style.display = 'none';
                    newHacedorTelefonoInput.classList.remove('input-error');

                    if (telefono.length > 0 && !validateVenezuelanPhoneNumber(telefono)) {
                        newHacedorTelefonoError.textContent = 'Formato inválido (ej: 04121234567)';
                        newHacedorTelefonoError.style.display = 'inline';
                        newHacedorTelefonoInput.classList.add('input-error');
                    }
                });

                cancelAddHacedorBtn.addEventListener('click', () => {
                    // Go back to the previous step (alcance step 3)
                    currentStep = 3;
                    renderFormStep();
                });

                registerNewHacedorBtn.addEventListener('click', registerNewHacedor);

                // Lógica para mostrar la modal de bienvenida del nuevo hacedor
                const newHacedorWelcomeModal = document.getElementById('new-hacedor-welcome-modal');
                const closeNewHacedorWelcomeModalButton = newHacedorWelcomeModal.querySelector('.modal-close-button');

                if (newHacedorWelcomeModal && !sessionStorage.getItem('newHacedorWelcomeModalShown')) {
                    newHacedorWelcomeModal.style.display = 'flex';

                    closeNewHacedorWelcomeModalButton.addEventListener('click', () => {
                        newHacedorWelcomeModal.style.display = 'none';
                        sessionStorage.setItem('newHacedorWelcomeModalShown', 'true');
                    });

                    window.addEventListener('click', (event) => {
                        if (event.target == newHacedorWelcomeModal) {
                            newHacedorWelcomeModal.style.display = 'none';
                            sessionStorage.setItem('newHacedorWelcomeModalShown', 'true');
                        }
                    });
                }

            } else if (formType === 'alcance' && currentStep === 2) {
                const btn911 = document.getElementById('btn-911');
                if (btn911) {
                    btn911.addEventListener('click', () => {
                        if (btn911.classList.contains('active')) {
                            // If it's already active, deactivate it
                            btn911.classList.remove('active');
                            formData['is911Emergency'] = false;
                            showToast('Se desmarcó la opción de emergencia.', 'error');
                        } else {
                            // If it's not active, activate it tentatively and show the modal to confirm
                            btn911.classList.add('active');
                            formData['is911Emergency'] = true; // Tentatively set to true
                            confirm911Modal.style.display = 'flex';
                        }
                    });
                }

            }
        }
        
        function saveFormData() {
            const inputs = formContainer.querySelectorAll('input, select, textarea');
            inputs.forEach(input => {
                if (input.name) {
                    // Manejo especial para números de teléfono con intl-tel-input
                    if (itiInstances[input.id]) {
                        const iti = itiInstances[input.id];
                        if (iti.isValidNumber()) {
                            formData[input.name] = iti.getNumber(); // Guardar en formato internacional
                        } else {
                            formData[input.name] = input.value; // Guardar valor crudo si es inválido
                        }
                    } else {
                        formData[input.name] = input.value;
                    }
                }
            });

            if (formType === 'alcance' && currentStep === 3) {
                const cedula = formData['cedula_hacedor'];
                if (cedula) {
                    const hacedor = obrerosData.find(o => o.cedula == cedula);
                    formData['nombre_hacedor'] = hacedor ? hacedor.nombre_completo : '';
                }
            }
            sessionStorage.setItem('unifiedFormState', JSON.stringify({ formType, currentStep, formData }));
        }

        function loadFormData() {
            const inputs = formContainer.querySelectorAll('input, select, textarea');
            inputs.forEach(input => {
                if (input.name && formData[input.name] !== undefined) {
                    input.value = formData[input.name];
                }
            });
        }

        function validateCurrentStep() {
            let requiredInputs = Array.from(formContainer.querySelectorAll('[required]'));
            let isValid = true;

            // If PIR form, filter out the optional fields from validation
            if (formType === 'pir' && currentStep === 4) {
                const nombreInvito = document.getElementById('nombre_invito');
                if (nombreInvito) nombreInvito.style.borderColor = '#dcdcdc';
                const redPastoral = document.getElementById('red_pastoral');
                if (redPastoral) redPastoral.style.borderColor = '#dcdcdc';

                requiredInputs = requiredInputs.filter(input => input.id !== 'nombre_invito' && input.id !== 'red_pastoral');
            }

            requiredInputs.forEach(input => {
                if (!input.value.trim()) {
                    isValid = false;
                    input.style.borderColor = 'red';
                } else {
                    input.style.borderColor = '#dcdcdc';
                }
            });

            // Validación para campos de teléfono con intl-tel-input
            ['telefono', 'telefono_invito', 'telefono_captador'].forEach(id => {
                const input = document.getElementById(id);
                const iti = itiInstances[id];
                if (input && iti) {
                    const errorSpan = document.getElementById(`${id}-error`);
                    
                    // Permitir 0422 explícitamente o validación manual si iti falla
                    // Usamos validateVenezuelanPhoneNumber como fallback robusto
                    const isManualValid = validateVenezuelanPhoneNumber(input.value);

                    // Validar solo si es requerido o si tiene un valor
                    if (input.value.trim() !== '' && !iti.isValidNumber() && !isManualValid) {
                        isValid = false;
                        input.classList.add('input-error');
                        if (errorSpan) {
                            errorSpan.textContent = 'Número de teléfono inválido.';
                            errorSpan.style.display = 'block';
                        }
                        if (input.hasAttribute('required')) {
                            showToast('El formato del teléfono es inválido.', 'error');
                        }
                    } else {
                        input.classList.remove('input-error');
                        if (errorSpan) {
                            errorSpan.textContent = '';
                            errorSpan.style.display = 'none';
                        }
                    }
                }
            });
            
            // New validation for "Hacedor no encontrado" message in alcance flow, step 3
            if (formType === 'alcance' && currentStep === 3) {
                const hacedorNotFoundMessage = document.getElementById('hacedor-not-found-message');
                const cedulaHacedorInput = document.getElementById('cedula_hacedor');
                if (hacedorNotFoundMessage && hacedorNotFoundMessage.style.display === 'inline') {
                    // Do not set isValid = false here, let submitForm handle the modal
                    if (cedulaHacedorInput) {
                        cedulaHacedorInput.classList.add('input-error');
                    }
                } else {
                    if (cedulaHacedorInput) {
                        cedulaHacedorInput.classList.remove('input-error');
                    }
                }
            }
            else if (formType === 'alcance' && currentStep === 'add_hacedor_form') {
                const newHacedorCedulaInput = document.getElementById('new_hacedor_cedula');
                const newHacedorNombreInput = document.getElementById('new_hacedor_nombre');
                const newHacedorTelefonoInput = document.getElementById('new_hacedor_telefono');
                const newHacedorSexoSelect = document.getElementById('new_hacedor_sexo');
                const newHacedorCedulaError = document.getElementById('new-hacedor-cedula-error');
                const newHacedorTelefonoError = document.getElementById('new-hacedor-telefono-error');

                // Validate Cedula
                const cedula = newHacedorCedulaInput.value.trim();
                if (!/^\d{7,8}$/.test(cedula)) {
                    newHacedorCedulaError.textContent = 'La cédula debe tener 7 u 8 dígitos numéricos.';
                    newHacedorCedulaError.style.display = 'inline';
                    newHacedorCedulaInput.classList.add('input-error');
                    isValid = false;
                } else {
                    newHacedorCedulaError.style.display = 'none';
                    newHacedorCedulaInput.classList.remove('input-error');
                    // No need to re-check existence here, it's done on input and on registerNewHacedor
                }

                // Validate Nombre
                if (!newHacedorNombreInput.value.trim()) {
                    newHacedorNombreInput.classList.add('input-error');
                    isValid = false;
                } else {
                    newHacedorNombreInput.classList.remove('input-error');
                }

                // Validate Telefono
                const newHacedorIti = itiInstances['new_hacedor_telefono'];
                 // Permitir 0422 explícitamente usando validación manual
                 const isManualValid = validateVenezuelanPhoneNumber(newHacedorTelefonoInput.value);
                 if (newHacedorIti && !newHacedorIti.isValidNumber() && !isManualValid) {
                     newHacedorTelefonoError.textContent = 'Número de teléfono inválido.';
                     newHacedorTelefonoError.style.display = 'inline';
                     newHacedorTelefonoInput.classList.add('input-error');
                     isValid = false;
                 } else if (newHacedorIti) {
                     newHacedorTelefonoError.style.display = 'none';
                     newHacedorTelefonoInput.classList.remove('input-error');
                 }

                // Validate Sexo
                if (!newHacedorSexoSelect.value) {
                    newHacedorSexoSelect.classList.add('input-error');
                    isValid = false;
                } else {
                    newHacedorSexoSelect.classList.remove('input-error');
                }
            }

            if (!isValid) {
                showToast('Por favor, complete todos los campos requeridos.', 'error');
            }
            return isValid;
        }

        function saveAndNext() {
            if (!validateCurrentStep()) return;
            saveFormData();
            currentStep++;
            renderFormStep();
        }

        function goBack() {
            saveFormData();
            currentStep--;
            if (currentStep < 2) {
                renderInitialStep();
            } else {
                renderFormStep();
            }
        }

        async function submitForm(event) {
            event.preventDefault();
            if (!validateCurrentStep()) return;
            saveFormData();

            // New logic for "alcance" flow, step 3: check if hacedor is found on submit
            if (formType === 'alcance' && currentStep === 3) {
                const cedulaHacedorInput = document.getElementById('cedula_hacedor');
                const hacedorNotFoundMessage = document.getElementById('hacedor-not-found-message');
                const cedulaConfirmModal = document.getElementById('cedula-confirm-modal');
                const confirmedCedulaNumberSpan = document.getElementById('confirmed-cedula-number');
                const cedula = cedulaHacedorInput.value.trim();
                const nombreHacedorInput = document.getElementById('nombre_hacedor');

                console.log('DEBUG: submitForm - cedula:', cedula); // DEBUG
                console.log('DEBUG: obrerosData at start of submitForm:', obrerosData); // DEBUG

                const hacedorFound = obrerosData.some(obrero => obrero.cedula == cedula);

                // Check if cedula is less than 8 digits or if hacedor was not found in obrerosData
                if (cedula.length > 0 && cedula.length < 7) {
                    confirmedCedulaNumberSpan.textContent = cedula;
                    cedulaConfirmModal.style.display = 'flex';
                    return; // Prevent form submission
                } else if (!hacedorFound) {
                    // Hacedor not found, show confirmation modal
                    confirmedCedulaNumberSpan.textContent = cedula;
                    cedulaConfirmModal.style.display = 'flex';
                    return; // Prevent form submission until confirmed or new hacedor added
                }
            }

            sendFormData();
        }

        async function registerNewHacedor() {
            const newHacedorCedulaInput = document.getElementById('new_hacedor_cedula');
            const newHacedorNombreInput = document.getElementById('new_hacedor_nombre');
            const newHacedorTelefonoInput = document.getElementById('new_hacedor_telefono');
            const newHacedorSexoSelect = document.getElementById('new_hacedor_sexo');
            const newHacedorCedulaError = document.getElementById('new-hacedor-cedula-error');
            const newHacedorTelefonoError = document.getElementById('new-hacedor-telefono-error');

            let isValid = true;

            // Validate Cedula
            const cedula = newHacedorCedulaInput.value.trim();
            if (!/^\d{7,8}$/.test(cedula)) {
                newHacedorCedulaError.textContent = 'La cédula debe tener 7 u 8 dígitos numéricos.';
                newHacedorCedulaError.style.display = 'inline';
                newHacedorCedulaInput.classList.add('input-error');
                isValid = false;
            } else {
                newHacedorCedulaError.style.display = 'none';
                newHacedorCedulaInput.classList.remove('input-error');
                // Re-check existence before final submission
                try {
                    const response = await fetch('api/check_hacedor_cedula.php?cedula=' + cedula);
                    const result = await response.json();
                    if (result.exists) {
                        newHacedorCedulaError.textContent = 'Esta cédula ya está registrada.';
                        newHacedorCedulaError.style.display = 'inline';
                        newHacedorCedulaInput.classList.add('input-error');
                        isValid = false;
                    }
                } catch (error) {
                    console.error('Error checking new hacedor cedula on submit:', error);
                    showToast('Error al verificar la cédula del nuevo hacedor.', 'error');
                    isValid = false;
                }
            }

            // Validate Nombre
            if (!newHacedorNombreInput.value.trim()) {
                newHacedorNombreInput.classList.add('input-error');
                isValid = false;
            } else {
                newHacedorNombreInput.classList.remove('input-error');
            }

            // Validate Telefono
            const newHacedorIti = itiInstances['new_hacedor_telefono'];
            const isManualValid = validateVenezuelanPhoneNumber(newHacedorTelefonoInput.value);

            if (!newHacedorIti || (!newHacedorIti.isValidNumber() && !isManualValid)) {
                newHacedorTelefonoError.textContent = 'Número de teléfono inválido.';
                newHacedorTelefonoError.style.display = 'inline';
                newHacedorTelefonoInput.classList.add('input-error');
                isValid = false;
            } else {
                newHacedorTelefonoError.style.display = 'none';
                newHacedorTelefonoInput.classList.remove('input-error');
            }
            const telefono = newHacedorIti ? newHacedorIti.getNumber() : newHacedorTelefonoInput.value.trim();

            // Validate Sexo
            if (!newHacedorSexoSelect.value) {
                newHacedorSexoSelect.classList.add('input-error');
                isValid = false;
            } else {
                newHacedorSexoSelect.classList.remove('input-error');
            }

            if (!isValid) {
                showToast('Por favor, complete todos los campos requeridos y corrija los errores.', 'error');
                return;
            }

            const newHacedorData = new FormData();
            newHacedorData.append('cedula', cedula);
            newHacedorData.append('nombre_completo', newHacedorNombreInput.value.trim());
            newHacedorData.append('telefono', telefono);
            newHacedorData.append('sexo', newHacedorSexoSelect.value);

            try {
                const response = await fetch('api/register_new_hacedor.php', {
                    method: 'POST',
                    body: newHacedorData
                });
                const result = await response.json();

                if (result.success) {
                    // Add the new hacedor to obrerosData so it's available immediately
                    obrerosData.push({ cedula: cedula, nombre_completo: newHacedorNombreInput.value.trim(), telefono: telefono, sexo: newHacedorSexoSelect.value });
                    
                    // Update formData with the newly registered hacedor's details
                    formData['cedula_hacedor'] = cedula;
                    formData['nombre_hacedor'] = newHacedorNombreInput.value.trim();

                    // Now, submit the entire form data (including pez and new hacedor) to procesar_registro.php
                    sendFormData();

                } else {
                    showToast('Error al registrar el hacedor: ' + result.message, 'error');
                }
            } catch (error) {
                console.error('Error registering new hacedor:', error);
                showToast('Ocurrió un error al registrar el nuevo hacedor.', 'error');
            }
        }

        async function sendFormData() {
            formData.formType = formType;
            const finalFormData = new FormData();
            for (const key in formData) {
                finalFormData.append(key, formData[key]);
            }
            
            if (formType === 'alcance' && formData['is911Emergency']) {
                finalFormData.append('btn-911-active', '1');
                delete formData['is911Emergency'];
            }

            try {
                const response = await fetch('api/procesar_registro.php', {
                    method: 'POST',
                    body: finalFormData
                });
                const result = await response.json();
                if (result.success) {
                    // Ocultar la vista principal
                    const mainView = document.getElementById('main-view');
                    if (mainView) mainView.style.display = 'none';

                    // Mostrar la vista de éxito
                    const successView = document.getElementById('success-view');
                    const backupButton = document.getElementById('backup-button');
                    const restartButton = document.getElementById('restart-button');

                    // Configurar botones de éxito
                    let waLink = '';
                    if (telefonoCoordinador) {
                        let cleanPhone = telefonoCoordinador.replace(/\D/g, '');
                        if (cleanPhone.startsWith('0') && cleanPhone.length === 11) {
                            cleanPhone = '58' + cleanPhone.substring(1);
                        }
                        
                        const rangoLabel = rangosEdadData.find(r => r.id == formData['rango_edad_id'])?.rango || 'No especificado';
                        let waMessage = '';

                        if (formType === 'pir') {
                            waMessage = `*RESPALDO PIR*\n\n`;
                            waMessage += `*Datos de la Guardia:*\n`;
                            waMessage += `Red: ${formData['red_guardia'] || 'N/A'}\n`;
                            waMessage += `Captador: ${formData['captador'] || 'N/A'}\n`;
                            waMessage += `Tlf Captador: ${formData['telefono_captador'] || 'N/A'}\n\n`;
                            waMessage += `*Datos del Pez:*\n`;
                            waMessage += `Nombre: ${formData['nombre'] || ''} ${formData['apellido'] || ''}\n`;
                            waMessage += `Cédula: ${formData['cedula'] || 'N/A'}\n`;
                            waMessage += `Teléfono: ${formData['telefono'] || ''}\n`;
                            waMessage += `Sexo: ${formData['sexo'] || ''}\n`;
                            waMessage += `Edad: ${rangoLabel}\n`;
                            waMessage += `Sector: ${formData['sector'] || 'N/A'}\n`;
                            waMessage += `Petición: ${formData['peticion_oracion'] || 'N/A'}\n\n`;
                            waMessage += `*Datos del Hacedor:*\n`;
                            waMessage += `Nombre: ${formData['nombre_invito'] || 'N/A'}\n`;
                            waMessage += `Teléfono: ${formData['telefono_invito'] || 'N/A'}\n`;
                            waMessage += `Red: ${formData['red_pastoral'] || 'N/A'}`;
                        } else {
                            // Alcance
                            waMessage = `*RESPALDO ALCANCE*\n\n`;
                            waMessage += `*Datos del Pez:*\n`;
                            waMessage += `Nombre: ${formData['nombre'] || ''} ${formData['apellido'] || ''}\n`;
                            waMessage += `Teléfono: ${formData['telefono'] || ''}\n`;
                            waMessage += `Sexo: ${formData['sexo'] || ''}\n`;
                            waMessage += `Edad: ${rangoLabel}\n`;
                            waMessage += `Necesidad: ${formData['necesidad_inmediata'] || 'N/A'}\n\n`;
                            waMessage += `*Datos del Hacedor:*\n`;
                            waMessage += `Nombre: ${formData['nombre_hacedor'] || 'N/A'}\n`;
                            waMessage += `Cédula: ${formData['cedula_hacedor'] || 'N/A'}`;
                        }

                        const encodedMessage = encodeURIComponent(waMessage);
                        waLink = `https://wa.me/${cleanPhone}?text=${encodedMessage}`;
                    }

                    if (waLink) {
                        backupButton.href = waLink;
                        backupButton.style.display = 'flex';
                        restartButton.style.display = 'none';
                    } else {
                        backupButton.style.display = 'none';
                        restartButton.style.display = 'block';
                        restartButton.style.marginTop = '40px';
                    }

                    successView.style.display = 'flex';

                    // Lanzar confeti después de la animación de texto (aprox 800ms)
                    setTimeout(() => {
                        var duration = 5 * 1000;
                        var animationEnd = Date.now() + duration;
                        var defaults = { startVelocity: 30, spread: 360, ticks: 60, zIndex: 3000 };

                        function random(min, max) {
                          return Math.random() * (max - min) + min;
                        }

                        var interval = setInterval(function() {
                          var timeLeft = animationEnd - Date.now();

                          if (timeLeft <= 0) {
                            return clearInterval(interval);
                          }

                          var particleCount = 50 * (timeLeft / duration);
                          // Tonos de azul y dorado
                          confetti(Object.assign({}, defaults, { particleCount, origin: { x: random(0.1, 0.3), y: Math.random() - 0.2 }, colors: ['#007bff', '#0056b3', '#00c6ff', '#e0f7fa', '#FFD700', '#FFC107'] }));
                          confetti(Object.assign({}, defaults, { particleCount, origin: { x: random(0.7, 0.9), y: Math.random() - 0.2 }, colors: ['#007bff', '#0056b3', '#00c6ff', '#e0f7fa', '#FFD700', '#FFC107'] }));
                        }, 250);
                    }, 800);

                    // Limpiar la sesión al guardar exitosamente
                    sessionStorage.removeItem('unifiedFormState');
                } else {
                    showToast('Error: ' + result.message, 'error');
                }
            } catch (error) {
                console.error('Error:', error);
                showToast('Ocurrió un error al enviar el formulario.', 'error');
            }
        }

        function verifyPinAndProceed() {
            const pinInput = document.getElementById('pin-input');
            const pin = pinInput.value;

            if (!pin) {
                showToast('Por favor, ingrese el PIN.', 'error');
                return;
            }

            const now = new Date();
            const day = String(now.getDate()).padStart(2, '0');
            const month = String(now.getMonth() + 1).padStart(2, '0');
            const pirPin = day + month;
            const alcancePin = "2025";

            if (pin === pirPin) {
                formType = 'pir';
            } else if (pin === alcancePin) {
                formType = 'alcance';
            } else {
                showToast('PIN incorrecto.', 'error');
                pinInput.value = '';
                pinInput.focus();
                return;
            }

            document.getElementById('pin-modal').style.display = 'none';
            document.querySelector('.app-main').style.visibility = 'visible';
            pinInput.value = ''; // Clear the pin input
            
            // Directly render the viaLlegadaStep after successful PIN verification
            // as the welcome modal has been removed.
            renderViaLlegadaStep();
        }

        // --- Event Listeners para la modal 911 (fuera de renderFormStep) ---
        const confirm911Modal = document.getElementById('confirm-911-modal');
        const confirm911YesButton = document.getElementById('confirm-911-yes');
        const confirm911NoButton = document.getElementById('confirm-911-no');
        const showEmergenciesBtn = document.getElementById('show-emergencies-btn'); // New line

        confirm911YesButton.addEventListener('click', () => {
            confirm911Modal.style.display = 'none';
            formData['is911Emergency'] = true;
            // The button is already active from the initial click
            showToast('Se ha marcado como emergencia. Continúe con el registro.', 'success');
        });

        confirm911NoButton.addEventListener('click', () => {
            confirm911Modal.style.display = 'none';
            const btn911 = document.getElementById('btn-911');
            if (btn911) { // Simplified condition, always deactivate if button exists
                btn911.classList.remove('active');
                formData['is911Emergency'] = false;
                showToast('Se desactivo la emergencia.', 'error');
            }
        });

        // Lógica para el tooltip del icono de ayuda
    

        if (showEmergenciesBtn) {
            showEmergenciesBtn.addEventListener('click', (e) => {
                e.stopPropagation(); // Detiene la propagación para que el listener del documento no lo oculte inmediatamente.
                const tooltip = document.getElementById('help-911-tooltip');
                tooltip.style.display = tooltip.style.display === 'block' ? 'none' : 'block';
                if (tooltip.style.display === 'block') {
                    const tooltipWidth = tooltip.offsetWidth;
                    const tooltipHeight = tooltip.offsetHeight;
                    const windowWidth = window.innerWidth;
                    const windowHeight = window.innerHeight;
                    const left = (windowWidth - tooltipWidth) / 2;
                    const top = (windowHeight - tooltipHeight) / 2;
                    tooltip.style.top = `${top}px`;
                    tooltip.style.left = `${left}px`;
                    tooltip.style.position = 'fixed';
                }
            });
        }

        // Ocultar el tooltip si se hace clic fuera de él
        document.addEventListener('click', (e) => {
            const tooltip = document.getElementById('help-911-tooltip');
            const showEmergenciesBtn = document.getElementById('show-emergencies-btn');
            if (tooltip && tooltip.style.display === 'block' && !tooltip.contains(e.target) && e.target !== showEmergenciesBtn) {
                tooltip.style.display = 'none';
            }
        });

        // Ocultar el tooltip al redimensionar la ventana
        window.addEventListener('resize', () => {
            const tooltip = document.getElementById('help-911-tooltip');
            if (tooltip.style.display === 'block') {
                const tooltipWidth = tooltip.offsetWidth;
                const tooltipHeight = tooltip.offsetHeight;
                const windowWidth = window.innerWidth;
                const windowHeight = window.innerHeight;
                const left = (windowWidth - tooltipWidth) / 2;
                const top = (windowHeight - tooltipHeight) / 2;
                tooltip.style.top = `${top}px`;
                tooltip.style.left = `${left}px`;
            }
        });

        // Evento para el botón de reinicio
        document.getElementById('restart-button').addEventListener('click', () => {
            window.location.reload();
        });

        // Evento para el botón de respaldar (mostrar inicio)
        const backupBtn = document.getElementById('backup-button');
        if (backupBtn) {
            backupBtn.addEventListener('click', () => {
                const restartButton = document.getElementById('restart-button');
                if (restartButton) restartButton.style.display = 'block';
            });
        }

        // --- Inicialización ---
        document.addEventListener('DOMContentLoaded', () => {
            // PIN Modal listeners
            document.getElementById('pin-submit-button').addEventListener('click', verifyPinAndProceed);
            document.getElementById('pin-input').addEventListener('keypress', function(event) {
                if (event.key === 'Enter') {
                    event.preventDefault();
                    verifyPinAndProceed();
                }
            });

            document.getElementById('unified-form').addEventListener('submit', function(event) {
                event.preventDefault();
                const submitButton = formContainer.querySelector('button[type="submit"]');
                const nextButton = document.getElementById('next-button');

                if (submitButton) {
                    submitButton.click();
                } else if (nextButton) {
                    nextButton.click();
                }
            });

            const savedState = sessionStorage.getItem('unifiedFormState');
            if (savedState) {
                const parsedState = JSON.parse(savedState);
                formType = parsedState.formType;
                currentStep = parsedState.currentStep;
                formData = parsedState.formData;
                if (formType) {
                    headerTitle.textContent = (formType === 'pir') ? 'Registro PIR' : 'Registro Alcance';
                    renderFormStep();
                } else {
                    renderInitialStep();
                }
            } else {
                renderInitialStep();
            }
        });

    


// Init
initRegistro();
