import { noter } from './memoire.js';
import { disposerColonnes, poids } from './outils.js';
import { creerVisionneuse } from './visionneuse.js';

const page = document.querySelector('.evenement');
const grille = page.querySelector('[data-grille]');
if (grille) demarrer();

function demarrer() {
    const vignettes = [...grille.children];
    const photos = vignettes.map((li) => ({
        uuid: li.dataset.uuid,
        poids: Number(li.dataset.poids),
        ratio: Number(li.style.getPropertyValue('--r')),
        fond: li.style.getPropertyValue('--fond'),
        miniature: li.querySelector('img').getAttribute('src'),
        ecran: li.querySelector('a').getAttribute('href'),
    }));

    attendreLesImages(vignettes);
    disposer(photos.map((p) => p.ratio), vignettes);
    const choix = selection(vignettes, photos);
    const visionneuse = creerVisionneuse(page.querySelector('.visionneuse'), photos, page.dataset.photos, (photo) =>
        noter({ cle: photo.uuid, titre: page.dataset.titre, page: page.dataset.page, miniature: photo.miniature, poids: photo.poids }));
    for (const formulaire of page.querySelectorAll('form.tout, .tout form')) {
        formulaire.addEventListener('submit', (e) => {
            const maximum = Number(page.dataset.maximum);
            const lot = Number(e.submitter?.value || formulaire.elements.lot?.value || 1);
            noterArchive(photos.slice((lot - 1) * maximum, lot * maximum));
            annoncer('Le téléchargement de ton archive commence.');
        });
    }

    grille.addEventListener('click', (e) => {
        const li = e.target.closest('.vignette');
        if (!li || e.ctrlKey || e.metaKey) return;
        e.preventDefault();
        const rang = vignettes.indexOf(li);
        if (choix.actif || e.target.closest('.coche')) choix.basculer(rang, e.shiftKey);
        else visionneuse.ouvrir(rang);
    });
}

/** L'archive s'ajoute à « Mes photos », dans cet appareil seulement. */
function noterArchive(photos) {
    const nombre = photos.length;
    noter({ cle: `${page.dataset.page}-${nombre}-${photos[0]?.uuid}`, archive: true, titre: page.dataset.titre, page: page.dataset.page, nombre, poids: photos.reduce((somme, p) => somme + p.poids, 0) });
}

/** Reflet animé sur les photos qui ne sont pas encore arrivées. */
function attendreLesImages(vignettes) {
    for (const li of vignettes) {
        const image = li.querySelector('img');
        if (image.complete && image.naturalWidth) continue;
        li.classList.add('vignette--attend');
        const fin = () => li.classList.remove('vignette--attend');
        image.addEventListener('load', fin, { once: true });
        image.addEventListener('error', fin, { once: true });
    }
}

/** Sur téléphone, trois colonnes décalées. Ailleurs, le CSS seul fait les rangées. */
function disposer(ratios, vignettes) {
    const petit = matchMedia('(max-width: 720px)');
    let derniere = 0;
    const placer = () => {
        const largeur = petit.matches ? grille.clientWidth : 0;
        if (largeur === derniere) return;
        derniere = largeur;
        grille.classList.toggle('grille--colonnes', petit.matches);
        const { places, hauteur } = petit.matches ? disposerColonnes(ratios, largeur, 3, 8) : { places: [], hauteur: 0 };
        grille.style.height = petit.matches ? `${hauteur}px` : '';
        vignettes.forEach((li, i) => {
            const p = places[i];
            Object.assign(li.style, p ? { left: `${p.x}px`, top: `${p.y}px`, width: `${p.l}px`, height: `${p.h}px` } : { left: '', top: '', width: '', height: '' });
        });
    };
    new ResizeObserver(placer).observe(grille);
    placer();
}

function selection(vignettes, photos) {
    const maximum = Number(page.dataset.maximum);
    const barre = page.querySelector('[data-selection]');
    const compteur = page.querySelector('[data-compteur]');
    const bouton = page.querySelector('[data-selectionner]');
    const choisies = new Set();
    let actif = false;
    let dernier = null;

    const dessiner = () => {
        const n = choisies.size;
        const s = n > 1 ? 's' : '';
        const total = [...choisies].reduce((somme, i) => somme + photos[i].poids, 0);
        barre.hidden = n === 0;
        barre.querySelector('[data-nombre]').textContent = `${n} photo${s}`;
        barre.querySelector('[data-suite]').textContent = ` sélectionnée${s}`;
        barre.querySelector('[data-poids]').textContent = `${poids(total)} · ${maximum} max`;
        barre.elements.photos.value = [...choisies].sort((a, b) => a - b).map((i) => photos[i].uuid).join(',');
        compteur.hidden = !actif;
        compteur.textContent = n === 0 ? 'Choisis tes photos' : `${n} sélectionnée${s}`;
        bouton.textContent = actif ? 'Annuler' : 'Sélectionner';
    };

    const marquer = (i, oui) => {
        if (oui) choisies.add(i);
        else choisies.delete(i);
        vignettes[i].classList.toggle('vignette--choisie', oui);
        vignettes[i].querySelector('.coche').setAttribute('aria-checked', oui);
    };

    const activer = (oui) => {
        if (oui === actif) return;
        // L'en-tête change de hauteur : on garde la photo touchée sous le doigt.
        const avant = grille.getBoundingClientRect().top;
        actif = oui;
        page.classList.toggle('evenement--choix', oui);
        if (!oui) {
            for (const i of [...choisies]) marquer(i, false);
            dernier = null;
        }
        dessiner();
        const ecart = grille.getBoundingClientRect().top - avant;
        if (avant < 0 && ecart) scrollBy({ top: ecart, behavior: 'instant' });
    };

    bouton.addEventListener('click', () => activer(!actif));
    page.querySelector('[data-annuler]').addEventListener('click', () => activer(false));
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && !page.querySelector('.visionneuse').open) activer(false); });
    barre.addEventListener('submit', () => {
        noterArchive([...choisies].map((i) => photos[i]));
        annoncer('Le téléchargement de ton archive commence.');
    });

    return {
        get actif() { return actif; },
        /** Avec Maj, toutes les photos depuis la dernière touchée suivent. */
        basculer(rang, enSerie) {
            activer(true);
            const oui = !choisies.has(rang);
            const [de, a] = enSerie && dernier !== null ? [Math.min(dernier, rang), Math.max(dernier, rang)] : [rang, rang];
            for (let i = de; i <= a; i++) {
                if (oui && !choisies.has(i) && choisies.size >= maximum) {
                    annoncer(`${maximum} photos au plus par archive. Télécharge celles-ci, puis continue.`);
                    break;
                }
                marquer(i, oui);
            }
            dernier = rang;
            dessiner();
        },
    };
}

let minuterie;
function annoncer(texte) {
    const boite = page.querySelector('.annonce');
    boite.textContent = texte;
    boite.hidden = false;
    clearTimeout(minuterie);
    minuterie = setTimeout(() => { boite.hidden = true; }, 4500);
}
