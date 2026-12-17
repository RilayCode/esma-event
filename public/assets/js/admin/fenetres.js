/*
 * Les fenêtres de l'admin : formulaires en popup et confirmations en popup, ouvertes et fermées en douceur.
 *
 * - Un bouton [data-fenetre="id"] ouvre la <dialog class="fenetre" id="id">. S'il porte data-action, data-valeur
 *   ou data-titre, la fenêtre est préremplie (même fenêtre pour renommer chaque établissement).
 * - Un formulaire [data-confirmer="Question ?"] demande confirmation dans une fenêtre avant de partir
 *   (data-confirmer-texte, data-confirmer-bouton, data-confirmer-danger pour la nuancer).
 * - confirmer({ titre, texte, bouton, danger }) renvoie une promesse : true si l'admin confirme.
 */

const calme = matchMedia('(prefers-reduced-motion: reduce)');

/** Ferme une fenêtre après sa petite animation de sortie. */
export function fermer(fenetre, valeur = '') {
    if (!fenetre.open || fenetre.classList.contains('fenetre--sortie')) return;
    if (calme.matches) {
        fenetre.close(valeur);
        return;
    }
    fenetre.classList.add('fenetre--sortie');
    const finir = () => {
        fenetre.classList.remove('fenetre--sortie');
        fenetre.close(valeur);
    };
    fenetre.addEventListener('animationend', finir, { once: true });
    setTimeout(() => { if (fenetre.open) finir(); }, 300);
}

/** Ouvre une fenêtre, la page derrière ne bouge plus, le premier champ prend la main. */
export function ouvrir(fenetre) {
    if (fenetre.open) return;
    fenetre.showModal();
    const champ = fenetre.querySelector('input:not([type=hidden]):not([disabled]), textarea, select');
    if (champ) {
        champ.focus();
        if (champ.select && champ.value) champ.select();
    } else {
        fenetre.querySelector('[data-valider]')?.focus();
    }
}

function brancher(fenetre) {
    if (fenetre.dataset.branchee) return;
    fenetre.dataset.branchee = '1';
    // Un clic sur le voile ou Échap ferme, avec l'animation. Un clic sur le voile ne perd jamais une saisie en cours.
    fenetre.addEventListener('input', () => { fenetre.dataset.modifiee = '1'; });
    fenetre.addEventListener('click', (e) => { if (e.target === fenetre && !fenetre.dataset.modifiee) fermer(fenetre); });
    fenetre.addEventListener('close', () => { delete fenetre.dataset.modifiee; });
    for (const formulaire of fenetre.querySelectorAll('form[data-json]')) formulaire.addEventListener('submit', envoyerEnJson);
    fenetre.addEventListener('cancel', (e) => {
        e.preventDefault();
        fermer(fenetre);
    });
    for (const bouton of fenetre.querySelectorAll('[data-fermer]')) bouton.addEventListener('click', () => fermer(fenetre));
    // Une fois envoyé, le bouton montre que ça part et ne peut pas partir deux fois.
    for (const formulaire of fenetre.querySelectorAll('form[method=post]')) {
        formulaire.addEventListener('submit', (e) => {
            if (e.defaultPrevented) return;
            const bouton = e.submitter ?? formulaire.querySelector('button:not([type=button])');
            setTimeout(() => {
                if (!bouton) return;
                bouton.disabled = true;
                bouton.dataset.texte ??= bouton.textContent;
                bouton.textContent = 'Un instant…';
            });
        });
    }
}

for (const fenetre of document.querySelectorAll('dialog.fenetre')) brancher(fenetre);

document.addEventListener('click', (e) => {
    const declencheur = e.target.closest('[data-fenetre]');
    if (!declencheur) return;
    const fenetre = document.getElementById(declencheur.dataset.fenetre);
    if (!fenetre) return;
    e.preventDefault();
    brancher(fenetre);
    const formulaire = fenetre.querySelector('form');
    if (formulaire) {
        formulaire.reset();
        effacerErreurs(formulaire);
        for (const bouton of formulaire.querySelectorAll('button[data-texte]')) {
            bouton.disabled = false;
            bouton.textContent = bouton.dataset.texte;
        }
        if (declencheur.dataset.action) formulaire.action = declencheur.dataset.action;
        const champ = formulaire.querySelector('[data-champ-valeur]');
        if (champ && declencheur.dataset.valeur !== undefined) champ.value = declencheur.dataset.valeur;
    }
    const titre = fenetre.querySelector('[data-fenetre-titre]');
    if (titre && declencheur.dataset.titre) titre.textContent = declencheur.dataset.titre;
    ouvrir(fenetre);
});

// ——— Formulaires qui restent dans leur fenêtre ———
// Le serveur répond en JSON : { vers } si c'est bon, { erreurs: { champ: message } } sinon. Les erreurs s'affichent sous
// chaque champ, sans fermer la fenêtre ni perdre la saisie.

