/** « 14 Mo », « 1,5 Go »… même écriture que Vue::poids() côté serveur. */
export function poids(octets) {
    const mo = octets / 1048576;
    if (mo >= 1000) return `${(mo / 1024).toFixed(1).replace('.', ',')} Go`;
    return mo >= 1 ? `${Math.round(mo)} Mo` : `${Math.max(1, Math.round(octets / 1024))} Ko`;
}

/**
 * Ce que veut un doigt qui se lève : changer de photo, fermer, ou rien.
 * « axe » vient du début du geste (x, y, ou null si le doigt n'a presque pas bougé). Distances en pixels, durée en ms.
 */
export function issueDuGeste(axe, dx, dy, duree) {
    const franchi = (distance, seuil) => distance > seuil || (distance > 24 && distance / Math.max(1, duree) > .5);
    if (axe === 'y') return franchi(dy, 110) ? 'fermer' : null;
    if (axe !== 'x' || !franchi(Math.abs(dx), 70)) return null;
    return dx < 0 ? 'suivante' : 'precedente';
}

/** Range des photos (largeur / hauteur) dans la colonne la plus courte, en gardant leur ordre. */
export function disposerColonnes(ratios, largeur, nombre, ecart) {
    const l = (largeur - ecart * (nombre - 1)) / nombre;
    const bas = Array(nombre).fill(0);
    const places = ratios.map((ratio) => {
        const c = bas.indexOf(Math.min(...bas));
        const place = { x: c * (l + ecart), y: bas[c], l, h: l / ratio };
        bas[c] += place.h + ecart;
        return place;
    });
    return { places, hauteur: ratios.length ? Math.max(...bas) - ecart : 0 };
}

/** Combien de colonnes pour « Explorer davantage » : 2 sur un téléphone, jusqu'à 6 sur un grand écran. */
export function colonnesExplorer(largeur) {
    return Math.min(6, Math.max(2, Math.round(largeur / 250)));
}

/**
 * Le fond qui centre un visage dans une pastille ronde de « taille » pixels.
 * visage : place en fraction de l'image (x, y, l, h) ; ratio : largeur / hauteur de la photo.
 */
export function cadrageVisage(visage, ratio, taille) {
    const echelle = taille / (Math.max(visage.l * ratio, visage.h) * 1.35);
    const largeur = ratio * echelle;
    const centreX = (visage.x + visage.l / 2) * largeur;
    const centreY = (visage.y + visage.h / 2) * echelle;
    const arrondi = (n) => Math.round(n * 10) / 10;
    return { taille: `${arrondi(largeur)}px ${arrondi(echelle)}px`, position: `${arrondi(taille / 2 - centreX)}px ${arrondi(taille / 2 - centreY)}px` };
}

/** Combien de colonnes pour l'accueil : 2 sur un téléphone, jusqu'à 6 sur un grand écran. */
export function colonnesAccueil(largeur) {
    return Math.min(6, Math.max(2, Math.round(largeur / 230)));
}

/** Une photo de l'accueil a une ligne de légende dessous : son « ratio » de case inclut ce pied. */
export function ratioAvecPied(ratio, largeurColonne, pied) {
    return largeurColonne / (largeurColonne / ratio + pied);
}
