import test from 'node:test';
import assert from 'node:assert/strict';
import { memeTitre } from '../../public/assets/js/admin/titre.js';

test('le titre retapé sur un téléphone est accepté', () => {
    assert.equal(memeTitre("  gala de  fin d'année ", 'Gala de fin d’année'), true);
});
test('un titre vide, incomplet ou différent est refusé', () => {
    for (const saisie of ['', 'Gala', 'Gala de fin d’annee']) assert.equal(memeTitre(saisie, 'Gala de fin d’année'), false);
});
