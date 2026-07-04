// ATENCIÓN: Si actualizas CACHE_NAME aquí, recuerda actualizar SYSTEM_VERSION en app/scripts/modules/utils.js y los ?v= en index.html
const CACHE_NAME = 'vida-cache-v3.24';
const urlsToCache = [
  '/',
  '/index.html',
  '/app/seguimiento.php',
  '/app/registro/index.php',
  '/assets/css/styles.css',
  '/assets/css/global_styles.css',
  '/app/css/portal.css',
  '/app/css/toast.css',
  '/app/scripts/pwa-updater.js',
  '/app/scripts/modules/state.js',
  '/app/scripts/modules/utils.js',
  '/app/scripts/modules/api.js',
  '/app/scripts/modules/navigation.js',
  '/app/scripts/modules/render.js',
  '/app/scripts/seguimiento.js',
  '/app/scripts/lamparas_reporte.js',
  '/app/scripts/portal.js',
  '/app/scripts/toast.js',
  '/assets/images/logo.png',
  '/assets/images/mono.png',
  '/assets/images/logosv192.png',
  '/assets/images/logosv512.png',
  '/assets/images/logomaskeable.png',
  '/assets/images/wicon.svg',
  '/assets/images/picon.svg',
  '/assets/images/wifi.png',
  '/assets/images/notioff.png',
  '/assets/images/salir-rojo.png',
  '/app/ofrendas/index.html',
  '/manifest.json',
  '/error/offline.html'
];

// Imagen transparente de 1x1 pixel para ocultar el icono grande lateral
const transparentImage = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=';

self.addEventListener('install', event => {
  self.skipWaiting(); // Forzar activación inmediata
  // Realiza la pre-instalación de los recursos esenciales.
  event.waitUntil(
    caches.open(CACHE_NAME)
      .then(cache => {
        console.log('Caché abierto, cacheando recursos iniciales.');
        // Forzar la descarga de la red para asegurar que no se use el caché HTTP del navegador
        // y se obtenga la versión más reciente del servidor.
        return Promise.all(
          urlsToCache.map(url => {
            return fetch(new Request(url, { cache: 'reload' })).then(response => {
              if (!response.ok) throw new Error('Network response was not ok for ' + url);
              return cache.put(url, response);
            });
          })
        );
      })
      .catch(error => {
        console.error('Fallo al cachear durante la instalación:', error);
      })
  );
});
self.addEventListener('fetch', event => {
  if (event.request.method !== 'GET') return;

  // 1. ESTRATEGIA EXCLUSIVA PARA IMÁGENES: Cache First (Cachear "para siempre")
  // Solo se actualizan si el CACHE_NAME cambia o se limpia el caché.
  const isImage = event.request.destination === 'image' || 
                  event.request.url.match(/\.(png|jpg|jpeg|gif|svg|ico|webp)$/) ||
                  event.request.url.includes('images');

  if (isImage) {
    event.respondWith(
      caches.match(event.request).then(cachedResponse => {
        if (cachedResponse) {
          return cachedResponse;
        }
        return fetch(event.request).then(networkResponse => {
          if (networkResponse && networkResponse.status === 200) {
            const responseClone = networkResponse.clone();
            caches.open(CACHE_NAME).then(cache => {
              cache.put(event.request, responseClone);
            });
          }
          return networkResponse;
        });
      })
    );
    return;
  }

  // 2. ESTRATEGIA EXCLUSIVA PARA LA API, LOGIN Y DESKTOP: Network Only
  if (
    event.request.url.includes('/api/') || 
    event.request.url.includes('/login.php') || 
    event.request.url.includes('/auth/') ||
    event.request.url.includes('/desktop/')
  ) {
    event.respondWith(fetch(event.request));
    return;
  }

  // 3. ESTRATEGIA EXCLUSIVA PARA LA ESTRUCTURA PRINCIPAL (/ e index.html): Network First
  // Garantiza que si hay internet se descargue siempre el index más nuevo del servidor.
  const isIndex = event.request.url.endsWith('/') || 
                  event.request.url.endsWith('/index.html') ||
                  event.request.url.endsWith('/index.php');

  if (isIndex) {
    event.respondWith(
      fetch(event.request).then(networkResponse => {
        if (networkResponse && networkResponse.status === 200) {
          const responseClone = networkResponse.clone();
          caches.open(CACHE_NAME).then(cache => {
            cache.put(event.request, responseClone);
          });
        }
        return networkResponse;
      }).catch(() => {
        // Respaldo offline: servir desde el caché si no hay internet
        return caches.match(event.request);
      })
    );
    return;
  }

  // 4. ESTRATEGIA PARA TODO LO DEMÁS: Stale-While-Revalidate
  event.respondWith(
    caches.open(CACHE_NAME).then(cache => {
      return cache.match(event.request).then(cachedResponse => {
        const fetchPromise = fetch(event.request).then(networkResponse => {
          if (networkResponse && networkResponse.status === 200) {
            cache.put(event.request, networkResponse.clone());
          }
          return networkResponse;
        }).catch(err => {
          console.warn('SW: Error de red, usando caché si existe para:', event.request.url);
          if (cachedResponse) return cachedResponse;
          throw err;
        });

        return cachedResponse || fetchPromise;
      });
    })
  );
});

