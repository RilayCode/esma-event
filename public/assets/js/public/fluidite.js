// Ce qui rend la navigation fluide, sur toutes les pages publiques (styles dans fluidite.css) :
// - la pastille du menu glisse vers l'onglet touché tout de suite, sans attendre la page suivante ;
// - une fine barre en haut montre qu'une page arrive, si elle tarde un peu ;
// - les miniatures apparaissent en fondu sur leur couleur d'attente au lieu de surgir.
import { dureeGoutte, etapesGoutte, rang } from './navigation-outils.js';

const nav = document.querySelector('.onglets');
const pastille = nav?.querySelector('.onglets__pastille');
const onglets = nav ? [...nav.querySelectorAll('a')] : [];
const chemins = onglets.map((a) => a.pathname);
const calme = matchMedia('(prefers-reduced-motion: reduce)');
// Le glissement commencé sur une page continue sur la suivante (souvent prête avant la fin de l'animation).
const CLE_GLISSEMENT = 'esma-pastille';

/* ---------- La pastille du menu ---------- */

const visible = (lien) => lien && lien.getClientRects().length > 0;
let goutte = null;

/** Un rectangle relatif au menu, dans les mêmes unités que la pastille. */
function cadreDe(element) {
    const menu = nav.getBoundingClientRect();
    const boite = element.getBoundingClientRect();
    return { x: boite.left - menu.left - nav.clientLeft, y: boite.top - menu.top - nav.clientTop, l: boite.width, h: boite.height };
}

/** Où la pastille est en ce moment, même au milieu d'un glissement. Null si elle n'est pas affichée. */
const ouEstLaPastille = () => (pastille?.classList.contains('onglets__pastille--la') ? cadreDe(pastille) : null);

function poser(r) {
    pastille.style.setProperty('--x', `${r.x}px`);
    pastille.style.setProperty('--y', `${r.y}px`);
    pastille.style.setProperty('--l', `${r.l}px`);
    pastille.style.setProperty('--h', `${r.h}px`);
}

/** Pose la pastille sous `lien` ; depuis `de`, elle y glisse comme une goutte. `deja` : temps déjà écoulé (ms). */
function placer(lien, de = null, deja = 0) {
    if (!pastille) return;
    goutte?.cancel();
    goutte = null;
    if (!visible(lien)) {
        pastille.classList.remove('onglets__pastille--la');
        return;
    }
    const vers = cadreDe(lien);
    poser(vers);
    pastille.classList.add('onglets__pastille--la');
    const duree = dureeGoutte(de, vers);
    if (!de || calme.matches || !pastille.animate || deja >= duree) return;
    const etapes = etapesGoutte(de, vers).map(({ x, y, l, h, offset }, i) => ({
        offset, translate: `${x}px ${y}px`, width: `${l}px`, height: `${h}px`,
        // L'étirement part doucement puis file ; le retour se pose en souplesse.
        easing: i === 0 ? 'cubic-bezier(.55, 0, .35, 1)' : 'cubic-bezier(.2, .8, .25, 1)',
    }));
    goutte = pastille.animate(etapes, { duration: duree });
    goutte.currentTime = deja;
    goutte.finished.then(() => { goutte = null; }, () => {});
}

const actuel = () => nav?.querySelector('a[aria-current]');

function revenir() {
    for (const lien of onglets) lien.classList.remove('onglet--vise');
    nav?.classList.remove('onglets--change');
    placer(actuel());
}

/** L'onglet qui correspond à une adresse (la page d'un événement est sous « Événements »). */
function ongletDe(url) {
    const i = rang(url.pathname, chemins);
    return i >= 0 && visible(onglets[i]) ? onglets[i] : null;
}

/** Au toucher d'un onglet : la pastille part tout de suite, et on note d'où, pour que la page suivante continue le geste. */
function glisserVers(cible) {
    const de = ouEstLaPastille();
    for (const autre of onglets) autre.classList.toggle('onglet--vise', autre === cible);
    nav.classList.add('onglets--change');
    placer(cible, de);
    try {
        if (de) sessionStorage.setItem(CLE_GLISSEMENT, JSON.stringify({ de, vers: cible.pathname, t: Date.now(), largeur: innerWidth }));
    } catch { /* stockage refusé : la pastille se pose simplement sur la page suivante */ }
}

