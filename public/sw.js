/*
 * Softnite CRM service worker — only makes the agent app installable on the phone.
 * It does NOT cache pages or data: leads and calls must always be fresh from the server.
 */
self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()));
self.addEventListener('fetch', () => {
    // Let the browser handle every request normally (network only).
});
