import { annoncer, appeler, confirmer, donnees, el } from './commun.js';
import { fermer, ouvrir } from './fenetres.js';

const { api, apiPhotos, connexion, etat: initial } = donnees('etat-initial');
const RAPIDE = 1500;
const LENT = 15000;
const $ = (nom) => document.querySelector(`[data-${nom}]`);
const grille = $('grille');
const cartes = new Map(); // id de photo → carte affichée
let etat = initial;
let minuterie;

// ——— Affichage ———

function afficher() {
    const { compteurs: n, photos } = etat;
    for (const [cle, valeur] of Object.entries(n)) document.querySelector(`[data-compteur=${cle}]`).textContent = valeur;
    const total = photos.length;
    $('piste').style.width = `${total === 0 ? 0 : (100 * (n.traitee + n.masquee)) / total}%`;
    $('note-attente').textContent = n.en_attente > 0 ? 'traitement en cours' : 'rien n’attend';
    $('note-erreur').textContent = n.erreur > 0 ? '' : 'aucune, tout va bien';
    $('note-masquee').textContent = n.masquee > 0 ? 'invisibles pour les étudiants' : 'aucune pour l’instant';
    $('relancer').hidden = n.erreur === 0;
    $('relancer').textContent = n.erreur > 1 ? `Relancer les ${n.erreur}` : 'Relancer';
    $('travailleur-arrete').hidden = !etat.travailleur_arrete;
    $('vide').hidden = total > 0;

    const publie = etat.statut === 'publie';
    const pastille = $('statut-evenement');
    pastille.textContent = publie ? 'Publié' : 'Brouillon';
    pastille.className = `statut statut--${etat.statut}`;
    $('voir-page').hidden = !publie;
    const bouton = $('publier');
    bouton.firstElementChild.textContent = publie ? 'Repasser en brouillon' : 'Publier';
    bouton.classList.toggle('bouton--creme', publie);
    bouton.disabled = !publie && n.traitee === 0;
    bouton.title = bouton.disabled ? 'Attends au moins une photo traitée.' : '';

    const presents = new Set(photos.map((p) => p.id));
    for (const [id, carte] of cartes) if (!presents.has(id)) { carte.li.remove(); cartes.delete(id); }
    photos.forEach((photo, i) => {
        if (!cartes.has(photo.id)) cartes.set(photo.id, creerCarte(photo));
        const carte = cartes.get(photo.id);
        actualiser(carte, photo);
        if (grille.children[i] !== carte.li) grille.insertBefore(carte.li, grille.children[i] ?? null);
    });
}

function creerCarte(photo) {
    const image = el('img', { alt: `Photo ${photo.numero}`, loading: 'lazy', decoding: 'async' });
    image.addEventListener('error', () => { image.hidden = true; });
    const pourcent = el('b');
    const etiquette = el('span.etiquette');
    const menu = el('div.photo__menu');
    const bouton = el('button.photo__bouton', { 'aria-label': `Actions sur la photo ${photo.numero}`, 'aria-expanded': 'false', onclick: () => basculer(carte) }, '⋯');
    const li = el('li.photo', { title: photo.nom }, image,
        el('span.photo__reflet', { 'aria-hidden': 'true' }),
        el('span.anneau', { 'aria-hidden': 'true' }, pourcent),
        el('span.photo__barre', { 'aria-hidden': 'true' }, el('i')),
        etiquette, bouton, menu);
    const carte = { li, image, pourcent, etiquette, menu, bouton, signature: '' };
    return carte;
}

function actualiser(carte, photo) {
    const { li, image, pourcent, etiquette, menu } = carte;
    const enCours = photo.statut === 'en_attente' && photo.etape === 'en_cours';
    li.style.setProperty('--p', photo.statut === 'en_attente' ? photo.progression : 100);
    pourcent.textContent = `${photo.progression} %`;

    const couverture = etat.couverture === photo.id;
    const signature = [photo.statut, enCours, couverture].join();
    if (signature === carte.signature) return;
    // La photo vient d'être prête : elle passe du flou au net.
    li.classList.toggle('photo--revelee', carte.signature.startsWith('en_attente') && photo.statut === 'traitee');
    carte.signature = signature;
    li.dataset.statut = photo.statut;
    if (photo.couleur) li.style.backgroundColor = photo.couleur;
    const source = photo.miniature_url ?? photo.apercu_url;
    if (image.getAttribute('src') !== source) { image.hidden = false; image.src = source; }
    etiquette.textContent = { en_attente: enCours ? 'Traitement' : 'En file', erreur: 'Erreur', masquee: 'Masquée', traitee: couverture ? 'Couverture' : '' }[photo.statut];
    etiquette.title = photo.erreur ?? '';
    menu.replaceChildren(...actions(photo, couverture).map(([nom, agir, rouge]) => el(rouge ? 'button.rouge' : 'button', { onclick: () => { fermerMenus(); agir(); } }, nom)));
}

