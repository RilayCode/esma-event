// Petit bandeau quand la connexion se perd. Il disparaît au retour du réseau.
let bandeau = null;
let minuterie;

function montrer(texte, retour = false) {
    clearTimeout(minuterie);
    if (!bandeau) {
        bandeau = document.createElement('p');
        bandeau.className = 'reseau';
        bandeau.setAttribute('role', 'status');
        // « popover » le place au-dessus de la photo en grand, quand le navigateur sait le faire.
        if ('popover' in bandeau) bandeau.popover = 'manual';
        document.body.append(bandeau);
    }
    bandeau.classList.toggle('reseau--retour', retour);
    bandeau.textContent = texte;
    bandeau.hidden = false;
    if (bandeau.popover && !bandeau.matches(':popover-open')) bandeau.showPopover();
}

function cacher() {
    if (bandeau.popover) bandeau.hidePopover();
    bandeau.hidden = true;
}

const perdue = () => montrer('Pas de connexion. Les photos déjà affichées restent visibles.');
addEventListener('offline', perdue);
addEventListener('online', () => {
    if (!bandeau || bandeau.hidden) return;
    montrer('Connexion retrouvée.', true);
    minuterie = setTimeout(cacher, 2200);
});
if (navigator.onLine === false) perdue();
