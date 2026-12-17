/**
 * « Me retrouver » et « Ne plus apparaître » : le scanner, la prise du selfie, l'envoi, le dossier des résultats.
 *
 * Le scanner (scan.js) suit le visage en direct : maillage, cadre de visée, consignes « Position de la tête » et
 * « Regarde devant ». Quand tout est bon et le reste un court instant (MAINTIEN), la photo se prend toute seule ;
 * le bouton reste là en secours.
 * La prise se fait en rafale : trois images à 300 ms d'intervalle. Le moteur du serveur en fait la moyenne, ce qui
 * rend la recherche plus fiable qu'avec une seule image. Les images partent au serveur, qui ne les enregistre pas.
 * Sans le détecteur du navigateur, la page garde un cadrage simple (lumière et mouvement) et tout marche quand même.
 */
import { noterPlusieurs } from './memoire.js';
import { jouer, vibrer } from './retours.js';
import { creerScan } from './scan.js';
import { carteErreur, conseil, luminance, maintien, MAINTIEN, mouvement, pluriel, reduire, resume, sansPrefixe, texteRetrait } from './selfie-outils.js';
import { poids } from './outils.js';
import { creerVisionneuse } from './visionneuse.js';

const racine = document.querySelector('[data-visage]');
const calme = matchMedia('(prefers-reduced-motion: reduce)').matches;
const petitEcran = matchMedia('(max-width: 720px)');
const attendre = (ms) => new Promise((ok) => setTimeout(ok, calme ? Math.min(ms, 60) : ms));

const IMAGES = 3;
const INTERVALLE = 300;
const CADRAGE_MAX = 2600;
const ANALYSE_MIN = 1600;
const PAR_ARCHIVE = 100;

