/* KMJ Kristi Mobile PWA Service Worker (ADR-009)
 * Security invariant: never cache authenticated responses, tokens, or private API payloads.
 */
self.addEventListener('install', () => {
    self.skipWaiting();
});

self.addEventListener('activate', (event) => {
    event.waitUntil(self.clients.claim());
});

self.addEventListener('push', (event) => {
    let payload = {
        title: 'KMJ Kristi Command',
        body: 'Action or approval requires your attention.',
        url: '/operator',
    };

    if (event.data) {
        try {
            const parsed = event.data.json();
            if (parsed && typeof parsed === 'object') {
                payload = {
                    title: typeof parsed.title === 'string' && parsed.title.trim() !== '' ? parsed.title : payload.title,
                    body: typeof parsed.body === 'string' && parsed.body.trim() !== '' ? parsed.body : payload.body,
                    url: typeof parsed.url === 'string' && parsed.url.startsWith('/') ? parsed.url : '/operator',
                };
            }
        } catch {
            // Fallback to safe static payload without leaking raw push text.
        }
    }

    event.waitUntil(
        self.registration.showNotification(payload.title, {
            body: payload.body,
            icon: '/apple-touch-icon.png',
            badge: '/favicon.svg',
            data: { url: payload.url },
        }),
    );
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const targetUrl =
        event.notification.data && typeof event.notification.data.url === 'string' && event.notification.data.url.startsWith('/')
            ? event.notification.data.url
            : '/operator';

    event.waitUntil(
        self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((clients) => {
            for (const client of clients) {
                if ('focus' in client && client.url.includes(targetUrl)) {
                    return client.focus();
                }
            }
            if (self.clients.openWindow) {
                return self.clients.openWindow(targetUrl);
            }
            return undefined;
        }),
    );
});
