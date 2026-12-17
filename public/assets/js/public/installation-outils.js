// Calculs purs de la fenêtre d'installation (installation.js).

export const PAUSE_APRES_REFUS = 3 * 86400000;

/** iPhone, ou iPad récent qui se présente comme un Mac mais a un écran tactile. */
export function estIphone(agent, pointsTactiles) {
    return /iPhone|iPad|iPod/.test(agent) || (/Macintosh/.test(agent) && pointsTactiles > 1);
}

/**
 * Ce qu'on propose à l'ouverture du site, ou null.
 * - Pas installée : sur iPhone le tutoriel (Safari n'a pas de bouton d'installation), sur Android le bouton Installer.
 * - Installée : l'activation des notifications, si elles n'ont jamais été demandées (sur iPhone, c'est seulement possible ici).
 */
export function quoiProposer({ mobile, installee, ios, androidPret, permission, pushPossible, refusLe, maintenant }) {
    if (!mobile || (refusLe !== null && maintenant - refusLe < PAUSE_APRES_REFUS)) return null;
    if (installee) return pushPossible && permission === 'default' ? 'notifications' : null;
    if (ios) return 'tuto-ios';
    return androidPret ? 'installer-android' : null;
}

/** La clé publique VAPID (base64url) dans le format que demande pushManager.subscribe. */
export function cleEnOctets(base64url) {
    const base64 = (base64url + '='.repeat((4 - (base64url.length % 4)) % 4)).replace(/-/g, '+').replace(/_/g, '/');
    return Uint8Array.from(atob(base64), (c) => c.charCodeAt(0));
}
