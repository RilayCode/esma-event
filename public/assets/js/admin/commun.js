import { confirmer } from './fenetres.js';

export { confirmer };
export const csrf = document.querySelector('meta[name=csrf]')?.content ?? '';

export const donnees = (id) => JSON.parse(document.getElementById(id).textContent);

export class ErreurApi extends Error {
    constructor(message, statut) {
        super(message);
        this.statut = statut;
    }
    /** Inutile de réessayer : le serveur a bien reçu la demande et l'a refusée. */
    get definitive() {
        return this.statut >= 400 && this.statut < 500;
    }
    get sessionPerdue() {
        return this.statut === 401 || this.statut === 419;
    }
}

export async function appeler(url, { corps, methode = corps === undefined ? 'GET' : 'POST' } = {}) {
    const options = { method: methode, headers: { 'X-CSRF': csrf } };
    if (corps instanceof FormData || corps instanceof URLSearchParams) options.body = corps;
    else if (corps !== undefined) {
        options.body = JSON.stringify(corps);
        options.headers['Content-Type'] = 'application/json';
    }
    let reponse;
    try {
        reponse = await fetch(url, options);
    } catch {
        throw new ErreurApi('La connexion est coupée.', 0);
    }
    const json = await reponse.json().catch(() => ({}));
    if (!reponse.ok) throw new ErreurApi(json.erreur ?? 'Le serveur a rencontré un problème.', reponse.status);
    return json;
}

let minuterie;
export function annoncer(texte, probleme = false) {
    const boite = document.querySelector('.annonce');
    boite.textContent = texte;
    boite.classList.toggle('annonce--probleme', probleme);
    boite.hidden = false;
    clearTimeout(minuterie);
    minuterie = setTimeout(() => { boite.hidden = true; }, 5000);
}

/** Crée un élément : el('li.fichier', { title: 'x' }, enfant, 'texte'). */
export function el(motif, attributs = {}, ...enfants) {
    const [balise, ...classes] = motif.split('.');
    const noeud = document.createElement(balise);
    noeud.className = classes.join(' ');
    for (const [cle, valeur] of Object.entries(attributs)) {
        if (cle.startsWith('on')) noeud.addEventListener(cle.slice(2), valeur);
        else if (valeur !== null && valeur !== false) noeud.setAttribute(cle, valeur === true ? '' : valeur);
    }
    noeud.append(...enfants.filter((enfant) => enfant !== null));
    return noeud;
}

// Les menus déroulants se ferment d'un clic ailleurs ou avec Échap.
document.addEventListener('click', (e) => {
    for (const menu of document.querySelectorAll('details.compte[open]')) if (!menu.contains(e.target)) menu.open = false;
});
document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') for (const menu of document.querySelectorAll('details.compte[open]')) menu.open = false;
});
// Une action réussie s'annonce en bas de l'écran et s'efface seule ; un problème reste affiché en haut.
const reussite = document.querySelector('.alerte--ok[role=status]');
if (reussite) {
    annoncer(reussite.textContent.trim());
    reussite.remove();
}
