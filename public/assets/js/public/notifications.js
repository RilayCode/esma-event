// Les notifications, sur toutes les pages publiques (styles dans fluidite.css) :
// - un badge chiffré sur l'icône des nouveautés compte ce qui n'a pas été lu ;
// - à l'arrivée, un message animé annonce la plus récente nouveauté, puis file se ranger dans l'icône.
// Le fil vient du serveur (gabarit, #fil-nouveautes) ; le calcul se fait dans l'appareil, rien n'est envoyé.
import { dernieresAnnonces, dernieresVues, marquerAnnonces } from './memoire.js';
import { aAnnoncer, chiffre, message, nonLues } from './notifications-outils.js';
import { jouer } from './retours.js';

const calme = matchMedia('(prefers-reduced-motion: reduce)');
const surNouveautes = location.pathname.replace(/\/+$/, '').endsWith('/nouveautes');
const AFFICHAGE = 3600;

function lireFil() {
    try { return JSON.parse(document.getElementById('fil-nouveautes')?.textContent ?? '[]'); } catch { return []; }
}

/* ---------- Le badge ---------- */

const pastilles = () => [...document.querySelectorAll('[data-point]')];

function badge(nombre, rebond = false) {
    const texte = chiffre(nombre);
    for (const point of pastilles()) {
        point.hidden = texte === '';
        point.textContent = texte;
        point.classList.add('point--chiffre');
        if (rebond && texte && !calme.matches) point.animate([{ scale: 0.3 }, { scale: 1.35 }, { scale: 1 }], { duration: 480, easing: 'cubic-bezier(.2, .8, .2, 1.2)' });
        // Les lecteurs d'écran entendent le nombre avec le lien, pas un chiffre isolé.
        const lien = point.closest('a, summary');
        if (!lien) continue;
        lien.dataset.nom ??= lien.getAttribute('aria-label') ?? lien.textContent.trim();
        if (texte) lien.setAttribute('aria-label', `${lien.dataset.nom}, ${nombre} nouveauté${nombre > 1 ? 's' : ''}`);
        else if (lien.dataset.nom) lien.setAttribute('aria-label', lien.dataset.nom);
    }
}

/** L'icône visible qui reçoit le message : l'onglet Nouveautés sur téléphone, « Mon espace » sur ordinateur. */
function iconeVisible() {
    for (const point of pastilles()) {
        const porteur = point.closest('a, summary');
        if (porteur && porteur.getClientRects().length && !porteur.closest('.menu__liste')) return porteur;
    }
    return null;
}

/* ---------- Le message d'arrivée ---------- */

function construire(m) {
    const carte = document.createElement('a');
    carte.className = 'annonce-nouveaute';
    carte.href = m.lien;
    carte.setAttribute('role', 'status');
    if (m.miniature) {
        const image = new Image();
        image.src = m.miniature;
        image.alt = '';
        image.style.background = m.couleur ?? '';
        carte.append(image);
    } else {
        const vide = document.createElement('span');
        vide.className = 'annonce-nouveaute__vide';
        carte.append(vide);
    }
    const texte = document.createElement('span');
    texte.className = 'annonce-nouveaute__texte';
    const genre = document.createElement('small');
    genre.textContent = m.genre;
    const titre = document.createElement('strong');
    titre.textContent = m.titre;
    texte.append(genre, titre);
    if (m.suite) {
        const suite = document.createElement('small');
        suite.textContent = m.suite;
        texte.append(suite);
    }
    const fermer = document.createElement('button');
    fermer.type = 'button';
    fermer.className = 'annonce-nouveaute__fermer';
    fermer.setAttribute('aria-label', 'Ranger dans les nouveautés');
    fermer.textContent = '✕';
    carte.append(texte, fermer);
    return { carte, fermer };
}

/** Le message rapetisse et file dans l'icône ; le badge l'accueille avec un rebond et un petit son. */
function ranger(carte, total) {
    const cible = iconeVisible();
    const fin = () => {
        carte.remove();
        badge(total, true);
        jouer('notification');
    };
    if (calme.matches || !cible || !carte.animate) {
        const sortie = carte.animate?.([{ opacity: 1 }, { opacity: 0 }], { duration: 200 });
        return sortie ? sortie.finished.then(fin, fin) : fin();
    }
    const de = carte.getBoundingClientRect();
    const vers = cible.getBoundingClientRect();
    const dx = vers.left + vers.width / 2 - (de.left + de.width / 2);
    const dy = vers.top + vers.height / 2 - (de.top + de.height / 2);
    const vol = carte.animate([
        { transform: 'translate(0, 0) scale(1)', borderRadius: '24px', opacity: 1 },
        { transform: `translate(${dx * 0.35}px, ${dy * 0.2}px) scale(.55, .5)`, borderRadius: '40px', opacity: 1, offset: 0.35 },
        { transform: `translate(${dx}px, ${dy}px) scale(.06)`, borderRadius: '50%', opacity: 0.2 },
    ], { duration: 640, easing: 'cubic-bezier(.55, 0, .2, 1)', fill: 'forwards' });
    vol.finished.then(fin, fin);
}

function annoncer(nouvelles, total) {
    const m = message(nouvelles);
    if (!m) return;
    // Retenu tout de suite : recharger la page ne rejoue pas le même message.
    marquerAnnonces(Math.max(...nouvelles.map((n) => n.ts)));
    const { carte, fermer } = construire(m);
    document.body.append(carte);
    let minuterie;
    let parti = false;
    const partir = () => {
        if (parti) return;
        parti = true;
        clearTimeout(minuterie);
        ranger(carte, total);
    };
    const attendre = () => { clearTimeout(minuterie); minuterie = setTimeout(partir, AFFICHAGE); };
    fermer.addEventListener('click', (e) => { e.preventDefault(); partir(); });
    // Sous le doigt ou la souris, il attend qu'on ait fini de lire.
    carte.addEventListener('pointerenter', () => clearTimeout(minuterie));
    carte.addEventListener('pointerleave', attendre);
    carte.addEventListener('click', () => marquerAnnonces(Date.now() / 1000));
    attendre();
}

/* ---------- Au chargement ---------- */

function demarrer() {
    const fil = lireFil();
    if (surNouveautes) {
        badge(0);
        marquerAnnonces(Math.max(0, ...fil.map((n) => n.ts)));
        return;
    }
    const lues = nonLues(fil, dernieresVues());
    const nouvelles = aAnnoncer(lues, dernieresAnnonces());
    // Le badge compte d'abord le déjà-annoncé ; le message arrivé, il prend son chiffre complet.
    badge(lues.length - nouvelles.length);
    if (!nouvelles.length) return;
    // Après l'écran d'ouverture et l'arrivée de la page : le message ne se bat pas avec elles.
    const delai = document.documentElement.classList.contains('ouverture-joue') ? 1700 : 700;
    setTimeout(() => annoncer(nouvelles, lues.length), delai);
}

if (document.prerendering) document.addEventListener('prerenderingchange', demarrer, { once: true });
else demarrer();

// Retour arrière : la page revient du cache, mais on a peut-être lu les nouveautés entre-temps.
addEventListener('pageshow', (e) => {
    if (e.persisted) badge(surNouveautes ? 0 : nonLues(lireFil(), dernieresVues()).length);
});
