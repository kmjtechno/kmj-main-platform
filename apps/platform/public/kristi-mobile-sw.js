self.addEventListener('install', () => {
    self.skipWaiting();
});
self.addEventListener('activate', (e) => {
    e.waitUntil(self.clients.claim());
});
self.addEventListener('push', (e) => {
    let title = 'KMJ Kristi';
    let body = 'Approval needed.';
    let url = '/operator';
    try {
        const p = e.data?.json();
        if (p?.title) title = String(p.title);
        if (p?.body) body = String(p.body);
        if (typeof p?.url === 'string' && p.url.startsWith('/')) {
            url = p.url;
        }
    } catch {
        // Ignore invalid payload.
    }
    const opts = { body, data: { url } };
    e.waitUntil(self.registration.showNotification(title, opts));
});
self.addEventListener('notificationclick', (e) => {
    e.notification.close();
    const u = e.notification.data?.url;
    const to = typeof u === 'string' && u.startsWith('/') ? u : '/operator';
    e.waitUntil(self.clients.openWindow(to));
});
