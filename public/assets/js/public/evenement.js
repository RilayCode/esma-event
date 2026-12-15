import { noter, noterPlusieurs } from './memoire.js';
import { disposerColonnes, poids } from './outils.js';
import { creerVisionneuse } from './visionneuse.js';
import { jouer, vibrer } from './retours.js';

const page = document.querySelector('.evenement');
const grille = page.querySelector('[data-grille]');
const calme = matchMedia('(prefers-reduced-motion: reduce)');
let minuterie;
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

    suivreLesImages(vignettes);
    disposer(photos.map((p) => p.ratio), vignettes);
    const choix = selection(vignettes, photos);
    const visionneuse = creerVisionneuse(page.querySelector('.visionneuse'), photos, page.dataset.photos, (photo) =>
        noter({ cle: photo.uuid, titre: page.dataset.titre, page: page.dataset.page, miniature: photo.miniature, poids: photo.poids }));
    for (const formulaire of page.querySelectorAll('form.tout, .tout form')) {
        formulaire.addEventListener('submit', (e) => {
            if (!partir(e)) return;
            const maximum = Number(page.dataset.maximum);
            const lot = Number(e.submitter?.value || formulaire.elements.lot?.value || 1);
            noterArchive(photos.slice((lot - 1) * maximum, lot * maximum));
        });
    }

    const appui = appuiLong((li) => choix.basculer(vignettes.indexOf(li)));
    grille.addEventListener('click', (e) => {
        const li = e.target.closest('.vignette');
        if (!li || e.target.closest('.reessayer') || e.ctrlKey || e.metaKey) return;
        e.preventDefault();
        if (appui.vientDeServir()) return;
        const rang = vignettes.indexOf(li);
        if (choix.actif || e.target.closest('.coche')) choix.basculer(rang, e.shiftKey);
        else visionneuse.ouvrir(rang, li);
    });
}

/** Les photos de l'archive s'ajoutent une à une à « Mes photos », dans cet appareil seulement. */
function noterArchive(photos) {
    noterPlusieurs(photos.map((photo) => ({ cle: photo.uuid, titre: page.dataset.titre, page: page.dataset.page, miniature: photo.miniature, poids: photo.poids })));
}

/** Reflet animé tant que la photo n'est pas là ; bouton « Réessayer » si elle n'arrive pas. */
function suivreLesImages(vignettes) {
    const charger = (li) => {
        const image = li.querySelector('img');
        li.classList.remove('vignette--ratee');
        li.classList.add('vignette--attend');
        image.src = image.getAttribute('src');
    };
    for (const li of vignettes) {
        const image = li.querySelector('img');
        image.addEventListener('load', () => li.classList.remove('vignette--attend', 'vignette--ratee'));
        image.addEventListener('error', () => {
            li.classList.remove('vignette--attend');
            li.classList.add('vignette--ratee');
            if (li.querySelector('.reessayer')) return;
            const bouton = document.createElement('button');
            bouton.type = 'button';
            bouton.className = 'reessayer';
            bouton.textContent = 'Réessayer';
            bouton.addEventListener('click', () => charger(li));
            li.append(bouton);
        });
        if (image.complete && image.naturalWidth) continue;
        // Déjà en échec avant ce script : on relance, pour que l'erreur soit vue cette fois.
        if (image.complete) charger(li);
        else li.classList.add('vignette--attend');
    }
    addEventListener('online', () => { for (const li of grille.querySelectorAll('.vignette--ratee')) charger(li); });
}

