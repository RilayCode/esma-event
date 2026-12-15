// Même règle que le serveur (EvenementsControleur::titreCompare).
const simplifier = (titre) => titre.replaceAll('’', "'").replace(/\s+/g, ' ').trim().toLowerCase();

/** Vrai si l'admin a bien retapé le titre : majuscules, espaces en trop et forme de l'apostrophe ne comptent pas. */
export const memeTitre = (saisie, titre) => simplifier(saisie) === simplifier(titre);