// ——— Actions ———

function actions(photo, couverture) {
    const simple = (action) => () => agir(`${apiPhotos}/${photo.id}/${action}`);
    const supprimer = ['Supprimer', async () => {
        const oui = await confirmer({
            titre: `Supprimer la photo ${photo.numero} ?`,
            texte: `« ${photo.nom} » et son original seront effacés pour toujours. Pour seulement la cacher aux étudiants, choisis plutôt « Masquer ».`,
            bouton: 'Supprimer la photo',
            danger: true,
        });
        if (oui && await agir(`${apiPhotos}/${photo.id}/supprimer`)) annoncer(`Photo ${photo.numero} supprimée.`);
    }, true];
    switch (photo.statut) {
        case 'traitee': return [
            ...(couverture ? [] : [['Mettre en couverture', () => agir(`${api}/couverture`, { photo_id: photo.id })]]),
            ['Masquer', simple('masquer')], supprimer];
        case 'masquee': return [['Afficher', simple('afficher')], supprimer];
        case 'erreur': return [['Relancer', simple('relancer')], supprimer];
        default: return [supprimer];
    }
}

function basculer(carte) {
    const ouvrir = !carte.li.classList.contains('ouverte');
    fermerMenus();
    carte.li.classList.toggle('ouverte', ouvrir);
    carte.bouton.setAttribute('aria-expanded', ouvrir);
    if (ouvrir) carte.menu.querySelector('button')?.focus({ preventScroll: true });
}
function fermerMenus() {
    for (const { li, bouton } of cartes.values()) { li.classList.remove('ouverte'); bouton.setAttribute('aria-expanded', 'false'); }
}
document.addEventListener('click', (e) => { if (!e.target.closest('.photo__menu, .photo__bouton')) fermerMenus(); });
document.addEventListener('keydown', (e) => { if (e.key === 'Escape') fermerMenus(); });

async function agir(url, champs = {}) {
    try {
        etat = await appeler(url, { corps: new URLSearchParams(champs) });
        afficher();
        programmer();
        return true;
    } catch (erreur) {
        signaler(erreur);
        return false;
    }
}

$('relancer').addEventListener('click', () => agir(`${api}/relancer`));
$('publier').addEventListener('click', async () => {
    const publier = etat.statut !== 'publie';
    if (!publier && !await confirmer({
        titre: 'Repasser en brouillon ?',
        texte: 'Les étudiants ne verront plus cet événement. Ses photos restent en place : tu pourras le republier quand tu veux.',
        bouton: 'Repasser en brouillon',
    })) return;
    if (await agir(`${api}/statut`, { statut: publier ? 'publie' : 'brouillon' })) {
        annoncer(publier ? 'C’est en ligne. Les étudiants voient l’événement.' : 'L’événement est repassé en brouillon.');
    }
});

// ——— Suppression de l'événement ———

const fenetre = $('suppression');
const formulaire = fenetre.querySelector('form');
const champ = formulaire.elements.confirmation;
const supprimer = formulaire.querySelector('.bouton--supprimer');
function verifier() {
    const saisie = champ.value.trim().toLowerCase();
    supprimer.disabled = saisie !== 'supprimer';
    $('aide-suppression').textContent = 'supprimer'.startsWith(saisie) ? '' : 'Ce n’est pas le bon mot : tape « supprimer ».';
}

$('ouvrir-suppression').addEventListener('click', () => {
    const n = etat.photos.length;
    $('nb-supprimees').textContent = `${n} photo${n > 1 ? 's' : ''}`;
    formulaire.reset();
    verifier();
    ouvrir(fenetre);
});
$('fermer-suppression').addEventListener('click', () => fermer(fenetre));
champ.addEventListener('input', verifier);
formulaire.addEventListener('submit', () => {
    clearTimeout(minuterie);
    setTimeout(() => { supprimer.disabled = true; supprimer.textContent = 'Suppression…'; });
});
window.addEventListener('pageshow', (e) => { if (e.persisted) location.reload(); });

// ——— Mise à jour en direct ———

function programmer() {
    clearTimeout(minuterie);
    if (document.hidden) return;
    minuterie = setTimeout(actualiserEtat, etat.compteurs.en_attente > 0 ? RAPIDE : LENT);
}
async function actualiserEtat() {
    try {
        etat = await appeler(`${api}/etat`);
        afficher();
    } catch (erreur) {
        if (erreur.sessionPerdue) return signaler(erreur);
    }
    programmer();
}
function signaler(erreur) {
    annoncer(erreur.message, true);
    if (erreur.sessionPerdue) setTimeout(() => { location.href = connexion; }, 2500);
}
document.addEventListener('visibilitychange', () => (document.hidden ? clearTimeout(minuterie) : actualiserEtat()));

afficher();
programmer();