self.addEventListener('activate', event => {
  // Este evento se dispara cuando el nuevo Service Worker se activa.
  // Es el lugar perfecto para limpiar cachés antiguos.
  const cacheWhitelist = [CACHE_NAME];
  event.waitUntil(
    caches.keys().then(cacheNames => {
      return Promise.all(
        cacheNames.map(cacheName => {
          // Si el nombre del caché no está en nuestra lista blanca, lo borramos.
          if (cacheWhitelist.indexOf(cacheName) === -1) {
            console.log('Borrando caché antiguo:', cacheName);
            return caches.delete(cacheName);
          }
        })
      );
    })
  );
  self.clients.claim(); // Tomar control de los clientes inmediatamente
});

// --- ESCUCHAR MENSAJE PARA ACTUALIZAR (NUEVO) ---
self.addEventListener('message', (event) => {
  if (event.data && event.data.type === 'SKIP_WAITING') {
    self.skipWaiting();
  }
});

// --- LÓGICA DE NOTIFICACIONES PUSH ---
self.addEventListener('push', function (event) {
  console.log('[Service Worker] Push Event received.');

  if (!(self.Notification && self.Notification.permission === 'granted')) {
    console.warn('[Service Worker] Notifications not granted or supported.');
    return;
  }

  let data = {};
  try {
    data = event.data ? event.data.json() : {};
    console.log('[Service Worker] Push Data:', data);
  } catch (e) {
    console.error('[Service Worker] Error parsing push data:', e);
    data = { body: event.data ? event.data.text() : 'Nueva notificación' };
  }

  const titleText = data.title || 'Sistema de Vida';
  const bodyText = data.body || 'Tienes una nueva notificación.';

  // --- FILTRO RELAJADO (Solo bloquea si es estrictamente el mensaje de copiar URL de Chrome) ---
  if (bodyText.includes('Presiona para copiar la URL')) {
    console.log('[Service Worker] Notificación de sistema (URL) bloqueada.');
    return;
  }

  const options = {
    body: bodyText,
    icon: data.icon || '/assets/images/mono.png',
    badge: data.badge || '/assets/images/mono.png',
    color: '#003764',
    vibrate: [100, 50, 100],
    data: {
      url: data.url || '/app/seguimiento.php'
    }
  };

  event.waitUntil(
    self.registration.showNotification(titleText, options).then(() => {
      // --- NUEVO: Avisar a la APP si está abierta para mostrar Toast interno ---
      return clients.matchAll({ type: 'window', includeUncontrolled: true }).then(windowClients => {
        windowClients.forEach(client => {
          client.postMessage({
            type: 'PUSH_RECEIVED',
            title: titleText,
            body: options.body,
            url: options.data.url
          });
        });
      });
    })
  );
});

self.addEventListener('notificationclick', function (event) {
  event.notification.close();
  event.waitUntil(
    clients.matchAll({ type: 'window' }).then(windowClients => {
      for (var i = 0; i < windowClients.length; i++) {
        var client = windowClients[i];
        if (client.url === event.notification.data.url && 'focus' in client) {
          return client.focus();
        }
      }
      if (clients.openWindow) {
        return clients.openWindow(event.notification.data.url);
      }
    })
  );
});