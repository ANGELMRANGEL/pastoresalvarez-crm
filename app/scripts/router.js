/**
 * SPA Router for Sistema Vida App
 */
const AppRouter = {
    viewsDir: 'views/',
    scriptsDir: 'scripts/',
    cssDir: 'css/',
    
    routes: {
        'portal': { html: null, js: null, css: null, bodyClass: 'view-portal' }, // Portal is built-in
        'registro': { html: 'registro.html', js: 'registro.js', css: 'registro.css', bodyClass: 'view-registro' },
        'seguimiento': { html: 'seguimiento.html', js: 'seguimiento.js', css: 'seguimiento.css', bodyClass: 'view-seguimiento' }
    },

    currentView: null,

    init() {
        window.addEventListener('hashchange', () => this.handleRoute());
        this.handleRoute();
    },

    async handleRoute() {
        const hash = window.location.hash.substring(1) || 'portal';
        console.log('Navegando a:', hash);
        
        const route = this.routes[hash] || this.routes['portal'];

        // Apply body class for scoping styles
        document.body.className = route.bodyClass || '';

        if (hash === 'portal') {
            this.showPortal();
            return;
        }

        if (route) {
            await this.loadView(hash, route);
        } else {
            console.warn('Ruta no encontrada:', hash);
            window.location.hash = '#portal';
        }
    },

    showPortal() {
        document.querySelector('.portal-container').style.display = 'flex';
        const viewport = document.getElementById('app-viewport');
        if (viewport) viewport.innerHTML = '';
        this.currentView = 'portal';
    },

    async loadView(name, config) {
        try {
            // Ocultar portal
            document.querySelector('.portal-container').style.display = 'none';
            const viewport = document.getElementById('app-viewport');
            
            // 1. Cargar CSS si no está cargado
            if (config.css && !document.getElementById(`css-${name}`)) {
                const link = document.createElement('link');
                link.id = `css-${name}`;
                link.rel = 'stylesheet';
                link.href = `${this.cssDir}${config.css}`;
                document.head.appendChild(link);
            }

            // 2. Fetch HTML
            const response = await fetch(`${this.viewsDir}${config.html}`);
            const html = await response.text();
            viewport.innerHTML = html;

            // 3. Cargar JS si no está cargado (y ejecutarlo)
            if (config.js) {
                // Si ya existe, lo recargamos para re-inicializar
                const oldScript = document.getElementById(`js-${name}`);
                if (oldScript) oldScript.remove();

                const script = document.createElement('script');
                script.id = `js-${name}`;
                script.src = `${this.scriptsDir}${config.js}?v=3.6`;
                document.body.appendChild(script);
            }

            this.currentView = name;
        } catch (error) {
            console.error('Error cargando vista:', error);
        }
    }
};

document.addEventListener('DOMContentLoaded', () => AppRouter.init());
