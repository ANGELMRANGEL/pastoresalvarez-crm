<?php
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");
?>
<?php
// INICIO: Carga de datos para los formularios
require_once '../../includes/db_connection.php';

// Obtener Vías de Llegada
$sql_vias = "SELECT nombre FROM VIA_LLEGADA_ALCANCE ORDER BY FIELD(nombre, 'En persona (Dx1)', 'Recinto', 'Atalaya x1 (Ax1)', 'Lampara', 'Misión 70 (M70)', 'Familia ganando Familias (FgF)', 'Redes Sociales', 'Toma Evangelística', '¡Ven y Ve!', 'Reforma', 'Otros')";
$result_vias = $conn->query($sql_vias);
$vias_llegada = [];
if ($result_vias && $result_vias->num_rows > 0) {
    while ($row = $result_vias->fetch_assoc()) {
        $vias_llegada[] = $row;
    }
}

// Obtener Rangos de Edad
$sql_rangos = "SELECT id, rango FROM RANGO_EDAD ORDER BY id";
$result_rangos = $conn->query($sql_rangos);
$rangos_edad = [];
if ($result_rangos && $result_rangos->num_rows > 0) {
    while ($row = $result_rangos->fetch_assoc()) {
        $rangos_edad[] = $row;
    }
}

// Obtener Obreros (para Alcance) - Eliminado pre-carga por seguridad de datos
$obreros_data = [];

// Obtener Redes (para PIR)
$sql_redes = "SELECT id, red FROM REDES ORDER BY red";
$result_redes = $conn->query($sql_redes);
$redes_data = [];
if ($result_redes && $result_redes->num_rows > 0) {
    while ($row = $result_redes->fetch_assoc()) {
        $redes_data[] = $row;
    }
}

// Obtener teléfono del Coordinador Toma de Datos
$sql_coord = "SELECT a.telefono 
              FROM USUARIOS u 
              JOIN ALMAS a ON u.cedula = a.cedula 
              WHERE u.rol = 'Coordinador Toma de Datos' 
                 OR u.rol_secundario = 'Coordinador Toma de Datos' 
                 OR u.rol_terciario = 'Coordinador Toma de Datos' 
                 OR u.rol = 'Coordinador Territorial'
                 OR u.rol_secundario = 'Coordinador Territorial'
                 OR u.rol_terciario = 'Coordinador Territorial'
              LIMIT 1";
$result_coord = $conn->query($sql_coord);
$telefono_coordinador = '';
if ($result_coord && $result_coord->num_rows > 0) {
    $row_coord = $result_coord->fetch_assoc();
    $telefono_coordinador = $row_coord['telefono'];
}

// Obtener todos los registros de ALMAS (para Captadores en PIR) - Eliminado pre-carga por seguridad de datos
$captadores_data = [];

