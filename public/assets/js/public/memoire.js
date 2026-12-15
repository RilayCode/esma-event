// Ce que le site retient, uniquement dans cet appareil : les téléchargements et la dernière visite des nouveautés.
const CLE_LISTE = 'esma-mes-photos';
const CLE_VUES = 'esma-nouveautes-vues';
const MAXIMUM = 200;
const SEPT_JOURS = 7 * 86400;

/** La navigation privée peut interdire la mémoire : le site marche alors sans elle. */
function memoire() {
    try { return globalThis.localStorage; } catch { return null; }
}

export const ajouter = (liste, element) => [element, ...liste.filter((autre) => autre.cle !== element.cle)].slice(0, MAXIMUM);

/** « vues » : moment de la dernière visite de la page Nouveautés, ou null. Tout est en secondes. */
export const aDuNouveau = (publie, vues, maintenant = Date.now() / 1000) => publie > (vues ?? maintenant - SEPT_JOURS);

export function lire(source = memoire()) {
    try {
        const liste = JSON.parse(source.getItem(CLE_LISTE));
        return Array.isArray(liste) ? liste : [];
    } catch { return []; }
}

export function ecrire(liste) {
    try { memoire().setItem(CLE_LISTE, JSON.stringify(liste)); } catch { /* sans mémoire, rien à garder */ }
}

export const noter = (element) => ecrire(ajouter(lire(), { ...element, le: Date.now() }));

export function dernieresVues() {
    try { return Number(memoire().getItem(CLE_VUES)) || null; } catch { return null; }
}

export function marquerVues() {
    try { memoire().setItem(CLE_VUES, String(Math.floor(Date.now() / 1000))); } catch { /* idem */ }
}
