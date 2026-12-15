/** Le sens d'un changement de page, d'après le menu : sans navigateur, testé sous Node (tests/js/navigation-outils.test.mjs). */

const EVENEMENT = /\/evenements\/[^/]+\/?$/;

export const estEvenement = (chemin) => EVENEMENT.test(chemin ?? '');

/**
 * Rang d'une adresse dans le menu (`chemins`, dans l'ordre des onglets). La page d'un événement compte comme
 * « Événements », le premier onglet. -1 : l'adresse n'est pas dans le menu.
 */
export function rang(chemin, chemins) {
    if (estEvenement(chemin)) return 0;
    const normaliser = (c) => c.replace(/\/+$/, '') || '/';
    return chemins.map(normaliser).indexOf(normaliser(chemin));
}

/**
 * « avant » ou « arriere » quand on change d'onglet, « entrer » ou « sortir » quand on ouvre un événement ou qu'on
 * en revient, null sinon (même page, ou page hors du menu).
 */
export function sens(de, vers, chemins) {
    if (!de || !vers || de === vers) return null;
    const a = rang(de, chemins);
    const b = rang(vers, chemins);
    if (a < 0 || b < 0) return null;
    if (a === b) {
        if (estEvenement(vers) && !estEvenement(de)) return 'entrer';
        if (estEvenement(de) && !estEvenement(vers)) return 'sortir';
        return null;
    }
    return b > a ? 'avant' : 'arriere';
}
