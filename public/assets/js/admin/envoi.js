import { annoncer, appeler, csrf, donnees, el, ErreurApi } from './commun.js';
import { decouper, dureeRestante, morceauxRestants, poids, sha1, trierFichiers } from './envoi-outils.js';

const reglages = donnees('reglages-envoi');
const EN_PARALLELE = 3;
const PAUSES = [1000, 3000, 9000];
const VISIBLES = 7;
const SEGMENTS = 48;

const $ = (nom) => document.querySelector(`[data-${nom}]`);
const depot = $('depot');
const fichiers = [];      // { fichier, etat, envoye, ligne… } dans l'ordre d'ajout
const ignores = [];
let actifs = 0;
let arrete = false;
let toutVoir = false;
let debut = 0;
let octetsEnvoyes = 0;    // réellement passés sur le réseau, pour estimer la durée

// ——— Choix des fichiers ———

$('dossier').addEventListener('change', (e) => { ajouter([...e.target.files]); e.target.value = ''; });
$('photos').addEventListener('change', (e) => { ajouter([...e.target.files]); e.target.value = ''; });

// Lâcher un fichier à côté de la zone ne doit pas faire quitter la page.
for (const type of ['dragover', 'drop']) window.addEventListener(type, (e) => e.preventDefault());
let survols = 0;
depot.addEventListener('dragenter', () => { survols++; depot.classList.add('survol'); });
depot.addEventListener('dragleave', () => { if (--survols === 0) depot.classList.remove('survol'); });
depot.addEventListener('drop', async (e) => {
    survols = 0;
    depot.classList.remove('survol');
    const entrees = [...e.dataTransfer.items].map((i) => i.webkitGetAsEntry?.()).filter(Boolean);
    ajouter(entrees.length > 0 ? (await Promise.all(entrees.map(parcourir))).flat() : [...e.dataTransfer.files]);
});

async function parcourir(entree) {
    if (entree.isFile) return [await new Promise((ok, ko) => entree.file(ok, ko))];
    const lecteur = entree.createReader();
    const trouves = [];
    // readEntries rend 100 éléments au plus par appel.
    for (;;) {
        const lot = await new Promise((ok, ko) => lecteur.readEntries(ok, ko));
        if (lot.length === 0) break;
        trouves.push(...(await Promise.all(lot.map(parcourir))).flat());
    }
    return trouves;
}

function ajouter(nouveaux) {
    const tri = trierFichiers(nouveaux, reglages.tailleMax);
    ignores.push(...tri.ignores);
    const connus = new Set(fichiers.map(({ fichier }) => cle(fichier)));
    for (const fichier of tri.gardes) {
        if (!connus.has(cle(fichier))) fichiers.push({ fichier, etat: 'file', envoye: 0 });
    }
    afficherIgnores();
    if (tri.gardes.length === 0) {
        annoncer(nouveaux.length === 0 ? 'Ce dossier est vide.' : 'Aucune photo JPEG ou PNG dans ce dossier.', true);
        return;
    }
    if (actifs === 0) { debut = performance.now(); octetsEnvoyes = 0; }
    arrete = false;
    lancer();
    afficher();
}

const cle = (f) => `${f.webkitRelativePath || f.name}|${f.size}|${f.lastModified}`;

// ——— Envoi ———

function lancer() {
    while (actifs < EN_PARALLELE && !arrete) {
        const suivant = fichiers.find((f) => f.etat === 'file');
        if (!suivant) break;
        actifs++;
        suivant.etat = 'envoi';
        envoyer(suivant)
            .catch((erreur) => {
                if (erreur.sessionPerdue) return perdreSession(suivant);
                // Refusée pour de bon (fausse photo, par exemple) : la renvoyer n'y changerait rien.
                if (erreur.statut === 422) {
                    fichiers.splice(fichiers.indexOf(suivant), 1);
                    ignores.push({ nom: suivant.fichier.name, raison: erreur.message });
                    return afficherIgnores();
                }
                suivant.etat = 'echec';
                suivant.erreur = erreur.message;
            })
            .finally(() => { actifs--; lancer(); afficher(); });
    }
}

