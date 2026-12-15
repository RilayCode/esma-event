import { ecrire, lire } from './memoire.js';
import { poids } from './outils.js';

const page = document.querySelector('.liste-page');
const trouver = (nom) => page.querySelector(`[data-${nom}]`);
const creer = (balise, proprietes = {}, ...enfants) => {
    const noeud = Object.assign(document.createElement(balise), proprietes);
    noeud.append(...enfants);
    return noeud;
};
const jour = new Intl.DateTimeFormat('fr', { day: 'numeric', month: 'long' });

function retirer(cle) {
    ecrire(lire().filter((element) => element.cle !== cle));
    dessiner();
}

function carteImage(photo) {
    const image = creer('img', { src: photo.miniature, alt: `Photo de ${photo.titre}`, loading: 'lazy' });
    // La photo a été retirée du site depuis : elle quitte aussi cette liste.
    image.addEventListener('error', () => { if (navigator.onLine) retirer(photo.cle); }, { once: true });
    const reprendre = creer('a', { className: 'souvenirs__reprendre', href: `${page.dataset.photos}${photo.cle}/original`, download: '', textContent: '↓' });
    reprendre.setAttribute('aria-label', `Télécharger encore, ${poids(photo.poids)}`);
    return creer('li', {}, creer('a', { href: `${photo.page}#photo-${photo.cle}` }, image), reprendre);
}

const ligneArchive = (archive) => creer('li', {}, creer('a', { href: archive.page },
    creer('span', {},
        creer('strong', { textContent: archive.titre }),
        creer('small', { textContent: `Archive de ${archive.nombre} photo${archive.nombre > 1 ? 's' : ''} · ${poids(archive.poids)} · ${jour.format(archive.le)}` }))));

function dessiner() {
    const liste = lire();
    trouver('vide').hidden = liste.length > 0;
    trouver('contenu').hidden = liste.length === 0;
    trouver('images').replaceChildren(...liste.filter((e) => !e.archive).map(carteImage));
    trouver('archives').replaceChildren(...liste.filter((e) => e.archive).map(ligneArchive));
}

trouver('effacer').addEventListener('click', () => {
    if (!confirm('Effacer cette liste ? Les photos déjà enregistrées dans ton appareil restent.')) return;
    ecrire([]);
    dessiner();
});
addEventListener('pageshow', dessiner);
