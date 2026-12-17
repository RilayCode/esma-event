import './commun.js';

const cartes = [...document.querySelectorAll('.carte-dossier[data-titre]')];
const puces = [...document.querySelectorAll('.puce[data-statut]')];
const etablissement = document.querySelector('[data-etablissement]');
const recherche = document.querySelector('.outils__recherche input');
const simplifier = (texte) => texte.normalize('NFD').replace(/\p{Diacritic}/gu, '').toLowerCase();
let statut = '';

function filtrer() {
    const mots = simplifier(recherche.value).split(/\s+/);
    let visibles = 0;
    for (const carte of cartes) {
        const titre = simplifier(carte.dataset.titre);
        const garde = (statut === '' || carte.dataset.statut === statut)
            && (etablissement.value === '' || carte.dataset.etablissement === etablissement.value)
            && mots.every((mot) => titre.includes(mot));
        carte.hidden = !garde;
        visibles += garde ? 1 : 0;
    }
    document.querySelector('[data-vide]').hidden = visibles > 0 || cartes.length === 0;
}

for (const puce of puces) {
    puce.addEventListener('click', () => {
        statut = puce.dataset.statut;
        for (const autre of puces) autre.setAttribute('aria-pressed', autre === puce);
        filtrer();
    });
}
etablissement.addEventListener('change', filtrer);
recherche.addEventListener('input', filtrer);
recherche.form.addEventListener('submit', (e) => {
    e.preventDefault();
    recherche.focus();
    document.getElementById('dossiers').scrollIntoView({ behavior: 'smooth' });
});
filtrer();

// Tant que des photos attendent, la page se remet à jour toutes les 10 secondes (sauf pendant une recherche).
if (document.querySelector('[data-rafraichir]')) {
    setInterval(() => {
        if (!document.hidden && !document.querySelector('dialog[open]') && recherche.value === '' && statut === '' && etablissement.value === '') location.reload();
    }, 10000);
}
