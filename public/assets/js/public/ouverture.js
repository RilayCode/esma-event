// Écran d'ouverture : le logo ESMA, une seule fois par visite (styles dans fluidite.css).
// Ce module bloque le premier rendu (importé par transitions.js) : la classe est posée avant que la page s'affiche,
// donc ni éclair de contenu avant le logo, ni logo sur les pages suivantes. L'écran ne bloque jamais les clics.
const racine = document.documentElement;
const calme = matchMedia('(prefers-reduced-motion: reduce)').matches;

try {
    // Une page préparée d'avance n'est pas encore vue : elle ne compte pas comme l'arrivée.
    if (!document.prerendering && !calme && !sessionStorage.getItem('esma-ouverture')) {
        sessionStorage.setItem('esma-ouverture', '1');
        racine.classList.add('ouverture-joue');
        setTimeout(() => racine.classList.remove('ouverture-joue'), 1400);
    }
} catch {
    // Stockage refusé (navigation privée stricte) : pas d'écran d'ouverture, le site s'affiche directement.
}
