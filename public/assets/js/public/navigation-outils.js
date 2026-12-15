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

/**
 * Les étapes de la pastille du menu qui glisse comme une goutte, d'un rectangle `de` à un rectangle `vers`
 * ({ x, y, l, h }, relatifs au menu). Le bord avant file jusqu'au bout de l'onglet visé pendant que le bord arrière
 * traîne (la goutte s'étire et s'amincit), puis l'arrière rattrape, dépasse à peine et se pose.
 * Chaque étape porte son `offset` (0 à 1) pour Element.animate.
 */
export function etapesGoutte(de, vers) {
    const pose = (r, offset) => ({ ...r, offset });
    if (!de || (de.x === vers.x && de.l === vers.l && de.y === vers.y)) return [pose(vers, 0), pose(vers, 1)];
    const droite = vers.x > de.x;
    const trainee = 0.18;
    const gauche = droite ? de.x + (vers.x - de.x) * trainee : vers.x;
    const fin = droite ? vers.x + vers.l : de.x + de.l + (vers.x + vers.l - (de.x + de.l)) * trainee;
    const milieu = (de.y + de.h / 2 + vers.y + vers.h / 2) / 2;
    const h = Math.min(de.h, vers.h) * 0.84;
    const pas = droite ? 3 : -3;
    return [
        pose(de, 0),
        pose({ x: gauche, y: milieu - h / 2, l: fin - gauche, h }, 0.45),
        pose({ x: vers.x + pas, y: vers.y, l: vers.l, h: vers.h }, 0.8),
        pose(vers, 1),
    ];
}

/** Durée du glissement, plus longue pour un long trajet, sans jamais traîner. */
export const dureeGoutte = (de, vers) => (de ? Math.round(380 + Math.min(Math.abs(vers.x - de.x), 320) * 0.55) : 0);
