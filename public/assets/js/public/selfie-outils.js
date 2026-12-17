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

/* ---------- Le scanner : consignes en direct (js/public/scan.js) ---------- */

/** Comment une image de `vl` × `vh` remplit une boîte `l` × `h` (object-fit: cover) : échelle et décalage. */
export function couvrir(vl, vh, l, h) {
    const echelle = Math.max(l / vl, h / vh);
    return { echelle, dx: (l - vl * echelle) / 2, dy: (h - vh * echelle) / 2 };
}

/** Ramène un angle (degrés) entre -90 et 90 : un visage vu de face peut sortir à 0 ou à 180 selon le repère. */
const replier = (a) => (a > 90 ? a - 180 : a < -90 ? a + 180 : a);

/**
 * Les angles de la tête (degrés) depuis la matrice 4 × 4 de MediaPipe (16 nombres, colonne par colonne) :
 * lacet (gauche-droite), tangage (haut-bas), roulis (tête penchée). 0, 0, 0 : face à l'écran.
 */
export function angles(matrice) {
    const r = (ligne, colonne) => matrice[colonne * 4 + ligne];
    const deg = 180 / Math.PI;
    return {
        lacet: replier(Math.atan2(-r(2, 0), Math.hypot(r(2, 1), r(2, 2))) * deg),
        tangage: replier(Math.atan2(r(2, 1), r(2, 2)) * deg),
        roulis: replier(Math.atan2(r(1, 0), r(0, 0)) * deg),
    };
}

/** La boîte d'un visage (x, y, l, h entre 0 et 1, dans l'écran) depuis ses points déjà placés à l'écran. */
export function boite(points) {
    let [x0, y0, x1, y1] = [Infinity, Infinity, -Infinity, -Infinity];
    for (const { x, y } of points) {
        x0 = Math.min(x0, x); y0 = Math.min(y0, y);
        x1 = Math.max(x1, x); y1 = Math.max(y1, y);
    }
    return { x: x0, y: y0, l: x1 - x0, h: y1 - y0 };
}

export const LIMITES = { decalage: 0.14, hautCentre: 0.46, decalageVertical: 0.17, petit: 0.3, grand: 0.78, angle: 15 };

/**
 * Le verdict du scanner pour une image : les deux pastilles (position, regard), et la phrase de la bulle.
 * `visage` : boîte à l'écran (0 à 1) ou null ; `tete` : angles ou null ; `nombre` : visages vus ; `lumiere` : 0 à 255.
 */
export function evaluer({ visage, tete, nombre, lumiere }) {
    if (!nombre || !visage) return { position: false, regard: false, code: 'absent', texte: 'Place ton visage dans le cadre' };
    if (nombre > 1) return { position: false, regard: false, code: 'plusieurs', texte: 'Une seule personne dans le cadre' };
    const cx = visage.x + visage.l / 2;
    const cy = visage.y + visage.h / 2;
    let position = { code: 'pret' };
    if (visage.l < LIMITES.petit) position = { code: 'loin', texte: 'Approche-toi un peu' };
    else if (visage.l > LIMITES.grand) position = { code: 'pres', texte: 'Recule un peu' };
    else if (Math.abs(cx - 0.5) > LIMITES.decalage || Math.abs(cy - LIMITES.hautCentre) > LIMITES.decalageVertical) position = { code: 'decentre', texte: 'Centre ton visage dans le cadre' };
    let regard = { code: 'pret' };
    if (tete && Math.abs(tete.roulis) > LIMITES.angle) regard = { code: 'penche', texte: 'Redresse un peu la tête' };
    else if (tete && Math.max(Math.abs(tete.lacet), Math.abs(tete.tangage)) > LIMITES.angle) regard = { code: 'tourne', texte: 'Regarde droit vers l’écran' };
    const bon = { position: position.code === 'pret', regard: regard.code === 'pret' };
    if (!bon.position) return { ...bon, code: position.code, texte: position.texte };
    if (!bon.regard) return { ...bon, code: regard.code, texte: regard.texte };
    if (lumiere !== undefined && lumiere < SEUIL_SOMBRE) return { ...bon, code: 'sombre', texte: 'Trop sombre : rapproche-toi d’une lumière' };
    return { ...bon, code: 'pret', texte: 'Parfait, ne bouge plus…' };
}

/** Le cadre de visée autour d'un visage : un peu plus large que lui, plus haut pour garder front et menton. */
export function visee(visage) {
    if (!visage) return { x: 0.19, y: 0.16, l: 0.62, h: 0.6 };
    const l = visage.l * 1.45;
    const h = visage.h * 1.4;
    return { x: visage.x + visage.l / 2 - l / 2, y: visage.y + visage.h / 2 - h / 2, l, h };
}

/** Combien de temps le visage doit rester bien cadré avant que la photo se prenne toute seule (ms). */
export const MAINTIEN = 900;

/**
 * Prise automatique : `debut` est le moment où tout est devenu bon (ou null). Chaque verdict du scanner le fait
 * avancer ; le moindre écart le remet à zéro. `declencher` dit qu'on a tenu assez longtemps.
 */
export function maintien(debut, pret, maintenant, duree = MAINTIEN) {
    if (!pret) return { debut: null, declencher: false };
    const depart = debut ?? maintenant;
    return { debut: depart, declencher: maintenant - depart >= duree };
}
