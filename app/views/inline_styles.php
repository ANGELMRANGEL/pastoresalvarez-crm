<style>
    /* Estilos Reutilizados de sv.html */
    .activity-status {
        margin-top: 10px;
        display: flex;
        gap: 10px;
        flex-wrap: wrap;
        flex-direction: row;
    }

    .activity-status input[type="checkbox"] {
        display: none;
    }

    .activity-status label {
        display: inline-flex;
        align-items: center;
        padding: 8px 16px;
        border-radius: 20px;
        font-size: 0.9em;
        font-weight: 500;
        color: #333;
        background-color: #f0f2f5;
        cursor: pointer;
        transition: all 0.2s ease-in-out;
    }

    .activity-status input[type="checkbox"]:checked+label {
        background-color: #28a745;
        color: #fff;
    }

    .form-group textarea {
        width: 100%;
        padding: 12px;
        border-radius: 8px;
        border: 1px solid #ccc;
        resize: vertical;
        min-height: 60px;
        font-size: 1em;
    }

    .form-group textarea:focus {
        border-color: #314a60;
        box-shadow: 0 0 8px rgba(49, 74, 96, 0.2);
        outline: none;
    }

    .login-container h1 {
        font-size: 1.5rem;
        margin-bottom: 5px;
    }

    .login-container p {
        color: rgba(255, 255, 255, 0.7);
        margin-bottom: 20px;
        text-align: center;
        font-size: 0.85em;
    }

    .login-container {
        transform: translate(0px, -5%);
    }

    .view {
        display: none;
        flex-direction: column;
        min-height: 100vh;
        width: 100%;
    }

    .view.active {
        display: flex;
    }

    #login-view.active {
        background-color: var(--primary-color);
        align-items: center;
        justify-content: center;
    }

    .card-info {
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-grow: 1;
    }

    .age-range {
        padding-left: 10px;
        color: #666;
        font-size: 0.9em;
        text-align: right;
    }

    .footer-btn .icon-active {
        display: none;
    }

    .footer-btn .icon-normal {
        display: block;
    }

    .footer-btn.active .icon-normal {
        display: none;
    }

    .footer-btn.active .icon-active {
        display: block;
    }

    .footer-btn img {
        height: 22px;
        width: auto;
    }

    .detail-item {
        display: flex;
        align-items: center;
        padding: 4px 0;
        justify-content: flex-start;
        text-align: left;
    }

    .detail-item>strong {
        flex-shrink: 0;
        width: 150px;
    }

    .btn-edit-alma {
        width: 25px;
        height: 25px;
        border-radius: 50%;
        background-color: #003764;
        color: #ffffff !important;
        display: grid;
        place-items: center;
        font-size: 0.8rem;
        text-decoration: none;
        box-shadow: 0 0 0 2px #ffffff, 0 0 0 4px #003764;
        transition: transform 0.2s, box-shadow 0.2s;
        margin-left: 15px;
        padding: 0 !important;
        box-sizing: border-box;
    }

    .btn-edit-alma i {
        display: block;
        margin: 7px !important;
        padding: 0 !important;
        line-height: 1 !important;
        text-align: center;
    }

    .btn-edit-alma:hover {
        transform: scale(1.1);
        box-shadow: 0 0 0 2px #ffffff, 0 0 0 4px #00ddffdb;
    }

    #modal-header-content {
        display: flex;
        align-items: center;
    }

    /* Estilos para acciones de teléfono */
    .phone-actions {
        display: flex;
        align-items: center;
        gap: 15px;
    }

    .phone-actions a {
        display: block;
        transition: transform 0.2s;
    }

    .phone-actions a:hover {
        transform: scale(1.1);
    }

    .phone-actions img {
        width: 32px;
        height: 32px;
    }

    /* --- NUEVOS ESTILOS PARA LA JERARQUÍA --- */

    /* Botón para subir de nivel */
    .btn-back-nav {
        background-color: transparent;
        color: var(--color-primario);
        border: none;
        cursor: pointer;
        font-size: 2rem;
        line-height: 1;
        padding: 0;
        font-weight: bold;
        display: none;
        /* Oculto por defecto */
        text-decoration: none;
        margin-right: 10px;
        /* Espacio con el título */
    }

    /* Contenedor de saludo y botón atrás */
    .header-controls {
        display: flex;
        align-items: center;
        width: 100%;
        /* Ocupa el ancho para alinear elementos */
    }

    /* Estilo para el subtexto en las tarjetas (Rol, Territorio, Estatus) */
    .subtext {
        color: #555;
        font-size: 0.9em;
        margin-top: 2px;
    }

    /* Círculo de total de puntos (Estilo de index2.html 'person-count') */
    .total-points-circle {
        font-size: 0.9em;
        font-weight: bold;
        color: #fff;
        background-color: #007bff;
        padding: 5px 12px;
        border-radius: 20px;
        flex-shrink: 0;
        /* No se encoge */
    }

    /* --- INICIO MODIFICACIÓN: Estilos de puntos de index2.html --- */
    /* Contenedor de puntos de colores (para Enlaces/Coordinadores/Obreros) */
    .points-summary-dots {
        display: flex;
        align-items: center;
        gap: 5px;
        /* Espacio entre pares de punto-número */
        margin-top: 0px;
        flex-wrap: wrap;
        /* Permitir que se envuelvan si no caben */
    }

    .points-summary-dots .dot-group {
        display: flex;
        align-items: center;
        gap: 3px;
        /* Espacio entre el punto y el número */
        font-size: 0.9em;
        color: #555;
        font-weight: 500;
    }

    .points-summary-dots .dot {
        width: 10px;
        height: 10px;
        border-radius: 50%;
        display: inline-block;
        flex-shrink: 0;
    }

    /* --- FIN MODIFICACIÓN --- */


    /* Contenedor de puntos de colores (para Almas) - Se mantiene como estaba */
    .dot {
        width: 12px;
        height: 12px;
        border-radius: 50%;
        vertical-align: middle;
        display: inline-block;
        flex-shrink: 0;
        margin-left: 6px;
    }

    /* Colores de los puntos (globales) */
    .dot-blue {
        background-color: #007bff;
    }

    .dot-green {
        background-color: #28a745;
    }

    .dot-yellow {
        background-color: #ffc107;
    }

    .dot-red {
        background-color: #dc3545;
    }

    /* No se incluye .dot-orange para volver a la versión anterior */


    /* Ajuste para que el total y los puntos quepan */
    .card-info>div:first-child {
        min-width: 0;
        /* Permite que el nombre se acorte si es necesario */
        flex-grow: 1;
        /* Ocupa el espacio disponible */
        margin-right: 10px;
        /* Espacio antes del círculo total */
    }

    .card-info .name {
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
        /* Evita que nombres largos rompan el layout */
    }

    /* (NUEVO) Estilo para nombre y apellido en dos líneas para Almas */
    .person-card.alma-card .card-info .name {
        display: flex;
        flex-direction: column;
        line-height: 1.2;
        /* Ajusta el espaciado entre líneas */
        white-space: normal;
        /* Permite que el texto se divida */
        overflow: visible;
        text-overflow: clip;
    }

    /* Contenedor para el total (a la derecha) */
    .points-container {
        margin-left: auto;
        /* Mueve el total a la derecha */
        flex-shrink: 0;
    }

    /* Hacemos la tarjeta de persona un flexbox para alinear flecha */
    .person-card {
        display: flex;
        align-items: center;
        position: relative;
        /* Necesario para posicionar la barra al fondo */
        overflow: hidden;
        /* Para que la barra respete los bordes redondeados */
    }

    /* Flecha para indicar que se puede hacer clic */
    .chevron-right {
        color: #ccc;
        font-size: 1.5rem;
        margin-left: 5px;
        /* Espacio reducido, el total ya está a la derecha */
        padding-left: 5px;
        flex-shrink: 0;
    }

    /* Estilos para el formulario de edición */
    #edit-person-modal .form-group {
        display: flex;
        flex-direction: column;
        margin-bottom: 10px;
    }

    #edit-person-modal label {
        font-weight: bold;
        margin-bottom: 3px;
        font-size: 0.85em;
        color: #666;
    }

    #edit-person-modal input[type="text"],
    #edit-person-modal input[type="tel"],
    #edit-person-modal input[type="date"],
    #edit-person-modal select {
        padding: 8px;
        border: 1px solid #ccc;
        border-radius: 8px;
        font-size: 0.9em;
        width: 100%;
        box-sizing: border-box;
        color: #333333;
    }

    #edit-person-modal .modal-header h2 {
        font-size: 1.2rem;
        margin: 0;
    }

    /* --- INICIO: Estilos Dinámicos para Inputs de Login --- */
    .login-container input {
        background-color: rgba(255, 255, 255, 0.15);
        color: white;
        /* Asegura que el texto sea blanco */
        width: 100%;
        box-sizing: border-box;
        /* Asegura que el padding no aumente el ancho total */
        outline: none;
        border: 2px solid rgba(255, 255, 255, 0.3);
        /* Borde sutil por defecto */
        transition: border-color 0.3s ease;
        /* Transición suave */
    }

    /* Cuando el usuario hace clic en el input */
    .login-container input:focus {
        border-color: #00ddffdb;
        /* Borde cian brillante al estar en foco */
    }

    /* Cuando el input tiene texto (y no está en foco) */
    .login-container input:not(:placeholder-shown) {
        border-color: rgba(255, 255, 255, 0.8);
        /* Borde blanco sólido cuando está lleno */
    }

    /* Asegura que el placeholder también sea legible */
    .login-container input::placeholder {
        color: rgba(255, 255, 255, 0.6);
    }

    /* --- ESTILOS PARA EL SWITCH DE VISTA (de 123.html) --- */
    .view-switch {
        display: none;
        align-items: center;
        margin: auto;
        background-color: #003764;
        border-radius: 20px;
        padding: 4px;
        margin-top: 10px;
    }

    .view-switch-label {
        color: white;
        font-size: 0.8em;
        font-weight: 500;
        padding: 4px 10px;
        cursor: pointer;
        border-radius: 16px;
        transition: background-color 0.3s ease;
    }

    .view-switch-label.active {
        background-color: #fff;
        color: var(--primary-color);
        box-shadow: 0 1px 3px rgba(0, 0, 0, 0.2);
    }

    .main-title-container {
        position: relative;
        display: flex;
        justify-content: flex-start;
        align-items: center;
        padding-left: 20px;
        /* Padding estándar */
        margin-top: -10px;
        /* Separación de la cabecera solicitada */
    }

    #list-title {
        flex-grow: 1;
        /* Permite que el título ocupe el espacio y empuje el switch */
        margin-right: 10px;
        /* Espacio entre el título y el switch */
    }

    /* Corrección de Z-Index para que el modal de contacto personal aparezca al frente */
    #personal-contact-modal,
    #contact-confirm-modal {
        z-index: 1052;
    }

    /* Barra de Completitud de Datos */
    .completeness-bar-container {
        position: absolute;
        bottom: 0;
        left: 0;
        width: 100%;
        height: 1px;
        background-color: rgba(0, 0, 0, 0.05);
    }

    .completeness-bar {
        height: 100%;
        background-color: #007bff;
        /* Azul */
        transition: width 0.3s ease;
    }

    /* --- ESTILOS BIOMETRÍA --- */
    /* Toast Notifications */
    .toast-notification {
        position: fixed;
        bottom: 20px;
        left: 50%;
        transform: translateX(-50%);
        background-color: #333;
        color: white;
        padding: 12px 24px;
        border-radius: 25px;
        z-index: 10000;
        font-size: 0.9rem;
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.3);
        animation: fadeIn 0.3s ease-out;
    }

    /* --- CORRECCIÓN DE ALINEACIÓN BIOMETRÍA --- */
    .login-actions-row {
        display: flex;
        flex-direction: row;
        /* Asegura que estén en línea */
        justify-content: space-between;
        /* Empuja los elementos a los extremos */
        align-items: stretch;
        /* Estira la altura para que sean idénticos */
        gap: 10px;
        /* Espacio entre el botón de entrar y la huella */
        margin-top: 15px;
        width: 100%;
        height: 48px;
        /* Altura fija para evitar saltos raros */
    }

    .btn-login {
        flex: 1;
        /* Ocupa TODO el espacio disponible (Magia aquí) */
        width: auto;
        /* Resetea anchos fijos */
        margin-top: 0 !important;
        display: flex;
        align-items: center;
        justify-content: center;
    }

    .biometric-container {
        /* Eliminamos el 'display: none' del CSS base para controlarlo mejor, 
       pero mantén el style="display:none" en el HTML inicial */
        width: 48px;
        /* Ancho fijo cuadrado igual a la altura */
        flex-shrink: 0;
        /* Prohíbe que se aplaste */
    }

    .btn-biometric {
        background: rgba(255, 255, 255, 0.1);
        border: 1px solid rgba(255, 255, 255, 0.3);
        color: white;
        width: 100%;
        /* Llena el contenedor */
        height: 100%;
        /* Llena el contenedor */
        border-radius: 8px;
        display: flex;
        align-items: center;
        justify-content: center;
        padding: 0;
        cursor: pointer;
        transition: all 0.2s ease;
        backdrop-filter: blur(5px);
    }

    .btn-biometric:hover {
        background: rgba(255, 255, 255, 0.25);
        border-color: #00ddffdb;
    }

    .biometric-icon {
        width: 26px;
        /* Tamaño del icono ajustado */
        height: 26px;
        fill: currentColor;
    }

    .biometric-options {
        display: flex;
        align-items: center;
        justify-content: center;
        margin-top: 10px;
        margin-bottom: 5px;
        color: rgba(255, 255, 255, 0.7);
        font-size: 0.85em;
    }

    .biometric-options input {
        width: auto !important;
        margin-right: 8px;
        cursor: pointer;
    }

    /* Estado deshabilitado del botón biométrico */
    .btn-biometric:disabled,
    .btn-biometric.is-disabled {
        opacity: 0.3;
        cursor: not-allowed;
        pointer-events: none;
        /* Evita clicks */
        filter: grayscale(100%);
    }

    /* Estilos del Switch (Checkbox bonito) */
    .switch-container {
        display: flex;
        justify-content: center;
        align-items: center;
    }

    .switch-label {
        display: flex;
        align-items: center;
        cursor: pointer;
        color: rgba(255, 255, 255, 0.8);
        font-size: 0.9em;
        user-select: none;
    }

    .switch-label input {
        display: none;
        /* Ocultar checkbox real */
    }

    .checkbox-custom {
        width: 18px;
        height: 18px;
        border: 2px solid rgba(255, 255, 255, 0.5);
        border-radius: 4px;
        margin-right: 8px;
        position: relative;
        transition: all 0.2s;
    }

    /* Cuando está marcado */
    .switch-label input:checked+.checkbox-custom {
        background-color: #00ddffdb;
        border-color: #00ddffdb;
    }

    .switch-label input:checked+.checkbox-custom::after {
        content: '✔';
        position: absolute;
        top: 50%;
        left: 50%;
        transform: translate(-50%, -50%);
        color: #003764;
        font-size: 12px;
        font-weight: bold;
    }

    /* Botón atrás en login */
    .btn-back-login {
        position: absolute;
        top: 20px;
        left: 20px;
        color: rgba(255, 255, 255, 0.6);
        font-size: 2.5rem;
        text-decoration: none;
        z-index: 10;
        line-height: 0.5;
        transition: color 0.3s;
    }

    .btn-back-login:hover {
        color: white;
    }

    /* Acciones del Header alineadas a la derecha */
    .header-right-actions {
        margin-left: auto;
        display: flex;
        align-items: center;
        gap: 5px;
    }

    .btn-icon-only {
        background: transparent;
        border: none;
        padding-left: 5px;
        cursor: pointer;
        display: flex;
        align-items: center;
        justify-content: center;
    }

    /* Centrar contenido del modal de notificaciones */
    #notification-confirm-modal .modal-header,
    #notification-confirm-modal .modal-body {
        align-items: center;
        text-align: center;
    }

    /* Estilos para el Blog de Notas */
    #notes-textarea {
        width: 100%;
        height: 300px;
        padding: 15px;
        border: 1px solid #ccc;
        border-radius: 8px;
        font-family: 'Inter', sans-serif;
        font-size: 1rem;
        line-height: 1.5;
        resize: none;
        background-color: #fffdf0;
        color: #333;
        box-shadow: inset 0 1px 3px rgba(0, 0, 0, 0.1);
    }

    #notes-textarea:focus {
        outline: none;
        border-color: #003764;
        box-shadow: 0 0 0 3px rgba(0, 55, 100, 0.1);
    }

    .notes-status {
        font-size: 0.8rem;
        color: #666;
        margin-top: 5px;
        text-align: right;
        min-height: 1.2em;
    }

    /* Estilo para el botón de WhatsApp en la lista de Obreros */
    .btn-whatsapp-reminder {
        background: transparent;
        border: none;
        padding: 0;
        margin-left: 8px;
        cursor: pointer;
        display: inline-flex;
        align-items: center;
        justify-content: center;
    }

    .btn-whatsapp-reminder img {
        width: 20px;
        height: 20px;
        display: block;
    }

    /* --- ESTILOS MENU HAMBURGUESA --- */
    /* --- ESTILOS CABECERA (UNIFICADO CON PORTAL) --- */
    .app-header {
        background-color: #003764;
        /* Color base del portal */
        color: white;
        padding: 10px 20px;
        display: flex;
        justify-content: space-between;
        align-items: center;
        position: fixed;
        top: 0;
        left: 0;
        width: 100%;
        height: 66px;
        z-index: 2000;
        box-shadow: 0 2px 10px rgba(0, 0, 0, 0.3);
        border-bottom: 1px solid rgba(255, 255, 255, 0.1);
        box-sizing: border-box;
    }

    /* Centrado ABSOLUTO del Logo */
    .header-logo-container {
        position: absolute;
        left: 50%;
        top: 50%;
        transform: translate(-50%, -50%);
        display: flex;
        align-items: center;
        justify-content: center;
        height: 100%;
        pointer-events: none;
        /* Permite clics debajo si es necesario */
    }

    .header-logo {
        height: 24px;
        /* Medida precisa solicitada */
        width: auto;
        object-fit: contain;
        filter: brightness(0) invert(1);
        margin-top: 4px;
    }

    .header-controls {
        display: flex;
        align-items: center;
        width: 100%;
        box-sizing: border-box;
    }

    #nav-icon-container {
        font-size: 21px;
        color: white;
        margin-top: 3px;
        display: flex;
        align-items: center;
        justify-content: center;
    }

    .menu-toggle-btn {
        background: transparent;
        border: none;
        color: white;
        cursor: pointer;
        padding: 10px;
        display: flex;
        align-items: center;
        justify-content: center;
        -webkit-tap-highlight-color: transparent;
    }

    /* --- ESTILOS MENU HAMBURGUESA (UNIFICADO CON PORTAL) --- */
    .side-menu-overlay {
        position: fixed;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        background: rgba(0, 0, 0, 0.5);
        z-index: 2000;
        display: none;
        opacity: 0;
        transition: opacity 0.3s ease;
        backdrop-filter: blur(4px);
    }

    .side-menu-overlay.show {
        display: block;
        opacity: 1;
    }

    .side-menu {
        position: fixed;
        top: 0;
        left: 0;
        width: 280px;
        height: 100%;
        background: #ffffff !important;
        z-index: 3001 !important;
        font-family: 'Inter', sans-serif !important;
        transform: translateX(-100%) translateZ(0);
        will-change: transform;
        transition: transform 0.3s cubic-bezier(0.16, 1, 0.3, 1);
        display: flex;
        flex-direction: column;
        box-shadow: 5px 0 25px rgba(0, 0, 0, 0.3) !important;
    }

    .side-menu.show {
        transform: translateX(0);
    }

    .side-menu-header {
        padding: 7px 20px !important;
        padding-top: 17px !important;
        background: linear-gradient(135deg, #003764 0%, #001529 100%) !important;
        color: white;
        display: flex;
        justify-content: space-between;
        align-items: center;
    }

    .side-menu-header h3 {
        margin: 0;
        font-size: 1.1rem;
        font-weight: 600;
        letter-spacing: 1px;
        color: white !important;
    }

    .side-menu-header h3 img {
        height: 40px;
        filter: brightness(0) invert(1);
    }

    /* Estilo del logo */
    #menu-greeting {
        font-family: 'Inter', sans-serif !important;
        font-size: 1.1rem !important;
        font-weight: 600 !important;
        letter-spacing: 1px !important;
        color: white !important;
        margin: 0 !important;
    }

    #menu-close-btn {
        color: white;
        font-size: 2rem;
        line-height: 1;
        background: none;
        border: none;
        cursor: pointer;
        padding: 0 5px;
        padding-bottom: 4px;
    }

    .side-menu-nav {
        flex: 1;
        padding: 15px 0;
        overflow-y: auto;
        border-bottom: none !important;
        margin-bottom: 0 !important;
    }

    .menu-item {
        display: flex !important;
        align-items: center !important;
        padding: 15px 20px !important;
        color: #333 !important;
        text-decoration: none !important;
        font-size: 1rem !important;
        border-bottom: 1px solid #f0f0f0 !important;
        background-color: #ffffff !important;
        transition: background 0.2s !important;
        font-weight: 500 !important;
        line-height: 1.2 !important;
        box-sizing: border-box !important;
    }

    .menu-item:hover,
    .menu-item:active {
        background: #f8f9fa;
        color: #003764;
    }

    .side-menu-footer {
        padding: 0 !important;
        border-top: 1px solid #eee !important;
        margin-top: auto !important;
        border-bottom: none !important;
    }

    .menu-item.logout {
        color: #dc3545 !important;
        border: none !important;
        font-weight: 600 !important;
        font-family: 'Inter', sans-serif !important;
        font-size: 0.9rem !important;
        padding: 15px 20px !important;
    }

    .menu-item.logout:hover {
        background: #fff5f5 !important;
    }

    .menu-toggle-btn,
    #menu-toggle-btn {
        background: transparent;
        border: none;
        color: white;
        cursor: pointer;
        padding: 0;
        display: flex;
        align-items: center;
        justify-content: center;
    }

    .menu-item-icon {
        width: 24px !important;
        height: 24px !important;
        margin-right: 12px !important;
        object-fit: contain !important;
    }

    .menu-item-icon-right {
        width: 20px !important;
        height: 20px !important;
        margin-left: auto !important;
        object-fit: contain !important;
        opacity: 1 !important;
        filter: none !important;
    }

    /* --- ESTILOS PARA LA NUEVA HOME VIEW --- */
    #home-view {
        padding: 20px;
        padding-top: calc(85px + env(safe-area-inset-top));
        display: none;
        flex-direction: column;
        align-items: center;
        background-color: var(--background-color);
        min-height: 100vh;
    }

    #home-view.active {
        display: flex;
    }

    .home-welcome {
        text-align: center;
        margin-bottom: 30px;
    }

    .home-welcome h1 {
        font-size: 1.6rem;
        margin-bottom: 5px;
        color: var(--primary-color);
    }

    .home-welcome p {
        color: var(--text-light);
        font-size: 0.95rem;
    }

    .home-grid {
        display: grid;
        grid-template-columns: repeat(2, 1fr);
        gap: 15px;
        width: 100%;
        max-width: 450px;
    }

    .home-card {
        background: white;
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
        border: 1px solid var(--border-color);
        border-radius: 12px;
        padding: 15px;
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        text-align: center;
        cursor: pointer;
        transition: transform 0.2s, background 0.2s;
        min-height: 110px;
        /* Ajustado según solicitud del usuario */
    }

    .home-card:active {
        transform: scale(0.96);
        background: #f0f4f8;
    }

    .home-card img {
        width: 36px;
        height: 36px;
        margin-bottom: 10px;
    }

    .home-card span {
        font-size: 0.9rem;
        font-weight: bold;
        color: var(--primary-color);
        line-height: 1.2;
        display: block;
        width: 100%;
    }

    .home-grid .home-card:last-child:nth-child(odd),
    .home-card.full-width {
        grid-column: span 2;
    }

    .btn-manual-notify {
        position: relative;
    }

    .notification-badge {
        position: absolute;
        top: -6px;
        right: -6px;
        background-color: #ff416c;
        color: white;
        font-size: 10px;
        font-weight: bold;
        min-width: 18px;
        height: 18px;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        border: 2px solid white;
        box-shadow: 0 2px 4px rgba(0, 0, 0, 0.2);
        display: none;
        /* Se activa vía JS */
        z-index: 10;
    }

    .side-menu-divider {
        height: 1px !important;
        background-color: #eee !important;
        margin: 10px 20px !important;
    }

    .notifications-list {
        display: flex;
        flex-direction: column;
        gap: 12px;
        padding: 15px;
        max-width: 600px;
        margin: 0 auto;
    }

    .notification-item {
        background: white;
        padding: 15px;
        border-radius: 12px;
        box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05);
        border-left: 5px solid #00d0f0;
        cursor: pointer;
        transition: all 0.2s;
        position: relative;
    }

    .notification-item:active {
        transform: scale(0.98);
    }

    .notification-item.read {
        border-left-color: #ddd;
        opacity: 0.7;
    }

    .notification-item .nt-title {
        font-weight: bold;
        font-size: 1rem;
        color: #003764;
        margin-bottom: 4px;
    }

    .notification-item .nt-body {
        font-size: 0.9rem;
        color: #444;
        line-height: 1.4;
    }

    .notification-item .nt-date {
        font-size: 0.75rem;
        color: #aaa;
        margin-top: 10px;
        display: block;
    }

    body {
        margin: 0;
        padding: 0;
        box-sizing: border-box;
        background-color: var(--bg-color);
        color: var(--text-dark);
        min-height: 100vh;
        width: 100%;
        /* Removido overflow: hidden para rehabilitar el scroll nativo libre */
        overscroll-behavior-y: contain;
        /* Evita que el navegador recargue al jalar */
    }

    #toast-container {
        position: fixed;
        top: 20px;
        right: 20px;
        z-index: 10000;
        display: flex;
        flex-direction: column;
        gap: 10px;
        width: 300px;
        max-width: 85vw;
        pointer-events: none;
    }

    .toast-notification {
        background: rgba(0, 55, 100, 0.95);
        color: white;
        padding: 15px;
        border-radius: 12px;
        box-shadow: 0 4px 15px rgba(0, 0, 0, 0.3);
        font-size: 0.9rem;
        border-left: 5px solid #00d0f0;
        backdrop-filter: blur(10px);
        transform: translateX(120%);
        transition: transform 0.4s cubic-bezier(0.175, 0.885, 0.32, 1.275), opacity 0.3s;
        pointer-events: auto;
        cursor: pointer;
    }

    .toast-notification.show {
        transform: translateX(0);
    }

    /* --- PULL TO REFRESH STYLES --- */
    #ptr-loader {
        position: fixed;
        top: 0;
        left: 0;
        width: 100%;
        height: 80px;
        display: flex;
        align-items: center;
        justify-content: center;
        z-index: 2100;
        pointer-events: none;
        transform: translateY(-100%);
        transition: transform 0.2s cubic-bezier(0.175, 0.885, 0.32, 1.275);
    }

    #ptr-loader.pulling {
        transition: none;
    }

    #ptr-loader .ptr-circle {
        width: 40px;
        height: 40px;
        background: white;
        border-radius: 50%;
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.2);
        display: flex;
        align-items: center;
        justify-content: center;
        color: var(--primary-color);
    }

    #ptr-loader .ptr-spinner {
        width: 20px;
        height: 20px;
        border: 3px solid rgba(0, 208, 240, 0.2);
        border-top-color: #00d0f0;
        border-radius: 50%;
        animation: ptr-spin 0.8s linear infinite;
        display: none;
    }

    @keyframes ptr-spin {
        to {
            transform: rotate(360deg);
        }
    }

    #ptr-loader.loading .ptr-spinner {
        display: block;
    }

    #ptr-loader.loading .ptr-icon {
        display: none;
    }

    #sw-version {
        font-family: 'Inter', sans-serif !important;
        color: rgba(0, 0, 0, 0.4) !important;
        font-size: 11px !important;
        padding: 10px 20px !important;
        text-align: left !important;
        font-weight: 400 !important;
        display: flex !important;
        align-items: center !important;
        gap: 8px !important;
        margin-right: auto !important;
    }
</style>