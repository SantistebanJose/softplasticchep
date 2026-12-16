'use strict';

const PC_PUSH_DB = 'pc-push-history';
const PC_PUSH_STORE = 'events';

self.addEventListener('install', event => event.waitUntil(self.skipWaiting()));
self.addEventListener('activate', event => event.waitUntil(self.clients.claim()));

function abrirHistorialPush() {
  return new Promise((resolve, reject) => {
    const request = indexedDB.open(PC_PUSH_DB, 1);
    request.onupgradeneeded = () => request.result.createObjectStore(PC_PUSH_STORE, { keyPath: 'evento_id' });
    request.onsuccess = () => resolve(request.result);
    request.onerror = () => reject(request.error);
  });
}

async function guardarEventoPush(activity) {
  if (!activity?.evento_id) return;
  const db = await abrirHistorialPush();
  await new Promise((resolve, reject) => {
    const tx = db.transaction(PC_PUSH_STORE, 'readwrite');
    tx.objectStore(PC_PUSH_STORE).put(activity);
    tx.oncomplete = resolve;
    tx.onerror = () => reject(tx.error);
  });
  const tx = db.transaction(PC_PUSH_STORE, 'readwrite');
  const store = tx.objectStore(PC_PUSH_STORE);
  const all = await new Promise((resolve, reject) => {
    const req = store.getAll();
    req.onsuccess = () => resolve(req.result || []);
    req.onerror = () => reject(req.error);
  });
  all.sort((a, b) => Date.parse(b.fecha || 0) - Date.parse(a.fecha || 0));
  all.slice(50).forEach(item => store.delete(item.evento_id));
  db.close();
}

async function leerHistorialPush() {
  const db = await abrirHistorialPush();
  const tx = db.transaction(PC_PUSH_STORE, 'readonly');
  const items = await new Promise((resolve, reject) => {
    const req = tx.objectStore(PC_PUSH_STORE).getAll();
    req.onsuccess = () => resolve(req.result || []);
    req.onerror = () => reject(req.error);
  });
  db.close();
  return items.sort((a, b) => Date.parse(b.fecha || 0) - Date.parse(a.fecha || 0)).slice(0, 50);
}

self.addEventListener('push', event => {
  let data = {};
  try { data = event.data ? event.data.json() : {}; } catch (_) {}
  const title = data.title || 'Plásticos Chepito';
  const activity = data.activity || {
    evento_id: data.tag || `push-${Date.now()}`,
    tipo: 'actividad',
    fecha: new Date().toISOString(),
    titulo: title,
    detalle: data.body || 'Hay actividad nueva en el sistema.',
    enlace: data.url || '/'
  };
  const options = {
    body: data.body || 'Hay actividad nueva en el sistema.',
    icon: new URL(data.icon || 'assets/img/logo.png', self.registration.scope).href,
    badge: new URL('assets/img/logo.png', self.registration.scope).href,
    tag: data.tag || 'actividad-chepito',
    data: { url: data.url || '/', activity },
    renotify: true,
    vibrate: [160, 80, 160]
  };
  event.waitUntil((async () => {
    await self.registration.showNotification(title, options);
    // Mostrar Push no depende del historial local ni de que haya una pestaña abierta.
    await Promise.allSettled([
      guardarEventoPush(activity),
      self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then(clients => {
        clients.forEach(client => client.postMessage({ type: 'PC_PUSH_ACTIVITY', activity }));
      })
    ]);
  })());
});

self.addEventListener('message', event => {
  if (event.data?.type !== 'PC_GET_PUSH_HISTORY' || !event.ports?.[0]) return;
  event.waitUntil(leerHistorialPush().then(
    events => event.ports[0].postMessage({ type: 'PC_PUSH_HISTORY', events }),
    () => event.ports[0].postMessage({ type: 'PC_PUSH_HISTORY', events: [] })
  ));
});

self.addEventListener('notificationclick', event => {
  event.notification.close();
  const target = new URL(event.notification.data?.url || '', self.registration.scope).href;
  event.waitUntil((async () => {
    const windows = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
    for (const client of windows) {
      if ('focus' in client) {
        client.postMessage({ type: 'PC_PUSH_ACTIVITY', activity: event.notification.data?.activity || null });
        if (client.url !== target && 'navigate' in client) {
          const navigated = await client.navigate(target);
          return navigated ? navigated.focus() : client.focus();
        }
        return client.focus();
      }
    }
    return self.clients.openWindow ? self.clients.openWindow(target) : undefined;
  })());
});
