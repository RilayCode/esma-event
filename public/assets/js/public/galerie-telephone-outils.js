// Calculs purs de l'enregistrement direct dans la galerie du téléphone (galerie-telephone.js).

/** Un paquet est partagé d'un seul geste : au plus 20 photos et 60 Mo, pour ne pas saturer la mémoire du téléphone. */
export const PHOTOS_PAR_PAQUET = 20;
export const POIDS_PAR_PAQUET = 60e6;
/** Comme les archives : 100 photos par « lot ». */
export const PHOTOS_PAR_LOT = 100;

/** @param {{poids: number}[]} photos */
export function decouper(photos, maxPhotos = PHOTOS_PAR_PAQUET, maxPoids = POIDS_PAR_PAQUET) {
    const paquets = [];
    let courant = [];
    let poids = 0;
    for (const photo of photos) {
        if (courant.length && (courant.length >= maxPhotos || poids + photo.poids > maxPoids)) {
            paquets.push(courant);
            courant = [];
            poids = 0;
        }
        courant.push(photo);
        poids += photo.poids;
    }
    if (courant.length) paquets.push(courant);
    return paquets;
}

/** Les photos qu'un formulaire « .zip » demande : la sélection (« photos »), sinon la tranche de son « lot ». */
export function uuidsDemandes({ photos = '', lot = '' }, grille) {
    const choisies = String(photos).split(',').map((u) => u.trim()).filter(Boolean);
    if (choisies.length) return choisies;
    const rang = Number(lot);
    return rang > 0 ? grille.slice((rang - 1) * PHOTOS_PAR_LOT, rang * PHOTOS_PAR_LOT) : [];
}

/** Le nom annoncé par le serveur (Content-Disposition), réduit à un simple nom de fichier. */
export function nomDuFichier(disposition, uuid, type) {
    const nom = /filename="([^"]+)"/.exec(disposition ?? '')?.[1]?.split(/[\\/]/).pop();
    return nom || `ESMA-${uuid}.${type === 'image/png' ? 'png' : 'jpg'}`;
}