/** En arrivant : si l'on vient de toucher cet onglet, la pastille reprend son glissement là où il en était. */
function arriver() {
    let suite = null;
    try {
        suite = JSON.parse(sessionStorage.getItem(CLE_GLISSEMENT));
        sessionStorage.removeItem(CLE_GLISSEMENT);
    } catch { /* rien à reprendre */ }
    const ici = actuel();
    // Sur une page qui arrive, la pastille est déjà là : pas de fondu d'apparition.
    pastille.style.transition = 'none';
    requestAnimationFrame(() => requestAnimationFrame(() => { pastille.style.transition = ''; }));
    const recent = suite && Date.now() - suite.t < 1500 && suite.largeur === innerWidth && ici?.pathname === suite.vers;
    placer(ici, recent ? suite.de : null, recent ? Date.now() - suite.t : 0);
}

if (pastille) {
    nav.classList.add('onglets--pret');
    // Une page préparée d'avance attend d'être vraiment affichée pour poser sa pastille.
    if (document.prerendering) document.addEventListener('prerenderingchange', arriver, { once: true });
    else arriver();
    // Polices chargées, fenêtre tournée… : la pastille suit sans animer.
    new ResizeObserver(() => { if (!goutte) placer(nav.querySelector('.onglet--vise') ?? actuel()); }).observe(nav);
    document.fonts?.ready.then(() => { if (!goutte) placer(nav.querySelector('.onglet--vise') ?? actuel()); });
}

/* ---------- La barre de chargement ---------- */

let barre = null;
let minuterie;

function chargement() {
    clearTimeout(minuterie);
    // En dessous de 120 ms, la page arrive avant qu'on la remarque : pas de barre.
    minuterie = setTimeout(() => {
        barre ??= Object.assign(document.createElement('div'), { className: 'chargement' });
        barre.setAttribute('aria-hidden', 'true');
        document.body.append(barre);
        barre.classList.remove('chargement--fin');
        barre.getBoundingClientRect();
        barre.classList.add('chargement--va');
    }, 120);
}

function finChargement() {
    clearTimeout(minuterie);
    barre?.classList.remove('chargement--va');
}

/* ---------- Clic sur un lien ---------- */

function quitteLaPage(lien, e) {
    if (e.button || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return false;
    if (lien.target && lien.target !== '_self') return false;
    if (lien.hasAttribute('download') || lien.origin !== location.origin) return false;
    // Un lien vers un endroit de la même page ne change pas de page.
    return !(lien.pathname === location.pathname && lien.search === location.search && lien.hash);
}

document.addEventListener('click', (e) => {
    const lien = e.target.closest('a[href]');
    if (!lien || !quitteLaPage(lien, e)) return;
    // Les autres scripts (filtres de l'accueil, visionneuse…) ont pu garder le clic pour eux : on regarde après eux.
    setTimeout(() => {
        if (e.defaultPrevented) return;
        const cible = ongletDe(new URL(lien.href));
        if (pastille && cible && cible !== actuel()) glisserVers(cible);
        chargement();
    });
});

// Retour arrière depuis le cache du navigateur : la page revient telle qu'on l'a quittée, on la remet d'aplomb.
addEventListener('pageshow', (e) => {
    finChargement();
    if (e.persisted) revenir();
});
addEventListener('pagehide', finChargement);

/* ---------- Images en fondu ---------- */

// Seulement des images : les dossiers vides dessinent leurs photos avec des <span>.
const FONDU = 'img.album__photo, .nouveautes img, .souvenirs img';
const montrer = (image) => image.classList.add('est-charge');
for (const image of document.querySelectorAll(FONDU)) if (image.complete) montrer(image);
for (const type of ['load', 'error']) {
    document.addEventListener(type, (e) => { if (e.target.matches?.(FONDU)) montrer(e.target); }, true);
}
document.documentElement.classList.add('fondu-images');
