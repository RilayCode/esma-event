/** Fonctions sans navigateur de la page « Me retrouver » : testées sous Node (tests/js/selfie-outils.test.mjs). */

/** Le moteur n'a pas besoin de plus : réduire avant l'envoi accélère tout et n'envoie pas plus que nécessaire. */
export const COTE_MAX = 1280;

/** Taille réduite qui garde les proportions, sans jamais agrandir. */
export function reduire(largeur, hauteur, cote = COTE_MAX) {
    const k = Math.min(1, cote / Math.max(largeur, hauteur));
    return { largeur: Math.round(largeur * k), hauteur: Math.round(hauteur * k) };
}

/** Luminosité moyenne (0 à 255) de pixels RGBA, en ne lisant qu'un pixel sur `pas`. */
export function luminance(pixels, pas = 4) {
    let somme = 0;
    let n = 0;
    for (let i = 0; i < pixels.length; i += 4 * pas) {
        somme += 0.2126 * pixels[i] + 0.7152 * pixels[i + 1] + 0.0722 * pixels[i + 2];
        n++;
    }
    return n ? somme / n : 0;
}

/** Écart moyen (0 à 255) entre deux images de même taille : sert à savoir si la personne bouge. */
export function mouvement(a, b, pas = 4) {
    if (!a || !b || a.length !== b.length) return 255;
    let somme = 0;
    let n = 0;
    for (let i = 0; i < a.length; i += 4 * pas) {
        somme += Math.abs(a[i] - b[i]) + Math.abs(a[i + 1] - b[i + 1]) + Math.abs(a[i + 2] - b[i + 2]);
        n++;
    }
    return n ? somme / (3 * n) : 0;
}

export const SEUIL_SOMBRE = 55;
export const SEUIL_BOUGE = 14;

/** Le conseil affiché sous l'ovale pendant le cadrage. */
export function conseil({ lumiere, bouge }) {
    if (lumiere < SEUIL_SOMBRE) return { code: 'sombre', texte: 'Trop sombre : rapproche-toi d’une lumière' };
    if (bouge > SEUIL_BOUGE) return { code: 'bouge', texte: 'Ne bouge plus…' };
    return { code: 'pret', texte: 'Parfait, on y va' };
}

/** « data:image/jpeg;base64,AAA » → « AAA ». */
export function sansPrefixe(dataUrl) {
    const i = dataUrl.indexOf(',');
    return i >= 0 ? dataUrl.slice(i + 1) : dataUrl;
}

const CODES_SELFIE = ['aucun_visage', 'plusieurs_visages', 'images_differentes', 'image_illisible'];

/** Quelle carte montrer pour une réponse en erreur, et avec quel texte du serveur (null : garder celui de la page). */
export function carteErreur(statut, corps) {
    const erreur = typeof corps?.erreur === 'string' ? corps.erreur : '';
    if (statut === 422 && CODES_SELFIE.includes(erreur)) return { cas: erreur, texte: null };
    if (statut === 429) return { cas: 'pause', texte: erreur || 'Réessaie dans quelques minutes.' };
    if (statut === 503 || statut === 0 || statut >= 500) return { cas: 'indisponible', texte: null };
    return { cas: 'refuse', texte: erreur || 'Recharge la page, puis réessaie.' };
}

export function pluriel(n, mot) {
    return `${n} ${mot}${n > 1 ? 's' : ''}`;
}

/** Le titre des résultats : « On t'a trouvé sur 23 photos » / « dans 3 événements ». */
export function resume(reponse) {
    const evenements = reponse.evenements?.length ?? 0;
    return {
        titre: `On t’a trouvé sur ${pluriel(reponse.total ?? 0, 'photo')}`,
        sousTitre: `dans ${pluriel(evenements, 'événement')}`,
    };
}

/** « 12 photos · 12 déc. » */
export function details(evenement) {
    return [pluriel(evenement.photos.length, 'photo'), evenement.jour].filter(Boolean).join(' · ');
}

/** Les vignettes montrées dans la carte d'un événement, et combien restent cachées (« +9 »). */
export function apercu(photos, nombre = 3) {
    return { visibles: photos.slice(0, nombre), reste: Math.max(0, photos.length - nombre) };
}

/** Le texte après « Ne plus apparaître ». */
export function texteRetrait(photos) {
    const futur = 'Les prochaines photos publiées ne te feront plus ressortir dans la recherche.';
    if (!photos) return `On n’a trouvé ton visage sur aucune photo publiée. ${futur}`;
    return `Ton visage n’est plus reconnu sur ${pluriel(photos, 'photo')}. ${futur}`;
}
