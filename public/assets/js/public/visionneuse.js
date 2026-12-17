import { creerExplorer } from './explorer.js';
import { issueDuGeste, poids } from './outils.js';
import { jouer, vibrer } from './retours.js';

const calme = matchMedia('(prefers-reduced-motion: reduce)');
const COURBE = 'cubic-bezier(.2, .8, .2, 1)';

/**
 * La photo en grand, à la Pinterest : la photo en haut (flèches, balayage, cadres sur les visages), ses actions dessous,
 * puis « Explorer davantage » au fil du défilement. Adresse partageable et bouton Retour du téléphone.
 * options.legende(photo) : écrit le titre de chaque photo à la place du « 3 / 48 » (accueil, liste qui grandit) ;
 * options.approche(i) : prévient quand on arrive près de la fin de la liste, pour charger la suite.
 */
export function creerVisionneuse(boite, photos, adressePhotos, quandTelechargee, options = {}) {
    const trouver = (nom) => boite.querySelector(`[data-${nom}]`);
    const [scene, pile, suivante] = ['scene', 'pile', 'suivante'].map(trouver);
    const prechargees = new Map();
    let rang = -1;
    let carte = null;
    let fermeture = null;
    let enRetour = false;

    const vignetteDe = (i) => document.querySelector(`[data-uuid="${photos[i].uuid}"]`);
    /** Le mouvement qui pose la grande photo exactement sur une vignette. */
    const jusqua = (cible) => {
        const ici = pile.getBoundingClientRect();
        const x = cible.left + cible.width / 2 - ici.left - ici.width / 2;
        const y = cible.top + cible.height / 2 - ici.top - ici.height / 2;
        return `translate(${x}px, ${y}px) scale(${cible.width / ici.width})`;
    };

    const precharger = (i) => {
        if (!photos[i] || prechargees.has(i)) return;
        const image = new Image();
        image.src = photos[i].ecran;
        prechargees.set(i, image);
    };

    const creerCarte = (photo, i) => {
        const noeud = document.createElement('div');
        noeud.className = 'pile__photo';
        noeud.style.setProperty('--fond', photo.fond);
        // La miniature, déjà là, se montre tout de suite, floutée (fluidite.css). La version nette la remplace dès qu'elle est prête.
        noeud.style.setProperty('--miniature', `url("${photo.miniature}")`);
        const image = new Image();
        image.alt = `Photo ${i + 1}`;
        image.draggable = false;
        const charger = () => {
            noeud.classList.remove('pile__photo--ratee');
            noeud.classList.add('pile__photo--attend');
            image.src = photo.ecran;
            image.decode().then(() => image.classList.add('prete'), () => {});
        };
        image.addEventListener('load', () => noeud.classList.remove('pile__photo--attend'));
        image.addEventListener('error', () => noeud.classList.replace('pile__photo--attend', 'pile__photo--ratee'));
        const reessayer = document.createElement('button');
        reessayer.type = 'button';
        reessayer.className = 'pile__reessayer';
        reessayer.textContent = 'Photo floue ? Réessayer';
        reessayer.addEventListener('click', charger);
        noeud.append(image, reessayer);
        charger();
        return noeud;
    };

    const afficher = (i, sens = 0, depart = 0) => {
        const photo = photos[i];
        const ancienne = carte;
        const avant = { l: pile.offsetWidth, h: pile.offsetHeight };
        rang = i;
        pile.style.setProperty('--r', photo.ratio);
        carte = creerCarte(photo, i);
        pile.append(carte);

        if (ancienne && sens && !calme.matches) {
            // L'ancienne photo garde sa taille et s'envole, la nouvelle se redresse depuis la pile.
            Object.assign(ancienne.style, {
                inset: 'auto', width: `${avant.l}px`, height: `${avant.h}px`, transform: '',
                left: `${(pile.offsetWidth - avant.l) / 2}px`, top: `${(pile.offsetHeight - avant.h) / 2}px`,
            });
            pile.append(ancienne);
            ancienne.animate(
                [{ transform: `translateX(${depart}px) rotate(${depart / 60}deg)` }, { transform: `translateX(${-sens * 110}%) rotate(${-sens * 9}deg)`, opacity: 0 }],
                { duration: 320, easing: COURBE, fill: 'forwards' },
            ).finished.finally(() => ancienne.remove());
            carte.animate([{ transform: `rotate(${sens * 4}deg) scale(.95)` }, { transform: 'none' }], { duration: 320, easing: COURBE });
        } else ancienne?.remove();

        trouver('rang').textContent = options.legende ? options.legende(photo) : `${i + 1} / ${photos.length}`;
        options.approche?.(i);
        trouver('original').href = `${adressePhotos}${photo.uuid}/original`;
        trouver('original-poids').textContent = poids(photo.poids);
        trouver('retrait').href = `${adressePhotos}${photo.uuid}/retrait`;
        suivante.style.backgroundImage = photos[i + 1] ? `url("${photos[i + 1].miniature}")` : '';
        for (const fleche of boite.querySelectorAll('[data-aller]')) fleche.disabled = !photos[i + Number(fleche.dataset.aller)];

        explorer.charger(photo);
        precharger(i + 1);
        precharger(i - 1);
    };

    const aller = (pas, depart = 0) => {
        if (pas === 0 || fermeture || !photos[rang + pas]) return false;
        afficher(rang + pas, Math.sign(pas), depart);
        history.replaceState(history.state, '', `#photo-${photos[rang].uuid}`);
        return true;
    };

    /** Les visages repérés sur la photo : des cadres qu'on touche pour voir les autres photos de la personne. */
    const dessinerVisages = (uuid, visages, choisi) => {
        if (!carte || photos[rang]?.uuid !== uuid) return;
        carte.querySelector('.cadres')?.remove();
        if (!visages.length) return;
        const cadres = document.createElement('div');
        cadres.className = 'cadres';
        visages.slice(0, 12).forEach((visage, n) => {
            const bouton = document.createElement('button');
            bouton.type = 'button';
            bouton.className = 'cadre-visage';
            bouton.setAttribute('aria-pressed', String(visage.id === choisi));
            bouton.setAttribute('aria-label', visage.id === choisi ? 'Les photos de cette personne sont dessous' : 'Voir les photos de cette personne');
            Object.assign(bouton.style, { left: `${visage.x * 100}%`, top: `${visage.y * 100}%`, width: `${visage.l * 100}%`, height: `${visage.h * 100}%`, animationDelay: `${300 + n * 70}ms` });
            bouton.addEventListener('pointerdown', (e) => e.stopPropagation());
            bouton.addEventListener('click', () => {
                if (visage.id !== choisi) explorer.charger(photos[rang], visage.id);
                vibrer(8);
                trouver('explorer').scrollIntoView({ behavior: calme.matches ? 'instant' : 'smooth', block: 'start' });
            });
            cadres.append(bouton);
        });
        // Le scan passe une fois sur la photo quand les visages arrivent, pas à chaque changement de personne.
        if (!carte.classList.contains('pile__photo--scannee')) {
            carte.classList.add('pile__photo--scannee');
            cadres.classList.add('cadres--scan');
        }
        carte.append(cadres);
    };

    /** Une tuile d'« Explorer davantage » : si la photo est dans cette liste, on reste dans la visionneuse. */
    const ouvrirTuile = (tuile) => {
        const j = photos.findIndex((photo) => photo.uuid === tuile.uuid);
        if (j < 0) return false;
        boite.scrollTo({ top: 0, behavior: calme.matches ? 'instant' : 'smooth' });
        if (j !== rang) {
            afficher(j);
            if (!calme.matches) carte.animate([{ opacity: 0, transform: 'scale(.96)' }, { opacity: 1, transform: 'none' }], { duration: 300, easing: COURBE });
            history.replaceState(history.state, '', `#photo-${photos[rang].uuid}`);
        }
        return true;
    };

    const explorer = creerExplorer(trouver('explorer'), boite, adressePhotos, { quandVisages: dessinerVisages, ouvrir: ouvrirTuile });

    const montrer = (i, vignette) => {
        const depart = vignette?.getBoundingClientRect();
        fermeture?.cancel();
        fermeture = null;
        enRetour = false;
        boite.classList.remove('visionneuse--part');
        if (!boite.open) {
            boite.showModal();
            boite.scrollTop = 0;
        }
        afficher(i);
        if (depart && !calme.matches) carte.animate([{ transform: jusqua(depart) }, { transform: 'none' }], { duration: 340, easing: COURBE });
    };

    const fermer = () => {
        if (!boite.open || fermeture) return;
        // On retrouve la grille à l'endroit de la dernière photo regardée, et la photo retourne dans sa vignette.
        const vignette = vignetteDe(rang);
        vignette?.scrollIntoView({ block: 'nearest', behavior: 'instant' });
        const finir = () => {
            fermeture = null;
            enRetour = false;
            boite.close();
            boite.classList.remove('visionneuse--part');
            carte?.remove();
            carte = null;
            explorer.arreter();
        };
        // Descendu dans « Explorer davantage », la photo n'est plus à l'écran : on ferme simplement.
        if (calme.matches || !vignette || !carte || boite.scrollTop > 80) return finir();
        boite.classList.add('visionneuse--part');
        fermeture = carte.animate(
            [{ transform: carte.style.transform || 'none' }, { transform: jusqua(vignette.getBoundingClientRect()) }],
            { duration: 280, easing: COURBE, fill: 'forwards' },
        );
        fermeture.finished.then(finir, () => {});
    };

    // Fermer revient en arrière dans l'historique ; arrivé par un lien direct, on nettoie juste l'adresse.
    const quitter = () => {
        // Deux appuis rapides ne doivent pas reculer de deux pages.
        if (enRetour || fermeture) return;
        if (history.state?.visionneuse) {
            enRetour = true;
            history.back();
        }
        else {
            history.replaceState(null, '', location.pathname + location.search);
            fermer();
        }
    };

    const depuisAdresse = () => {
        const i = photos.findIndex((photo) => location.hash === `#photo-${photo.uuid}`);
        if (i >= 0) montrer(i);
        else fermer();
    };
    addEventListener('popstate', depuisAdresse);

    for (const bouton of boite.querySelectorAll('[data-fermer]')) bouton.addEventListener('click', quitter);
    for (const bouton of boite.querySelectorAll('[data-aller]')) bouton.addEventListener('click', () => aller(Number(bouton.dataset.aller)));
    boite.addEventListener('cancel', (e) => {
        e.preventDefault();
        quitter();
    });
    boite.addEventListener('keydown', (e) => {
        if (e.key === 'ArrowRight') aller(1);
        else if (e.key === 'ArrowLeft') aller(-1);
        else return;
        e.preventDefault();
    });

    const original = trouver('original');
    original.addEventListener('click', (e) => {
        if (original.hasAttribute('aria-busy')) return e.preventDefault();
        if (!navigator.onLine) {
            e.preventDefault();
            return dire('Pas de connexion. Réessaie dans un instant.');
        }
        quandTelechargee(photos[rang]);
        dire('La photo arrive dans tes téléchargements.');
        jouer('telecharge');
        vibrer([10, 60, 14]);
        original.setAttribute('aria-busy', 'true');
        setTimeout(() => original.removeAttribute('aria-busy'), 1800);
    });

    let minuterie;
    const dire = (texte) => {
        const mot = trouver('mot');
        mot.textContent = texte;
        mot.hidden = false;
        clearTimeout(minuterie);
        minuterie = setTimeout(() => { mot.hidden = true; }, 3500);
    };
    trouver('partager').addEventListener('click', async () => {
        try {
            if (navigator.share) await navigator.share({ title: document.title, url: location.href });
            else {
                await navigator.clipboard.writeText(location.href);
                dire('Lien copié.');
            }
        } catch (erreur) {
            if (erreur.name !== 'AbortError') dire('Copie l’adresse de cette page pour la partager.');
        }
    });

    // Balayage : la photo suit le doigt, puis part ou revient.
    let geste = null;
    scene.addEventListener('pointerdown', (e) => {
        const zoomee = (visualViewport?.scale ?? 1) > 1.05;
        geste = e.pointerType === 'mouse' || !e.isPrimary || zoomee ? null : { id: e.pointerId, x: e.clientX, y: e.clientY, dx: 0, dy: 0, axe: null, t: e.timeStamp };
    });
    scene.addEventListener('pointermove', (e) => {
        if (geste?.id !== e.pointerId || !carte || fermeture) return;
        geste.dx = e.clientX - geste.x;
        geste.dy = e.clientY - geste.y;
        if (!geste.axe && Math.hypot(geste.dx, geste.dy) < 8) return;
        geste.axe ??= Math.abs(geste.dy) > Math.abs(geste.dx) ? 'y' : 'x';
        if (geste.axe === 'y') {
            // Vers le bas, la photo suit et rapetisse. Vers le haut, elle résiste.
            carte.style.transform = `translateY(${geste.dy * (geste.dy > 0 ? 1 : .2)}px) scale(${1 - Math.min(Math.max(0, geste.dy), 400) / 1600})`;
            return;
        }
        const auBout = !photos[rang - Math.sign(geste.dx)];
        carte.style.transform = `translateX(${geste.dx * (auBout ? .25 : 1)}px) rotate(${geste.dx / 60}deg)`;
    });
    const lacher = (e) => {
        if (geste?.id !== e.pointerId) return;
        const { axe, dx, dy, t } = geste;
        geste = null;
        if (!carte || fermeture) return;
        const issue = e.type === 'pointerup' ? issueDuGeste(axe, dx, dy, e.timeStamp - t) : null;
        if (issue === 'fermer') return quitter();
        if (issue && aller(issue === 'suivante' ? 1 : -1, dx)) return;
        const position = carte.style.transform;
        carte.style.transform = '';
        if (position) carte.animate([{ transform: position }, { transform: 'none' }], { duration: 260, easing: COURBE });
    };
    scene.addEventListener('pointerup', lacher);
    scene.addEventListener('pointercancel', lacher);

    if (location.hash) depuisAdresse();

    return {
        depuisAdresse() {
            if (location.hash.startsWith('#photo-')) depuisAdresse();
        },
        ouvrir(i, vignette) {
            history.pushState({ visionneuse: true }, '', `#photo-${photos[i].uuid}`);
            montrer(i, vignette);
        },
    };
}
