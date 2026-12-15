// Filtres et « Voir les autres événements » : le contenu change sur place, sans recharger ni remonter en haut.
// Au moindre souci, le lien s'ouvre normalement.
const calme = matchMedia('(prefers-reduced-motion: reduce)');
const CHOIX = '.filtres a, .accueil__pied a, .accueil .message a';
let affichee = location.pathname + location.search;
let demande = null;

async function changer(adresse, garder) {
    demande?.abort();
    const celleCi = demande = new AbortController();
    const ancien = document.querySelector('.accueil');
    ancien.setAttribute('aria-busy', 'true');
    try {
        const reponse = await fetch(adresse, { signal: celleCi.signal });
        if (!reponse.ok) throw new Error(`réponse ${reponse.status}`);
        const nouveau = new DOMParser().parseFromString(await reponse.text(), 'text/html').querySelector('.accueil');
        if (!nouveau) throw new Error('page inattendue');
        const defilement = ancien.querySelector('.filtres')?.scrollLeft ?? 0;
        const remplacer = () => {
            nouveau.classList.add('accueil--change');
            ancien.replaceWith(nouveau);
            if (garder) history.pushState(null, '', adresse);
            affichee = location.pathname + location.search;
            const filtres = nouveau.querySelector('.filtres');
            if (filtres) filtres.scrollLeft = defilement;
            // Le clavier garde sa place : sur le filtre choisi, ou sur le premier dossier.
            (nouveau.querySelector('.filtres a[aria-current]') ?? nouveau.querySelector('.albums a'))?.focus({ preventScroll: true });
        };
        if (document.startViewTransition && !calme.matches) document.startViewTransition(remplacer);
        else remplacer();
    } catch (erreur) {
        if (erreur.name === 'AbortError') return;
        ancien.removeAttribute('aria-busy');
        if (navigator.onLine) location.assign(adresse);
    }
}

document.addEventListener('click', (e) => {
    const lien = e.target.closest(CHOIX);
    if (!lien || e.button || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return;
    e.preventDefault();
    changer(lien.href, true);
});
addEventListener('popstate', () => {
    if (location.pathname + location.search !== affichee) changer(location.href, false);
});
