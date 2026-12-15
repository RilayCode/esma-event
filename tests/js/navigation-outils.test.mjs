import test from 'node:test';
import assert from 'node:assert/strict';
import { estEvenement, rang, sens } from '../../public/assets/js/public/navigation-outils.js';

const MENU = ['/', '/me-retrouver', '/mes-photos', '/nouveautes', '/vie-privee'];
const SOUS_DOSSIER = ['/esma/', '/esma/me-retrouver', '/esma/mes-photos'];

test('estEvenement reconnaît la page d’un événement, pas ses sous-pages', () => {
    assert.equal(estEvenement('/evenements/gala-2026'), true);
    assert.equal(estEvenement('/esma/evenements/gala/'), true);
    assert.equal(estEvenement('/evenements/gala/zip'), false);
    assert.equal(estEvenement('/mes-photos'), false);
});

test('rang suit l’ordre du menu ; un événement compte comme le premier onglet', () => {
    assert.equal(rang('/mes-photos', MENU), 2);
    assert.equal(rang('/mes-photos/', MENU), 2);
    assert.equal(rang('/evenements/gala', MENU), 0);
    assert.equal(rang('/photos/abc/retrait', MENU), -1);
    assert.equal(rang('/esma/mes-photos', SOUS_DOSSIER), 2);
    assert.equal(rang('/esma', SOUS_DOSSIER), 0);
});

test('sens d’un changement d’onglet', () => {
    assert.equal(sens('/', '/mes-photos', MENU), 'avant');
    assert.equal(sens('/vie-privee', '/me-retrouver', MENU), 'arriere');
    assert.equal(sens('/evenements/gala', '/nouveautes', MENU), 'avant');
});

test('entrer dans un événement et en sortir', () => {
    assert.equal(sens('/', '/evenements/gala', MENU), 'entrer');
    assert.equal(sens('/evenements/gala', '/', MENU), 'sortir');
    assert.equal(sens('/evenements/a', '/evenements/b', MENU), null);
});

test('pas de sens hors du menu, ni pour la même page', () => {
    assert.equal(sens('/mes-photos', '/mes-photos', MENU), null);
    assert.equal(sens('/photos/x/retrait', '/', MENU), null);
    assert.equal(sens(null, '/', MENU), null);
});

test('la goutte s’étire vers l’onglet visé puis s’y pose', async () => {
    const { etapesGoutte, dureeGoutte } = await import('../../public/assets/js/public/navigation-outils.js');
    const de = { x: 6, y: 6, l: 100, h: 40 };
    const vers = { x: 300, y: 6, l: 80, h: 40 };
    const etapes = etapesGoutte(de, vers);
    assert.deepEqual(etapes[0], { ...de, offset: 0 });
    assert.deepEqual(etapes.at(-1), { ...vers, offset: 1 });
    const etiree = etapes[1];
    // Le bord avant a déjà atteint le bout de l'onglet visé, le bord arrière est resté près du départ.
    assert.equal(etiree.x + etiree.l, vers.x + vers.l);
    assert.ok(etiree.x < 100);
    assert.ok(etiree.h < de.h);
    assert.ok(Math.abs(etiree.y + etiree.h / 2 - 26) < 1e-9);
    // Vers la gauche, c'est l'inverse.
    const retour = etapesGoutte(vers, de)[1];
    assert.equal(retour.x, de.x);
    assert.ok(retour.x + retour.l > 300);
    assert.ok(dureeGoutte(de, vers) >= 380 && dureeGoutte(de, vers) <= 560);
});

test('sans départ ou sans déplacement, la pastille se pose directement', async () => {
    const { etapesGoutte } = await import('../../public/assets/js/public/navigation-outils.js');
    const r = { x: 10, y: 6, l: 90, h: 40 };
    assert.equal(etapesGoutte(null, r).length, 2);
    assert.equal(etapesGoutte(r, r).length, 2);
});
