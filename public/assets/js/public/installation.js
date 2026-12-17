// L'application installable et ses notifications, sur toutes les pages publiques.
// - iPhone (Safari) : un tutoriel en quelques diapos pour « Sur l'écran d'accueil ».
// - Android : le bouton « Installer l'application » ; dans le même geste, on demande les notifications.
// - Une fois installée, si les notifications n'ont jamais été demandées (le cas de l'iPhone) : « Activer les notifications ».
// « Plus tard » laisse tranquille trois jours. Rien sur ordinateur.
import { cleEnOctets, estIphone, quoiProposer } from './installation-outils.js';

const base = document.querySelector('meta[name="esma-base"]')?.content ?? '';
const clePush = document.querySelector('meta[name="esma-push"]')?.content ?? '';
const CLE_REFUS = 'esma-installation-plus-tard';
const CLE_ABONNEMENT = 'esma-push-abonnement';
const ATTENTE = 2600; // après l'écran d'ouverture

const memoire = {
    lire(cle) { try { return localStorage.getItem(cle); } catch { return null; } },
    ecrire(cle, valeur) { try { localStorage.setItem(cle, valeur); } catch { /* navigation privée */ } },
};

const installee = matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
const ios = estIphone(navigator.userAgent, navigator.maxTouchPoints);
const mobile = matchMedia('(pointer: coarse)').matches && Math.min(screen.width, screen.height) < 900;
const pushPossible = Boolean(clePush) && 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;

const enregistrement = 'serviceWorker' in navigator
    ? navigator.serviceWorker.register(`${base}/sw.js`, { scope: `${base}/` }).catch(() => null)
    : Promise.resolve(null);

let invitationAndroid = null;
window.addEventListener('beforeinstallprompt', (e) => {
    e.preventDefault();
    invitationAndroid = e;
    proposer();
});

let dejaPropose = false;
function proposer() {
    if (dejaPropose || document.querySelector('dialog[open]') || /\/me-retrouver/.test(location.pathname)) return;
    const choix = quoiProposer({
        mobile, installee, ios, pushPossible,
        androidPret: invitationAndroid !== null,
        permission: 'Notification' in window ? Notification.permission : 'denied',
        refusLe: Number(memoire.lire(CLE_REFUS)) || null,
        maintenant: Date.now(),
    });
    if (!choix) return;
    dejaPropose = true;
    ({ 'tuto-ios': tutoIphone, 'installer-android': installerAndroid, notifications: demanderNotifications })[choix]();
}

setTimeout(proposer, ATTENTE);
synchroniser();

/* ---------- Notifications ---------- */

/** Demande la permission puis abonne l'appareil. Appelé dans le geste de l'utilisateur. */
async function activerNotifications() {
    if (!pushPossible) return false;
    const permission = await Notification.requestPermission();
    if (permission !== 'granted') return false;
    return abonner();
}

async function abonner() {
    const sw = await enregistrement && await navigator.serviceWorker.ready;
    if (!sw) return false;
    const abonnement = await sw.pushManager.getSubscription()
        ?? await sw.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: cleEnOctets(clePush) });
    if (memoire.lire(CLE_ABONNEMENT) === abonnement.endpoint) return true;
    const reponse = await fetch(`${base}/notifications/abonnement`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(abonnement.toJSON()),
    });
    if (reponse.ok) memoire.ecrire(CLE_ABONNEMENT, abonnement.endpoint);
    return reponse.ok;
}

/** Permission déjà donnée : l'abonnement est renvoyé s'il a changé (le navigateur peut le renouveler). */
function synchroniser() {
    if (pushPossible && Notification.permission === 'granted') abonner().catch(() => {});
}

/* ---------- Les fenêtres ---------- */

function fenetre(classe, contenu) {
    const dialogue = document.createElement('dialog');
    dialogue.className = `installation ${classe}`;
    dialogue.setAttribute('aria-labelledby', 'installation-titre');
    dialogue.innerHTML = `${contenu}<button class="installation__fermer" type="button" aria-label="Fermer">×</button>`;
    document.body.append(dialogue);
    const plusTard = () => { memoire.ecrire(CLE_REFUS, String(Date.now())); dialogue.close(); };
    dialogue.querySelector('.installation__fermer').addEventListener('click', plusTard);
    dialogue.querySelector('[data-plus-tard]')?.addEventListener('click', plusTard);
    dialogue.addEventListener('cancel', () => memoire.ecrire(CLE_REFUS, String(Date.now())));
    dialogue.addEventListener('close', () => dialogue.remove());
    dialogue.showModal();
    return dialogue;
}

const icone = () => `<img class="installation__icone" src="${base}/assets/img/app/app-192.png" width="64" height="64" alt="">`;

