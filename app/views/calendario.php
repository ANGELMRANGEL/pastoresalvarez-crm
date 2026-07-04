<div id="calendario-view" class="view">
        <header class="app-header">
            <div class="header-controls">
                <button class="menu-toggle-btn" title="Menú">
                    <div id="nav-icon-container">
                        <i class="fas fa-bars"></i>
                    </div>
                </button>

                <div class="header-logo-container">
                    <img src="../assets/images/logosidemenu.png" class="header-logo" alt="Vida">
                </div>

                <div class="header-right-actions">
                    <button class="btn-manual-notify btn-icon-only" title="Notificaciones">
                        <img id="notif-icon-header" src="/assets/images/notioff.png" style="height: 22px; width: auto;" alt="Notificaciones">
                        <span class="notification-badge">0</span>
                    </button>
                    <button id="calendar-logout-btn" class="btn-logout" title="Cerrar Sesión">
                         <img src="../assets/images/salir_normal.png" alt="Logout" height="28" width="28">
                    </button>
                </div>
            </div>
        </header>

        <main class="app-main">
            <h2 class="section-title">PRÓXIMAS FECHAS</h2>
            <div id="upcoming-events-list" class="upcoming-events-list">
                <p class="loading-message">Cargando fechas...</p>
            </div>
        </main>
    </div>