import { aDuNouveau, dernieresVues } from './memoire.js';
import './reseau.js';

// Les menus déroulants se ferment d'un clic ailleurs ou avec Échap.
const ouverts = () => document.querySelectorAll('details.menu[open]');
document.addEventListener('click', (e) => { for (const menu of ouverts()) if (!menu.contains(e.target)) menu.open = false; });
document.addEventListener('keydown', (e) => { if (e.key === 'Escape') for (const menu of ouverts()) menu.open = false; });

// Le point orange : un événement a été publié depuis la dernière visite des nouveautés.
const signaler = () => {
    const nouveau = !location.pathname.endsWith('/nouveautes') && aDuNouveau(Number(document.body.dataset.derniere), dernieresVues());
    for (const point of document.querySelectorAll('[data-point]')) point.hidden = !nouveau;
};
addEventListener('pageshow', signaler);
signaler();
