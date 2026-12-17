// Sur téléphone, « Télécharger » plusieurs photos les range directement dans la galerie, sans fichier .zip :
// les originaux sont chargés par paquets, puis la feuille de partage du téléphone propose « Enregistrer les images ».
// Sur ordinateur, ou si le téléphone ne sait pas partager des fichiers, le .zip reste.
import { decouper, nomDuFichier, uuidsDemandes } from './galerie-telephone-outils.js';

const base = document.querySelector('meta[name="esma-base"]')?.content ?? '';

function peutPartagerDesPhotos() {
    if (!matchMedia('(pointer: coarse)').matches || !navigator.canShare) return false;
    try {
        return navigator.canShare({ files: [new File(['x'], 'essai.jpg', { type: 'image/jpeg' })] });
    } catch { return false; }
}

if (peutPartagerDesPhotos()) {
    // À la remontée : les pages ont déjà rempli « photos » et noté l'archive dans « Mes photos ».
    document.addEventListener('submit', (e) => {
        const formulaire = e.target;
        if (e.defaultPrevented || !/\/zip$/.test(formulaire.getAttribute('action') ?? '') || formulaire.dataset.zip === 'oui') return;
        const lot = e.submitter?.name === 'lot' ? e.submitter.value : formulaire.elements.lot?.value;
        const grille = [...document.querySelectorAll('[data-grille] [data-uuid]')].map((li) => li.dataset.uuid);
        const uuids = uuidsDemandes({ photos: formulaire.elements.photos?.value, lot }, grille);
        if (!uuids.length) return;
        e.preventDefault();
        ouvrir(uuids, () => {
            // « Plutôt le .zip » : le même formulaire repart, cette fois vers le serveur.
            formulaire.dataset.zip = 'oui';
            formulaire.requestSubmit(e.submitter?.form === formulaire ? e.submitter : undefined);
            delete formulaire.dataset.zip;
        });
    });
}

function poidsConnu(uuid) {
    return Number(document.querySelector(`[data-uuid="${CSS.escape(uuid)}"]`)?.dataset.poids) || 4e6;
}

function ouvrir(uuids, versLeZip) {
    const paquets = decouper(uuids.map((uuid) => ({ uuid, poids: poidsConnu(uuid) })));
    const fenetre = document.createElement('dialog');
    fenetre.className = 'galerie-tel';
    fenetre.innerHTML = `
        <h2>Enregistrer dans ta galerie</h2>
        <p class="galerie-tel__texte" aria-live="polite"></p>
        <progress max="1" value="0"></progress>
        <button class="bouton galerie-tel__action" type="button" disabled></button>
        <button class="galerie-tel__zip" type="button">Plutôt un fichier .zip</button>
        <button class="galerie-tel__fermer" type="button" aria-label="Fermer">×</button>`;
    document.body.append(fenetre);
    const texte = fenetre.querySelector('.galerie-tel__texte');
    const barre = fenetre.querySelector('progress');
    const action = fenetre.querySelector('.galerie-tel__action');
    const controle = new AbortController();
    let rang = 0;
    let fichiers = [];

    const fermer = () => { controle.abort(); fenetre.close(); };
    fenetre.addEventListener('close', () => { controle.abort(); fenetre.remove(); });
    fenetre.querySelector('.galerie-tel__fermer').addEventListener('click', fermer);
    fenetre.querySelector('.galerie-tel__zip').addEventListener('click', () => { fermer(); versLeZip(); });

    const suite = paquets.length > 1 ? () => ` (paquet ${rang + 1} sur ${paquets.length})` : () => '';

    async function preparer() {
        const paquet = paquets[rang];
        fichiers = [];
        action.disabled = true;
        action.textContent = 'Préparation…';
        barre.value = 0;
        try {
            for (const [i, { uuid }] of paquet.entries()) {
                texte.textContent = `Préparation des photos${suite()} : ${i + 1} sur ${paquet.length}`;
                const reponse = await fetch(`${base}/photos/${encodeURIComponent(uuid)}/original`, { signal: controle.signal });
                if (!reponse.ok) continue;
                const type = reponse.headers.get('Content-Type')?.split(';')[0] || 'image/jpeg';
                fichiers.push(new File([await reponse.blob()], nomDuFichier(reponse.headers.get('Content-Disposition'), uuid, type), { type }));
                barre.value = (i + 1) / paquet.length;
            }
        } catch (erreur) {
            if (erreur.name === 'AbortError') return;
            texte.textContent = 'La connexion a coupé. Réessaie, ou prends le fichier .zip.';
            action.disabled = false;
            action.textContent = 'Réessayer';
            action.onclick = preparer;
            return;
        }
        const n = fichiers.length;
        texte.textContent = n ? `Prêt${suite()}. Choisis « Enregistrer ${n > 1 ? 'les images' : 'l’image'} » dans le menu qui s’ouvre.`
            : 'Ces photos ne sont plus disponibles.';
        action.disabled = n === 0;
        action.textContent = `Enregistrer ${n} photo${n > 1 ? 's' : ''}`;
        action.onclick = partager;
    }

    async function partager() {
        try {
            await navigator.share({ files: fichiers });
        } catch (erreur) {
            // Menu fermé sans choisir : le même paquet reste prêt.
            if (erreur.name === 'AbortError') return;
            texte.textContent = 'Le téléphone a refusé l’envoi. Prends plutôt le fichier .zip.';
            return;
        }
        rang += 1;
        if (rang < paquets.length) { preparer(); return; }
        fichiers = [];
        texte.textContent = 'C’est fait : tes photos sont dans ta galerie.';
        barre.value = 1;
        action.textContent = 'Terminer';
        action.onclick = fermer;
    }

    fenetre.showModal();
    preparer();
}
