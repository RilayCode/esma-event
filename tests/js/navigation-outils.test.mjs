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
