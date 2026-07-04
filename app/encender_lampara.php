<?php
// app/encender_lampara.php
require_once __DIR__ . '/../includes/db_connection.php';
$conn->set_charset("utf8mb4");
?>
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Encendido de Lámparas - Red Álvarez</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link
        href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&family=League+Spartan:wght@700;800;900&display=swap"
        rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <link rel="stylesheet" href="css/toast.css">

    <style>
        :root {
            --bg-base: #002347;
            --accent-blue: #00d0f0;
            --accent-gold: #ffb703;
            --accent-fire: #fb8500;
            --glass-bg: rgba(255, 255, 255, 0.05);
            --glass-border: rgba(255, 255, 255, 0.12);
            --glass-shadow: 0 8px 32px 0 rgba(0, 0, 0, 0.5);
            --text-white: #ffffff;
            --font-main: 'Inter', sans-serif;
            --font-display: 'League Spartan', sans-serif;
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body,
        html {
            height: 100%;
            background-color: var(--bg-base);
            font-family: var(--font-main);
            color: var(--text-white);
            overflow-x: hidden;
            -webkit-font-smoothing: antialiased;
        }

        /* --- BACKGROUND ANIMADO CON EFECTO DE FUEGO --- */
        .animated-bg {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            z-index: -1;
            background: radial-gradient(circle at center, #003264 0%, #001224 100%);
            overflow: hidden;
            transition: background 1s ease;
        }

        .animated-bg.lit {
            background: radial-gradient(circle at center, #1b1603 0%, #050400 100%);
        }

        .fire-glow {
            position: absolute;
            width: 400px;
            height: 400px;
            border-radius: 50%;
            background: radial-gradient(circle, rgba(251, 133, 0, 0.12) 0%, transparent 70%);
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%) scale(0);
            z-index: 1;
            pointer-events: none;
            transition: transform 1.5s cubic-bezier(0.175, 0.885, 0.32, 1.275), opacity 1.5s ease;
            opacity: 0;
        }

        .fire-glow.active {
            transform: translate(-50%, -50%) scale(1.8);
            opacity: 1;
            animation: pulse-glow 3s infinite alternate ease-in-out;
        }

        @keyframes pulse-glow {
            0% {
                opacity: 0.8;
                transform: translate(-50%, -50%) scale(1.7);
            }

            100% {
                opacity: 1;
                transform: translate(-50%, -50%) scale(1.9);
            }
        }

        /* --- BANNER --- */
        .slider-wrapper {
            width: 100%;
            display: flex;
            justify-content: center;
            position: fixed;
            top: 15px;
            left: 0;
            z-index: 100;
        }

        #main-banner {
            width: 90%;
            max-width: 420px;
            height: 150px;
            position: relative;
            overflow: hidden;
            border-radius: 20px;
            box-shadow: var(--glass-shadow);
            border: 1px solid var(--glass-border);
        }

        #main-banner img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            background: #000;
        }

        .slide-content {
            position: absolute;
            bottom: 0;
            left: 0;
            right: 0;
            background: linear-gradient(transparent, rgba(0, 0, 0, 0.9));
            padding: 20px;
            text-align: left;
        }

        #main-banner h3 {
            margin: 0;
            font-size: 2.2rem;
            color: var(--accent-blue);
            text-transform: uppercase;
            font-family: var(--font-display);
            line-height: 1;
            letter-spacing: -0.5px;
        }

        .btn-volver {
            position: absolute;
            top: 10px;
            left: 15px;
            color: white;
            font-size: 3rem;
            text-decoration: none;
            z-index: 10;
            transition: all 0.3s ease;
            text-shadow: 0 2px 10px rgba(0, 0, 0, 0.5);
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }

        .btn-volver:hover {
            transform: scale(1.1);
            color: var(--accent-blue);
        }

        .main-container {
            max-width: 420px;
            margin: 0 auto;
            padding: 180px 20px 100px 20px;
            position: relative;
            z-index: 10;
            display: flex;
            flex-direction: column;
            gap: 20px;
        }

        .card {
            background: var(--glass-bg);
            backdrop-filter: blur(20px);
            -webkit-backdrop-filter: blur(20px);
            border: 1px solid var(--glass-border);
            border-radius: 24px;
            padding: 25px;
            box-shadow: var(--glass-shadow);
            width: 100%;
        }

        .card h2 {
            font-size: 0.9rem;
            text-transform: uppercase;
            letter-spacing: 1px;
            color: var(--accent-blue);
            margin-bottom: 18px;
            font-weight: 800;
        }

        /* --- SELECTOR DE LÁMPARAS --- */
        .select-wrapper {
            position: relative;
            margin-bottom: 15px;
        }

        .search-input {
            width: 100%;
            padding: 12px 14px;
            background: rgba(255, 255, 255, 0.03);
            border: 1px solid rgba(255, 255, 255, 0.1);
            border-radius: 12px;
            color: white;
            font-family: var(--font-main);
            font-size: 0.8rem;
            outline: none;
            box-sizing: border-box;
            transition: all 0.25s ease;
        }

        #search-input.search-input {
            padding-right: 40px;
        }

        .search-input:focus {
            outline: none;
            border-color: var(--accent-blue);
            background: rgba(255, 255, 255, 0.08);
            box-shadow: 0 0 10px rgba(0, 208, 240, 0.2);
        }

        /* Botón Estilo Premium Cohesivo */
        .btn-premium {
            background: linear-gradient(135deg, var(--accent-blue) 0%, #008eb0 100%);
            color: #003764;
            border: none;
            padding: 12px 20px;
            border-radius: 12px;
            font-weight: 800;
            cursor: pointer;
            font-size: 0.8rem;
            text-transform: uppercase;
            letter-spacing: 1.5px;
            transition: all 0.3s cubic-bezier(0.175, 0.885, 0.32, 1.275);
            box-shadow: 0 4px 15px rgba(0, 208, 240, 0.3);
            font-family: var(--font-main);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border-top: 1px solid rgba(255, 255, 255, 0.3);
        }

        .btn-premium:hover {
            transform: translateY(-2px) scale(1.02);
            box-shadow: 0 8px 20px rgba(0, 208, 240, 0.5);
            background: linear-gradient(135deg, #00eaff 0%, var(--accent-blue) 100%);
        }

        .btn-premium:active {
            transform: translateY(0) scale(0.98);
        }

        .select-icon {
            position: absolute;
            right: 15px;
            top: 50%;
            transform: translateY(-50%);
            color: rgba(255, 255, 255, 0.5);
            pointer-events: none;
        }

        .options-list {
            position: absolute;
            top: 105%;
            left: 0;
            width: 100%;
            background: rgba(0, 25, 50, 0.98);
            border: 1px solid var(--glass-border);
            border-radius: 14px;
            max-height: 200px;
            overflow-y: auto;
            z-index: 1000;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.5);
            display: none;
        }

        .option-item {
            padding: 12px 16px;
            cursor: pointer;
            transition: all 0.2s ease;
            border-bottom: 1px solid rgba(255, 255, 255, 0.05);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .option-item:hover {
            background: rgba(255, 255, 255, 0.08);
            color: var(--accent-blue);
        }

        .option-name {
            font-weight: 600;
            font-size: 0.9rem;
        }

        .option-meta {
            font-size: 0.75rem;
            color: rgba(255, 255, 255, 0.5);
            background: rgba(255, 255, 255, 0.08);
            padding: 2px 8px;
            border-radius: 20px;
            text-transform: uppercase;
        }

        /* --- ÁREA DE LA LÁMPARA INTERACTIVA --- */
        /* Contenedor oscurecido por defecto (habitación a oscuras) */
        .lamp-stage {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            min-height: 210px;
            position: relative;
            margin: 10px 0;
            background: rgba(0, 0, 0, 0.15);
            border-radius: 20px;
            border: 1px solid rgba(255, 255, 255, 0.02);
            transition: all 1.2s ease-in-out;
        }

        /* Se ilumina cálidamente cuando la lámpara brilla */
        .animated-bg.lit~.main-container .lamp-stage {
            background: radial-gradient(circle, rgba(251, 133, 0, 0.15) 0%, rgba(0, 0, 0, 0.2) 100%);
            border-color: rgba(251, 133, 0, 0.25);
            box-shadow: inset 0 0 30px rgba(251, 133, 0, 0.1);
        }

        /* --- LÁMPARA DE ACEITE DE IMAGEN --- */
        /* Contenedor oscurecido por defecto cuando está apagada */
        .oil-lamp {
            position: relative;
            width: 272px;
            height: 120px;
            margin: 0px auto 0 auto;
            cursor: pointer;
            filter: drop-shadow(0 10px 20px rgba(0, 0, 0, 0.6)) brightness(0.48) saturate(0.8);
            transition: filter 1s ease-in-out;
        }

        /* Brilla con resplandor cálido al encender */
        .animated-bg.lit~.main-container .oil-lamp {
            filter: drop-shadow(0 10px 20px rgba(0, 0, 0, 0.6)) brightness(1.05) saturate(1.1) drop-shadow(0 0 15px rgba(251, 133, 0, 0.4));
        }

        .lamp-image {
            width: 100%;
            height: 100%;
            object-fit: contain;
            pointer-events: none;
        }

        .flame-container {
            position: absolute;
            bottom: 61px;
            left: 15px;
            width: 30px;
            height: 60px;
            z-index: 10;
            transform-origin: center bottom;
            transform: scale(0);
            opacity: 0;
            transition: transform 0.8s cubic-bezier(0.175, 0.885, 0.32, 1.275), opacity 0.8s ease;
            pointer-events: none;
        }

        .flame-container.active {
            transform: scale(1);
            opacity: 1;
        }

        /* Núcleo de la llama parpadeante con deformación orgánica */
        .flame-inner {
            position: absolute;
            bottom: 0;
            left: 50%;
            transform: translateX(-50%);
            width: 18px;
            height: 38px;
            background: linear-gradient(to top, rgba(0, 208, 240, 0.9) 0%, rgba(251, 133, 0, 0.9) 30%, rgba(255, 183, 3, 0.9) 70%, rgba(255, 255, 255, 0.95) 100%);
            border-radius: 50% 50% 20% 20% / 70% 70% 30% 30%;
            animation: flicker 0.15s infinite alternate ease-in-out;
            box-shadow: 0 0 20px rgba(251, 133, 0, 0.6),
                0 0 40px rgba(251, 133, 0, 0.4);
            transform-origin: center bottom;
        }

        /* Resplandor externo de la llama */
        .flame-outer {
            position: absolute;
            bottom: -5px;
            left: 50%;
            transform: translateX(-50%);
            width: 28px;
            height: 48px;
            background: radial-gradient(circle, rgba(251, 133, 0, 0.4) 0%, transparent 70%);
            border-radius: 50% 50% 30% 30%;
            filter: blur(2px);
        }

        @keyframes flicker {
            0% {
                transform: translateX(-50%) scale(0.96) skewX(-1deg);
                border-radius: 50% 50% 20% 20% / 70% 70% 30% 30%;
                box-shadow: 0 0 15px rgba(251, 133, 0, 0.65), 0 0 30px rgba(255, 183, 3, 0.45);
            }

            100% {
                transform: translateX(-50%) scale(1.04) skewX(1deg);
                border-radius: 48% 52% 22% 18% / 75% 65% 35% 25%;
                box-shadow: 0 0 25px rgba(251, 133, 0, 0.8), 0 0 50px rgba(255, 183, 3, 0.6);
            }
        }

        /* --- CHISPA/MATCH INTERACTIVO --- */
        .match-spark {
            position: absolute;
            width: 16px;
            height: 16px;
            background: #ffb703;
            border-radius: 50%;
            box-shadow: 0 0 15px #fb8500;
            z-index: 100;
            cursor: grab;
            display: none;
            touch-action: none;
        }

        .match-spark::after {
            content: '🔥';
            font-size: 1.2rem;
            position: absolute;
            top: -15px;
            left: -2px;
        }

        /* --- BOTÓN DE ENCEINDO DESLIZABLE (SLIDER) --- */
        .slider-container {
            width: 100%;
            height: 60px;
            background: rgba(255, 255, 255, 0.04);
            border: 1px solid var(--glass-border);
            border-radius: 30px;
            position: relative;
            overflow: hidden;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: inset 0 2px 5px rgba(0, 0, 0, 0.3);
            margin-top: 15px;
        }

        .slider-text {
            font-size: 0.85rem;
            font-weight: 700;
            color: rgba(255, 255, 255, 0.6);
            text-transform: uppercase;
            letter-spacing: 1px;
            pointer-events: none;
            user-select: none;
            z-index: 2;
            transition: opacity 0.3s ease;
        }

        .slider-handle {
            position: absolute;
            left: 5px;
            width: 50px;
            height: 50px;
            background: linear-gradient(135deg, var(--accent-blue) 0%, #0086c3 100%);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: grab;
            box-shadow: 0 4px 10px rgba(0, 208, 240, 0.4);
            z-index: 3;
            transition: left 0.1s ease;
            touch-action: none;
        }

        .slider-handle i {
            color: #002347;
            font-size: 1.2rem;
        }

        .slider-progress {
            position: absolute;
            left: 0;
            top: 0;
            height: 100%;
            background: rgba(0, 208, 240, 0.15);
            border-radius: 30px 0 0 30px;
            z-index: 1;
            width: 0;
        }

        /* --- ESTADO ENCENDIDO / COMPLETADO --- */
        .completion-banner {
            text-align: center;
            display: none;
            animation: fadeIn 0.8s ease forwards;
        }

        .completion-banner h3 {
            font-family: var(--font-display);
            font-size: 1.6rem;
            color: var(--accent-gold);
            margin-bottom: 5px;
            text-shadow: 0 0 15px rgba(255, 183, 3, 0.3);
        }

        .completion-banner p {
            font-size: 0.9rem;
            color: rgba(255, 255, 255, 0.8);
        }

        @keyframes fadeIn {
            from {
                opacity: 0;
                transform: translateY(10px);
            }

            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .helper-tip {
            text-align: center;
            font-size: 0.8rem;
            color: rgba(255, 255, 255, 0.4);
            margin-top: 10px;
            font-style: italic;
        }

        /* --- REPRODUCTOR MP3 --- */
        .audio-player-container {
            display: none;
            background: var(--glass-bg);
            border: 1px solid var(--glass-border);
            border-radius: 20px;
            padding: 15px 20px;
            margin-top: 15px;
            box-shadow: var(--glass-shadow);
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
            animation: fadeIn 0.8s ease forwards;
            flex-direction: column;
            gap: 10px;
        }

        .audio-player-row {
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .play-btn {
            background: transparent;
            border: 2px solid var(--accent-gold);
            width: 34px;
            height: 34px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--accent-gold);
            font-size: 0.85rem;
            cursor: pointer;
            transition: all 0.2s ease;
            flex-shrink: 0;
            outline: none;
        }

        .play-btn:hover {
            transform: scale(1.05);
            background: rgba(255, 183, 3, 0.1);
            box-shadow: 0 0 10px rgba(255, 183, 3, 0.3);
        }

        .audio-info {
            flex-grow: 1;
            display: flex;
            flex-direction: column;
            gap: 6px;
        }

        .audio-title {
            font-size: 0.85rem;
            font-weight: 600;
            color: var(--text-white);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            letter-spacing: 0.5px;
        }

        .progress-container {
            height: 6px;
            background: rgba(255, 255, 255, 0.15);
            border-radius: 3px;
            position: relative;
            cursor: pointer;
        }

        .progress-bar {
            height: 100%;
            background: var(--accent-gold);
            border-radius: 3px;
            width: 0%;
            position: absolute;
            left: 0;
            top: 0;
        }

        .time-display {
            display: flex;
            justify-content: space-between;
            font-size: 0.7rem;
            color: rgba(255, 255, 255, 0.5);
        }
    </style>
</head>

<body>

    <div class="animated-bg" id="bg-effect">
        <div class="fire-glow" id="glow-effect"></div>
    </div>

    <div class="slider-wrapper">
        <div id="main-banner" style="opacity: 1;">
            <a href="lamparas.html" class="btn-volver">&#8249;</a>
            <img src="/assets/images/banners/lamparas.jpg" alt="Lámparas">
            <div class="slide-content">
                <h3>Encendido Semanal</h3>
            </div>
        </div>
    </div>

    <div class="main-container">
        <div class="card">
            <h2>Ingresa tu Cédula</h2>
            <div style="display: flex; gap: 10px; margin-bottom: 10px;">
                <input type="text" id="cedula-input" class="search-input" placeholder="Cédula de Identidad..."
                    autocomplete="off" inputmode="numeric" pattern="[0-9]*" style="flex: 1;">
                <button id="btn-buscar-cedula" class="btn-premium"
                    style="width: auto; margin-top: 0; padding: 12px 20px; border-radius: 14px;">Buscar</button>
            </div>

            <div class="select-wrapper" id="lamp-select-container" style="display: none; margin-top: 15px;">
                <label
                    style="display:block; font-size:0.75rem; text-transform:uppercase; color:rgba(255,255,255,0.6); margin-bottom:5px; font-weight:600;">Lámpara:</label>
                <input type="text" id="search-input" class="search-input" placeholder="Toca para seleccionar..."
                    readonly>
                <i class="fas fa-chevron-down select-icon"></i>
                <div class="options-list" id="options-list">
                    <!-- Opciones cargadas dinámicamente -->
                </div>
            </div>

            <!-- Contenedor de Lámpara Integrado en la misma Card -->
            <div id="interactive-stage-container" style="display:none; margin-top:10px;">
                <div class="lamp-stage">
                    <!-- Título de Completado (Dentro del mismo contenedor arriba, sin cambiar el tamaño) -->
                    <h3 id="completion-title"
                        style="display: none; font-family: var(--font-display); font-size: 1.6rem; color: var(--accent-gold); text-shadow: 0 0 15px rgba(255,183,3,0.3); text-align: center; margin-top: 10px; margin-bottom: 25px; z-index: 10;">
                        ¡Reunión Registrada!</h3>

                    <!-- Lámpara Antigua -->
                    <figure class="oil-lamp" id="oil-lamp" role="img"
                        aria-label="Lámpara de aceite de barro interactiva">
                        <div class="flame-container" id="flame">
                            <div class="flame-outer"></div>
                            <div class="flame-inner"></div>
                        </div>
                        <img src="/assets/images/lampara.png" alt="Lámpara de aceite" class="lamp-image">
                    </figure>

                    <!-- Chispa/Fósforo táctil -->
                    <div class="match-spark" id="match-spark"></div>
                </div>

                <!-- Controles de Encendido -->
                <div id="action-controls">
                    <div class="slider-container" id="slider-container">
                        <div class="slider-progress" id="slider-progress"></div>
                        <span class="slider-text" id="slider-text">Desliza para Encender</span>
                        <div class="slider-handle" id="slider-handle">
                            <i class="fas fa-fire"></i>
                        </div>
                    </div>
                    <div class="helper-tip" id="helper-tip">Desliza el botón de fuego hacia la derecha para encender la
                        mecha</div>
                </div>

                <!-- Reproductor MP3 Instrumental -->
                <div class="audio-player-container" id="audio-player-container">
                    <audio id="bg-audio" src="/assets/sounds/instrumenta.mp3" loop></audio>
                    <div class="audio-player-row">
                        <button class="play-btn" id="audio-play-btn" aria-label="Reproducir música instrumental">
                            <i class="fas fa-play"></i>
                        </button>
                        <div class="audio-info">
                            <span class="audio-title">Instrumental</span>
                            <div class="progress-container" id="audio-progress-container">
                                <div class="progress-bar" id="audio-progress-bar"></div>
                            </div>
                            <div class="time-display">
                                <span id="audio-current-time">0:00</span>
                                <span id="audio-duration">0:00</span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Completado (Ahora abajo, centrado y pequeño) -->
                <div class="completion-banner" id="completion-banner"
                    style="display: none; text-align: center; margin-top: 15px;">
                    <p id="completion-desc"
                        style="font-size: 0.72rem; color: rgba(255,255,255,0.6); line-height: 1.4; margin: 0 auto; max-width: 90%;">
                        Esta lámpara ha sido encendida y brilla con éxito esta semana.</p>
                </div>
            </div>
        </div>
    </div>

    <script src="scripts/toast.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const cedulaInput = document.getElementById('cedula-input');
            const btnBuscarCedula = document.getElementById('btn-buscar-cedula');

            const lampSelectContainer = document.getElementById('lamp-select-container');
            const searchInput = document.getElementById('search-input');
            const optionsList = document.getElementById('options-list');
            const interactiveCard = document.getElementById('interactive-stage-container');

            const flame = document.getElementById('flame');
            const bgEffect = document.getElementById('bg-effect');
            const glowEffect = document.getElementById('glow-effect');
            const actionControls = document.getElementById('action-controls');
            const completionTitle = document.getElementById('completion-title');
            const completionBanner = document.getElementById('completion-banner');

            const sliderContainer = document.getElementById('slider-container');
            const sliderHandle = document.getElementById('slider-handle');
            const sliderProgress = document.getElementById('slider-progress');
            const sliderText = document.getElementById('slider-text');
            let selectedLampId = null;
            let isLit = false;
            let fetchedLamps = [];

            // Buscar por cédula
            const performSearch = (autoRestore = false) => {
                const cedula = cedulaInput.value.trim();
                if (!cedula) {
                    if (!autoRestore) showToast('Atención', 'Por favor ingresa tu cédula de identidad', 'warning');
                    return;
                }

                // Guardar última búsqueda
                localStorage.setItem('last_cedula', cedula);

                // Resetear estados previos
                selectedLampId = null;
                isLit = false;
                resetLamp();
                interactiveCard.style.display = 'none';
                lampSelectContainer.style.display = 'none';
                optionsList.innerHTML = '';
                optionsList.style.display = 'none';

                fetch(`api/almas/procesar_encendido.php?action=search&cedula=${encodeURIComponent(cedula)}`)
                    .then(r => r.json())
                    .then(data => {
                        if (data.success) {
                            fetchedLamps = data.lamparas || [];
                            if (fetchedLamps.length === 0) {
                                showToast('No encontrado', 'No se encontraron lámparas asociadas a esa cédula.', 'error');
                            } else if (fetchedLamps.length === 1) {
                                // Auto-seleccionar si es única
                                const lamp = fetchedLamps[0];
                                selectedLampId = lamp.id;
                                localStorage.setItem('last_lamp_id', lamp.id);
                                searchInput.value = `${lamp.nombre} (${lamp.tipo})`;
                                lampSelectContainer.style.display = 'block';
                                checkLampStatus(lamp.id);
                            } else {
                                // Múltiples lámparas: Generar listado dinámico
                                lampSelectContainer.style.display = 'block';
                                searchInput.value = '';

                                // Si estamos restaurando, buscar si hay coincidencia previa
                                const lastLampId = localStorage.getItem('last_lamp_id');
                                let autoSelected = false;

                                fetchedLamps.forEach(lamp => {
                                    const opt = document.createElement('div');
                                    opt.className = 'option-item';
                                    opt.setAttribute('data-id', lamp.id);
                                    opt.setAttribute('data-nombre', lamp.nombre.toLowerCase());

                                    opt.innerHTML = `
                                        <span class="option-name">${lamp.nombre}</span>
                                        <span class="option-meta">${lamp.tipo}</span>
                                    `;

                                    const selectLamp = () => {
                                        selectedLampId = lamp.id;
                                        localStorage.setItem('last_lamp_id', lamp.id);
                                        searchInput.value = `${lamp.nombre} (${lamp.tipo})`;
                                        optionsList.style.display = 'none';
                                        checkLampStatus(lamp.id);
                                    };

                                    opt.addEventListener('click', selectLamp);
                                    optionsList.appendChild(opt);

                                    if (autoRestore && lastLampId && lamp.id == lastLampId) {
                                        selectLamp();
                                        autoSelected = true;
                                    }
                                });

                                // Mostrar opciones al hacer clic si no se auto-seleccionó
                                if (!autoSelected) {
                                    optionsList.style.display = 'block';
                                }
                            }
                        } else {
                            showToast('Error', data.message || 'Error al buscar datos.', 'error');
                        }
                    })
                    .catch(err => {
                        console.error(err);
                        showToast('Error', 'No se pudo conectar con el servidor.', 'error');
                    });
            };

            // Auto-restaurar última sesión si existe al cargar
            const lastCedula = localStorage.getItem('last_cedula');
            if (lastCedula) {
                cedulaInput.value = lastCedula;
                setTimeout(() => performSearch(true), 200);
            }

            btnBuscarCedula.addEventListener('click', () => performSearch(false));
            cedulaInput.addEventListener('keypress', (e) => {
                if (e.key === 'Enter') performSearch();
            });

            // Desplegar/Ocultar lista de opciones manualmente
            searchInput.addEventListener('click', () => {
                if (optionsList.children.length > 0) {
                    optionsList.style.display = optionsList.style.display === 'block' ? 'none' : 'block';
                }
            });

            document.addEventListener('click', (e) => {
                if (!e.target.closest('.select-wrapper') && e.target !== searchInput) {
                    optionsList.style.display = 'none';
                }
            });

            // Verificar Estado en la Base de Datos
            function checkLampStatus(id) {
                resetLamp();
                interactiveCard.style.display = 'block';

                fetch(`api/almas/procesar_encendido.php?action=status&lampara_id=${id}`)
                    .then(r => r.json())
                    .then(data => {
                        if (data.success && data.encendida) {
                            setLampLitState(
                                true,
                                '¡Ya Encendida!',
                                `Lámpara encendida previamente esta semana (Registro: ${data.fecha_encendido}).`
                            );
                        } else {
                            setLampLitState(false);
                        }
                    })
                    .catch(err => {
                        console.error(err);
                        showToast('Error', 'No se pudo validar el estado de la lámpara.', 'error');
                    });
            }

            // --- REPRODUCTOR AUDIO CONTROL ---
            const audioPlayerContainer = document.getElementById('audio-player-container');
            const bgAudio = document.getElementById('bg-audio');
            const audioPlayBtn = document.getElementById('audio-play-btn');
            const audioProgressBar = document.getElementById('audio-progress-bar');
            const audioProgressContainer = document.getElementById('audio-progress-container');
            const audioCurrentTime = document.getElementById('audio-current-time');
            const audioDuration = document.getElementById('audio-duration');

            // Desbloquear audio para políticas de autoplay en Safari y Chrome al primer toque/clic
            const unlockAudio = () => {
                if (bgAudio) {
                    bgAudio.play()
                        .then(() => {
                            bgAudio.pause();
                        })
                        .catch(err => console.log('Audio unlock check:', err));
                }
                document.removeEventListener('click', unlockAudio);
                document.removeEventListener('touchstart', unlockAudio);
                document.removeEventListener('keydown', unlockAudio);
            };
            document.addEventListener('click', unlockAudio);
            document.addEventListener('touchstart', unlockAudio);
            document.addEventListener('keydown', unlockAudio);

            function toggleAudio() {
                if (bgAudio.paused) {
                    bgAudio.play()
                        .then(() => {
                            audioPlayBtn.innerHTML = '<i class="fas fa-pause"></i>';
                        })
                        .catch(err => console.log('Autoplay bloqueado:', err));
                } else {
                    bgAudio.pause();
                    audioPlayBtn.innerHTML = '<i class="fas fa-play"></i>';
                }
            }

            audioPlayBtn.addEventListener('click', toggleAudio);

            bgAudio.addEventListener('timeupdate', () => {
                const pct = (bgAudio.currentTime / bgAudio.duration) * 100 || 0;
                audioProgressBar.style.width = pct + '%';
                audioCurrentTime.textContent = formatTime(bgAudio.currentTime);
            });

            bgAudio.addEventListener('loadedmetadata', () => {
                audioDuration.textContent = formatTime(bgAudio.duration);
            });

            // Fallback en caso de que los metadatos ya estén cargados
            if (bgAudio.readyState >= 1) {
                audioDuration.textContent = formatTime(bgAudio.duration);
            }

            audioProgressContainer.addEventListener('click', (e) => {
                const rect = audioProgressContainer.getBoundingClientRect();
                const clickX = e.clientX - rect.left;
                const width = rect.width;
                const duration = bgAudio.duration;
                if (duration) {
                    bgAudio.currentTime = (clickX / width) * duration;
                }
            });

            function formatTime(seconds) {
                if (isNaN(seconds)) return '0:00';
                const mins = Math.floor(seconds / 60);
                const secs = Math.floor(seconds % 60);
                return `${mins}:${secs < 10 ? '0' : ''}${secs}`;
            }

            function resetLamp() {
                flame.classList.remove('active');
                bgEffect.classList.remove('lit');
                glowEffect.classList.remove('active');
                actionControls.style.display = 'block';
                completionTitle.style.display = 'none';
                completionBanner.style.display = 'none';
                sliderHandle.style.left = '5px';
                sliderProgress.style.width = '0';
                sliderText.style.opacity = '1';
                isLit = false;

                // Detener audio y ocultar reproductor
                if (audioPlayerContainer) audioPlayerContainer.style.display = 'none';
                if (bgAudio) {
                    bgAudio.pause();
                    bgAudio.currentTime = 0;
                }
                if (audioPlayBtn) audioPlayBtn.innerHTML = '<i class="fas fa-play"></i>';
            }

            function setLampLitState(lit, title = '¡Reunión Registrada!', desc = 'Esta lámpara ha sido encendida y brilla con éxito esta semana.') {
                isLit = lit;
                if (lit) {
                    // Actualizar textos antes de iniciar la visualización/animación
                    document.getElementById('completion-title').textContent = title;
                    document.getElementById('completion-desc').textContent = desc;

                    // Forzar reflow para reiniciar la animación del fuego
                    flame.classList.remove('active');
                    bgEffect.classList.remove('lit');
                    glowEffect.classList.remove('active');
                    void flame.offsetWidth;
                    void bgEffect.offsetWidth;
                    void glowEffect.offsetWidth;

                    flame.classList.add('active');
                    bgEffect.classList.add('lit');
                    glowEffect.classList.add('active');
                    actionControls.style.display = 'none';
                    completionTitle.style.display = 'block';
                    completionBanner.style.display = 'block';

                    // Mostrar reproductor y reproducir automáticamente
                    audioPlayerContainer.style.display = 'flex';
                    bgAudio.play()
                        .then(() => {
                            audioPlayBtn.innerHTML = '<i class="fas fa-pause"></i>';
                        })
                        .catch(err => {
                            console.log('Autoplay no permitido por el navegador:', err);
                            audioPlayBtn.innerHTML = '<i class="fas fa-play"></i>';
                        });
                } else {
                    resetLamp();
                }
            }

            // --- GESTIÓN DEL SLIDER TÁCTIL (DESLIZAR PARA ENCENDER) ---
            let isDragging = false;
            let startX = 0;
            let maxOffset = 0;

            const startDrag = (e) => {
                if (isLit) return;
                isDragging = true;
                startX = e.type.startsWith('touch') ? e.touches[0].clientX : e.clientX;
                maxOffset = sliderContainer.clientWidth - sliderHandle.clientWidth - 10;
                sliderHandle.style.cursor = 'grabbing';
            };

            const doDrag = (e) => {
                if (!isDragging) return;
                const currentX = e.type.startsWith('touch') ? e.touches[0].clientX : e.clientX;
                let offset = currentX - startX;

                if (offset < 0) offset = 0;
                if (offset > maxOffset) offset = maxOffset;

                sliderHandle.style.left = (offset + 5) + 'px';
                sliderProgress.style.width = (offset + 25) + 'px';
                sliderText.style.opacity = 1 - (offset / maxOffset);

                if (offset >= maxOffset - 2) {
                    isDragging = false;
                    sliderHandle.style.left = (maxOffset + 5) + 'px';
                    sliderProgress.style.width = '100%';
                    triggerEncendido();
                }
            };

            const stopDrag = () => {
                if (!isDragging) return;
                isDragging = false;
                sliderHandle.style.cursor = 'grab';

                if (parseFloat(sliderHandle.style.left) < maxOffset) {
                    sliderHandle.style.transition = 'all 0.3s ease';
                    sliderProgress.style.transition = 'all 0.3s ease';
                    sliderText.style.transition = 'all 0.3s ease';

                    sliderHandle.style.left = '5px';
                    sliderProgress.style.width = '0';
                    sliderText.style.opacity = '1';

                    setTimeout(() => {
                        sliderHandle.style.transition = '';
                        sliderProgress.style.transition = '';
                        sliderText.style.transition = '';
                    }, 300);
                }
            };

            sliderHandle.addEventListener('mousedown', startDrag);
            document.addEventListener('mousemove', doDrag);
            document.addEventListener('mouseup', stopDrag);

            sliderHandle.addEventListener('touchstart', startDrag, { passive: true });
            document.addEventListener('touchmove', doDrag, { passive: false });
            document.addEventListener('touchend', stopDrag);

            document.addEventListener('touchmove', (e) => {
                if (isDragging) {
                    e.preventDefault();
                }
            }, { passive: false });

            // --- LLAMADA A BACKEND PARA ENCENDER ---
            function triggerEncendido() {
                if (!selectedLampId) return;

                const formData = new FormData();
                formData.append('lampara_id', selectedLampId);

                fetch('api/almas/procesar_encendido.php', {
                    method: 'POST',
                    body: formData
                })
                    .then(r => r.json())
                    .then(data => {
                        if (data.success) {
                            showToast('¡Éxito!', data.message, 'success');
                            setLampLitState(true, '¡Reunión Registrada!', 'Esta lámpara ha sido encendida y brilla con éxito esta semana.');
                        } else {
                            showToast('Error', data.message, 'error');
                            setLampLitState(false);
                        }
                    })
                    .catch(err => {
                        console.error(err);
                        showToast('Error de red', 'No se pudo registrar el encendido.', 'error');
                        setLampLitState(false);
                    });
            }
        });
    </script>
</body>

</html>