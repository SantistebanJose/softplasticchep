'use strict';

self.addEventListener('push', event => {
  let data = {};
  try { data = event.data ? event.data.json() : {}; } catch (_) {}
  const title = data.title || 'Plásticos Chepito';
  const options = {
    body: data.body || 'Hay actividad nueva en el sistema.',
    icon: new URL(data.icon || 'assets/img/logo.png', self.registration.scope).href,
    badge: new URL('assets/img/logo.png', self.registration.scope).href,
    tag: data.tag || 'actividad-chepito',
    data: { url: data.url || '/' },
    renotify: true,
    vibrate: [160, 80, 160]
  };
  event.waitUntil(self.registration.showNotification(title, options));
});

self.addEventListener('notificationclick', event => {
  event.notification.close();
  const target = new URL(event.notification.data?.url || '', self.registration.scope).href;
  event.waitUntil((async () => {
    const windows = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
    for (const client of windows) {
      if ('focus' in client) {
        client.postMessage({ type: 'PC_PUSH_ACTIVITY' });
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
