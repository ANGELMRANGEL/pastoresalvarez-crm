<div id="login-view" class="view">
        <a href="../index.html" class="btn-back-login" title="Volver">&#8249;</a>
        <div class="login-container">
            <div class="logo">
                <img src="../assets/images/logo192.png" alt="Sistema Vida Logo">
            </div>
            <h1>Sistema de Vida</h1>
            <p>¡Que ninguno se pierda!</p>
            <form id="login-form">
                <div class="form-group">
                    <input type="text" id="userInput" name="userInput" placeholder="Usuario / Cédula" required autocomplete="off">
                </div>
                <div class="form-group">
                    <input type="password" id="pin" name="pin" placeholder="PIN" required autocomplete="off">
                </div>

                <div id="bio-register-wrapper" class="form-group" style="display:none; margin-bottom: 10px;">
                    <div class="switch-container">
                        <label class="switch-label" for="activate-bio-check">
                            <input type="checkbox" id="activate-bio-check">
                            <span class="checkbox-custom"></span>
                            <span class="label-text">Activar acceso con biometría</span>
                        </label>
                    </div>
                </div>

                <div id="bio-forget-wrapper" class="form-group" style="display:none; margin-bottom: 10px; text-align: center;">
                    <button type="button" id="btn-forget-bio" style="background:none; border:none; color: rgba(255,255,255,0.6); font-size: 0.8rem; cursor: pointer; text-decoration: underline; padding: 5px;">
                        Olvidar huella en este dispositivo
                    </button>
                </div>

                <div class="login-actions-row">
                    <button type="submit" class="btn-login">Ingresar</button>
                    
                    <div id="biometric-container" class="biometric-container" style="display: none;">
                        <button type="button" id="btn-biometric-login" class="btn-biometric" title="Ingreso Biométrico">
                            <svg class="biometric-icon" viewBox="0 0 24 24">
                                <path d="M17.81 4.47c-.08 0-.16-.02-.23-.06C15.66 3.42 14 3 12.01 3c-1.98 0-3.86.47-5.57 1.41-.24.13-.54.04-.68-.2-.13-.24-.04-.55.2-.68C7.82 2.52 9.86 2 12.01 2c2.13 0 3.99.47 6.03 1.52.25.13.34.43.21.67-.09.18-.26.28-.44.28zM3.5 9.72c-.1 0-.2-.03-.29-.09-.23-.16-.28-.47-.12-.7.99-1.4 2.25-2.5 3.75-3.27C9.98 4.04 14 4.03 17.15 5.65c1.5.77 2.76 1.86 3.75 3.25.16.22.11.54-.12.7-.23.16-.54.11-.7-.12-.9-1.26-2.04-2.25-3.39-2.94-2.87-1.47-6.54-1.47-9.4.01-1.36.7-2.5 1.7-3.4 2.96-.08.14-.23.21-.39.21zm6.25 12.07c-.13 0-.26-.05-.35-.15-.87-.87-1.34-1.43-2.01-2.64-.69-1.23-1.05-2.73-1.05-4.34 0-2.97 2.54-5.39 5.66-5.39s5.66 2.42 5.66 5.39c0 .28-.22.5-.5.5s-.5-.22-.5-.5c0-2.42-2.09-4.39-4.66-4.39-2.57 0-4.66 1.97-4.66 4.39 0 1.44.32 2.77.93 3.85.64 1.15 1.08 1.64 1.85 2.42.19.2.19.51 0 .71-.11.1-.24.15-.37.15zm7.17-1.85c-1.19 0-2.24-.3-3.1-.89-1.49-1.01-2.38-2.65-2.38-4.39 0-.28.22-.5.5-.5s.5.22.5.5c0 1.41.72 2.74 1.94 3.56.71.48 1.54.71 2.54.71.24 0 .64-.03 1.04-.1.27-.05.53.13.58.41.05.27-.13.53-.41.58-.57.11-1.07.12-1.21.12zM14.91 22c-.04 0-.09-.01-.13-.02-1.59-.44-2.63-1.03-3.72-2.1-1.4-1.39-2.17-3.24-2.17-5.22 0-1.62 1.38-2.94 3.08-2.94 1.7 0 3.08 1.32 3.08 2.94 0 1.07.93 1.94 2.08 1.94.12 0 .24-.02.36-.06.27-.08.55.08.63.35.09.27-.08.55-.35.63-.25.07-.52.08-.74.08-1.7 0-3.08-1.28-3.08-2.94 0-1.07-.91-1.94-2.08-1.94-1.17 0-2.08.87-2.08 1.94 0 1.71.66 3.31 1.87 4.51.95.94 1.86 1.46 3.27 1.85.27.07.42.35.35.62-.05.23-.26.38-.47.38z"/>
                            </svg>
                        </button>
                    </div>
                </div>

                <p id="login-error" class="error-message"></p>
            </form>
        </div>
    </div>