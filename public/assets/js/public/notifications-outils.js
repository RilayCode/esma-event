// Calcul des notifications, dans l'appareil : sans navigateur, testé sous Node (tests/js/notifications-outils.test.mjs).
// Le fil vient du serveur (le même pour tout le monde) ; ce qui est lu ou déjà annoncé est retenu ici seulement.

const SEPT_JOURS = 7 * 86400;

/**
 * Les nouveautés pas encore lues : plus récentes que la dernière visite de la page Nouveautés (`vues`),
 * ou de moins de sept jours si on ne l'a jamais ouverte. Tout est en secondes.
 */
export const nonLues = (fil, vues, maintenant = Date.now() / 1000) => fil.filter((n) => n.ts > (vues ?? maintenant - SEPT_JOURS));

/** Parmi les non-lues, celles qu'aucun message d'arrivée n'a encore montrées. */
export const aAnnoncer = (lues, annoncees) => lues.filter((n) => n.ts > (annoncees ?? 0));

/** Le chiffre du badge : rien à zéro, « 9+ » au-delà de neuf. */
export const chiffre = (n) => (n <= 0 ? '' : n > 9 ? '9+' : String(n));

/** Le texte du message d'arrivée : la plus récente des nouveautés, et combien d'autres l'accompagnent. */
export function message(nouvelles) {
    const [premiere, ...autres] = [...nouvelles].sort((a, b) => b.ts - a.ts);
    if (!premiere) return null;
    const genre = premiere.type === 'photos'
        ? `${premiere.nb} nouvelle${premiere.nb > 1 ? 's' : ''} photo${premiere.nb > 1 ? 's' : ''}`
        : 'Nouvel événement';
    const suite = autres.length ? `et ${autres.length} autre${autres.length > 1 ? 's' : ''} nouveauté${autres.length > 1 ? 's' : ''}` : '';
    return { genre, titre: premiere.titre, suite, lien: premiere.lien, miniature: premiere.miniature, couleur: premiere.couleur };
}