if (racine) {
    const $ = (selecteur) => racine.querySelector(selecteur);
    const camera = $('[data-camera]');
    const video = $('[data-video]');
    const fige = $('[data-fige]');
    const bulle = $('[data-conseil]');
    const declencheur = $('[data-declencher]');
    const importer = $('[data-importer]');
    const accord = $('[data-accord]');
    const etapeSelfie = $('[data-etape-selfie]');
    const issue = $('[data-issue]');
    const tiers = [...racine.querySelectorAll('[data-tiers]')];
    const retrait = racine.dataset.mode === 'retrait';

    let flux = null;
    let occupe = false;
    let portee = racine.dataset.evenement ?? '';
    /** Le scanner : une promesse (chargement en cours), puis l'objet, ou null s'il n'a pas pu se charger. */
    let scan;
    let avis = { code: 'absent' };
    let dernierPret = 0;
    /** Depuis quand le visage est bien cadré, pour la prise automatique (null : pas en ce moment). */
    let debutMaintien = null;

    const etat = (valeur) => { camera.dataset.etat = valeur; };
    camera.style.setProperty('--maintien', `${MAINTIEN}ms`);

    function dire(texte) {
        if (bulle.textContent === texte) return;
        bulle.textContent = texte;
        if (!calme) bulle.animate([{ opacity: 0.4, transform: 'translate(-50%, 4px) scale(.97)' }, { opacity: 1, transform: 'translate(-50%, 0)' }], { duration: 220, easing: 'ease-out' });
    }

    function modele(nom) {
        return racine.querySelector(`template[data-modele="${nom}"]`).content.firstElementChild.cloneNode(true);
    }

    function majBouton() {
        declencheur.disabled = occupe || (retrait && !accord.checked);
        importer.disabled = occupe || (retrait && !accord.checked);
    }

    /* ---------- Plein écran sur téléphone ---------- */

    function pleinEcran(oui) {
        const plein = oui && petitEcran.matches;
        camera.classList.toggle('scan--plein', plein);
        document.documentElement.classList.toggle('scan-ouvert', plein);
    }

    /* ---------- Caméra et scanner ---------- */

    function chargerScan() {
        scan ??= creerScan({
            base: racine.dataset.detecteur,
            video,
            toile: $('[data-maillage]'),
            cadre: $('[data-visee]'),
            quandAvis: recevoirAvis,
        }).then((pret) => {
            scan = pret;
            camera.classList.toggle('scan--simple', !pret);
            if (pret && flux && camera.dataset.etat === 'active') pret.demarrer();
            else if (!pret && flux) dire('Place ton visage dans le cadre, puis appuie');
            return pret;
        });
        return scan;
    }

    /** Chaque verdict du scanner : pastilles, bulle, et un petit signal quand tout devient bon. */
    function recevoirAvis(nouveau) {
        if (camera.dataset.etat !== 'active') return;
        avis = nouveau;
        camera.dataset.avis = nouveau.code;
        for (const [nom, bon] of [['position', nouveau.position], ['regard', nouveau.regard]]) {
            racine.querySelector(`[data-consigne="${nom}"]`).classList.toggle('consigne--ok', bon);
        }
        const pret = nouveau.code === 'pret';
        if (pret && !camera.classList.contains('scan--pret') && performance.now() - dernierPret > 1500) {
            dernierPret = performance.now();
            vibrer(10);
        }
        camera.classList.toggle('scan--pret', pret);
        dire(nouveau.texte);
        // Prise automatique : tout est bon depuis MAINTIEN ms, l'anneau du bouton s'est rempli, on y va.
        const auto = Boolean(scan?.demarrer) && !occupe && !declencheur.disabled;
        const suivi = maintien(debutMaintien, pret && auto, performance.now());
        debutMaintien = suivi.debut;
        camera.classList.toggle('scan--maintien', debutMaintien !== null);
        if (suivi.declencher) {
            debutMaintien = null;
            camera.classList.remove('scan--maintien');
            prendre();
        }
    }

    async function allumer() {
        if (flux) return true;
        if (!navigator.mediaDevices?.getUserMedia) {
            refusCamera('Cette page ne peut pas utiliser la caméra ici. Importe une photo.');
            return false;
        }
        etat('ouverture');
        pleinEcran(true);
        // Le détecteur se charge pendant que la caméra s'ouvre (une seule fois, puis le navigateur le garde).
        chargerScan();
        try {
            flux = await navigator.mediaDevices.getUserMedia({
                video: { facingMode: 'user', width: { ideal: 1280 }, height: { ideal: 960 } },
                audio: false,
            });
        } catch (erreur) {
            pleinEcran(false);
            refusCamera(erreur.name === 'NotAllowedError'
                ? 'Caméra refusée. Autorise-la dans ton navigateur, ou importe une photo.'
                : 'Aucune caméra trouvée. Importe une photo.');
            return false;
        }
        video.srcObject = flux;
        if (!video.videoWidth) await new Promise((ok) => video.addEventListener('loadedmetadata', ok, { once: true }));
        await video.play().catch(() => {});
        etat('active');
        if (scan && typeof scan.demarrer === 'function') scan.demarrer();
        else if (scan === null) dire('Place ton visage dans le cadre, puis appuie');
        else dire('Préparation du scan…');
        return true;
    }

    function eteindre() {
        if (scan && typeof scan.figer === 'function') scan.figer();
        flux?.getTracks().forEach((piste) => piste.stop());
        flux = null;
        video.srcObject = null;
    }

    function fermerCamera() {
        if (occupe) return;
        eteindre();
        if (scan?.effacer) scan.effacer();
        pleinEcran(false);
        etat('attente');
    }

    function refusCamera(texte) {
        eteindre();
        etat('refus');
        $('[data-invitation] b').textContent = 'Pas de caméra';
        $('[data-invitation] small').textContent = texte;
        racine.querySelector('.visage__importer').classList.add('visage__importer--avant');
    }

    /* ---------- Cadrage simple, sans le détecteur ---------- */

    const sonde = document.createElement('canvas');
    sonde.width = sonde.height = 48;
    const contexteSonde = sonde.getContext('2d', { willReadFrequently: true });

    function echantillon() {
        const l = video.videoWidth;
        const h = video.videoHeight;
        const c = Math.min(l, h) * 0.6;
        contexteSonde.drawImage(video, (l - c) / 2, (h - c) / 2, c, c, 0, 0, 48, 48);
        return contexteSonde.getImageData(0, 0, 48, 48).data;
    }

    /** Attend que la personne ne bouge plus (trois mesures calmes de suite), sans jamais bloquer plus de 2,6 s. */
    async function cadrerSimplement() {
        etat('cadrage');
        const fin = performance.now() + (calme ? 600 : CADRAGE_MAX);
        let precedent = echantillon();
        let calmes = 0;
        while (performance.now() < fin && calmes < 3) {
            await attendre(110);
            const actuel = echantillon();
            const verdict = conseil({ lumiere: luminance(actuel), bouge: mouvement(actuel, precedent) });
            dire(verdict.texte);
            calmes = verdict.code === 'bouge' ? 0 : calmes + 1;
            precedent = actuel;
        }
    }

    /* ---------- La prise ---------- */

    function photographier() {
        const { largeur, hauteur } = reduire(video.videoWidth, video.videoHeight);
        const toile = document.createElement('canvas');
        toile.width = largeur;
        toile.height = hauteur;
        toile.getContext('2d').drawImage(video, 0, 0, largeur, hauteur);
        return toile.toDataURL('image/jpeg', 0.9);
    }

    function flash() {
        if (!calme) $('.scan__flash').animate([{ opacity: 0.7 }, { opacity: 0 }], { duration: 300, easing: 'ease-out' });
    }

    async function rafale() {
        if (!scan || typeof scan.demarrer !== 'function') await cadrerSimplement();
        etat('capture');
        dire('Ne bouge plus…');
        const images = [];
        for (let i = 0; i < IMAGES; i++) {
            if (i) await attendre(INTERVALLE);
            images.push(photographier());
            tiers[i]?.classList.add('fait');
            flash();
        }
        // Le maillage reste posé sur l'image figée pendant l'analyse.
        if (scan?.figer) scan.figer();
        return images;
    }

    /** Le scanner n'est pas content : la bulle insiste au lieu de prendre une photo ratée. */
    function insister() {
        dire(avis.texte ?? 'Place ton visage dans le cadre');
        vibrer([16, 40, 16]);
        if (!calme) bulle.animate([{ transform: 'translate(-50%, 0)' }, { transform: 'translate(calc(-50% - 7px), 0)' }, { transform: 'translate(calc(-50% + 7px), 0)' }, { transform: 'translate(-50%, 0)' }], { duration: 260 });
    }

    /* ---------- Import d'une photo ---------- */

    async function lireFichier(fichier) {
        const image = await createImageBitmap(fichier, { imageOrientation: 'from-image' });
        const { largeur, hauteur } = reduire(image.width, image.height);
        const toile = document.createElement('canvas');
        toile.width = largeur;
        toile.height = hauteur;
        toile.getContext('2d').drawImage(image, 0, 0, largeur, hauteur);
        image.close?.();
        return toile.toDataURL('image/jpeg', 0.9);
    }

    /* ---------- Envoi, avec les étapes de l'analyse ---------- */

    const etape = (nom, valeur) => { const li = racine.querySelector(`[data-etape="${nom}"]`); if (li) li.dataset.etat = valeur; };
    const toutesLesEtapes = ['verrou', 'envoi', 'analyse', 'comparaison'];

    async function envoyer(images, { importee }) {
        eteindre();
        fige.src = images[images.length - 1];
        camera.classList.toggle('scan--importee', importee);
        if (importee && scan?.effacer) scan.effacer();
        toutesLesEtapes.forEach((nom) => etape(nom, 'attente'));
        etat('analyse');
        etape('verrou', 'fait');
        etape('envoi', 'encours');

        const corps = { images: images.map(sansPrefixe) };
        if (retrait) corps.accord = accord.checked;
        else if (portee) corps.evenement = portee;

        let statut = 0;
        let reponse = null;
        const minuteries = [
            setTimeout(() => { etape('envoi', 'fait'); etape('analyse', 'encours'); }, 380),
            setTimeout(() => { etape('comparaison', 'encours'); }, 1100),
        ];
        await Promise.all([
            fetch(racine.dataset.api, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-Csrf': racine.dataset.csrf, Accept: 'application/json' },
                body: JSON.stringify(corps),
            }).then(async (r) => {
                statut = r.status;
                reponse = await r.json().catch(() => null);
            }).catch(() => {}),
            attendre(ANALYSE_MIN),
        ]);
        minuteries.forEach(clearTimeout);

        if (statut === 200 && reponse) {
            etape('envoi', 'fait');
            etape('analyse', 'fait');
            await attendre(160);
            etape('comparaison', 'fait');
            etat('trouve');
            jouer('choisir');
            await attendre(650);
            if (retrait) montrerRetrait(reponse);
            else montrerResultats(reponse, images[0]);
        } else {
            montrerErreur(carteErreur(statut, reponse));
        }
    }

    async function prendre() {
        if (occupe) return;
        if (camera.dataset.etat === 'refus') {
            importer.click();
            return;
        }
        // Caméra allumée et scanner prêt, mais la tête n'est pas encore bien placée.
        if (flux && camera.dataset.etat === 'active' && scan?.demarrer && avis.code !== 'pret') {
            insister();
            return;
        }
        occupe = true;
        majBouton();
        try {
            const dejaAllumee = Boolean(flux);
            if (!(await allumer())) return;
            if (!dejaAllumee) {
                // Première fois : le scanner guide d'abord, la photo attend le prochain appui.
                if (scan?.demarrer || scan instanceof Promise) return;
                await attendre(700);
            }
            const images = await rafale();
            await envoyer(images, { importee: false });
        } finally {
            occupe = false;
            majBouton();
        }
    }

    async function importerFichier() {
        const fichier = importer.files?.[0];
        importer.value = '';
        if (!fichier || occupe) return;
        occupe = true;
        majBouton();
        try {
            let image;
            try {
                image = await lireFichier(fichier);
            } catch {
                montrerErreur({ cas: 'image_illisible', texte: null });
                return;
            }
            await envoyer([image], { importee: true });
        } finally {
            occupe = false;
            majBouton();
        }
    }

    /* ---------- Issues ---------- */

    function afficherIssue(contenu) {
        pleinEcran(false);
        issue.replaceChildren(contenu);
        etapeSelfie.hidden = true;
        issue.hidden = false;
        issue.querySelectorAll('[data-refaire]').forEach((b) => b.addEventListener('click', recommencer));
        window.scrollTo({ top: 0, behavior: calme ? 'auto' : 'smooth' });
        const titre = issue.querySelector('h2');
        if (titre) {
            titre.tabIndex = -1;
            titre.focus({ preventScroll: true });
        }
    }

    function compter(element, total) {
        const { titre } = resume({ total, evenements: [] });
        if (calme || total < 2) {
            element.textContent = titre;
            return;
        }
        const debut = performance.now();
        const pas = (maintenant) => {
            const t = Math.min(1, (maintenant - debut) / 700);
            const n = Math.max(1, Math.round(total * (1 - (1 - t) ** 3)));
            element.textContent = resume({ total: n, evenements: [] }).titre;
            if (t < 1) requestAnimationFrame(pas);
        };
        requestAnimationFrame(pas);
    }

    function montrerResultats(reponse, selfie) {
        const possibles = reponse.possibles ?? [];
        if (!reponse.total && !possibles.length) {
            montrerErreur({ cas: 'aucune_photo', texte: null });
            return;
        }
        const bloc = modele('resultats');
        const { sousTitre } = resume(reponse);
        const titre = bloc.querySelector('[data-titre]');
        if (reponse.total) compter(titre, reponse.total);
        else titre.textContent = 'On n’est pas sûrs de t’avoir trouvé';
        bloc.querySelector('[data-sous-titre]').textContent = reponse.total ? sousTitre : 'mais ces photos te ressemblent';
        bloc.querySelector('[data-selfie]').src = selfie;

        // Le dossier « Résultats de recherche » : toutes les photos sûres, événement par événement, puis les « peut-être ».
        const sures = reponse.evenements.flatMap((ev) => ev.photos.map((p) => ({ ...p, evenement: ev })));
        const toutes = [...sures, ...possibles.map((p) => ({ ...p, evenement: null }))];
        const pourVisionneuse = toutes.map((p) => ({ uuid: p.uuid, poids: p.poids, ratio: p.ratio, fond: p.couleur, miniature: p.miniature, ecran: p.ecran, titre: p.titre, page: p.page }));

        const couverture = bloc.querySelector('[data-couverture]');
        toutes.slice(0, 3).forEach((p, i) => {
            const image = new Image();
            image.className = `album__photo album__photo--${i + 1}`;
            image.src = p.miniature;
            image.alt = '';
            image.style.background = p.couleur;
            couverture.append(image);
        });
        // Les mêmes chiffres partout : le dossier contient d'abord les photos sûres, les « peut-être » sont à vérifier à part.
        const nbEvenements = reponse.evenements.length;
        const aTelecharger = (sures.length ? sures : toutes).slice(0, PAR_ARCHIVE);
        bloc.querySelector('[data-details-dossier]').textContent = pluriel(sures.length || toutes.length, 'photo');
        bloc.querySelector('[data-resume-dossier]').textContent = sures.length
            ? [
                possibles.length ? (sures.length === 1 ? '1 photo sûre' : `${sures.length} photos sûres`) : pluriel(sures.length, 'photo'),
                possibles.length ? `${possibles.length} à vérifier` : poids(sures.reduce((s, p) => s + p.poids, 0)),
            ].join(' · ')
            : `${pluriel(possibles.length, 'photo')} à vérifier`;

        // Le bouton dit exactement ce qu'il prend : les photos sûres (ou, faute de mieux, les « peut-être »), cent au plus par archive.
        const tout = bloc.querySelector('[data-tout]');
        tout.elements.photos.value = aTelecharger.map((p) => p.uuid).join(',');
        const source = sures.length || toutes.length;
        bloc.querySelector('[data-tout-texte]').textContent = aTelecharger.length < source
            ? `Télécharger les ${PAR_ARCHIVE} premières`
            : sures.length
                ? (sures.length === 1 ? 'Télécharger ma photo' : `Télécharger mes ${sures.length} photos`)
                : (toutes.length === 1 ? 'Télécharger la photo' : `Télécharger les ${toutes.length} photos`);
        bloc.querySelector('[data-tout-poids]').textContent = poids(aTelecharger.reduce((s, p) => s + p.poids, 0));
        tout.addEventListener('submit', () => telecharge(aTelecharger));

        let rang = 0;
        const tuiles = [];
        const tuile = (p) => {
            const li = modele('photo');
            const lien = li.querySelector('[data-lien]');
            const img = li.querySelector('[data-image]');
            const i = rang++;
            li.dataset.uuid = p.uuid;
            li.dataset.rang = i;
            li.style.setProperty('--fond', p.couleur);
            li.style.setProperty('--i', Math.min(i, 24));
            lien.href = p.ecran;
            lien.setAttribute('aria-label', `Voir la photo ${i + 1}, ${p.titre}`);
            li.querySelector('.coche').setAttribute('aria-label', `Choisir la photo ${i + 1}`);
            img.src = p.miniature;
            img.addEventListener('load', () => li.classList.add('charge'), { once: true });
            tuiles.push(li);
            return li;
        };

        const groupes = bloc.querySelector('[data-groupes]');
        reponse.evenements.forEach((ev, n) => {
            const groupe = modele('groupe');
            groupe.style.setProperty('--rang', n);
            groupe.querySelector('[data-lien]').href = ev.lien;
            groupe.querySelector('[data-titre]').textContent = ev.titre;
            groupe.querySelector('[data-details]').textContent = [pluriel(ev.photos.length, 'photo'), ev.jour].filter(Boolean).join(' · ');
            const grille = groupe.querySelector('[data-photos]');
            ev.photos.forEach((p) => grille.append(tuile(p)));
            groupes.append(groupe);
        });
        if (possibles.length) {
            const zone = bloc.querySelector('[data-possibles]');
            zone.hidden = false;
            zone.style.setProperty('--rang', nbEvenements);
            const grille = zone.querySelector('[data-grille-possibles]');
            possibles.forEach((p) => grille.append(tuile(p)));
        }

        afficherIssue(bloc);
        brancherDossier(bloc, tuiles, toutes, pourVisionneuse);
    }

    /** Les photos téléchargées rejoignent « Mes photos », avec un petit son. */
    function telecharge(photos) {
        noterPlusieurs(photos.map((p) => ({ cle: p.uuid, titre: p.titre, page: p.page, miniature: p.miniature, poids: p.poids })));
        jouer('telecharge');
        vibrer([10, 60, 14]);
    }

    /** Feuilleter (la visionneuse reste dans les résultats), choisir, télécharger. */
    function brancherDossier(bloc, tuiles, photos, pourVisionneuse) {
        const visionneuse = creerVisionneuse(bloc.querySelector('.visionneuse'), pourVisionneuse, racine.dataset.photos, (photo) => telecharge([photo]));
        const barre = bloc.querySelector('[data-selection]');
        const bouton = bloc.querySelector('[data-selectionner]');
        const choisies = new Set();
        let actif = false;

        const dessiner = () => {
            const n = choisies.size;
            barre.hidden = n === 0;
            barre.querySelector('[data-nombre]').textContent = pluriel(n, 'photo');
            barre.querySelector('[data-suite]').textContent = ` sélectionnée${n > 1 ? 's' : ''}`;
            barre.querySelector('[data-poids]').textContent = `${poids([...choisies].reduce((s, i) => s + photos[i].poids, 0))} · ${PAR_ARCHIVE} max`;
            barre.elements.photos.value = [...choisies].sort((a, b) => a - b).map((i) => photos[i].uuid).join(',');
            bouton.textContent = actif ? 'Annuler' : 'Sélectionner';
        };
        const activer = (oui) => {
            actif = oui;
            bloc.classList.toggle('resultats--choix', oui);
            if (!oui) {
                for (const i of choisies) {
                    tuiles[i].classList.remove('trouvee--choisie');
                    tuiles[i].querySelector('.coche').setAttribute('aria-checked', 'false');
                }
                choisies.clear();
            }
            dessiner();
        };
        const basculer = (i) => {
            const oui = !choisies.has(i);
            if (oui && choisies.size >= PAR_ARCHIVE) {
                dire(`${PAR_ARCHIVE} photos au plus par archive.`);
                return;
            }
            if (!actif) activer(true);
            if (oui) choisies.add(i);
            else choisies.delete(i);
            tuiles[i].classList.toggle('trouvee--choisie', oui);
            tuiles[i].querySelector('.coche').setAttribute('aria-checked', String(oui));
            jouer(oui ? 'choisir' : 'retirer');
            vibrer(oui ? 8 : 5);
            dessiner();
        };

        bouton.addEventListener('click', () => activer(!actif));
        barre.querySelector('[data-annuler]').addEventListener('click', () => activer(false));
        barre.addEventListener('submit', () => telecharge([...choisies].map((i) => photos[i])));

        // Appui long sur téléphone : commence la sélection, comme dans un événement.
        let attente = null;
        let servi = false;
        bloc.addEventListener('pointerdown', (e) => {
            clearTimeout(attente);
            servi = false;
            const li = e.target.closest('.trouvee');
            if (e.pointerType !== 'touch' || !li || e.target.closest('.coche')) return;
            attente = setTimeout(() => { servi = true; basculer(Number(li.dataset.rang)); }, 420);
        });
        for (const fin of ['pointerup', 'pointercancel', 'pointermove']) bloc.addEventListener(fin, (e) => { if (e.type !== 'pointermove' || Math.abs(e.movementX) + Math.abs(e.movementY) > 6) clearTimeout(attente); });

        bloc.addEventListener('click', (e) => {
            const li = e.target.closest('.trouvee');
            if (!li || e.ctrlKey || e.metaKey) return;
            e.preventDefault();
            if (servi) { servi = false; return; }
            const i = Number(li.dataset.rang);
            if (actif || e.target.closest('.coche')) basculer(i);
            // Une photo s'ouvre dans le dossier des résultats, pas dans tout l'événement.
            else visionneuse.ouvrir(i, li);
        });
    }

    function montrerRetrait(reponse) {
        const bloc = modele('retire');
        bloc.querySelector('[data-texte]').textContent = texteRetrait(reponse.photos ?? 0);
        afficherIssue(bloc);
    }

    function montrerErreur({ cas, texte }) {
        const bloc = modele(`cas-${cas}`);
        if (texte) bloc.querySelector('[data-texte]').textContent = texte;
        afficherIssue(bloc);
    }

    async function recommencer() {
        issue.hidden = true;
        issue.replaceChildren();
        etapeSelfie.hidden = false;
        tiers.forEach((t) => t.classList.remove('fait'));
        fige.removeAttribute('src');
        camera.classList.remove('scan--importee', 'scan--pret');
        delete camera.dataset.avis;
        avis = { code: 'absent' };
        if (scan?.effacer) scan.effacer();
        etat('attente');
        await allumer();
    }

    /* ---------- Branchements ---------- */

    declencheur.addEventListener('click', prendre);
    $('[data-invitation]').addEventListener('click', () => { if (!occupe) allumer(); });
    $('[data-fermer-camera]').addEventListener('click', fermerCamera);
    importer.addEventListener('change', importerFichier);
    accord?.addEventListener('change', majBouton);
    majBouton();
    racine.querySelectorAll('[data-portee]').forEach((puce) => puce.addEventListener('click', () => {
        portee = puce.dataset.portee;
        racine.querySelectorAll('[data-portee]').forEach((p) => p.setAttribute('aria-checked', String(p === puce)));
    }));
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && camera.classList.contains('scan--plein')) fermerCamera(); });
    // La caméra s'éteint quand on quitte l'onglet : le voyant ne reste pas allumé pour rien.
    document.addEventListener('visibilitychange', () => {
        if (document.hidden && !occupe && flux) fermerCamera();
    });
    petitEcran.addEventListener('change', () => pleinEcran(Boolean(flux)));
    // Retour arrière depuis le cache du navigateur : sans caméra allumée, le menu doit être là.
    window.addEventListener('pageshow', (e) => { if (e.persisted && !flux) pleinEcran(false); });
}
