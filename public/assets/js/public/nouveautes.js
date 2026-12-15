import { aDuNouveau, dernieresVues, marquerVues } from './memoire.js';

const vues = dernieresVues();
for (const li of document.querySelectorAll('[data-publie]')) li.classList.toggle('est-nouveau', aDuNouveau(Number(li.dataset.publie), vues));
marquerVues();