function installerAndroid() {
    const dialogue = fenetre('installation--android', `
        ${icone()}
        <h2 id="installation-titre">Installe ESMA Photos</h2>
        <ul class="installation__atouts">
            <li>Tes photos en un geste, depuis ton écran d’accueil</li>
            <li>Une notification dès qu’un nouvel album est en ligne</li>
        </ul>
        <button class="bouton installation__action" type="button" data-installer>Installer l’application</button>
        <button class="installation__plus-tard" type="button" data-plus-tard>Plus tard</button>`);
    dialogue.querySelector('[data-installer]').addEventListener('click', async () => {
        const invitation = invitationAndroid;
        invitationAndroid = null;
        if (!invitation) { dialogue.close(); return; }
        await invitation.prompt();
        const { outcome } = await invitation.userChoice;
        dialogue.close();
        // Installée : les notifications viennent avec, dans la foulée.
        if (outcome === 'accepted') activerNotifications().catch(() => {});
    });
}

function demanderNotifications() {
    const dialogue = fenetre('installation--notifications', `
        ${icone()}
        <h2 id="installation-titre">Active les notifications</h2>
        <p>Sois prévenu·e dès que les photos d’un événement sont en ligne. Rien d’autre, promis.</p>
        <button class="bouton installation__action" type="button" data-activer>Activer les notifications</button>
        <button class="installation__plus-tard" type="button" data-plus-tard>Plus tard</button>`);
    dialogue.querySelector('[data-activer]').addEventListener('click', async () => {
        dialogue.close();
        await activerNotifications().catch(() => false);
    });
}

const PARTAGER = '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v12M8 7l4-4 4 4"/><path d="M6 11H5a1 1 0 0 0-1 1v8a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-8a1 1 0 0 0-1-1h-1"/></svg>';
const AJOUTER = '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><rect x="3.5" y="3.5" width="17" height="17" rx="4"/><path d="M12 8v8M8 12h8"/></svg>';

function tutoIphone() {
    const diapos = [
        ['Touche le bouton Partager', `En bas de Safari, l’icône ${PARTAGER}.`,
            `<div class="tuto__barre"><span>‹</span><span>›</span><b class="tuto__cible">${PARTAGER}</b><span>▢</span><span>⧉</span></div>`],
        ['Choisis « Sur l’écran d’accueil »', 'Fais défiler le menu si tu ne la vois pas tout de suite.',
            `<div class="tuto__menu"><p>Copier</p><p>Ajouter aux favoris</p><p class="tuto__cible">Sur l’écran d’accueil ${AJOUTER}</p></div>`],
        ['Touche « Ajouter »', 'En haut à droite. ESMA Photos rejoint tes applications.',
            `<div class="tuto__ajout"><span>Annuler</span><b class="tuto__cible">Ajouter</b><div>${icone()}<p>ESMA Photos</p></div></div>`],
        ['Ouvre l’application', 'Depuis ton écran d’accueil, puis active les notifications : tu sauras quand tes photos arrivent.',
            `<div class="tuto__ecran">${icone()}<p>ESMA Photos</p></div>`],
    ];
    const dialogue = fenetre('installation--ios', `
        <h2 id="installation-titre">Installe ESMA Photos sur ton iPhone</h2>
        <div class="tuto" data-tuto tabindex="0">
            ${diapos.map(([titre, texte, image], i) => `
                <section class="tuto__diapo" aria-label="Étape ${i + 1} sur ${diapos.length}">
                    <div class="tuto__image">${image}</div>
                    <h3><b>${i + 1}</b>${titre}</h3>
                    <p>${texte}</p>
                </section>`).join('')}
        </div>
        <div class="tuto__points" aria-hidden="true">${diapos.map(() => '<i></i>').join('')}</div>
        <button class="bouton installation__action" type="button" data-suivant>Suivant</button>
        <button class="installation__plus-tard" type="button" data-plus-tard>Plus tard</button>`);
    const tuto = dialogue.querySelector('[data-tuto]');
    const points = [...dialogue.querySelectorAll('.tuto__points i')];
    const suivant = dialogue.querySelector('[data-suivant]');
    const rang = () => Math.round(tuto.scrollLeft / tuto.clientWidth);
    const montrer = () => {
        const r = rang();
        points.forEach((p, i) => p.classList.toggle('actif', i === r));
        suivant.textContent = r === diapos.length - 1 ? 'J’ai compris' : 'Suivant';
    };
    tuto.addEventListener('scroll', montrer, { passive: true });
    suivant.addEventListener('click', () => {
        if (rang() >= diapos.length - 1) { memoire.ecrire(CLE_REFUS, String(Date.now())); dialogue.close(); return; }
        tuto.scrollTo({ left: (rang() + 1) * tuto.clientWidth, behavior: 'smooth' });
    });
    montrer();
}
