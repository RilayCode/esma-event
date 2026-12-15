import './commun.js';

const formulaire = document.querySelector('.formulaire');
const titre = document.querySelector('.apercu [data-dossier-titre]');
const details = document.querySelector('.apercu [data-dossier-details]');

function apercevoir() {
    const { etablissement_id: etablissement, titre: saisie, date } = formulaire.elements;
    const nb = Number(formulaire.dataset.nbPhotos);
    titre.textContent = saisie.value.trim() || 'Ton événement';
    details.textContent = [
        etablissement.value ? etablissement.selectedOptions[0].textContent : 'Établissement',
        date.value ? new Date(`${date.value}T12:00`).toLocaleDateString('fr-FR', { day: 'numeric', month: 'short', year: 'numeric' }) : 'date',
        `${nb} photo${nb > 1 ? 's' : ''}`,
    ].join(' · ');
}
formulaire.addEventListener('input', apercevoir);
formulaire.addEventListener('submit', () => { formulaire.querySelector('.bouton').disabled = true; });
window.addEventListener('pageshow', () => { formulaire.querySelector('.bouton').disabled = false; });
apercevoir();
