import test from 'node:test';
import assert from 'node:assert/strict';
import { disposerColonnes, issueDuGeste, poids } from '../../public/assets/js/public/outils.js';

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

test('un balayage change de photo, un glissement vers le bas ferme', () => {
    assert.equal(issueDuGeste('x', -90, 5, 400), 'suivante');
    assert.equal(issueDuGeste('x', 90, 5, 400), 'precedente');
    assert.equal(issueDuGeste('y', 5, 130, 400), 'fermer');
});

test('un geste court ne compte que s’il est vif', () => {
    assert.equal(issueDuGeste('x', -40, 0, 50), 'suivante');
    assert.equal(issueDuGeste('x', -40, 0, 600), null);
    assert.equal(issueDuGeste('y', 0, 40, 50), 'fermer');
    assert.equal(issueDuGeste('y', 0, 40, 600), null);
});

test('un simple toucher ou un glissement vers le haut ne fait rien', () => {
    assert.equal(issueDuGeste(null, 2, 3, 80), null);
    assert.equal(issueDuGeste('y', 0, -200, 100), null);
});
