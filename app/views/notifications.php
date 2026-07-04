<div id="notifications-view" class="view">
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
                    <button id="mark-all-read-btn" title="Limpiar todas las notificaciones" style="color: #003764; font-size: 0.65rem; font-weight: 600; background: #ffffff; padding: 6px 12px; border-radius: 5px; border: none; text-transform: uppercase; letter-spacing: 0.5px;">
                         Limpiar
                    </button>
                </div>
            </div>
        </header>

        <main class="app-main">
            <div class="main-title-container" style="padding: 10px 20px; display: flex; align-items: center; gap: 10px;">
                <a href="#" id="notif-back-btn" class="btn-back-nav" style="display: block; font-size: 2rem; text-decoration: none; color: var(--primary-color); line-height: 1;">&#8249;</a>
                <h2 id="notif-view-title" class="section-title" style="margin: 0; padding: 0;">Notificaciones</h2>
            </div>
            
            <div id="notifications-list" class="notifications-list">
                <!-- Se llena dinámicamente -->
            </div>
        </main>
    </div>