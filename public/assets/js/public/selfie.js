/**
 * « Me retrouver » et « Ne plus apparaître » : caméra, prise du selfie, envoi, résultats.
 *
 * La prise se fait en rafale : trois images à 300 ms d'intervalle, une fois que la personne ne bouge plus.
 * Le moteur en fait la moyenne, ce qui rend la recherche plus fiable qu'avec une seule image.
 * Les images restent en mémoire dans la page : elles partent au serveur, qui ne les enregistre pas.
 */
import { noterPlusieurs } from './memoire.js';
import { jouer, vibrer } from './retours.js';
import {
    apercu, carteErreur, conseil, details, luminance, mouvement, reduire, resume, sansPrefixe, texteRetrait,
} from './selfie-outils.js';

const racine = document.querySelector('[data-visage]');
const calme = matchMedia('(prefers-reduced-motion: reduce)').matches;
const attendre = (ms) => new Promise((ok) => setTimeout(ok, calme ? Math.min(ms, 60) : ms));

const IMAGES = 3;
const INTERVALLE = 300;
const CADRAGE_MAX = 2600;
const ANALYSE_MIN = 1100;

if (racine) {
    const $ = (selecteur) => racine.querySelector(selecteur);
    const camera = $('[data-camera]');
    const video = $('[data-video]');
    const fige = $('[data-fige]');
    const conseilTexte = $('[data-conseil]');
    const declencheur = $('[data-declencher]');
    const importer = $('[data-importer]');
    const accord = $('[data-accord]');
    const etapeSelfie = $('[data-etape-selfie]');
    const issue = $('[data-issue]');
    const tiers = [...racine.querySelectorAll('[data-tiers]')];
    const retrait = racine.dataset.mode === 'retrait';
    const conseilDepart = conseilTexte.textContent;

    let flux = null;
    let occupe = false;
    let portee = racine.dataset.evenement ?? '';

    const etat = (valeur) => { camera.dataset.etat = valeur; };
    const dire = (texte) => { conseilTexte.textContent = texte; };

    function modele(nom) {
        return racine.querySelector(`template[data-modele="${nom}"]`).content.firstElementChild.cloneNode(true);
    }

    function majBouton() {
        declencheur.disabled = occupe || (retrait && !accord.checked);
        importer.disabled = occupe || (retrait && !accord.checked);
    }

    /* ---------- Caméra ---------- */

    async function allumer() {
        if (flux) return true;
        if (!navigator.mediaDevices?.getUserMedia) {
            refusCamera('Cette page ne peut pas utiliser la caméra ici. Importe une photo.');
            return false;
        }
        etat('ouverture');
        try {
            flux = await navigator.mediaDevices.getUserMedia({
                video: { facingMode: 'user', width: { ideal: 1280 }, height: { ideal: 960 } },
                audio: false,
            });
        } catch (erreur) {
            refusCamera(erreur.name === 'NotAllowedError'
                ? 'Caméra refusée. Autorise-la dans ton navigateur, ou importe une photo.'
                : 'Aucune caméra trouvée. Importe une photo.');
            return false;
        }
        video.srcObject = flux;
        if (!video.videoWidth) await new Promise((ok) => video.addEventListener('loadedmetadata', ok, { once: true }));
        await video.play().catch(() => {});
        etat('active');
        dire(conseilDepart);
        return true;
    }

    function eteindre() {
        flux?.getTracks().forEach((piste) => piste.stop());
        flux = null;
        video.srcObject = null;
    }

    function refusCamera(texte) {
        eteindre();
        etat('refus');
        $('[data-invitation] b').textContent = 'Pas de caméra';
        $('[data-invitation] small').textContent = texte;
        racine.querySelector('.visage__importer').classList.add('visage__importer--avant');
    }

    /** Une petite image du centre, pour mesurer la lumière et le mouvement sans tout analyser. */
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
    async function cadrer() {
        etat('cadrage');
        const fin = performance.now() + (calme ? 600 : CADRAGE_MAX);
        let precedent = echantillon();
        let calmes = 0;
        while (performance.now() < fin && calmes < 3) {
            await attendre(110);
            const actuel = echantillon();
            const avis = conseil({ lumiere: luminance(actuel), bouge: mouvement(actuel, precedent) });
            dire(avis.texte);
            camera.dataset.avis = avis.code;
            calmes = avis.code === 'bouge' ? 0 : calmes + 1;
            precedent = actuel;
        }
    }

    function photographier() {
        const { largeur, hauteur } = reduire(video.videoWidth, video.videoHeight);
        const toile = document.createElement('canvas');
        toile.width = largeur;
        toile.height = hauteur;
        toile.getContext('2d').drawImage(video, 0, 0, largeur, hauteur);
        return toile.toDataURL('image/jpeg', 0.9);
    }

    function flash() {
        if (!calme) $('.camera__flash').animate([{ opacity: 0.75 }, { opacity: 0 }], { duration: 320, easing: 'ease-out' });
    }

    async function rafale() {
        await cadrer();
        etat('capture');
        dire('Ne bouge plus…');
        const images = [];
        for (let i = 0; i < IMAGES; i++) {
            if (i) await attendre(INTERVALLE);
            images.push(photographier());
            tiers[i]?.classList.add('fait');
            flash();
        }
        return images;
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

    /* ---------- Envoi ---------- */

    async function envoyer(images, { importee }) {
        eteindre();
        fige.src = images[images.length - 1];
        camera.classList.toggle('camera--importee', importee);
        etat('analyse');
        dire(retrait ? 'On cherche ton visage…' : 'On cherche tes photos…');

        const corps = { images: images.map(sansPrefixe) };
        if (retrait) corps.accord = accord.checked;
        else if (portee) corps.evenement = portee;

        let statut = 0;
        let reponse = null;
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

        if (statut === 200 && reponse) {
            etat('trouve');
            await attendre(450);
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
        occupe = true;
        majBouton();
        try {
            const dejaAllumee = Boolean(flux);
            if (!(await allumer())) return;
            // Une caméra qu'on vient d'allumer règle encore sa lumière : on lui laisse un instant.
            if (!dejaAllumee) await attendre(700);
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

    function vignette(photo) {
        const li = modele('photo');
        const lien = li.querySelector('[data-lien]');
        const img = li.querySelector('[data-image]');
        lien.href = photo.lien;
        lien.setAttribute('aria-label', `Voir la photo, ${photo.titre}`);
        li.style.setProperty('--fond', photo.couleur);
        img.src = photo.miniature;
        img.addEventListener('load', () => li.classList.add('charge'), { once: true });
        return li;
    }

    function montrerResultats(reponse, selfie) {
        if (!reponse.total && !reponse.possibles?.length) {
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

        const liste = bloc.querySelector('[data-evenements]');
        reponse.evenements.forEach((ev, i) => {
            const carte = modele('evenement');
            carte.style.setProperty('--rang', i);
            const lien = carte.querySelector('[data-lien]');
            lien.href = ev.lien;
            carte.querySelector('[data-titre]').textContent = ev.titre;
            carte.querySelector('[data-details]').textContent = details(ev);
            const zip = carte.querySelector('[data-zip]');
            zip.action = ev.zip;
            zip.elements.photos.value = ev.photos.map((p) => p.uuid).join(',');
            // Comme sur la page d'un événement : les photos téléchargées rejoignent « Mes photos ».
            zip.addEventListener('submit', () => {
                noterPlusieurs(ev.photos.map((p) => ({ cle: p.uuid, titre: ev.titre, page: ev.lien, miniature: p.miniature, poids: p.poids })));
                jouer('telecharge');
                vibrer([10, 60, 14]);
            });
            const { visibles, reste } = apercu(ev.photos);
            const photos = carte.querySelector('[data-photos]');
            visibles.forEach((p) => photos.append(vignette(p)));
            if (reste) {
                const plus = document.createElement('a');
                plus.className = 'trouve__plus';
                plus.href = ev.lien;
                plus.textContent = `+${reste}`;
                plus.setAttribute('aria-label', `Voir les ${reste} autres photos`);
                photos.lastElementChild.append(plus);
            }
            liste.append(carte);
        });

        if (reponse.possibles?.length) {
            const zone = bloc.querySelector('[data-possibles]');
            zone.hidden = false;
            zone.style.setProperty('--rang', reponse.evenements.length);
            const grille = zone.querySelector('[data-grille-possibles]');
            reponse.possibles.forEach((p) => grille.append(vignette(p)));
        }
        afficherIssue(bloc);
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
        camera.classList.remove('camera--importee');
        delete camera.dataset.avis;
        etat('attente');
        await allumer();
    }

    /* ---------- Branchements ---------- */

    declencheur.addEventListener('click', prendre);
    $('[data-invitation]').addEventListener('click', () => { if (!occupe) allumer(); });
    importer.addEventListener('change', importerFichier);
    accord?.addEventListener('change', majBouton);
    racine.querySelectorAll('[data-portee]').forEach((puce) => puce.addEventListener('click', () => {
        portee = puce.dataset.portee;
        racine.querySelectorAll('[data-portee]').forEach((p) => p.setAttribute('aria-checked', String(p === puce)));
    }));
    // La caméra s'éteint quand on quitte l'onglet : le voyant ne reste pas allumé pour rien.
    document.addEventListener('visibilitychange', () => {
        if (document.hidden && !occupe && flux) {
            eteindre();
            etat('attente');
        }
    });
    window.addEventListener('pagehide', eteindre);
    majBouton();
}
