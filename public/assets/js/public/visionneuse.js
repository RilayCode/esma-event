import { poids } from './outils.js';

const calme = matchMedia('(prefers-reduced-motion: reduce)');
const COURBE = 'cubic-bezier(.2, .8, .2, 1)';

/** La photo en grand : flèches, balayage, vignettes, adresse partageable et bouton Retour du téléphone. */
export function creerVisionneuse(boite, photos, adressePhotos, quandTelechargee) {
    const trouver = (nom) => boite.querySelector(`[data-${nom}]`);
    const [scene, pile, bande, suivante] = ['scene', 'pile', 'bande', 'suivante'].map(trouver);
    const prechargees = new Map();
    let rang = -1;
    let carte = null;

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
        // La miniature, déjà là, se montre tout de suite. La version nette la remplace dès qu'elle est prête.
        noeud.style.backgroundImage = `url("${photo.miniature}")`;
        const image = new Image();
        image.alt = `Photo ${i + 1}`;
        image.draggable = false;
        image.src = photo.ecran;
        image.decode().then(() => image.classList.add('prete'), () => {});
        noeud.append(image);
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

        trouver('rang').textContent = `${i + 1} / ${photos.length}`;
        trouver('original').href = `${adressePhotos}${photo.uuid}/original`;
        trouver('original-poids').textContent = poids(photo.poids);
        trouver('retrait').href = `${adressePhotos}${photo.uuid}/retrait`;
        suivante.style.backgroundImage = photos[i + 1] ? `url("${photos[i + 1].miniature}")` : '';
        for (const fleche of boite.querySelectorAll('[data-aller]')) fleche.disabled = !photos[i + Number(fleche.dataset.aller)];

        bande.querySelector('[aria-current]')?.removeAttribute('aria-current');
        const vignette = bande.children[i];
        vignette.setAttribute('aria-current', 'true');
        bande.scrollTo({ left: vignette.offsetLeft - bande.offsetLeft - (bande.clientWidth - vignette.offsetWidth) / 2, behavior: sens ? 'smooth' : 'instant' });
        precharger(i + 1);
        precharger(i - 1);
    };

    const aller = (pas, depart = 0) => {
        if (pas === 0 || !photos[rang + pas]) return false;
        afficher(rang + pas, Math.sign(pas), depart);
        history.replaceState(history.state, '', `#photo-${photos[rang].uuid}`);
        return true;
    };

    const remplirBande = () => {
        bande.append(...photos.map((photo, i) => {
            const bouton = document.createElement('button');
            bouton.type = 'button';
            bouton.style.setProperty('--fond', photo.fond);
            bouton.setAttribute('aria-label', `Photo ${i + 1}`);
            const image = new Image();
            image.loading = 'lazy';
            image.decoding = 'async';
            image.alt = '';
            image.src = photo.miniature;
            bouton.append(image);
            bouton.addEventListener('click', () => aller(i - rang));
            return bouton;
        }));
    };

    const montrer = (i) => {
        if (!bande.children.length) remplirBande();
        if (!boite.open) boite.showModal();
        afficher(i);
    };

    const fermer = () => {
        if (!boite.open) return;
        boite.close();
        carte?.remove();
        carte = null;
        // On retrouve la grille à l'endroit de la dernière photo regardée.
        document.querySelector(`[data-uuid="${photos[rang].uuid}"]`)?.scrollIntoView({ block: 'nearest', behavior: 'instant' });
    };

    // Fermer revient en arrière dans l'historique ; arrivé par un lien direct, on nettoie juste l'adresse.
    const quitter = () => {
        if (history.state?.visionneuse) history.back();
        else {
            history.replaceState(null, '', location.pathname);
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

    trouver('original').addEventListener('click', () => quandTelechargee(photos[rang]));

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
        geste = e.pointerType === 'mouse' || !e.isPrimary || zoomee ? null : { id: e.pointerId, x: e.clientX, dx: 0, t: e.timeStamp };
    });
    scene.addEventListener('pointermove', (e) => {
        if (geste?.id !== e.pointerId) return;
        geste.dx = e.clientX - geste.x;
        const auBout = !photos[rang - Math.sign(geste.dx)];
        carte.style.transform = `translateX(${geste.dx * (auBout ? .25 : 1)}px) rotate(${geste.dx / 60}deg)`;
    });
    const lacher = (e) => {
        if (geste?.id !== e.pointerId) return;
        const { dx, t } = geste;
        geste = null;
        const vif = Math.abs(dx) / Math.max(1, e.timeStamp - t) > .5;
        if (e.type === 'pointerup' && (Math.abs(dx) > 70 || (vif && Math.abs(dx) > 24)) && aller(-Math.sign(dx), dx)) return;
        const position = carte.style.transform;
        carte.style.transform = '';
        if (position) carte.animate([{ transform: position }, { transform: 'none' }], { duration: 260, easing: COURBE });
    };
    scene.addEventListener('pointerup', lacher);
    scene.addEventListener('pointercancel', lacher);

    if (location.hash) depuisAdresse();

    return {
        ouvrir(i) {
            history.pushState({ visionneuse: true }, '', `#photo-${photos[i].uuid}`);
            montrer(i);
        },
    };
}
