// D'une page à l'autre, le dossier touché devient l'en-tête de l'événement, puis revient à sa place.
// Les navigateurs sans « View Transitions » n'appellent jamais ces fonctions : ils changent de page normalement.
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
    if (e.viewTransition) nommerLeDossier(e.viewTransition, e.activation?.entry?.url);
});
addEventListener('pagereveal', (e) => {
    if (!e.viewTransition) return;
    const revient = nommerLeDossier(e.viewTransition, globalThis.navigation?.activation?.from?.url);
    // Le dossier arrive déjà en mouvement : pas de deuxième animation par-dessus.
    if (revient || document.querySelector('.evenement__heros')) document.documentElement.classList.add('arrive-en-fondu');
});
