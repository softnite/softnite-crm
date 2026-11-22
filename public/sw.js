/*
 * Softnite CRM service worker: makes the app installable on the phone and shows notifications when it is closed.
 * It does NOT cache pages or data: leads and calls must always be fresh from the server.
 */
self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()));
self.addEventListener('fetch', () => {
    // Let the browser handle every request normally (network only).
});

/** A notification from the server: { title, body, url }. Nothing is shown while the app is open in front. */
self.addEventListener('push', (event) => {
    let message = {};
    try {
        message = event.data ? event.data.json() : {};
    } catch {
        // unreadable message: a general text is shown
    }
    const show = async () => {
        const windows = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
        if (windows.some((page) => page.focused)) {
            return;
        }
        await self.registration.showNotification(message.title || 'Softnite CRM', {
            body: message.body || '',
            icon: '/brand/softnite-favicon.png',
            badge: '/brand/softnite-favicon.png',
            data: { url: message.url || '/' },
        });
    };
    event.waitUntil(show());
});

/** A tap opens the page it is about, in the open app if there is one. */
self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const url = new URL(event.notification.data.url, self.location.origin);
    if (url.origin !== self.location.origin) {
        return;
    }
    const open = async () => {
        const windows = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
        if (windows.length) {
            await windows[0].focus();
            await windows[0].navigate(url.href);
        } else {
            await self.clients.openWindow(url.href);
        }
    };
    event.waitUntil(open());
});
