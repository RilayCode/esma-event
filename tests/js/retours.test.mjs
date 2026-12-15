import { test } from 'node:test';
import assert from 'node:assert/strict';
import { SONS, VOLUME, sonsActives } from '../../public/assets/js/public/retours.js';

test('les sons sont actifs par défaut et se coupent seulement sur demande', () => {
    assert.equal(sonsActives(null), true);
    assert.equal(sonsActives('oui'), true);
    assert.equal(sonsActives('non'), false);
});

test('chaque son est court et discret', () => {
    assert.ok(VOLUME <= 0.1);
    for (const [nom, notes] of Object.entries(SONS)) {
        const fin = Math.max(...notes.map((n) => n.debut + n.duree));
        assert.ok(fin <= 0.6, `${nom} dure ${fin} s`);
        for (const note of notes) {
            assert.ok(note.volume > 0 && note.volume <= 1, nom);
            assert.ok(note.f >= 200 && note.f <= 4000, nom);
        }
    }
});

test('les quatre sons demandés existent', () => {
    for (const nom of ['appui', 'choisir', 'telecharge', 'notification']) assert.ok(SONS[nom], nom);
});
