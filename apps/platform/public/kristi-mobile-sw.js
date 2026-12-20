/* KMJ Kristi Mobile PWA Service Worker (ADR-009)
 * Security invariant: never cache authenticated responses or tokens.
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
                const title =
                    typeof parsed.title === 'string' &&
                    parsed.title.trim() !== ''
                        ? parsed.title
                        : payload.title;
                const body =
                    typeof parsed.body === 'string' &&
                    parsed.body.trim() !== ''
                        ? parsed.body
                        : payload.body;
                const url =
                    typeof parsed.url === 'string' &&
                    parsed.url.startsWith('/')
                        ? parsed.url
                        : '/operator';
                payload = { title, body, url };
            }
        } catch {
            // Keep safe static payload without leaking raw push text.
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
    const rawUrl = event.notification.data?.url;
    const targetUrl =
        typeof rawUrl === 'string' && rawUrl.startsWith('/')
            ? rawUrl
            : '/operator';

    event.waitUntil(
        self.clients
            .matchAll({ type: 'window', includeUncontrolled: true })
            .then((clients) => {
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
