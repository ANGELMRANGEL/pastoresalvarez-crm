<div id="status-confirm-modal" class="modal-overlay">
        <div class="modal-content">
            <div class="modal-header">
                <h2 id="confirm-question"></h2>
            </div>
            <div class="modal-body">
                <div class="modal-actions">
                    <button id="confirm-yes-btn" class="btn-confirm-yes">Si</button>
                    <button id="confirm-no-btn" class="btn-confirm-no">No</button>
                </div>
            </div>
        </div>
    </div>

<div id="contact-confirm-modal" class="modal-overlay">
        <div class="modal-content">
            <div class="modal-header">
                <h2 id="contact-confirm-question"></h2>
            </div>
            <div class="modal-body">
                <div class="modal-actions">
                    <button id="contact-confirm-yes-btn" class="btn-confirm-yes">Sí</button>
                    <button id="contact-confirm-no-btn" class="btn-confirm-no">No</button>
                </div>
            </div>
        </div>
    </div>

<div id="personal-contact-modal" class="modal-overlay">
        <div class="modal-content">
            <div class="modal-header">
                <h2 id="personal-confirm-question"></h2>
            </div>
            <div class="modal-body">
                <div class="modal-actions">
                    <button id="personal-confirm-yes-btn" class="btn-confirm-yes">Sí</button>
                    <button id="personal-confirm-no-btn" class="btn-confirm-no">No</button>
                </div>
            </div>
        </div>
    </div>

<div id="emergency-confirm-modal" class="modal-overlay">
        <div class="modal-content">
            <div class="modal-header">
                <h2 id="emergency-confirm-question">¿La emergencia se puede dar por concluida?</h2>
            </div>
            <div class="modal-body">
                <div class="modal-actions">
                    <button id="emergency-confirm-yes-btn" class="btn-confirm-yes">Sí</button>
                    <button id="emergency-confirm-no-btn" class="btn-confirm-no">No</button>
                </div>
            </div>
        </div>
    </div>

<div id="detail-modal" class="modal-overlay">
        <div class="modal-content">
            <button class="modal-close-btn">&times;</button>
            <div class="modal-header">
                <div id="modal-header-content">
                    <div id="modal-avatar" class="avatar-large"></div>
                    <div class="modal-name-container">
                        <span id="modal-nombre" class="modal-name-part"></span>
                        <span id="modal-apellido" class="modal-name-part"></span>
                    </div>
                    <a id="edit-alma-link" href="#" class="btn-edit-alma" title="Editar Persona"><i class="fas fa-pencil-alt"></i></a>
                </div>
            </div>
            <div class="modal-body">
                <div class="detail-item">
                    <strong>Teléfono:</strong>
                    <span id="modal-phone"></span>
                </div>
                <div class="detail-item">
                    <strong>Contacto:</strong>
                    <span class="phone-actions">
                        <a id="whatsapp-link" href="#">
                            <img src="../assets/images/wicon.svg" alt="WhatsApp">
                        </a>
                        <a id="call-link" href="#">
                            <img src="../assets/images/picon.svg" alt="Llamar">
                        </a>
                        <a id="personal-link" href="#">
                            <img src="../assets/images/personal.svg" alt="Contacto Personal">
                        </a>
                        <a id="notes-link" href="#" title="Bitácora / Notas">
                            <img src="../assets/images/notepad.svg" alt="Bitácora">
                        </a>
                    </span>
                </div>
                <div class="detail-item">
                    <strong>Último Contacto:&nbsp;</strong><span id="modal-last-contact"></span>
                </div>
                <div class="detail-item">
                    <strong>Estatus:&nbsp;</strong><div id="modal-status-container"></div>
                </div>
                <div class="detail-item">
                    <strong>Último Estatus:&nbsp;</strong><span id="modal-date"></span>
                </div>

                <div id="modal-necesidad-container" class="detail-item" style="display: none;">
                    <strong>Necesidad:&nbsp;</strong><span id="modal-necesidad"></span>
                </div>

                <div id="lamp-location-field" class="detail-item" style="display: none;">
                    <strong>Ubicación:&nbsp;</strong>
                    <a id="lamp-map-link" href="#" target="_blank" style="display: inline-flex; align-items: center; gap: 5px; color: #007bff; text-decoration: none; font-weight: bold;">
                        📍 Ver en Google Maps
                    </a>
                </div>

                <div id="lamp-last-lit-field" class="detail-item" style="display: none;">
                    <strong>Último Encendido:&nbsp;</strong><span id="modal-lamp-last-lit"></span>
                </div>

                <div id="lamp-avg-lit-field" class="detail-item" style="display: none;">
                    <strong>Frecuencia de Encendido:&nbsp;</strong><span id="modal-lamp-avg-lit"></span>
                </div>

                <div id="alcance-fields" class="detail-item" style="display: none;">
                    <strong>Ingreso:&nbsp;</strong><span id="modal-fecha-ingreso-alcance"></span>
                </div>
                <div id="alcance-fields-2" class="detail-item" style="display: none;">
                    <strong>Vía de Llegada:&nbsp;</strong><span id="modal-via-llegada-alcance"></span>
                </div>

                <div id="acompanamiento-fields" class="detail-item" style="display: none;">
                    <strong>Ingreso:&nbsp;</strong><span id="modal-fecha-ingreso-acompanamiento"></span>
                </div>
                <div id="acompanamiento-fields-2" class="detail-item" style="display: none;">
                    <strong>Vía de Llegada:&nbsp;</strong><span id="modal-via-llegada-acompanamiento"></span>
                </div>
    
                <div id="formacion-fields" class="detail-item" style="display: none;">
                    <strong>Ingreso:&nbsp;</strong><span id="modal-fecha-ingreso-formacion"></span>
                </div>
                <div id="formacion-fields-2" class="detail-item" style="display: none;">
                    <strong>Vía de Llegada:&nbsp;</strong><span id="modal-via-llegada-formacion"></span>
                </div>
    
                <div id="seguimiento-section">
                    <form id="modal-seguimiento-form">
                        <input type="hidden" id="seguimiento-alma-id" name="alma_id">
                        <div id="activity-status-checkboxes" class="activity-status">
                            <input type="checkbox" id="modal-mensaje">
                            <label for="modal-mensaje">Mensaje</label>
                            
                            <input type="checkbox" id="modal-llamada">
                            <label for="modal-llamada">Llamada</label>
                            
                            <input type="checkbox" id="modal-personal">
                            <label for="modal-personal">Personal</label>
                        </div>
                        <div class="form-group" style="margin-top: 15px;">
                           <label for="modal-observaciones-input" class="etiqueta-negrita">Observaciones:</label>
                            <textarea id="modal-observaciones-input" placeholder="Añadir observaciones..."></textarea>
                        </div>
                        <button type="button" id="save-seguimiento-btn" class="btn-save">Guardar</button>
                    </form>
                </div>
            </div>
        </div>
    </div>

