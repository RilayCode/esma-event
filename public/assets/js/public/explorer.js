import { cadrageVisage, colonnesExplorer, disposerColonnes } from './outils.js';

const calme = matchMedia('(prefers-reduced-motion: reduce)');

/**
 * « Explorer davantage », sous la photo en grand : d'abord les autres photos de la personne (reconnaissance faciale),
 * puis d'autres photos dans le même style, page après page au fil du défilement (GET /photos/{uuid}/semblables).
 * quandVisages(uuid, visages, choisi) dessine les cadres sur la photo ; ouvrir(tuile) renvoie true si la visionneuse l'a prise.
 */
export function creerExplorer(section, defilement, adressePhotos, { quandVisages, ouvrir }) {
    const trouver = (nom) => section.querySelector(`[data-explorer-${nom}]`);
    const [mosaique, sujet, fin, guetteur] = ['mosaique', 'sujet', 'fin', 'guetteur'].map(trouver);
    let etat = null;

    const placer = () => {
        if (!etat) return;
        const largeur = mosaique.clientWidth;
        if (!largeur) return;
        const ecart = largeur < 500 ? 10 : 16;
        const { places, hauteur } = disposerColonnes(etat.tuiles.map((t) => t.ratio), largeur, colonnesExplorer(largeur), ecart);
        mosaique.style.height = `${hauteur}px`;
        [...mosaique.children].forEach((noeud, i) => {
            const p = places[i];
            if (p) Object.assign(noeud.style, { left: `${p.x}px`, top: `${p.y}px`, width: `${p.l}px`, height: `${p.h}px` });
        });
    };
    new ResizeObserver(placer).observe(mosaique);

    const tuile = (photo, rang) => {
        const lien = document.createElement('a');
        lien.className = `tuile${photo.personne ? ' tuile--personne' : ''}`;
        lien.href = photo.lien;
        lien.style.setProperty('--fond', photo.couleur);
        lien.style.animationDelay = calme.matches ? '' : `${Math.min(rang, 8) * 40}ms`;
        lien.setAttribute('aria-label', photo.personne ? `Une autre photo de cette personne · ${photo.titre}` : `Photo · ${photo.titre}`);
        const image = new Image();
        image.loading = 'lazy';
        image.decoding = 'async';
        image.alt = '';
        image.src = photo.miniature;
        image.addEventListener('load', () => image.classList.add('prete'), { once: true });
        lien.append(image);
        if (photo.personne) {
            const marque = document.createElement('span');
            marque.className = 'tuile__marque';
            marque.setAttribute('aria-hidden', 'true');
            lien.append(marque);
        }
        lien.addEventListener('click', (e) => {
            if (e.metaKey || e.ctrlKey || e.shiftKey || e.button) return;
            if (ouvrir(photo)) e.preventDefault();
        });
        return lien;
    };

    const ecrireSujet = (donnees) => {
        sujet.replaceChildren();
        const choisi = donnees.visages.find((v) => v.id === donnees.visage);
        if (!choisi) {
            sujet.hidden = true;
            return;
        }
        sujet.hidden = false;
        const pastille = document.createElement('span');
        pastille.className = 'explorer__visage';
        const cadre = cadrageVisage(choisi, etat.ratio, 44);
        Object.assign(pastille.style, { backgroundImage: `url("${etat.miniature}")`, backgroundSize: cadre.taille, backgroundPosition: cadre.position });
        const texte = document.createElement('span');
        const n = donnees.personne;
        texte.textContent = n
            ? `${n === 1 ? 'Une autre photo' : `${n} autres photos`} de cette personne d’abord, puis d’autres moments.`
            : 'Pas encore d’autre photo de cette personne. Voici d’autres moments.';
        if (donnees.visages.length > 1) {
            const aide = document.createElement('small');
            aide.textContent = 'Touche un autre visage sur la photo pour changer de personne.';
            texte.append(aide);
        }
        sujet.append(pastille, texte);
    };

    const attente = () => {
        // Des cases vides au bon format en attendant la réponse.
        etat.tuiles = [1.5, .75, 1, .8, 1.4, .7].map((ratio) => ({ ratio }));
        mosaique.replaceChildren(...etat.tuiles.map(() => Object.assign(document.createElement('span'), { className: 'tuile tuile--attente' })));
        placer();
    };

    const page = async (numero) => {
        const courant = etat;
        courant.charge = true;
        fin.hidden = true;
        const parametres = new URLSearchParams({ page: String(numero) });
        if (courant.visage) parametres.set('visage', String(courant.visage));
        try {
            const reponse = await fetch(`${adressePhotos}${courant.uuid}/semblables?${parametres}`, { signal: courant.arret.signal, headers: { Accept: 'application/json' } });
            if (!reponse.ok) throw new Error(String(reponse.status));
            const donnees = await reponse.json();
            if (etat !== courant) return;
            if (numero === 0) {
                courant.tuiles = [];
                mosaique.replaceChildren();
                quandVisages(courant.uuid, donnees.visages, donnees.visage);
                ecrireSujet(donnees);
            }
            const deja = new Set(courant.tuiles.map((t) => t.uuid));
            const nouvelles = donnees.photos.filter((p) => !deja.has(p.uuid));
            courant.tuiles.push(...nouvelles);
            mosaique.append(...nouvelles.map(tuile));
            placer();
            courant.page = numero;
            courant.suite = donnees.suite;
            if (!courant.tuiles.length) montrerFin('Pas d’autre photo pour l’instant.');
            else if (!donnees.suite) montrerFin('Tu as tout vu.');
        } catch (erreur) {
            if (erreur.name === 'AbortError' || etat !== courant) return;
            if (numero === 0) mosaique.replaceChildren();
            montrerFin('Impossible de charger d’autres photos.', () => page(numero));
        } finally {
            if (etat === courant) {
                courant.charge = false;
                // L'écran est grand et la page courte : on enchaîne sans attendre de défilement.
                requestAnimationFrame(() => etat === courant && verifier());
            }
        }
    };

    const montrerFin = (texte, reessayer) => {
        fin.replaceChildren(texte);
        if (reessayer) {
            const bouton = document.createElement('button');
            bouton.type = 'button';
            bouton.className = 'explorer__reessayer';
            bouton.textContent = 'Réessayer';
            bouton.addEventListener('click', reessayer, { once: true });
            fin.append(' ', bouton);
        }
        fin.hidden = false;
    };

    const verifier = () => {
        if (!etat || etat.charge || !etat.suite) return;
        const bas = guetteur.getBoundingClientRect().top;
        if (bas < defilement.getBoundingClientRect().bottom + 900) page(etat.page + 1);
    };
    defilement.addEventListener('scroll', verifier, { passive: true });

    return {
        /** Une photo s'affiche : on prépare ce qu'il y a dessous (sans rien refaire si c'est déjà elle). */
        charger(photo, visage = null) {
            if (etat?.uuid === photo.uuid && etat.visage === visage) return;
            etat?.arret.abort();
            clearTimeout(etat?.minuterie);
            etat = { uuid: photo.uuid, visage, ratio: photo.ratio, miniature: photo.miniature, tuiles: [], page: -1, suite: false, charge: true, arret: new AbortController() };
            const courant = etat;
            attente();
            fin.hidden = true;
            if (visage === null) sujet.hidden = true;
            // On attend que le doigt se pose : feuilleter vite ne lance pas une recherche par photo.
            courant.minuterie = setTimeout(() => page(0), visage === null ? 350 : 0);
        },
        arreter() {
            etat?.arret.abort();
            clearTimeout(etat?.minuterie);
            etat = null;
            mosaique.replaceChildren();
            mosaique.style.height = '';
            sujet.hidden = true;
            fin.hidden = true;
        },
    };
}
