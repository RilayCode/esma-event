import test from 'node:test';
import assert from 'node:assert/strict';
import { ajouter, aDuNouveau, lire } from '../../public/assets/js/public/memoire.js';

test('le dernier téléchargement passe en tête, sans doublon', () => {
    const liste = ajouter(ajouter(ajouter([], { cle: 'a' }), { cle: 'b' }), { cle: 'a', poids: 2 });
    assert.deepEqual(liste, [{ cle: 'a', poids: 2 }, { cle: 'b' }]);
});

test('la liste garde les 200 derniers téléchargements', () => {
    let liste = [];
    for (let i = 0; i < 205; i++) liste = ajouter(liste, { cle: String(i) });
    assert.equal(liste.length, 200);
    assert.equal(liste[0].cle, '204');
});

test('une première visite signale les événements publiés depuis moins de sept jours', () => {
    const jour = 86400;
    const maintenant = 100 * jour;
    assert.equal(aDuNouveau(94 * jour, null, maintenant), true);
    assert.equal(aDuNouveau(92 * jour, null, maintenant), false);
    assert.equal(aDuNouveau(94 * jour, 95 * jour, maintenant), false);
    assert.equal(aDuNouveau(96 * jour, 95 * jour, maintenant), true);
    assert.equal(aDuNouveau(0, null, maintenant), false);
});

test('une mémoire absente, interdite ou abîmée donne une liste vide', () => {
    assert.deepEqual(lire({ getItem: () => null }), []);
    assert.deepEqual(lire({ getItem: () => '{pas du json' }), []);
    assert.deepEqual(lire({ getItem: () => '{"a":1}' }), []);
    assert.deepEqual(lire({ getItem: () => { throw new Error('interdit'); } }), []);
});