$conn->close();
// FIN: Carga de datos
?>
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=no">
    <title>Formulario de Registro Único</title>
    <meta name="description" content="Aqui registrarás las personas que estas evangelizando.">
    <meta property="og:title" content="Registro Único Pastores Álvarez">
    <meta property="og:description" content="Aqui registrarás las personas que estas evangelizando.">
    <meta property="og:image" content="../../assets/images/registro.png">
    <meta property="og:type" content="website">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/intl-tel-input@18.2.1/build/css/intlTelInput.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="manifest" href="../../manifest.json">
    <script src="https://cdn.jsdelivr.net/npm/canvas-confetti@1.6.0/dist/confetti.browser.min.js"></script>
    <style>
        /* Estilos para el botón Añadir */
        .add-button-container {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .add-button-container input {
            flex-grow: 1;
        }

        .btn-add {
            padding: 12px 15px;
            border: none;
            border-radius: 8px;
            background-color: #28a745;
            /* Verde */
            color: #fff;
            font-size: 1em;
            font-weight: 600;
            cursor: pointer;
            transition: background-color 0.3s ease;
        }

        .btn-add:hover {
            background-color: #218838;
        }

        .input-error {
            border-color: red !important;
            box-shadow: 0 0 0 3px rgba(255, 0, 0, 0.25) !important;
        }

        .input-error {
            border-color: red !important;
            box-shadow: 0 0 0 3px rgba(255, 0, 0, 0.25) !important;
        }

        /* Estilos para el campo de teléfono con botón de pegar */
        .input-with-button {
            display: flex;
            align-items: center;
            gap: 5px;
            /* Adjust spacing between input and button */
        }

        .input-with-button input {
            flex-grow: 1;
        }

        .btn-paste {
            padding: 10px 12px;
            border: none;
            border-radius: 8px;
            background-color: #007bff;
            /* Blue */
            color: #fff;
            font-size: 1em;
            cursor: pointer;
            transition: background-color 0.3s ease;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .btn-paste:hover {
            background-color: #0056b3;
        }

        /* Estilos para la Modal de Añadir Hacedor */
        .modal-add-hacedor {
            display: none;
            /* Oculto por defecto */
            position: fixed;
            z-index: 1000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            overflow: auto;
            background-color: rgba(0, 0, 0, 0.6);
            justify-content: center;
            align-items: center;
        }

        .modal-add-hacedor-content {
            background-color: #fefefe;
            padding: 25px;
            border-radius: 12px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.3);
            width: 90vw;
        }

        /* NUEVOS ESTILOS PARA UNIFICAR EL BOTÓN DE CIERRE */
        .modal-close-button {
            position: absolute;
            top: 6px;
            right: 18px;
            color: #d30000;
            font-size: 1.75em;
            font-weight: bold;
            cursor: pointer;
        }

        .modal-close-button:hover,
        .modal-close-button:focus {
            color: black;
            text-decoration: none;
        }

        .modal-back-button {
            position: absolute;
            top: 25px;
            left: 20px;
            color: #888;
            font-size: 2.5rem;
            font-weight: 300;
            cursor: pointer;
            text-decoration: none;
            line-height: 0.6;
            transition: color 0.2s;
        }

        .modal-back-button:hover {
            color: #333;
        }

        /* Asegurar que los contenedores de las modales tengan posición relativa */
        .modal-content,
        .modal-add-hacedor-content {
            position: relative;
        }


        /* Estilos Globales Unificados */
        html,
        body {
            height: 100%;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif;
            background-color: #f4f7f6;
            color: #333;
            overflow: hidden;
        }

        /* Add overflow: hidden to body */
        .view {
            display: flex;
            flex-direction: column;
            height: 100%;
        }

        /* Change min-height to height */
        .app-header {
            background-color: #0a2540;
            color: #fff;
            padding: 15px 20px;
            text-align: center;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .section-title {
            margin: 0;
            font-size: 1.8em;
            font-weight: 600;
        }

        .app-main {
            flex-grow: 1;
            padding: 20px 20px 300px 20px;
            display: flex;
            justify-content: center;
            align-items: flex-start;
            overflow-y: auto;
            -webkit-overflow-scrolling: touch;
        }

        /* Aumentado bottom a 300px */
        .form-container {
            background-color: #ffffff;
            border-radius: 12px;
            box-shadow: 0 6px 20px rgba(0, 0, 0, 0.08);
            max-width: 600px;
            width: 100%;
            padding: 30px;
            box-sizing: border-box;
        }

        .form-container fieldset {
            border: none;
            padding: 0;
            margin-bottom: 25px;
        }

        .form-container legend {
            font-weight: 700;
            font-size: 1.4em;
            color: #0a2540;
            margin-bottom: 20px;
            padding-bottom: 10px;
            border-bottom: 2px solid #e0e0e0;
            display: block;
            width: 100%;
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-group label {
            font-weight: 500;
            color: #555;
            margin-bottom: 8px;
            display: block;
            font-size: 0.95em;
        }

        .form-group input,
        .form-group select,
        .form-group textarea {
            width: 100%;
            padding: 12px 15px;
            border-radius: 8px;
            border: 1px solid #dcdcdc;
            box-sizing: border-box;
            font-size: 1em;
            background-color: #fdfdfd;
            transition: border-color 0.2s ease, box-shadow 0.2s ease;
        }

        .form-group input:focus,
        .form-group select:focus,
        .form-group textarea:focus {
            border-color: #007bff;
            box-shadow: 0 0 0 3px rgba(0, 123, 255, 0.25);
            outline: none;
        }

        .btn-submit {
            width: 100%;
            padding: 14px;
            border: none;
            border-radius: 8px;
            background-color: #007bff;
            color: #fff;
            font-size: 1.1em;
            font-weight: 600;
            cursor: pointer;
            transition: background-color 0.3s ease;
        }

        .btn-submit:hover {
            background-color: #0056b3;
        }

        .hidden {
            display: none;
        }

        .select-wrapper {
            position: relative;
        }

        .select-wrapper::after {
            font-size: 0.7em;
            color: #555;
            position: absolute;
            right: 15px;
            top: 50%;
            transform: translateY(-50%);
            pointer-events: none;
        }

        .progress-bar {
            height: 8px;
            background-color: #e9ecef;
            border-radius: 4px;
            margin-bottom: 10px;
            overflow: hidden;
        }

        .progress-bar-fill {
            height: 100%;
            width: 0%;
            background-color: #007bff;
            transition: width 0.5s ease-in-out;
            border-radius: 4px;
        }

        .progress-text {
            text-align: center;
            font-weight: 600;
            margin-bottom: 10px;
            color: #555;
            font-size: 0.9em;
        }

        .button-group {
            display: flex;
            gap: 10px;
        }

        .optional-label {
            color: green;
            font-size: 0.8em;
            font-weight: normal;
            margin-left: 5px;
        }

        /* --- ESTILO UNIFICADO BOTÓN ATRÁS --- */
        .nav-btn-back {
            background: transparent !important;
            border: none !important;
            font-size: 1.5rem !important;
            /* Tamaño idéntico para ambos */
            color: #ffffff !important;
            /* Blanco sólido idéntico */
            cursor: pointer;
            padding: 10px;
            /* Amplía el área táctil sutilmente */
            display: inline-flex;
            align-items: center;
            justify-content: center;
            transition: transform 0.2s ease, opacity 0.2s ease;
            text-decoration: none !important;
            /* Vital por si usas <a> */
            line-height: 1;
        }

        .nav-btn-back:hover {
            opacity: 0.8;
            transform: scale(1.1);
        }

        .form-row {
            display: flex;
            gap: 20px;
            /* Adjust as needed for spacing */
            width: 100%;
        }

        .form-row .form-group {
            flex: 1;
            /* Distribute space equally */
        }

        #toast {
            visibility: hidden;
            min-width: 300px;
            background-color: #007bff;
            color: #fff;
            text-align: center;
            border-radius: 8px;
            padding: 16px;
            position: fixed;
            z-index: 1001;
            left: 50%;
            transform: translateX(-50%);
            /* Centering using transform */
            bottom: 50px;
            font-size: 17px;
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.2);
            opacity: 0;
            transition: opacity 0.5s, bottom 0.5s;
        }

        #toast.show {
            visibility: visible;
            bottom: 50px;
            opacity: 1;
        }

        #toast.success {
            background-color: #28a745;
        }

        #toast.error {
            background-color: #dc3545;
        }

        /* Contenedor para el campo de Necesidad Inmediata y el botón 911 */
        .need-group-container {
            display: flex;
            align-items: flex-end;
            gap: 15px;
        }

        .need-input-container {
            flex: 3;
        }

        .need-button-container {
            flex: 1;
            display: flex;
            justify-content: center;
        }

        .btn-911 {
            width: 44px;
            height: 45px;
            border-radius: 50%;
            background-color: transparent;
            color: #333;
            border: 2px solid #333;
            font-size: 0.9em;
            font-weight: 600;
            cursor: pointer;
            transition: background-color 0.3s ease, color 0.3s ease;
        }

        .btn-911.active {
            background-color: #dc3545;
            color: #fff;
            border-color: #dc3545;
        }

        /* Estilos para la modal 911 */
        .modal {
            display: none;
            position: fixed;
            z-index: 99999;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            overflow: auto;
            background-color: rgba(0, 0, 0, 0.4);
            justify-content: center;
            align-items: center;
        }

        .modal-content {
            background-color: #fefefe;
            padding: 30px;
            border: 1px solid #888;
            border-radius: 12px;
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.2);
            width: 100%;
            max-width: 480px;
            margin: 40px;
            position: relative;
            text-align: center;
            /* Added to center content */
        }

        .modal-content-pin {
            background-color: #fefefe;
            padding: 30px;
            border: 1px solid #888;
            border-radius: 12px;
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.2);
            width: 100%;
            max-width: 478px;
            position: relative;
            text-align: center;
            margin: 49px;
            transform: translateY(-154px);
        }

        .modal-content-pin h2 {
            margin: 0px;
            font-size: 1.2em;
        }

        .modal-content-pin p {
            font-size: 0.85em;
        }

        #confirm-911-modal .modal-content {
            padding: 30px;
        }

        #confirm-911-modal h2 {
            font-size: 1.3em;
            margin-bottom: 10px;
        }

        #confirm-911-modal p {
            font-size: 1.1em;
            color: #555;
        }

        /* Asegura que la posición del tooltip sea relativa a la página */
        #help-911-tooltip {
            position: fixed;
            display: none;
            background-color: #f9f9f9;
            border: 1px solid #ccc;
            border-radius: 8px;
            padding: 10px;
            z-index: 100000;
            /* Aumentado para estar sobre la modal */
            width: 250px;
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.1);
        }

        #welcome-modal .modal-content {
            text-align: center;
        }

        #welcome-modal h2 {
            margin-top: 0;
        }

        #welcome-modal ol {
            text-align: left;
            display: inline-block;
            margin: 0;
            padding-left: 20px;
        }

        #welcome-modal .close-button {
            color: #aaa;
            float: right;
            font-size: 1.3em;
            font-weight: bold;
            cursor: pointer;
        }

        #hacedor-info-modal .close-button {
            color: #aaa;
            float: right;
            font-size: 1.3em;
            font-weight: bold;
            cursor: pointer;
        }

        #pez-info-modal .close-button {
            color: #aaa;
            float: right;
            font-size: 1.3em;
            font-weight: bold;
            cursor: pointer;
        }

        #welcome-modal .close-button:hover,
        #welcome-modal .close-button:focus {
            color: black;
            text-decoration: none;
        }

        #hacedor-info-modal.close-button:hover,
        #welcome-modal .close-button:focus {
            color: black;
            text-decoration: none;
        }

        #pez-info-modal .close-button:hover,
        #welcome-modal .close-button:focus {
            color: black;
            text-decoration: none;
        }

        .blurred {
            filter: blur(5px);
            pointer-events: none;
            transition: filter 0.3s ease-in-out;
        }

        /* Estilos para la animación del nombre del hacedor */
        /* Estilos para Toggle Badges (WA y Propio) */
        .toggle-badge {
            display: flex !important;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            padding: 0 12px;
            border-radius: 10px;
            transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
            user-select: none;
            border: 1.5px solid #dee2e6;
            background: #ffffff;
            color: #6c757d;
            box-shadow: 0 1px 2px rgba(0, 0, 0, 0.05);
            min-width: 48px;
            height: auto;
            align-self: stretch;
        }

        .toggle-badge:active {
            transform: scale(0.95);
        }

        .toggle-badge input {
            display: none;
        }

        /* WA Active Style */
        .toggle-badge.wa:has(input:checked) {
            background-color: #25D366 !important;
            border-color: #1eb954 !important;
            color: #fff !important;
            box-shadow: inset 0 2px 4px rgba(0, 0, 0, 0.1);
        }

        /* Propio Active Style */
        .toggle-badge.propio:has(input:checked) {
            background-color: #007bff !important;
            border-color: #0069d9 !important;
            color: #fff !important;
            box-shadow: inset 0 2px 4px rgba(0, 0, 0, 0.1);
        }

        .iti {
            width: 100%;
            display: block;
        }

        .hacedor-name-group {
            max-height: 0;
            overflow: hidden;
            opacity: 0;
            transition: max-height 0.5s ease-out, opacity 0.5s ease-out;
        }

        .hacedor-name-group.hacedor-name-shown {
            max-height: 250px;
            /* Aumentado para acomodar nombre y teléfono */
            opacity: 1;
        }

        .iti {
            width: 100%;
        }

        /* Placeholder con menor opacidad */
        ::placeholder {
            opacity: 0.4;
        }

        /* Estilos para el modo Window Controls Overlay */
        :root {
            --titlebar-area-height: env(titlebar-area-height, 30px);
        }

        @media (display-mode: window-controls-overlay) {
            body {
                padding-top: var(--titlebar-area-height);
            }

            .app-header {
                position: fixed;
                top: 0;
                left: 0;
                right: 0;
                height: var(--titlebar-area-height);
                -webkit-app-region: drag;
                app-region: drag;
            }
        }

        /* Estilos para la vista de éxito (Fiesta en los Cielos) */
        #success-view {
            display: none;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            height: 100%;
            width: 100%;
            position: fixed;
            top: 0;
            left: 0;
            background-color: #f4f7f6;
            z-index: 2000;
            padding: 20px;
            box-sizing: border-box;
        }

        .animate-pop-in {
            animation: popIn 1s cubic-bezier(0.68, -0.55, 0.27, 1.55) forwards;
            opacity: 0;
            transform: scale(0.5);
        }

        @keyframes popIn {
            0% {
                opacity: 0;
                transform: scale(0.5);
            }

            100% {
                opacity: 1;
                transform: scale(1);
            }
        }
    </style>
