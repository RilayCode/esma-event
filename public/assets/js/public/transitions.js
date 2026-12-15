// D'une page à l'autre, le dossier touché devient l'en-tête de l'événement, puis revient à sa place,
// et le contenu glisse dans le sens du menu (fluidite.css).
// Les navigateurs sans « View Transitions » n'appellent jamais ces fonctions : ils changent de page normalement.
import { sens } from './navigation-outils.js';
import './ouverture.js';

const cheminsDuMenu = () => [...document.querySelectorAll('.onglets a')].map((a) => a.pathname);

/** Les deux pages donnent le même sens à la transition : l'ancienne en partant, la nouvelle en arrivant. */
function orienter(transition, de, vers) {
    const type = de && vers ? sens(new URL(de, location.href).pathname, new URL(vers, location.href).pathname, cheminsDuMenu()) : null;
    if (type) transition.types?.add(type);
}
function nommerLeDossier(transition, adresse) {
    if (!adresse) return false;
    const chemin = new URL(adresse, location.href).pathname;
    const lien = [...document.querySelectorAll('.albums a')].find((a) => a.pathname === chemin);
    const dossier = lien?.querySelector('.album');
    if (!dossier) return false;
    dossier.style.viewTransitionName = 'dossier';
    const effacer = () => { dossier.style.viewTransitionName = ''; };
    transition.finished.then(effacer, effacer);
    return true;
}

addEventListener('pageswap', (e) => {
    if (!e.viewTransition) return;
    nommerLeDossier(e.viewTransition, e.activation?.entry?.url);
    orienter(e.viewTransition, location.href, e.activation?.entry?.url);
});
addEventListener('pagereveal', (e) => {
    if (!e.viewTransition) return;
    const depuis = globalThis.navigation?.activation?.from?.url;
    orienter(e.viewTransition, depuis, location.href);
    const revient = nommerLeDossier(e.viewTransition, depuis);
    // Le dossier arrive déjà en mouvement : pas de deuxième animation par-dessus.
    if (revient || document.querySelector('.evenement__heros')) document.documentElement.classList.add('arrive-en-fondu');
});
