// Ce qui rend la navigation fluide, sur toutes les pages publiques (styles dans fluidite.css) :
// - la pastille du menu glisse vers l'onglet touché tout de suite, sans attendre la page suivante ;
// - une fine barre en haut montre qu'une page arrive, si elle tarde un peu ;
// - les miniatures apparaissent en fondu sur leur couleur d'attente au lieu de surgir.
import { rang } from './navigation-outils.js';

const nav = document.querySelector('.onglets');
const pastille = nav?.querySelector('.onglets__pastille');
const onglets = nav ? [...nav.querySelectorAll('a')] : [];
const chemins = onglets.map((a) => a.pathname);

/* ---------- La pastille du menu ---------- */

const visible = (lien) => lien && lien.getClientRects().length > 0;

function placer(lien, animer = true) {
    if (!pastille) return;
    if (!visible(lien)) {
        pastille.classList.remove('onglets__pastille--la');
        return;
    }
    const cadre = nav.getBoundingClientRect();
    const boite = lien.getBoundingClientRect();
    pastille.classList.toggle('onglets__pastille--sans-elan', !animer);
    pastille.style.setProperty('--x', `${boite.left - cadre.left - nav.clientLeft}px`);
    pastille.style.setProperty('--y', `${boite.top - cadre.top - nav.clientTop}px`);
    pastille.style.setProperty('--l', `${boite.width}px`);
    pastille.style.setProperty('--h', `${boite.height}px`);
    pastille.classList.add('onglets__pastille--la');
}

const actuel = () => nav?.querySelector('a[aria-current]');

function revenir(animer = false) {
    for (const lien of onglets) lien.classList.remove('onglet--vise');
    nav?.classList.remove('onglets--change');
    placer(actuel(), animer);
}

/** L'onglet qui correspond à une adresse (la page d'un événement est sous « Événements »). */
function ongletDe(url) {
    const i = rang(url.pathname, chemins);
    return i >= 0 && visible(onglets[i]) ? onglets[i] : null;
}

if (pastille) {
    revenir();
    nav.classList.add('onglets--pret');
    new ResizeObserver(() => placer(nav.querySelector('.onglet--vise') ?? actuel(), false)).observe(nav);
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
        if (pastille && cible !== actuel()) {
            for (const autre of onglets) autre.classList.toggle('onglet--vise', autre === cible);
            nav.classList.add('onglets--change');
            placer(cible);
        }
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
