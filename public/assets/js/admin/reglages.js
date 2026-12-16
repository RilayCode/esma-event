import './commun.js';
import { ouvrir } from './fenetres.js';

// « Changer mon mot de passe » depuis le menu du compte arrive ici avec #mot-de-passe : la fenêtre s'ouvre directement.
function selonAncre() {
    if (location.hash === '#mot-de-passe') ouvrir(document.getElementById('fenetre-mot-de-passe'));
}
selonAncre();
window.addEventListener('hashchange', selonAncre);
