import { noter } from './memoire.js';
import { colonnesAccueil, disposerColonnes, ratioAvecPied } from './outils.js';
import { creerVisionneuse } from './visionneuse.js';

// L'accueil façon Pinterest : une mosaïque de toutes les photos, chargée au fil du défilement (GET /fil),
// et une pastille par événement pour n'en garder qu'un, sur place. Toucher une photo l'ouvre en grand.
const page = document.querySelector('.accueil');
const mosaique = page?.querySelector('[data-epingles]');
if (mosaique) demarrer();

function demarrer() {
    const calme = matchMedia('(prefers-reduced-motion: reduce)');
    const PIED = 34;
    const [guetteur, fin, pastilles, dossier] = ['[data-guetteur]', '[data-fin]', '.pastilles', '[data-dossier-choisi]'].map((s) => page.querySelector(s));
    // Une seule liste, partagée avec la visionneuse : elle grandit page après page.
    const photos = [];
    let etat = { evenement: new URLSearchParams(location.search).get('evenement') ?? '', page: 0, suite: false, charge: false, arret: null };

    const placer = () => {
        const largeur = mosaique.clientWidth;
        if (!largeur) return;
        const nombre = colonnesAccueil(largeur);
        const ecart = largeur < 500 ? 10 : 18;
        const colonne = (largeur - ecart * (nombre - 1)) / nombre;
        const { places, hauteur } = disposerColonnes(photos.map((p) => ratioAvecPied(p.ratio, colonne, PIED)), largeur, nombre, ecart);
        mosaique.style.height = `${hauteur}px`;
        [...mosaique.children].forEach((li, i) => {
            const p = places[i];
            if (p) Object.assign(li.style, { left: `${p.x}px`, top: `${p.y}px`, width: `${p.l}px`, height: `${p.h}px` });
        });
    };
    new ResizeObserver(placer).observe(mosaique);

    const visionneuse = creerVisionneuse(page.querySelector('.visionneuse'), photos, page.dataset.photos,
        (photo) => noter({ cle: photo.uuid, titre: photo.titre, page: photo.page, miniature: photo.miniature, poids: photo.poids }),
        { legende: (photo) => photo.titre, approche: (i) => { if (i >= photos.length - 4) suivante(); } });

    const epingle = (photo, rang) => {
        const li = document.createElement('li');
        li.className = 'epingle';
        li.dataset.uuid = photo.uuid;
        li.style.setProperty('--fond', photo.fond);
        li.style.animationDelay = calme.matches ? '' : `${(rang % 10) * 35}ms`;
        const lien = document.createElement('a');
        lien.className = 'epingle__image';
        lien.href = photo.lien;
        lien.setAttribute('aria-label', `Photo · ${photo.titre}`);
        const image = new Image();
        image.alt = '';
        image.loading = rang < 6 ? 'eager' : 'lazy';
        image.decoding = 'async';
        image.src = photo.miniature;
        image.addEventListener('load', () => image.classList.add('prete'), { once: true });
        lien.append(image);

        const pied = document.createElement('div');
        pied.className = 'epingle__pied';
        const titre = document.createElement('span');
        titre.textContent = photo.titre;
        pied.append(titre, menu(photo));
        li.append(lien, pied);
        return li;
    };

    /** Le petit menu « … » sous chaque photo : le dossier de l'événement, l'original, partager. */
    const menu = (photo) => {
        const details = document.createElement('details');
        details.className = 'menu epingle__menu';
        const resume = document.createElement('summary');
        resume.setAttribute('aria-label', 'Plus d’options pour cette photo');
        resume.textContent = '…';
        const liste = document.createElement('div');
        liste.className = 'menu__liste';
        const dossierLien = Object.assign(document.createElement('a'), { href: photo.page, textContent: 'Ouvrir le dossier' });
        const original = Object.assign(document.createElement('a'), { href: `${page.dataset.photos}${photo.uuid}/original`, textContent: 'Télécharger l’original' });
        original.download = '';
        original.addEventListener('click', () => noter({ cle: photo.uuid, titre: photo.titre, page: photo.page, miniature: photo.miniature, poids: photo.poids }));
        const partager = Object.assign(document.createElement('button'), { type: 'button', textContent: 'Partager' });
        partager.addEventListener('click', async () => {
            details.open = false;
            const adresse = new URL(photo.lien, location.href).href;
            try {
                if (navigator.share) await navigator.share({ title: photo.titre, url: adresse });
                else await navigator.clipboard.writeText(adresse);
            } catch { /* partage annulé */ }
        });
        liste.append(dossierLien, original, partager);
        details.append(resume, liste);
        details.addEventListener('toggle', () => {
            const li = details.closest('.epingle');
            if (details.open && li) details.classList.toggle('epingle__menu--gauche', li.offsetLeft + li.offsetWidth / 2 < mosaique.clientWidth / 2);
        });
        return details;
    };

    const ajouter = (nouvelles) => {
        const deja = new Set(photos.map((p) => p.uuid));
        const vraiment = nouvelles.filter((p) => !deja.has(p.uuid));
        const depart = photos.length;
        photos.push(...vraiment);
        mosaique.append(...vraiment.map((p, i) => epingle(p, depart + i)));
        placer();
    };

    const conclure = () => {
        mosaique.removeAttribute('aria-busy');
        fin.hidden = etat.suite;
        if (!etat.suite) fin.textContent = photos.length ? 'Tu as tout vu. Reviens après le prochain événement !' : 'Pas encore de photo ici.';
        requestAnimationFrame(verifier);
    };

    async function suivante() {
        if (etat.charge || !etat.suite) return;
        const courant = etat;
        courant.charge = true;
        courant.arret = new AbortController();
        const parametres = new URLSearchParams({ page: String(courant.page + 1) });
        if (courant.evenement) parametres.set('evenement', courant.evenement);
        try {
            const reponse = await fetch(`${page.dataset.fil}?${parametres}`, { signal: courant.arret.signal, headers: { Accept: 'application/json' } });
            if (!reponse.ok) throw new Error(String(reponse.status));
            const donnees = await reponse.json();
            if (etat !== courant) return;
            courant.page += 1;
            courant.suite = donnees.suite;
            ajouter(donnees.photos);
            courant.charge = false;
            conclure();
        } catch (erreur) {
            if (erreur.name === 'AbortError' || etat !== courant) return;
            courant.charge = false;
            fin.hidden = false;
            fin.replaceChildren('Impossible de charger la suite. ');
            const bouton = Object.assign(document.createElement('button'), { type: 'button', className: 'epingles__reessayer', textContent: 'Réessayer' });
            bouton.addEventListener('click', suivante, { once: true });
            fin.append(bouton);
        }
    }

    function verifier() {
        if (etat.charge || !etat.suite) return;
        if (guetteur.getBoundingClientRect().top < innerHeight + 1400) suivante();
    }
    addEventListener('scroll', verifier, { passive: true });

    /** Choisir un événement (ou « Tout ») : la mosaïque se vide et repart de zéro, sans recharger la page. */
    const choisir = async (lien, garder) => {
        const evenement = lien.dataset.evenement;
        if (evenement === etat.evenement && photos.length) return;
        etat.arret?.abort();
        etat = { evenement, page: -1, suite: true, charge: false, arret: null };
        for (const autre of pastilles.querySelectorAll('[aria-current]')) autre.removeAttribute('aria-current');
        lien.setAttribute('aria-current', 'true');
        lien.scrollIntoView({ inline: 'center', block: 'nearest', behavior: calme.matches ? 'instant' : 'smooth' });
        dossier.hidden = !evenement;
        if (evenement) {
            dossier.querySelector('[data-dossier-titre]').textContent = lien.dataset.titre;
            dossier.querySelector('[data-dossier-infos]').textContent = lien.dataset.infos;
            dossier.querySelector('[data-dossier-lien]').href = lien.dataset.dossier;
        }
        if (garder) history.pushState({ accueil: evenement }, '', lien.href);
        document.title = `${evenement ? lien.dataset.titre : 'Événements'} · ESMA Photos`;
        photos.length = 0;
        mosaique.replaceChildren();
        mosaique.setAttribute('aria-busy', 'true');
        fin.hidden = true;
        const haut = pastilles.getBoundingClientRect().top + scrollY - 12;
        if (scrollY > haut) scrollTo({ top: haut, behavior: 'instant' });
        await suivante();
    };

    pastilles.addEventListener('click', (e) => {
        const lien = e.target.closest('.pastille[data-evenement]');
        if (!lien || e.button || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return;
        e.preventDefault();
        choisir(lien, true);
    });
    addEventListener('popstate', () => {
        if (location.hash.startsWith('#photo-')) return;
        const evenement = new URLSearchParams(location.search).get('evenement') ?? '';
        const lien = [...pastilles.querySelectorAll('.pastille')].find((p) => p.dataset.evenement === evenement);
        if (lien && evenement !== etat.evenement) choisir(lien, false);
    });

    mosaique.addEventListener('click', (e) => {
        const lien = e.target.closest('.epingle__image');
        if (!lien || e.button || e.ctrlKey || e.metaKey || e.shiftKey) return;
        e.preventDefault();
        const li = lien.closest('.epingle');
        visionneuse.ouvrir([...mosaique.children].indexOf(li), li);
    });

    // La première page est arrivée avec la page : on l'affiche tout de suite.
    const premiere = JSON.parse(document.getElementById('fil-accueil').textContent);
    etat.suite = premiere.suite;
    ajouter(premiere.photos);
    conclure();
    visionneuse.depuisAdresse?.();
}