</head>

<body>

    <div id="new-hacedor-welcome-modal" class="modal" style="display: none;">
        <div class="modal-content">
            <span class="modal-close-button">&times;</span>
            <h2>¡Que buena decisión! 🙌</h2>
            <p>Sumarte a los obreros del Reino</p>
        </div>
    </div>

    <div id="pin-modal" class="modal" style="display: none;">
        <div class="modal-content-pin">
            <a href="../../index.html" class="modal-back-button" title="Volver">&#8249;</a>
            <h2>Verificación</h2>
            <p>Ingresa el PIN para continuar.</p>
            <div class="form-group">
                <input type="password" id="pin-input" name="pin"
                    style="text-align: center; font-size: 1.5em; letter-spacing: 0.5em;">
            </div>
            <div class="button-group" style="justify-content: center;">
                <button type="button" id="pin-submit-button" class="btn-submit" style="width: 100%;">Verificar</button>
            </div>
        </div>
    </div>

    <div id="main-view" class="view">
        <header class="app-header">
            <button type="button" class="nav-btn-back" onclick="globalGoBack(event)" title="Volver al Portal">
                <i class="fas fa-chevron-left"></i>
            </button>
            <h2 id="header-title" class="section-title" style="flex-grow: 1; text-align: left;">Registro Unificado</h2>
            <div style="width: 150px; text-align: right;">
                <div class="progress-text"></div>
                <div class="progress-bar">
                    <div class="progress-bar-fill"></div>
                </div>
            </div>
        </header>
        <main class="app-main">
            <div class="form-container">
                <form id="unified-form" action="procesar_registro.php" method="POST"></form>
            </div>
        </main>
    </div>
    <div id="confirm-911-modal" class="modal">
        <div class="modal-content">
            <div style="position: relative; margin-bottom: 20px; text-align: center;">
                <h2 style="margin: 0; ">¿SEGURO ES UNA EMERGENCIA? 🤔</h2>
            </div>
            <p style="margin: 0; text-align: center;">Pulsa <span id="show-emergencies-btn"
                    style="color: #007bff; cursor: pointer; font-weight: bold; text-decoration: underline;">aquí</span>
                para saber cuales son las emergencias.</p>
            <div style="display: flex; justify-content: space-around; margin-top: 20px;">
                <button type="button" id="confirm-911-yes" class="btn-submit"
                    style="width: 45%; background-color: #28a745;">Sí</button>
                <button type="button" id="confirm-911-no" class="btn-submit"
                    style="width: 45%; background-color: #dc3545;">No</button>
            </div>
        </div>
    </div>
    <div id="help-911-tooltip"
        style="display: none; position: fixed; background-color: #f9f9f9; border: none; border-radius: 8px; padding: 10px; z-index: 100000; width: 250px; box-shadow: 0 4px 8px rgba(0,0,0,0.1);">
        <p style="margin-top: 0; font-weight: bold;">En las ultimas 96 horas:</p>
        <ul style="list-style-type: disc; padding-left: 20px; margin: 0;">
            <li>Hecho punible</li>
            <li>Pensamientos de Suicidio.</li>
            <li>Violencia Familiar Extrema.</li>
            <li>Enfermedad Incurable.</li>
            <li>Violación</li>
            <li>Extorsión/Secuestro.</li>
            <li>Pérdida de Vivienda.</li>
            <li>Pérdida de un Familiar.</li>
        </ul>
        <span id="close-911-help"
            style="position: absolute; top: 5px; right: 10px; color: #dc3545; cursor: pointer; font-size: 1.5em; font-weight: bold;">&times;</span>
    </div>
    <div id="toast"></div>

    <div id="cedula-confirm-modal" class="modal">
        <div class="modal-content">
            <span class="modal-close-button">&times;</span>
            <h3>¿SEGURO QUE ES TU CÉDULA? 🤔</h3>
            <p><strong id="confirmed-cedula-number"></strong></p>
            <p style="margin: 0; text-align: center;">Si respondes que sí,<br>te registrarás como Hacedor.</p>
            <div style="display: flex; justify-content: space-around; margin-top: 20px;">
                <button type="button" id="confirm-cedula-yes" class="btn-submit"
                    style="width: 45%; background-color: #28a745;">Si</button>
                <button type="button" id="confirm-cedula-no" class="btn-submit"
                    style="width: 45%; background-color: #dc3545;">No</button>
            </div>
        </div>
    </div>

    <div id="success-view">
        <h1 class="animate-pop-in" style="color: #0a2540; font-size: 2.5em; text-align: center;">¡HAY FIESTA EN LOS
            CIELOS!</h1>
        <a id="backup-button" href="#" target="_blank" class="btn-submit"
            style="margin-top: 40px; max-width: 200px; background-color: #25D366; display: none; align-items: center; justify-content: center; gap: 10px; text-decoration: none;">
            <img src="../../assets/images/wicon.svg" alt="WhatsApp" style="width: 24px; height: 24px;">
            Respaldar
        </a>
        <button type="button" id="recycle-button" class="btn-submit"
            style="margin-top: 20px; max-width: 200px; background-color: #17a2b8;">Otro Registro</button>
        <button type="button" id="restart-button" class="btn-submit"
            style="margin-top: 20px; max-width: 200px; background-color: #007bff; display: none;">Inicio</button>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/intl-tel-input@18.2.1/build/js/intlTelInput.min.js"></script>
    <script>
        // --- INICIO: Lógica del Formulario Unificado ---

        // --- Lógica para asegurar que el input esté visible cuando el teclado virtual aparece ---
        document.addEventListener('focusin', (event) => {
            const target = event.target;
            // Check if the focused element is an input, select, or textarea
            if (target.tagName === 'INPUT' || target.tagName === 'SELECT' || target.tagName === 'TEXTAREA') {
                // Add a small delay to allow the virtual keyboard to appear first
                setTimeout(() => {
                    target.scrollIntoView({ behavior: 'smooth', block: 'center' });
                }, 300); // Sincronizado a 300ms
            }
        });

        // Super Fix para teclado (Visual Viewport)
        if (window.visualViewport) {
            window.visualViewport.addEventListener('resize', () => {
                if (window.visualViewport.height >= window.innerHeight * 0.85) {
                    const main = document.querySelector('.app-main');
                    if (main) main.scrollTo({ top: 0, behavior: 'smooth' });
                }
            });
        }

        // Reseteo de scroll cuando se oculta el teclado
        document.addEventListener('focusout', () => {
            setTimeout(() => {
                const activeTag = document.activeElement ? document.activeElement.tagName : '';
                if (!['INPUT', 'SELECT', 'TEXTAREA'].includes(activeTag)) {
                    const main = document.querySelector('.app-main');
                    if (main) main.scrollTo({ top: 0, behavior: 'smooth' });
                }
            }, 100);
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

        // Datos desde PHP
        const viasLlegadaData = <?php echo json_encode($vias_llegada); ?>;
        const rangosEdadData = <?php echo json_encode($rangos_edad); ?>;
        const obrerosData = <?php echo json_encode($obreros_data); ?>;
        const captadoresData = <?php echo json_encode($captadores_data); ?>;
        const redesData = <?php echo json_encode($redes_data); ?>;
        const telefonoCoordinador = "<?php echo $telefono_coordinador; ?>";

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
                if (/^(58)?0?4(12|14|16|22|24|26)/.test(val) && iti.getSelectedCountryData().iso2 !== 've') {
                    iti.setCountry('ve');
                }
                validateCurrentStep();
            });
        }

        // --- Definiciones de Pasos para cada Formulario ---

        const pirStepContents = {
            2: `
                <fieldset>
                    <legend>Paso 2: Datos del Captador</legend>
                    <input type="hidden" id="red_guardia" name="red_guardia" value="Pastores Alvarez">
                    <div class="form-group">
                        <label for="cedula_captador">Cédula del Captador</label>
                        <input type="text" id="cedula_captador" name="cedula_captador" required>
                    </div>
                        <div id="captador-not-found-message" style="color: #3ea6ff; font-size: 0.9em; display: none; margin-top: -10px; margin-bottom: 10px; font-weight: bold;">Captador no encontrado</div>
                        <div id="captador-name-group" class="hacedor-name-group">
                            <div class="form-group">
                                <label for="captador">Nombre del Captador</label>
                                <input type="text" id="captador" name="captador" style="background-color: #e9ecef;" readonly placeholder="Nombre del Captador" required>
                            </div>
                            <div class="form-group">
                                <label for="telefono_captador">Teléfono del Captador</label>
                                <input type="tel" id="telefono_captador" name="telefono_captador" placeholder="04121234567">
                                <span id="telefono_captador-error" style="color: red; font-size: 0.8em; display: none;"></span>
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
                    <legend>Paso 3: Datos del Pez</legend>
                    <div class="form-group"><label for="nombre">Nombre</label><input type="text" id="nombre" name="nombre" required></div>
                    <div class="form-group"><label for="apellido">Apellido</label><input type="text" id="apellido" name="apellido" required></div>
                    <div class="form-group"><label for="cedula">Cédula <span class="optional-label">(no obligatorio)</span></label><input type="text" id="cedula" name="cedula"></div>                    
                    <div class="form-group">
                        <label for="telefono">Teléfono</label>
                        <div style="display: flex; align-items: flex-start; gap: 8px; width: 100%;">
                            <div style="flex: 0 0 58%;">
                                <input type="tel" id="telefono" name="telefono" placeholder="04121234567" required style="width: 100%;">
                            </div>
                            <div style="flex: 0 0 19%; display: flex; flex-direction: column; align-items: center; gap: 4px;">
                                <label class="toggle-badge wa" title="Whatsapp" style="margin: 0; height: 42px; width: 50%; min-width: 0;">
                                    <input type="checkbox" id="whatsapp" name="whatsapp">
                                    <i class="fab fa-whatsapp" style="font-size: 1.4em;"></i>
                                </label>
                                <span style="font-size: 8px; color: #6c757d; font-weight: 600; text-transform: uppercase; letter-spacing: 0px; white-space: nowrap;">Whatsapp</span>
                            </div>
                            <div style="flex: 0 0 19%; display: flex; flex-direction: column; align-items: center; gap: 4px;">
                                <label class="toggle-badge propio" title="Propio" style="margin: 0; height: 42px; width: 50%; min-width: 0;">
                                    <input type="checkbox" id="propio" name="propio">
                                    <i class="fas fa-user-check" style="font-size: 1.3em;"></i>
                                </label>
                                <span style="font-size: 8px; color: #6c757d; font-weight: 600; text-transform: uppercase; letter-spacing: 0px; white-space: nowrap;">Propio</span>
                            </div>
                        </div>
                        <span id="telefono-error" style="color: red; font-size: 0.8em; display: none;"></span>
                    </div>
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
                    <input type="hidden" id="red_pastoral" name="red_pastoral" value="Pastores Alvarez">
                    <div class="form-group"><label for="nombre_invito">Nombre del Hacedor <span class="optional-label">(no obligatorio)</span></label><input type="text" id="nombre_invito" name="nombre_invito"></div>
                    <div class="form-group"><label for="telefono_invito">Teléfono del Hacedor <span class="optional-label">(no obligatorio)</span></label><input type="tel" id="telefono_invito" name="telefono_invito" placeholder="04121234567"><span id="telefono_invito-error" style="color: red; font-size: 0.8em; display: none;"></span></div>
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
                    <legend>Paso 2: Datos del Hacedor</legend>
                    <input type="hidden" id="red_pastoral" name="red_pastoral" value="Pastores Alvarez">
                    <div class="form-group">
                        <label for="cedula_hacedor">Cédula del Hacedor</label>
                        <input type="text" id="cedula_hacedor" name="cedula_hacedor" required>
                    </div>
                    <div id="hacedor-name-group" class="hacedor-name-group">
                        <div class="form-group">
                            <label for="nombre_hacedor">Nombre del Hacedor<span id="hacedor-not-found-message" style="color: red; font-size: 0.8em; display: none;"></span></label>
                            <input type="text" id="nombre_hacedor" name="nombre_hacedor" style="background-color: #e9ecef;" readonly placeholder="Nombre del Hacedor">
                        </div>
                        <div class="form-group">
                            <label for="telefono_hacedor">Teléfono del Hacedor</label>
                            <input type="tel" id="telefono_hacedor" name="telefono_hacedor" style="background-color: #e9ecef;" readonly placeholder="Teléfono del Hacedor">
                        </div>
                    </div>
                    <input type="hidden" id="estrategia_alcance" name="estrategia_alcance" value="Orando">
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
                    <div class="form-row">
                        <div class="form-group" style="flex: 0 0 35%; max-width: 35%;"><label for="sexo">Sexo</label><div class="select-wrapper"><select id="sexo" name="sexo" required><option value="" disabled selected>Elegir</option><option value="Masculino">M</option><option value="Femenino">F</option></select></div></div>
                        <div class="form-group" style="flex: 0 0 59%; max-width: 59%;"><label for="rango_edad_id">Edad</label><div class="select-wrapper"><select id="rango_edad_id" name="rango_edad_id" required><option value="" disabled selected>Elegir un rango</option>${rangosEdadData.map(rango => `<option value="${rango.id}">${rango.rango}</option>`).join('')}</select></div></div>
                    </div>
                    <div class="form-group">
                        <label for="telefono">Teléfono</label>
                        <div style="display: flex; align-items: flex-start; gap: 8px; width: 100%;">
                            <div style="flex: 0 0 58%;">
                                <input type="tel" id="telefono" name="telefono" placeholder="04121234567" required style="width: 100%;">
                            </div>
                            <div style="flex: 0 0 19%; display: flex; flex-direction: column; align-items: center; gap: 4px;">
                                <label class="toggle-badge wa" title="Whatsapp" style="margin: 0; height: 42px; width: 50%; min-width: 0;">
                                    <input type="checkbox" id="whatsapp" name="whatsapp">
                                    <i class="fab fa-whatsapp" style="font-size: 1.4em;"></i>
                                </label>
                                <span style="font-size: 8px; color: #6c757d; font-weight: 600; text-transform: uppercase; letter-spacing: 0px; white-space: nowrap;">Whatsapp</span>
                            </div>
                            <div style="flex: 0 0 19%; display: flex; flex-direction: column; align-items: center; gap: 4px;">
                                <label class="toggle-badge propio" title="Propio" style="margin: 0; height: 42px; width: 50%; min-width: 0;">
                                    <input type="checkbox" id="propio" name="propio">
                                    <i class="fas fa-user-check" style="font-size: 1.3em;"></i>
                                </label>
                                <span style="font-size: 8px; color: #6c757d; font-weight: 600; text-transform: uppercase; letter-spacing: 0px; white-space: nowrap;">Propio</span>
                            </div>
                        </div>
                        <span id="telefono-error" style="color: red; font-size: 0.8em; display: none;"></span>
                    </div>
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
            4: `<!-- Verificación dinámica -->`,
            'add_hacedor_form': `
                <fieldset>
                    <legend>Añadir Nuevo Hacedor</legend>
                    <div class="form-group">
                        <label for="new_hacedor_cedula">Cédula</label>
                        <input type="text" id="new_hacedor_cedula" name="new_hacedor_cedula" required pattern="\\d{7,8}" title="La cédula debe tener 7 u 8 dígitos numéricos.">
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

            formData = { via_llegada: viaLlegada };
            currentStep = 2;

            sessionStorage.setItem('unifiedFormState', JSON.stringify({ formType, currentStep, formData }));

            renderFormStep();
        }

        function renderFormStep() {
            // Reset de scroll instantáneo con micro-retraso para asegurar el cierre del teclado
            setTimeout(() => {
                const mainContent = document.querySelector('.app-main');
                if (mainContent) mainContent.scrollTop = 0;
            }, 50);

            // Hide all modals before rendering the current step's content
            hideAllModals();

            const stepDefs = (formType === 'pir') ? pirStepContents : alcanceStepContents;
            const totalSteps = Object.keys(stepDefs).filter(k => !isNaN(k)).length + 1;

            if (currentStep === 'add_hacedor_form') {
                headerTitle.textContent = 'Nuevo Hacedor';
                progressText.textContent = 'Paso: Nuevo Hacedor';
                progressBarFill.style.width = '75%';
            } else if ((formType === 'alcance' && currentStep === 4) || (formType === 'pir' && currentStep === 5)) {
                headerTitle.textContent = 'Verificación de Datos';
                progressText.textContent = `Paso ${currentStep} de ${totalSteps}`;
                progressBarFill.style.width = '100%';
            } else {
                headerTitle.textContent = (formType === 'pir') ? 'Registro PIR' : 'Registro Alcance';
                progressText.textContent = `Paso ${currentStep} de ${totalSteps}`;
                progressBarFill.style.width = `${(currentStep / totalSteps) * 100}%`;
            }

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
                            <div style="margin-bottom: 15px;">
                                <p style="margin-bottom: 8px;"><strong>Teléfono:</strong> <span style="font-family: monospace; font-size: 1.2em; color: #111;">${formData['telefono'] || ''}</span></p>
                                <div style="display: flex; align-items: center; gap: 12px; padding: 10px; background: #fff; border-radius: 8px; border: 1px solid #dee2e6;">
                                    <div style="display: flex; align-items: center; gap: 15px;">
                                        ${formData['whatsapp'] == 1 ? '<i class="fab fa-whatsapp" style="color: #25D366; font-size: 1.4em;" title="Tiene Whatsapp"></i>' : '<i class="fab fa-whatsapp" style="color: #ccc; font-size: 1.4em; opacity: 0.3;" title="No tiene Whatsapp"></i>'}
                                        ${formData['propio'] == 1 ? '<i class="fas fa-user-check" style="color: #007bff; font-size: 1.3em;" title="Es Propio"></i>' : '<i class="fas fa-user-check" style="color: #ccc; font-size: 1.3em; opacity: 0.3;" title="Es Externo"></i>'}
                                    </div>
                                    <label style="display: flex; align-items: center; gap: 8px; cursor: pointer; background: #e7f3ff; padding: 5px 15px; border-radius: 20px; border: 1px solid #b2d7ff; margin-left: 5px;">
                                        <input type="checkbox" id="confirm-phone-check" style="width: 20px; height: 20px; cursor: pointer; margin: 0;"> 
                                        <strong style="color: #007bff; font-size: 0.9em;">OK?</strong>
                                    </label>
                                </div>
                            </div>
                            <p><strong>Sexo:</strong> ${formData['sexo'] || ''}</p>
                            <p><strong>Edad:</strong> ${rangoLabel}</p>
                            <p><strong>Sector:</strong> ${formData['sector'] || 'N/A'}</p>
                            <p><strong>Petición:</strong> ${formData['peticion_oracion'] || 'N/A'}</p>
                        </div>
                        <div style="background: #f8f9fa; padding: 15px; border-radius: 8px; margin-bottom: 20px;">
                            <h4 style="margin-top: 0; color: #007bff; border-bottom: 1px solid #dee2e6; padding-bottom: 5px;">Datos del Hacedor (Invita)</h4>
                            <p><strong>Nombre:</strong> ${formData['nombre_invito'] || 'N/A'}</p>
                            <p><strong>Teléfono:</strong> ${formData['telefono_invito'] || 'N/A'}</p>
                        </div>
                        <div style="background: #f8f9fa; padding: 15px; border-radius: 8px;">
                            <h4 style="margin-top: 0; color: #007bff; border-bottom: 1px solid #dee2e6; padding-bottom: 5px;">Captador de Datos</h4>
                            <p><strong>Nombre:</strong> ${formData['nombre_captador'] || 'N/A'}</p>
                            <p><strong>Teléfono:</strong> ${formData['telefono_captador'] || 'N/A'}</p>
                            <p><strong>Red Pastoral:</strong> ${formData['red_pastoral'] || 'N/A'}</p>
                        </div>
                    </fieldset>
                    <div class="button-group" style="flex-direction: column;">
                        <div style="display: flex; gap: 10px;">
                            <button type="button" id="back-button" class="btn-submit" style="background-color: #6c757d;">Atrás</button>
                            <button type="submit" id="final-submit-btn" class="btn-submit" style="background-color: #6c757d; opacity: 0.6;" disabled>Enviar</button>
                        </div>
                    </div>
                `;
                formContainer.innerHTML = verificationHtml;

                const check = document.getElementById('confirm-phone-check');
                const btn = document.getElementById('final-submit-btn');
                check.addEventListener('change', () => {
                    btn.disabled = !check.checked;
                    btn.style.backgroundColor = check.checked ? '#28a745' : '#6c757d';
                    btn.style.opacity = check.checked ? '1' : '0.6';
                });
            }

            // --- Lógica específica para el paso 4 de ALCANCE (Verificación) ---
            if (formType === 'alcance' && currentStep === 4) {
                const rangoLabel = rangosEdadData.find(r => r.id == formData['rango_edad_id'])?.rango || 'No especificado';
                const emergencyStatus = formData['is911Emergency'] ? '<span style="color: #dc3545; font-weight: bold;">(EMERGENCIA 911)</span>' : '';

                const verificationHtml = `
                    <fieldset>
                        <legend>Paso 4: Verificación de Datos</legend>
                        <div style="background: #f8f9fa; padding: 15px; border-radius: 8px; margin-bottom: 20px; border-left: 5px solid ${formData['is911Emergency'] ? '#dc3545' : '#007bff'};">
                            <h4 style="margin-top: 0; color: #007bff; border-bottom: 1px solid #dee2e6; padding-bottom: 5px;">Datos del Pez ${emergencyStatus}</h4>
                            <p><strong>Nombre:</strong> ${formData['nombre'] || ''} ${formData['apellido'] || ''}</p>
                            <div style="margin-bottom: 15px;">
                                <p style="margin-bottom: 8px;"><strong>Teléfono:</strong> <span style="font-family: monospace; font-size: 1.2em; color: #111;">${formData['telefono'] || ''}</span></p>
                                <div style="display: flex; align-items: center; gap: 12px; padding: 10px; background: #fff; border-radius: 8px; border: 1px solid #dee2e6;">
                                    <div style="display: flex; align-items: center; gap: 15px;">
                                        ${formData['whatsapp'] == 1 ? '<i class="fab fa-whatsapp" style="color: #25D366; font-size: 1.4em;" title="Tiene Whatsapp"></i>' : '<i class="fab fa-whatsapp" style="color: #ccc; font-size: 1.4em; opacity: 0.3;" title="No tiene Whatsapp"></i>'}
                                        ${formData['propio'] == 1 ? '<i class="fas fa-user-check" style="color: #007bff; font-size: 1.3em;" title="Es Propio"></i>' : '<i class="fas fa-user-check" style="color: #ccc; font-size: 1.3em; opacity: 0.3;" title="Es Externo"></i>'}
                                    </div>
                                    <label style="display: flex; align-items: center; gap: 8px; cursor: pointer; background: #e7f3ff; padding: 5px 15px; border-radius: 20px; border: 1px solid #b2d7ff; margin-left: 5px;">
                                        <input type="checkbox" id="confirm-phone-check" style="width: 20px; height: 20px; cursor: pointer; margin: 0;"> 
                                        <strong style="color: #007bff; font-size: 0.9em;">OK?</strong>
                                    </label>
                                </div>
                            </div>
                            <p><strong>Sexo:</strong> ${formData['sexo'] || ''}</p>
                            <p><strong>Edad:</strong> ${rangoLabel}</p>
                            <p><strong>Necesidad:</strong> ${formData['necesidad_inmediata'] || 'No especificada'}</p>
                        </div>
                        <div style="background: #f8f9fa; padding: 15px; border-radius: 8px;">
                            <h4 style="margin-top: 0; color: #007bff; border-bottom: 1px solid #dee2e6; padding-bottom: 5px;">Datos del Hacedor</h4>
                            <p><strong>Nombre:</strong> ${formData['nombre_hacedor'] || 'N/A'}</p>
                            <p><strong>Cédula:</strong> ${formData['cedula_hacedor'] || 'N/A'}</p>
                            <p><strong>Teléfono:</strong> ${formData['telefono_hacedor'] || 'N/A'}</p>
                            <p><strong>Red Pastoral:</strong> ${formData['red_pastoral'] || 'Pastores Alvarez'}</p>
                        </div>
                    </fieldset>
                    <div class="button-group" style="flex-direction: column;">
                        <div style="display: flex; gap: 10px;">
                            <button type="button" id="back-button" class="btn-submit" style="background-color: #6c757d;">Atrás</button>
                            <button type="submit" id="final-submit-btn" class="btn-submit" style="background-color: #6c757d; opacity: 0.6;" disabled>Guardar Registro</button>
                        </div>
                    </div>
                `;
                formContainer.innerHTML = verificationHtml;

                const check = document.getElementById('confirm-phone-check');
                const btn = document.getElementById('final-submit-btn');
                check.addEventListener('change', () => {
                    btn.disabled = !check.checked;
                    btn.style.backgroundColor = check.checked ? '#28a745' : '#6c757d';
                    btn.style.opacity = check.checked ? '1' : '0.6';
                });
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

                const cedulaCaptadorInput = document.getElementById('cedula_captador');
                const captadorNameInput = document.getElementById('captador');
                const captadorNameGroup = document.getElementById('captador-name-group');
                const captadorNotFoundMessage = document.getElementById('captador-not-found-message');
                const telefonoCaptadorInput = document.getElementById('telefono_captador');

                const handleCaptadorSearch = async () => {
                    const cedula = cedulaCaptadorInput.value.trim();
                    if (cedula.length < 7 || cedula.length > 8) {
                        captadorNameGroup.classList.remove('hacedor-name-shown');
                        captadorNameInput.value = '';
                        captadorNotFoundMessage.style.display = 'none';
                        cedulaCaptadorInput.classList.remove('input-error');
                        return;
                    }

                    // Check dynamically cached data for this session
                    const captador = captadoresData.find(c => c.cedula == cedula);
                    if (captador) {
                        captadorNameGroup.classList.add('hacedor-name-shown');
                        captadorNameInput.value = captador.nombre_completo;
                        captadorNotFoundMessage.style.display = 'none';
                        cedulaCaptadorInput.classList.remove('input-error');
                        formData['nombre_captador'] = captador.nombre_completo;
                        if (captador.telefono) {
                            telefonoCaptadorInput.value = captador.telefono;
                            telefonoCaptadorInput.dispatchEvent(new Event('input'));
                            formData['telefono_captador'] = captador.telefono;
                        }
                        return;
                    }

                    try {
                        const response = await fetch('/app/api/almas/check_captador.php?cedula=' + cedula);
                        const result = await response.json();

                        if (cedulaCaptadorInput.value.trim() !== cedula) {
                            return;
                        }

                        if (result.exists) {
                            captadorNameGroup.classList.add('hacedor-name-shown');
                            captadorNameInput.value = result.captador.nombre_completo;
                            captadorNotFoundMessage.style.display = 'none';
                            cedulaCaptadorInput.classList.remove('input-error');
                            formData['nombre_captador'] = result.captador.nombre_completo;
                            if (result.captador.telefono) {
                                telefonoCaptadorInput.value = result.captador.telefono;
                                telefonoCaptadorInput.dispatchEvent(new Event('input'));
                                formData['telefono_captador'] = result.captador.telefono;
                            }
                            // Store in session-local cache array
                            captadoresData.push(result.captador);
                        } else {
                            captadorNameInput.value = '';
                            if (telefonoCaptadorInput) telefonoCaptadorInput.value = '';
                            captadorNameGroup.classList.remove('hacedor-name-shown');
                            captadorNotFoundMessage.style.display = 'block';
                            cedulaCaptadorInput.classList.add('input-error');
                        }
                    } catch (err) {
                        console.error('Error checking captador:', err);
                    }
                };

                cedulaCaptadorInput.addEventListener('input', handleCaptadorSearch);
                cedulaCaptadorInput.addEventListener('change', handleCaptadorSearch);

                // Pre-load if already exists in formData
                if (formData['cedula_captador']) {
                    handleCaptadorSearch();
                }
            }
            if ((formType === 'pir' && currentStep === 3) || (formType === 'alcance' && currentStep === 3)) {
                initializeIntlTelInput('telefono');

                // Welcome modal for new hacedor (only for Alcance and only if just registered)
                if (formType === 'alcance' && formData.showHacedorWelcome) {
                    const welcomeModal = document.getElementById('new-hacedor-welcome-modal');
                    if (welcomeModal) {
                        welcomeModal.style.display = 'flex';
                        setTimeout(() => {
                            welcomeModal.style.opacity = '0';
                            welcomeModal.style.transition = 'opacity 0.5s ease';
                            setTimeout(() => {
                                welcomeModal.style.display = 'none';
                                welcomeModal.style.opacity = '1'; // Reset for next time
                            }, 500);
                        }, 1500);
                    }
                    delete formData.showHacedorWelcome;
                }

                // --- 911 Emergency Button Logic ---
                if (formType === 'alcance' && currentStep === 3) {
                    const btn911 = document.getElementById('btn-911');
                    if (btn911) {
                        // Apply active state if already set in formData
                        if (formData['is911Emergency']) {
                            btn911.classList.add('active');
                        }

                        btn911.addEventListener('click', () => {
                            if (btn911.classList.contains('active')) {
                                btn911.classList.remove('active');
                                formData['is911Emergency'] = false;
                                showToast('Se desmarcó la opción de emergencia.', 'error');
                            } else {
                                btn911.classList.add('active');
                                formData['is911Emergency'] = true;
                                const confirm911Modal = document.getElementById('confirm-911-modal');
                                if (confirm911Modal) confirm911Modal.style.display = 'flex';
                            }
                        });
                    }
                }
            }
            if (formType === 'pir' && currentStep === 4) {
                initializeIntlTelInput('telefono_invito');
            }
            if (formType === 'alcance' && currentStep === 'add_hacedor_form') {
                initializeIntlTelInput('new_hacedor_telefono');
            }
            if (formType === 'alcance' && currentStep === 2) {
                const cedulaHacedorInput = document.getElementById('cedula_hacedor');
                const nombreHacedorInput = document.getElementById('nombre_hacedor');
                const hacedorNameGroup = document.getElementById('hacedor-name-group'); // Get the new group
                const cedulaConfirmModal = document.getElementById('cedula-confirm-modal');
                const confirmedCedulaNumberSpan = document.getElementById('confirmed-cedula-number');
                const confirmCedulaYesBtn = document.getElementById('confirm-cedula-yes');
                const confirmCedulaNoBtn = document.getElementById('confirm-cedula-no');
                const telefonoHacedorInput = document.getElementById('telefono_hacedor');
                const hacedorNotFoundMessage = document.getElementById('hacedor-not-found-message');

                initializeIntlTelInput('telefono_hacedor');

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
                            nombreHacedorInput.value = '';
                            if (telefonoHacedorInput) telefonoHacedorInput.value = '';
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
                            if (telefonoHacedorInput) {
                                telefonoHacedorInput.value = existingHacedor.telefono || '';
                                telefonoHacedorInput.dispatchEvent(new Event('input'));
                            }
                            cedulaHacedorInput.classList.remove('input-error'); // Remove error if found
                            hacedorNotFoundMessage.style.display = 'none'; // Hide message
                            nombreHacedorInput.style.color = ''; // Reset color
                            nombreHacedorInput.style.fontWeight = ''; // Reset font weight
                            if (hacedorNameGroup) {
                                hacedorNameGroup.classList.add('hacedor-name-shown');
                            }
                            return;
                        }

                        // If not found client-side, make an AJAX call to check server-side
                        try {
                            const response = await fetch('/app/api/almas/check_hacedor.php?cedula=' + cedula);
                            const result = await response.json();

                            // If the input has changed since the request was sent, ignore this response
                            if (cedulaHacedorInput.value.trim() !== cedula) {
                                return;
                            }

                            if (result.exists) {
                                nombreHacedorInput.value = result.hacedor.nombre_completo;
                                if (telefonoHacedorInput) {
                                    telefonoHacedorInput.value = result.hacedor.telefono || '';
                                    telefonoHacedorInput.dispatchEvent(new Event('input'));
                                }
                                cedulaHacedorInput.classList.remove('input-error'); // Remove error if found
                                hacedorNotFoundMessage.style.display = 'none'; // Hide message
                                nombreHacedorInput.style.color = ''; // Reset color
                                nombreHacedorInput.style.fontWeight = ''; // Reset font weight
                                if (hacedorNameGroup) {
                                    hacedorNameGroup.classList.add('hacedor-name-shown');
                                }
                                // Update obrerosData dynamically if it's a new hacedor found on server
                                if (!existingHacedor) {
                                    obrerosData.push(result.hacedor);
                                    console.log('DEBUG: obrerosData after AJAX push:', obrerosData); // DEBUG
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
                        const response = await fetch('/app/api/almas/check_hacedor.php?cedula=' + cedula);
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
                    currentStep = (formType === 'alcance') ? 2 : 4;
                    renderFormStep();
                });

                registerNewHacedorBtn.addEventListener('click', registerNewHacedor);
            }
        }

        function saveFormData() {
            const inputs = formContainer.querySelectorAll('input, select, textarea');
            inputs.forEach(input => {
                if (input.name) {
                    // Manejo especial para números de teléfono con intl-tel-input
                    if (input.type === 'checkbox') {
                        formData[input.name] = input.checked ? 1 : 0;
                    } else if (itiInstances[input.id]) {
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

            if (formType === 'alcance' && currentStep === 2) {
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
                    if (input.type === 'checkbox') {
                        input.checked = formData[input.name] == 1;
                    } else if (input.type === 'radio') {
                        input.checked = (input.value === formData[input.name]);
                    } else {
                        input.value = formData[input.name];
                    }
                }
            });

            if (formType === 'pir' && currentStep === 2) {
                const cedula = formData['cedula_captador'];
                if (cedula) {
                    const captador = captadoresData.find(c => c.cedula == cedula);
                    formData['captador'] = captador ? captador.nombre_completo : '';
                }
            }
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

            // Validation for "Hacedor no encontrado" message in alcance flow, step 2 (reordered)
            if (formType === 'alcance' && currentStep === 2) {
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
            if (formType === 'pir' && currentStep === 2) {
                const captadorNotFoundMessage = document.getElementById('captador-not-found-message');
                const cedulaCaptadorInput = document.getElementById('cedula_captador');
                if (captadorNotFoundMessage && captadorNotFoundMessage.style.display !== 'none' && captadorNotFoundMessage.style.display !== '') {
                    isValid = false; // Block here because PIR doesn't allow adding new ones
                    if (cedulaCaptadorInput) {
                        cedulaCaptadorInput.classList.add('input-error');
                    }
                } else {
                    if (cedulaCaptadorInput) {
                        cedulaCaptadorInput.classList.remove('input-error');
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

            // Intercept Alcance Step 2 (Hacedor) transition to validate existence
            if (formType === 'alcance' && currentStep === 2) {
                const cedulaHacedorInput = document.getElementById('cedula_hacedor');
                const cedulaConfirmModal = document.getElementById('cedula-confirm-modal');
                const confirmedCedulaNumberSpan = document.getElementById('confirmed-cedula-number');
                const cedula = cedulaHacedorInput ? cedulaHacedorInput.value.trim() : '';

                const hacedorFound = obrerosData.some(obrero => obrero.cedula == cedula);

                if (cedula.length > 0 && cedula.length < 7) {
                    confirmedCedulaNumberSpan.textContent = cedula;
                    cedulaConfirmModal.style.display = 'flex';
                    return; // Block transition
                } else if (!hacedorFound) {
                    confirmedCedulaNumberSpan.textContent = cedula;
                    cedulaConfirmModal.style.display = 'flex';
                    return; // Block transition
                }
            }

            // Intercept PIR Step 2 (Captador) transition to validate existence
            if (formType === 'pir' && currentStep === 2) {
                const cedulaCaptadorInput = document.getElementById('cedula_captador');
                const cedula = cedulaCaptadorInput ? cedulaCaptadorInput.value.trim() : '';
                const captadorFound = captadoresData.some(c => c.cedula == cedula);

                if (!captadorFound) {
                    showToast('Captador no encontrado. Por favor, verifique la cédula.', 'error');
                    if (cedulaCaptadorInput) cedulaCaptadorInput.classList.add('input-error');
                    return; // Block transition
                }
            }

            const mainContent = document.querySelector('.app-main');
            if (mainContent) setTimeout(() => { mainContent.scrollTop = 0; }, 50);
            saveFormData();
            currentStep++;
            renderFormStep();
        }

        let isBackNavigating = false;
        function goBack() {
            if (isBackNavigating) return;
            isBackNavigating = true;
            setTimeout(() => { isBackNavigating = false; }, 500);

            saveFormData();
            if (currentStep === 'add_hacedor_form') {
                currentStep = (formType === 'alcance') ? 2 : 4;
            } else {
                currentStep--;
            }

            if (currentStep < 2) {
                renderViaLlegadaStep();
            } else {
                renderFormStep();
            }
        }

        function globalGoBack(event) {
            if (event) {
                event.preventDefault();
                event.stopPropagation();
            }
            if (currentStep > 1 || currentStep === 'add_hacedor_form') {
                goBack();
            } else {
                window.location.href = '../../index.html';
            }
        }

        async function submitForm(event) {
            event.preventDefault();
            saveFormData();

            // All validations for Hacedor (Alcance) are now performed during Step 2 transition in saveAndNext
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
                    const response = await fetch('/app/api/almas/check_hacedor.php?cedula=' + cedula);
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
                const response = await fetch('/app/api/almas/register_hacedor.php', {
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
                    formData['showHacedorWelcome'] = true;

                    showToast('Hacedor registrado exitosamente.', 'success');

                    // Transition to the next logical step instead of submitting
                    if (formType === 'alcance') {
                        currentStep = 3; // Move to Pez data
                    } else if (formType === 'pir') {
                        currentStep = 5; // Move to Confirmation
                    }
                    renderFormStep();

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
                const response = await fetch('/app/api/almas/registration.php', {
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

                    // Mostrar botón de respaldo SOLO para el flujo PIR (Lexicon: segmento)
                    if (waLink && formType === 'pir') {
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

                        var interval = setInterval(function () {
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

        // Evento para cerrar el tooltip con el botón "Atrás"
        const close911HelpBtn = document.getElementById('close-911-help');
        if (close911HelpBtn) {
            close911HelpBtn.addEventListener('click', () => {
                const tooltip = document.getElementById('help-911-tooltip');
                if (tooltip) tooltip.style.display = 'none';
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

        // Evento para reciclar datos del hacedor/captador e iniciar un nuevo pez (Paso 3)
        document.getElementById('recycle-button').addEventListener('click', () => {
            const keysToKeep = [
                'via_llegada', 'red_guardia', 'cedula_captador', 'captador', 'telefono_captador',
                'nombre_invito', 'telefono_invito', 'red_pastoral',
                'cedula_hacedor', 'nombre_hacedor', 'telefono_hacedor', 'estrategia_alcance'
            ];
            for (const key in formData) {
                if (!keysToKeep.includes(key)) {
                    delete formData[key];
                }
            }
            
            // Ocultar vista de éxito y mostrar formulario
            const successView = document.getElementById('success-view');
            const mainView = document.getElementById('main-view');
            if (successView) successView.style.display = 'none';
            if (mainView) mainView.style.display = 'block';
            
            currentStep = 3; // Paso de los datos del Pez
            renderFormStep();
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
            document.getElementById('pin-input').addEventListener('keypress', function (event) {
                if (event.key === 'Enter') {
                    event.preventDefault();
                    verifyPinAndProceed();
                }
            });

            document.getElementById('unified-form').addEventListener('submit', function (event) {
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

    </script>
    <script src="../scripts/pwa-updater.js?v=<?php echo time(); ?>"></script>
</body>

</html>