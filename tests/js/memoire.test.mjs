import test from 'node:test';
import assert from 'node:assert/strict';
import { ajouter, aDuNouveau, lire } from '../../public/assets/js/public/memoire.js';

test('le dernier téléchargement passe en tête, sans doublon', () => {
    const liste = ajouter(ajouter(ajouter([], { cle: 'a' }), { cle: 'b' }), { cle: 'a', poids: 2 });
    assert.deepEqual(liste, [{ cle: 'a', poids: 2 }, { cle: 'b' }]);
});

test('la liste garde les 600 derniers téléchargements', () => {
    let liste = [];
    for (let i = 0; i < 605; i++) liste = ajouter(liste, { cle: String(i) });
    assert.equal(liste.length, 600);
    assert.equal(liste[0].cle, '604');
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

test('une archive ajoute chacune de ses photos, dans son ordre, sans doublon', async () => {
    const { ajouterPlusieurs } = await import('../../public/assets/js/public/memoire.js');
    const liste = ajouterPlusieurs([{ cle: 'b' }, { cle: 'z' }], [{ cle: 'a' }, { cle: 'b' }, { cle: 'c' }]);
    assert.deepEqual(liste.map((e) => e.cle), ['a', 'b', 'c', 'z']);
});
