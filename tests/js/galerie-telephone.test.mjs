import test from 'node:test';
import assert from 'node:assert/strict';
import { decouper, nomDuFichier, uuidsDemandes } from '../../public/assets/js/public/galerie-telephone-outils.js';

const photo = (n, poids = 3e6) => ({ uuid: `u${n}`, poids });

test('decouper fait des paquets de 20 photos au plus', () => {
    const paquets = decouper(Array.from({ length: 45 }, (_, i) => photo(i, 1e6)));
    assert.deepEqual(paquets.map((p) => p.length), [20, 20, 5]);
});

test('decouper ferme un paquet avant 60 Mo, sans jamais laisser une photo seule de côté', () => {
    const paquets = decouper([photo(1, 25e6), photo(2, 25e6), photo(3, 25e6), photo(4, 90e6)]);
    assert.deepEqual(paquets.map((p) => p.map((x) => x.uuid)), [['u1', 'u2'], ['u3'], ['u4']]);
});

test('decouper d’une liste vide ne donne aucun paquet', () => {
    assert.deepEqual(decouper([]), []);
});

test('uuidsDemandes lit la sélection, sinon la tranche du lot dans l’ordre de la grille', () => {
    const grille = Array.from({ length: 250 }, (_, i) => `g${i}`);
    assert.deepEqual(uuidsDemandes({ photos: 'a, b,,c', lot: '' }, grille), ['a', 'b', 'c']);
    assert.deepEqual(uuidsDemandes({ photos: '', lot: '2' }, grille).slice(0, 2), ['g100', 'g101']);
    assert.equal(uuidsDemandes({ photos: '', lot: '3' }, grille).length, 50);
    assert.deepEqual(uuidsDemandes({ photos: '', lot: '' }, grille), []);
});

test('nomDuFichier reprend le nom donné par le serveur, sinon fabrique un nom sûr', () => {
    assert.equal(nomDuFichier('attachment; filename="ESMA-gala-012.jpg"', 'u1', 'image/jpeg'), 'ESMA-gala-012.jpg');
    assert.equal(nomDuFichier(null, 'abc', 'image/png'), 'ESMA-abc.png');
    assert.equal(nomDuFichier('attachment; filename="../x/../y.jpg"', 'abc', 'image/jpeg'), 'y.jpg');
});
