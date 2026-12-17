// Service worker d'ESMA Photos : il rend l'application installable, montre une page simple hors connexion,
// et affiche les notifications push envoyées par le serveur. Il ne garde aucune photo en mémoire.
const CACHE = 'esma-hors-ligne-1';
const HORS_LIGNE = new URL('hors-ligne.html', self.registration.scope).href;
const ICONE = new URL('assets/img/app/app-192.png', self.registration.scope).href;

self.addEventListener('install', (e) => {
    e.waitUntil(caches.open(CACHE).then((cache) => cache.addAll([HORS_LIGNE, ICONE])).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (e) => {
    e.waitUntil(caches.keys()
        .then((cles) => Promise.all(cles.filter((cle) => cle !== CACHE).map((cle) => caches.delete(cle))))
        .then(() => self.clients.claim()));
});

// Les pages viennent toujours du réseau ; sans réseau, la page « Pas de connexion ».
self.addEventListener('fetch', (e) => {
    if (e.request.mode !== 'navigate') return;
    e.respondWith(fetch(e.request).catch(() => caches.match(HORS_LIGNE)));
});

self.addEventListener('push', (e) => {
    let message = {};
    try { message = e.data?.json() ?? {}; } catch { message = { texte: e.data?.text() }; }
    e.waitUntil(self.registration.showNotification(message.titre || 'ESMA Photos', {
        body: message.texte || 'Il y a du nouveau.',
        icon: ICONE,
        badge: ICONE,
        tag: message.tag || 'esma',
        data: { lien: message.lien || '' },
    }));
});

// Toucher la notification ouvre la page annoncée (le lien est relatif au site, qui peut vivre dans un sous-dossier).
self.addEventListener('notificationclick', (e) => {
    e.notification.close();
    const adresse = new URL(String(e.notification.data?.lien || '').replace(/^\/+/, ''), self.registration.scope).href;
    e.waitUntil((async () => {
        const fenetres = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
        const ouverte = fenetres.find((f) => f.url.startsWith(self.registration.scope));
        if (ouverte) { await ouverte.focus(); return ouverte.navigate(adresse); }
        return self.clients.openWindow(adresse);
    })());
});
