// Le bouton montre que la demande part, et ne peut pas servir deux fois.
const formulaire = document.querySelector('.retrait form');
const bouton = formulaire.querySelector('button');
const texte = bouton.textContent;

const occuper = (oui) => {
    bouton.disabled = oui;
    bouton.toggleAttribute('aria-busy', oui);
    bouton.textContent = oui ? 'Envoi en cours…' : texte;
};
formulaire.addEventListener('submit', () => setTimeout(occuper, 0, true));
// Retour en arrière : la page réapparaît telle quelle, le bouton doit resservir.
addEventListener('pageshow', (e) => { if (e.persisted) occuper(false); });