<div id="edit-person-modal" class="modal-overlay">
            <div class="modal-content">
                <button class="modal-close-btn" id="close-edit-modal">&times;</button>
                <div class="modal-header">
                    <h2>Editar Datos</h2>
                </div>
                <div class="modal-body">
                    <form id="edit-person-form">
                        <input type="hidden" id="edit-alma-id" name="alma_id">
                        
                        <div class="form-group">
                            <label for="edit-nombre">Nombre:</label>
                            <input type="text" id="edit-nombre" name="nombre" required>
                        </div>
                        <div class="form-group">
                            <label for="edit-apellido">Apellido:</label>
                            <input type="text" id="edit-apellido" name="apellido" required>
                        </div>
                        
                        <div class="form-group">
                            <label for="edit-cedula">Cédula:</label>
                            <input type="text" id="edit-cedula" name="cedula">
                        </div>

                        <div class="form-group">
                            <label for="edit-fecha-nacimiento">Fecha de Nacimiento:</label>
                            <input type="date" id="edit-fecha-nacimiento" name="fecha_nacimiento">
                        </div>
                        <div class="form-group">
                            <label for="edit-sexo">Sexo:</label>
                            <select id="edit-sexo" name="sexo">
                                <option value="">Seleccione</option>
                                <option value="M">Masculino</option>
                                <option value="F">Femenino</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="edit-telefono">Teléfono:</label>
                            <input type="tel" id="edit-telefono" name="telefono">
                        </div>
                        <div class="form-group">
                            <label for="edit-rango-edad">Rango de Edad:</label>
                            <select id="edit-rango-edad" name="rango_edad">
                                <option value="">Seleccione Rango</option>
                            </select>
                        </div>

                        <button type="submit" class="btn-save">Guardar Cambios</button>
                    </form>
                </div>
            </div>
        </div>

<div id="notes-modal" class="modal-overlay">
        <div class="modal-content" style="max-width: 500px; width: 95%;">
            <div class="modal-header" style="justify-content: space-between; padding-bottom: 15px;">
                <h2 style="margin:0; font-size: 1.4rem;">Bitácora de Seguimiento</h2>
                <button class="modal-close-btn" id="close-notes-modal" style="font-size: 2rem; line-height: 0.5;">&times;</button>
            </div>
            <div class="modal-body" style="padding: 0;">
                <textarea id="notes-textarea" placeholder="Escribe aquí los detalles, avances y observaciones sobre esta persona..."></textarea>
                <div id="notes-status" class="notes-status"></div>
                <button id="save-notes-btn" class="btn-save" style="width: 100%; margin-top: 15px;">Guardar Notas</button>
            </div>
        </div>
    </div>

<div id="notification-confirm-modal" class="modal-overlay">
        <div class="modal-content">
            <div class="modal-header">
                <h2>NOTIFICACIONES</h2>
            </div>
            <div class="modal-body">
                <p>¿Quieres activar las notificaciones?</p>
                <div class="modal-actions">
                    <button id="notify-confirm-yes-btn" class="btn-confirm-yes">Activar</button>
                    <button id="notify-confirm-later-btn" class="btn-confirm-no">Luego</button>
                </div>
            </div>
        </div>
    </div>

<div id="biometric-confirm-modal" class="modal-overlay">
        <div class="modal-content">
            <div class="modal-header">
                <h2>Acceso Biométrico</h2>
            </div>
            <div class="modal-body">
                <p>No hay huella registrada. ¿Quieres guardar tus datos biométricos?</p>
                <div class="modal-actions">
                    <button id="bio-confirm-yes-btn" class="btn-confirm-yes">Sí</button>
                    <button id="bio-confirm-no-btn" class="btn-confirm-no">No</button>
                </div>
            </div>
        </div>
    </div>