/** Sur un écran tactile, garder le doigt sur une photo commence la sélection. */
function appuiLong(agir) {
    let attente = null;
    let servi = false;
    let tactile = false;
    let depart = { x: 0, y: 0 };
    const annuler = () => clearTimeout(attente);
    grille.addEventListener('pointerdown', (e) => {
        annuler();
        servi = false;
        tactile = e.pointerType === 'touch';
        const li = e.target.closest('.vignette');
        if (!tactile || !e.isPrimary || !li || e.target.closest('.coche, .reessayer')) return;
        depart = { x: e.clientX, y: e.clientY };
        attente = setTimeout(() => {
            servi = true;
            vibrer(12);
            agir(li);
        }, 420);
    });
    grille.addEventListener('pointermove', (e) => { if (Math.hypot(e.clientX - depart.x, e.clientY - depart.y) > 10) annuler(); });
    for (const fin of ['pointerup', 'pointercancel']) grille.addEventListener(fin, annuler);
    grille.addEventListener('contextmenu', (e) => { if (tactile) e.preventDefault(); });
    return {
        /** Vrai une seule fois : le clic qui suit l'appui long ne doit rien faire de plus. */
        vientDeServir() {
            const oui = servi;
            servi = false;
            return oui;
        },
    };
}

/** Archive demandée : le bouton répond tout de suite et ne peut pas servir deux fois. Faux si l'envoi est arrêté. */
function partir(e) {
    if (!navigator.onLine) {
        e.preventDefault();
        annoncer('Pas de connexion. Réessaie dans un instant.');
        return false;
    }
    const bouton = e.submitter ?? e.target.querySelector('button:not([type=button])');
    const menu = e.target.closest('details');
    const contenu = [...bouton.childNodes];
    // Après l'envoi seulement : un bouton désactivé trop tôt n'enverrait pas son numéro d'archive.
    setTimeout(() => {
        bouton.style.minWidth = `${bouton.offsetWidth}px`;
        bouton.disabled = true;
        bouton.setAttribute('aria-busy', 'true');
        bouton.replaceChildren('Préparation…');
        if (menu) menu.open = false;
        setTimeout(() => {
            bouton.removeAttribute('aria-busy');
            bouton.classList.add('bouton--parti');
            bouton.replaceChildren('C’est parti ✓');
            jouer('telecharge');
            vibrer([10, 60, 14]);
        }, 2500);
        setTimeout(() => {
            bouton.disabled = false;
            bouton.classList.remove('bouton--parti');
            bouton.style.minWidth = '';
            bouton.replaceChildren(...contenu);
        }, 4500);
    });
    annoncer('Ton archive arrive dans tes téléchargements.');
    return true;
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
    let compte = 0;
    let sortie = null;

    /** La barre entre en glissant (CSS) et sort de même. */
    const montrerBarre = (oui) => {
        sortie?.cancel();
        sortie = null;
        if (oui || barre.hidden || calme.matches) {
            barre.hidden = !oui;
            return;
        }
        sortie = barre.animate([{}, { opacity: 0, transform: 'translateY(16px)' }], { duration: 200, easing: 'ease-in' });
        sortie.finished.then(() => { barre.hidden = true; }, () => {});
    };

    const dessiner = () => {
        const n = choisies.size;
        const s = n > 1 ? 's' : '';
        const total = [...choisies].reduce((somme, i) => somme + photos[i].poids, 0);
        if (n !== compte) montrerBarre(n > 0);
        // Barre qui s'en va : elle garde son dernier texte au lieu d'afficher zéro.
        if (n > 0) {
            barre.querySelector('[data-nombre]').textContent = `${n} photo${s}`;
            barre.querySelector('[data-suite]').textContent = ` sélectionnée${s}`;
            barre.querySelector('[data-poids]').textContent = `${poids(total)} · ${maximum} max`;
            if (n !== compte && !calme.matches) barre.querySelector('strong').animate([{ transform: 'scale(1.12)' }, { transform: 'none' }], { duration: 260, easing: 'cubic-bezier(.2, .8, .2, 1)' });
        }
        compte = n;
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
    barre.addEventListener('submit', (e) => {
        if (partir(e)) noterArchive([...choisies].map((i) => photos[i]));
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
            jouer(oui ? 'choisir' : 'retirer');
            vibrer(oui ? 8 : 5);
            dessiner();
        },
    };
}

function annoncer(texte) {
    const boite = page.querySelector('.annonce');
    boite.textContent = texte;
    boite.hidden = false;
    clearTimeout(minuterie);
    minuterie = setTimeout(() => { boite.hidden = true; }, 4500);
}