function effacerErreurs(formulaire) {
    for (const message of formulaire.querySelectorAll('.champ__erreur')) message.remove();
    for (const champ of formulaire.querySelectorAll('[aria-invalid]')) {
        champ.removeAttribute('aria-invalid');
        champ.removeAttribute('aria-describedby');
    }
    const generale = formulaire.querySelector('[data-erreur-generale]');
    if (generale) generale.textContent = '';
}

function montrerErreurs(formulaire, erreurs) {
    let premier = null;
    for (const [nom, texte] of Object.entries(erreurs)) {
        const champ = formulaire.elements[nom];
        if (!champ) continue;
        const id = `erreur-fenetre-${nom}`;
        const message = document.createElement('em');
        message.className = 'champ__erreur';
        message.id = id;
        message.textContent = texte;
        champ.after(message);
        champ.setAttribute('aria-invalid', 'true');
        champ.setAttribute('aria-describedby', id);
        premier ??= champ;
    }
    premier?.focus();
}

async function envoyerEnJson(e) {
    e.preventDefault();
    const formulaire = e.currentTarget;
    const bouton = formulaire.querySelector('button:not([type=button])');
    const texte = bouton.textContent;
    effacerErreurs(formulaire);
    bouton.disabled = true;
    bouton.textContent = 'Un instant…';
    const champs = new FormData(formulaire);
    champs.set('fenetre', '1');
    let reponse;
    let json = {};
    try {
        reponse = await fetch(formulaire.action, { method: 'POST', body: champs, headers: { Accept: 'application/json' } });
        json = await reponse.json().catch(() => ({}));
    } catch {
        reponse = null;
    }
    if (reponse?.ok && json.vers) {
        location.assign(json.vers);
        return;
    }
    bouton.disabled = false;
    bouton.textContent = texte;
    // Session expirée : le serveur a renvoyé vers la connexion.
    if (reponse?.redirected && !json.vers) {
        location.assign(reponse.url);
        return;
    }
    if (json.erreurs) {
        montrerErreurs(formulaire, json.erreurs);
        return;
    }
    const generale = formulaire.querySelector('[data-erreur-generale]');
    const message = reponse === null ? 'La connexion est coupée. Réessaie dans un instant.'
        : json.erreur ?? 'Le serveur a rencontré un problème. Recharge la page puis recommence.';
    if (generale) generale.textContent = message;
}

// ——— Confirmation ———

let boite;
function boiteConfirmation() {
    if (boite) return boite;
    boite = document.createElement('dialog');
    boite.className = 'fenetre fenetre--confirmation';
    boite.setAttribute('aria-labelledby', 'confirmation-titre');
    boite.setAttribute('aria-describedby', 'confirmation-texte');
    boite.innerHTML = `
        <form method="dialog">
            <span class="fenetre__signe" aria-hidden="true"></span>
            <h2 id="confirmation-titre"></h2>
            <p id="confirmation-texte"></p>
            <div class="fenetre__actions">
                <button class="bouton bouton--creme" value="non" data-fermer type="button">Annuler</button>
                <button class="bouton" value="oui" data-valider></button>
            </div>
        </form>`;
    document.body.append(boite);
    brancher(boite);
    boite.querySelector('form').addEventListener('submit', (e) => {
        e.preventDefault();
        fermer(boite, 'oui');
    });
    return boite;
}

export function confirmer({ titre, texte = '', bouton = 'Confirmer', danger = false }) {
    const fenetre = boiteConfirmation();
    fenetre.querySelector('h2').textContent = titre;
    const paragraphe = fenetre.querySelector('p');
    paragraphe.textContent = texte;
    paragraphe.hidden = texte === '';
    const valider = fenetre.querySelector('[data-valider]');
    valider.textContent = bouton;
    valider.className = `bouton ${danger ? 'bouton--supprimer' : 'bouton--nuit'}`;
    fenetre.classList.toggle('fenetre--danger', danger);
    fenetre.returnValue = '';
    ouvrir(fenetre);
    // Pour ce qui efface, la touche Entrée ne doit pas suffire : c'est « Annuler » qui a la main.
    if (danger) fenetre.querySelector('[data-fermer]').focus();
    return new Promise((resoudre) => {
        fenetre.addEventListener('close', () => resoudre(fenetre.returnValue === 'oui'), { once: true });
    });
}

// Les formulaires à confirmer : la fenêtre d'abord, l'envoi ensuite (avec le bouton qui a été cliqué).
document.addEventListener('submit', async (e) => {
    const formulaire = e.target;
    if (!formulaire.matches('form[data-confirmer]') || formulaire.dataset.confirme === '1') return;
    e.preventDefault();
    const { confirmer: titre, confirmerTexte: texte, confirmerBouton: bouton, confirmerDanger } = formulaire.dataset;
    const oui = await confirmer({ titre, texte, bouton: bouton ?? 'Confirmer', danger: confirmerDanger !== undefined });
    if (!oui) return;
    formulaire.dataset.confirme = '1';
    const envoyeur = e.submitter;
    formulaire.requestSubmit(envoyeur && envoyeur.form === formulaire ? envoyeur : undefined);
    if (envoyeur) setTimeout(() => { envoyeur.disabled = true; });
});