async function envoyer(f) {
    let tampon = await avecReprises(() => f.fichier.arrayBuffer().catch(() => {
        throw new ErreurApi('Fichier illisible ou déplacé.', 400);
    }));
    f.sha1 ??= await sha1(tampon);
    tampon = null;
    const { fichiers: [reponse] } = await avecReprises(() => appeler(`${reglages.api}/preparer`, {
        corps: { fichiers: [{ nom: f.fichier.name, taille: f.fichier.size, sha1: f.sha1 }] },
    }), f);
    if (reponse.etat === 'refuse') throw new ErreurApi(reponse.raison, 422);
    if (reponse.etat === 'deja_la') {
        f.etat = 'deja_la';
        f.envoye = f.fichier.size;
        return;
    }
    const morceaux = decouper(f.fichier.size, reglages.tailleMorceau);
    const restants = morceauxRestants(morceaux, reponse.morceaux_recus);
    // Tous les morceaux sont là mais la photo n'a pas été terminée : renvoyer le dernier la termine.
    if (restants.length === 0) restants.push(morceaux.at(-1));
    f.envoye = f.fichier.size - restants.reduce((s, m) => s + m.fin - m.debut, 0);
    for (const m of restants) {
        const avant = f.envoye;
        await avecReprises(() => { f.envoye = avant; return envoyerMorceau(f, m, morceaux.length, avant); }, f);
    }
    f.envoye = f.fichier.size;
    f.etat = 'termine';
}

/** XMLHttpRequest, car fetch ne dit pas où en est un envoi. */
function envoyerMorceau(f, { index, debut: de, fin }, total, avant) {
    return new Promise((ok, ko) => {
        const corps = new FormData();
        corps.append('sha1', f.sha1);
        corps.append('index', index);
        corps.append('total', total);
        corps.append('morceau', f.fichier.slice(de, fin));
        const xhr = new XMLHttpRequest();
        xhr.open('POST', `${reglages.api}/morceau`);
        xhr.setRequestHeader('X-CSRF', csrf);
        xhr.responseType = 'json';
        xhr.timeout = 180_000;
        xhr.upload.onprogress = (e) => {
            const envoye = avant + Math.min(e.loaded, fin - de);
            octetsEnvoyes += Math.max(0, envoye - f.envoye);
            f.envoye = envoye;
            afficher();
        };
        xhr.onload = () => (xhr.status === 200 ? ok() : ko(new ErreurApi(xhr.response?.erreur ?? 'Le serveur a rencontré un problème.', xhr.status)));
        xhr.onerror = xhr.ontimeout = () => ko(new ErreurApi('La connexion est coupée.', 0));
        xhr.send(corps);
    });
}

async function avecReprises(action, f = null) {
    for (let essai = 0; ; essai++) {
        try {
            const resultat = await action();
            if (f) f.attente = false;
            return resultat;
        } catch (erreur) {
            if (erreur.definitive) throw erreur;
            // Hors connexion, on attend son retour sans compter les essais.
            if (!navigator.onLine) {
                if (f) f.attente = true;
                afficher();
                await new Promise((ok) => window.addEventListener('online', ok, { once: true }));
                essai = -1;
                continue;
            }
            if (essai >= PAUSES.length) throw erreur;
            if (f) f.attente = true;
            afficher();
            await new Promise((ok) => setTimeout(ok, PAUSES[essai]));
        }
    }
}

function perdreSession(f) {
    f.etat = 'file';
    if (arrete) return;
    arrete = true;
    annoncer('Ta session a expiré. Reconnecte-toi, puis redonne le même dossier : l’envoi reprendra.', true);
    setTimeout(() => { location.href = reglages.connexion; }, 4000);
}

$('reessayer').addEventListener('click', () => {
    for (const f of fichiers) if (f.etat === 'echec') { f.etat = 'file'; f.envoye = 0; }
    debut = performance.now();
    octetsEnvoyes = 0;
    lancer();
    afficher();
});
window.addEventListener('beforeunload', (e) => { if (actifs > 0 && !arrete) e.preventDefault(); });

// ——— Affichage ———

const segments = $('segments');
for (let i = 0; i < SEGMENTS; i++) segments.append(el('i', { style: `height:${56 + ((i * 37) % 45)}%` }));
$('voir-tout').addEventListener('click', () => { toutVoir = true; afficher(); });

let prevu = false;
function afficher() {
    if (prevu) return;
    prevu = true;
    requestAnimationFrame(() => { prevu = false; dessiner(); });
}

const FINIS = ['termine', 'deja_la'];
const PRIORITE = { envoi: 0, echec: 1, file: 3, termine: 2, deja_la: 2 };

