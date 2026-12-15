import './reseau.js';

// Les menus déroulants se ferment d'un clic ailleurs ou avec Échap.
const ouverts = () => document.querySelectorAll('details.menu[open]');
document.addEventListener('click', (e) => { for (const menu of ouverts()) if (!menu.contains(e.target)) menu.open = false; });
document.addEventListener('keydown', (e) => { if (e.key === 'Escape') for (const menu of ouverts()) menu.open = false; });

// Le badge des nouveautés est tenu par notifications.js.
