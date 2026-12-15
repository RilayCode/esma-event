import test from 'node:test';
import assert from 'node:assert/strict';
import { disposerColonnes, poids } from '../../public/assets/js/public/outils.js';

test('chaque photo va dans la colonne la plus courte', () => {
    // Trois colonnes de 100 séparées de 10 : un portrait, deux paysages, puis deux carrés.
    const { places, hauteur } = disposerColonnes([0.5, 2, 2, 1, 1], 320, 3, 10);
    assert.deepEqual(places.map((p) => [p.x, p.y, p.l, p.h]), [
        [0, 0, 100, 200], [110, 0, 100, 50], [220, 0, 100, 50], [110, 60, 100, 100], [220, 60, 100, 100],
    ]);
    assert.equal(hauteur, 200);
});

test('une grille vide a une hauteur nulle', () => {
    assert.deepEqual(disposerColonnes([], 320, 3, 10), { places: [], hauteur: 0 });
});

test('les poids se lisent comme sur le serveur', () => {
    assert.equal(poids(500), '1 Ko');
    assert.equal(poids(14.4 * 1048576), '14 Mo');
    assert.equal(poids(1.5 * 1073741824), '1,5 Go');
});