function dessiner() {
    if (fichiers.length === 0) {
        for (const nom of ['global', 'voir-tout']) $(nom).hidden = true;
        $('fichiers').replaceChildren();
        $('fichiers-vide').hidden = false;
        $('compte').textContent = 'aucun pour l’instant';
        return;
    }
    const faits = fichiers.filter((f) => FINIS.includes(f.etat)).length;
    const echecs = fichiers.filter((f) => f.etat === 'echec').length;
    const total = fichiers.reduce((s, f) => s + f.fichier.size, 0);
    const envoye = fichiers.reduce((s, f) => s + f.envoye, 0);
    const pourcent = faits === fichiers.length ? 100 : Math.min(99, Math.floor((100 * envoye) / total));
    const fini = actifs === 0 && !fichiers.some((f) => f.etat === 'file');
    const vitesse = octetsEnvoyes / ((performance.now() - debut) / 1000);

    $('global').hidden = false;
    $('faits').textContent = faits;
    $('total').textContent = fichiers.length;
    $('pourcent').textContent = `${pourcent} %`;
    $('etape').textContent = fini ? (echecs > 0 ? 'Envoi terminé avec des échecs' : 'Envoi terminé') : 'Envoi en cours';
    $('detail').textContent = fini
        ? (echecs > 0 ? `${echecs} photo${echecs > 1 ? 's' : ''} à renvoyer.` : 'Tout est arrivé. Le traitement a commencé.')
        : fichiers.some((f) => f.attente)
            ? 'Connexion instable : on réessaie tout seul.'
            : [`${poids(envoye)} sur ${poids(total)}`, octetsEnvoyes > 0 ? dureeRestante((total - envoye) / vitesse) : ''].filter(Boolean).join(' · ');
    $('suite').hidden = !fini;
    $('reessayer').hidden = echecs === 0;
    segments.setAttribute('aria-valuenow', pourcent);
    [...segments.children].forEach((s, i) => s.classList.toggle('fait', i < Math.round((SEGMENTS * pourcent) / 100)));

    const tries = fichiers.map((f, i) => [f, i]).sort(([a, i], [b, j]) => PRIORITE[a.etat] - PRIORITE[b.etat] || (a.etat === 'file' ? i - j : j - i)).map(([f]) => f);
    const montres = toutVoir ? fichiers : tries.slice(0, VISIBLES);
    $('fichiers-vide').hidden = true;
    $('compte').textContent = `${montres.length} sur ${fichiers.length}`;
    $('voir-tout').hidden = toutVoir || fichiers.length <= VISIBLES;
    $('voir-tout').textContent = `Voir les ${fichiers.length - VISIBLES} autres`;
    const lignes = montres.map(dessinerLigne);
    const liste = $('fichiers');
    if (lignes.length !== liste.children.length || lignes.some((l, i) => liste.children[i] !== l)) liste.replaceChildren(...lignes);
}

const STATUTS = { termine: 'Terminé', deja_la: 'Déjà là', file: 'En file…', echec: 'Échec' };

function dessinerLigne(f) {
    if (!f.ligne) {
        f.vignette = el('span.vignette', {}, el('img', { alt: '' }));
        f.piste = el('i');
        f.statut = el('em');
        f.note = el('small');
        f.ligne = el('li.fichier', {}, f.vignette, el('span.fichier__nom', {}, el('strong', { title: f.fichier.name }, f.fichier.name), el('span.piste', {}, f.piste), f.note), f.statut);
        previsualiser(f);
    }
    const p = Math.floor((100 * f.envoye) / f.fichier.size);
    f.ligne.dataset.etat = f.etat;
    f.ligne.style.setProperty('--p', p);
    f.statut.textContent = f.etat === 'envoi' ? `${p} %` : STATUTS[f.etat];
    f.note.textContent = f.etat === 'echec' ? f.erreur : '';
    return f.ligne;
}

// Une seule photo décodée à la fois : 300 photos de 20 Mo satureraient la mémoire.
let fileApercus = Promise.resolve();
function previsualiser(f) {
    fileApercus = fileApercus.then(async () => {
        const image = await createImageBitmap(f.fichier, { resizeWidth: 96, resizeQuality: 'medium' });
        const toile = new OffscreenCanvas(image.width, image.height);
        toile.getContext('2d').drawImage(image, 0, 0);
        image.close();
        f.vignette.firstChild.src = URL.createObjectURL(await toile.convertToBlob({ type: 'image/jpeg', quality: 0.7 }));
    }).catch(() => {});
}

function afficherIgnores() {
    const boite = $('ignores');
    boite.hidden = ignores.length === 0;
    boite.querySelector('h2').textContent = `${ignores.length} fichier${ignores.length > 1 ? 's' : ''} ignoré${ignores.length > 1 ? 's' : ''}`;
    boite.querySelector('ul').replaceChildren(...ignores.map(({ nom, raison }) => el('li', {}, `${nom} — ${raison}`)));
}
