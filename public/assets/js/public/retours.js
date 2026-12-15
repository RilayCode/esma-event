// Retours au toucher : petits sons d'interface et vibrations légères, sur toutes les pages publiques.
// Les sons sont fabriqués ici, avec la Web Audio API du navigateur : aucun fichier audio, aucun droit à payer ni à citer.
// Ils ne jouent jamais avant le premier geste de l'utilisateur, restent très bas, et un bouton du menu « Mon espace »
// les coupe (avec les vibrations). Le choix est gardé dans cet appareil.

const CLE = 'esma-sons';

/**
 * Chaque son : une suite de notes courtes. f = fréquence de départ (Hz), vers = fréquence d'arrivée,
 * debut et duree en secondes, volume entre 0 et 1 (le tout reste ensuite sous VOLUME).
 */
export const SONS = {
    // Un « tic » feutré quand on appuie sur un onglet ou un bouton.
    appui: [{ onde: 'sine', f: 1250, vers: 900, debut: 0, duree: 0.035, volume: 0.5 }],
    // Une photo choisie : petite bulle qui monte. Retirée : elle descend.
    choisir: [{ onde: 'triangle', f: 620, vers: 980, debut: 0, duree: 0.08, volume: 0.8 }],
    retirer: [{ onde: 'triangle', f: 820, vers: 560, debut: 0, duree: 0.07, volume: 0.6 }],
    // L'archive est partie : deux notes claires (sol, ré).
    telecharge: [
        { onde: 'sine', f: 784, debut: 0, duree: 0.16, volume: 0.8 },
        { onde: 'sine', f: 1175, debut: 0.09, duree: 0.32, volume: 0.7 },
    ],
    // Une nouveauté : trois notes qui montent (mi, la, mi).
    notification: [
        { onde: 'sine', f: 659, debut: 0, duree: 0.14, volume: 0.7 },
        { onde: 'sine', f: 880, debut: 0.08, duree: 0.14, volume: 0.7 },
        { onde: 'sine', f: 1319, debut: 0.16, duree: 0.34, volume: 0.6 },
    ],
};
export const VOLUME = 0.08;

/** Les sons sont actifs sauf si l'on a choisi de les couper. */
export const sonsActives = (valeur) => valeur !== 'non';

function lire() {
    try { return localStorage.getItem(CLE); } catch { return null; }
}

let audio = null;

/** Le contexte audio naît au premier son, donc pendant un geste : les navigateurs l'autorisent alors sans attendre. */
function contexte() {
    if (audio) return audio;
    const Contexte = globalThis.AudioContext ?? globalThis.webkitAudioContext;
    if (!Contexte) return null;
    // Sur iPhone, les sons se mélangent à la musique en cours au lieu de la couper, et le mode silencieux les fait taire.
    if (navigator.audioSession) navigator.audioSession.type = 'ambient';
    audio = new Contexte();
    return audio;
}

export function jouer(nom) {
    const notes = SONS[nom];
    if (!notes || !sonsActives(lire()) || !navigator.userActivation?.hasBeenActive) return;
    const ctx = contexte();
    if (!ctx) return;
    if (ctx.state === 'suspended') ctx.resume();
    const t0 = ctx.currentTime + 0.005;
    for (const note of notes) {
        const osc = ctx.createOscillator();
        const gain = ctx.createGain();
        const debut = t0 + note.debut;
        const fin = debut + note.duree;
        osc.type = note.onde;
        osc.frequency.setValueAtTime(note.f, debut);
        if (note.vers) osc.frequency.exponentialRampToValueAtTime(note.vers, fin);
        // Attaque très courte puis extinction douce : pas de clic au début ni à la fin.
        gain.gain.setValueAtTime(0.0001, debut);
        gain.gain.exponentialRampToValueAtTime(VOLUME * note.volume, debut + 0.008);
        gain.gain.exponentialRampToValueAtTime(0.0001, fin);
        osc.connect(gain).connect(ctx.destination);
        osc.start(debut);
        osc.stop(fin + 0.02);
    }
}

/** Vibration légère (Android ; l'iPhone n'en propose pas aux sites web). */
export function vibrer(motif = 8) {
    if (sonsActives(lire())) navigator.vibrate?.(motif);
}

/* ---------- Le bouton du menu « Mon espace » ---------- */

function dessinerBouton(bouton) {
    const actifs = sonsActives(lire());
    bouton.setAttribute('aria-pressed', String(actifs));
    bouton.querySelector('[data-sons-etat]').textContent = actifs ? 'activés' : 'coupés';
}

if (typeof document !== 'undefined') {
    for (const bouton of document.querySelectorAll('[data-sons]')) {
        bouton.hidden = false;
        dessinerBouton(bouton);
        bouton.addEventListener('click', () => {
            try { localStorage.setItem(CLE, sonsActives(lire()) ? 'non' : 'oui'); } catch { /* navigation privée : le choix dure le temps de la page */ }
            for (const autre of document.querySelectorAll('[data-sons]')) dessinerBouton(autre);
            jouer('appui');
        });
    }

    // Le « tic » des onglets, boutons et filtres, dès que le doigt se pose : il ne retarde rien.
    document.addEventListener('pointerdown', (e) => {
        if (e.button) return;
        const cible = e.target.closest('.onglets a, .bouton, .rond, .filtre, .pilule, .retour, .logo, .entete__retrouver, .moi summary, .menu__liste :is(a, button)');
        if (cible && !cible.matches('[data-sons], :disabled')) jouer('appui');
    });
}
