import { annoncer, appeler } from './commun.js';

const liste = document.querySelector('.demandes');

liste.addEventListener('click', async (e) => {
    const bouton = e.target.closest('[data-decision]');
    if (!bouton) return;
    const demande = bouton.closest('.demande');
    const { decision } = bouton.dataset;
    for (const b of demande.querySelectorAll('button')) b.disabled = true;
    try {
        const { comptes } = await appeler(`${liste.dataset.api}/${demande.dataset.id}`, { corps: new URLSearchParams({ decision }) });
        for (const [cle, n] of Object.entries(comptes)) document.querySelector(`[data-compte=${cle}]`).textContent = n;
        // Accepter règle aussi les autres demandes sur la même photo.
        const reglees = decision === 'accepter' ? liste.querySelectorAll(`[data-photo="${demande.dataset.photo}"]`) : [demande];
        for (const reglee of reglees) reglee.remove();
        liste.querySelector('[data-vide]').hidden = liste.querySelector('.demande') !== null;
        if (comptes.a_traiter === 0) for (const point of document.querySelectorAll('.rail__point, .rond__point')) point.remove();
        annoncer(decision === 'accepter' ? 'Photo masquée pour le public.' : 'Demande refusée, la photo reste en ligne.');
    } catch (erreur) {
        for (const b of demande.querySelectorAll('button')) b.disabled = false;
        annoncer(erreur.message, true);
    }
});
