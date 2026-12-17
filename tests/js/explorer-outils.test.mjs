import test from 'node:test';
import assert from 'node:assert/strict';
import * as outils from '../../public/assets/js/public/outils.js';

const { cadrageVisage, colonnesExplorer } = outils;

test('« Explorer davantage » : 2 colonnes sur téléphone, jusqu’à 6 sur grand écran', () => {
    assert.equal(colonnesExplorer(296), 2);
    assert.equal(colonnesExplorer(366), 2);
    assert.equal(colonnesExplorer(1160), 5);
    assert.equal(colonnesExplorer(2400), 6);
});

test('la pastille centre le visage choisi', () => {
    // Un visage carré au centre d'une photo carrée : il remplit la pastille avec un peu de marge.
    const { taille, position } = cadrageVisage({ x: .4, y: .4, l: .2, h: .2 }, 1, 44);
    const [l] = taille.split(' ').map(parseFloat);
    const [px, py] = position.split(' ').map(parseFloat);
    assert.ok(Math.abs(l - 44 / (.2 * 1.35)) < .2);
    assert.ok(Math.abs(px + l / 2 - 22) < .2 && Math.abs(py + l / 2 - 22) < .2);
});

test('accueil : 2 colonnes sur téléphone, 5 sur un écran d’ordinateur', () => {
    const { colonnesAccueil } = outils;
    assert.equal(colonnesAccueil(296), 2);
    assert.equal(colonnesAccueil(342), 2);
    assert.equal(colonnesAccueil(1160), 5);
    assert.equal(colonnesAccueil(3000), 6);
});

test('accueil : la case d’une photo compte la ligne de légende dessous', () => {
    // Colonne de 200 : une photo carrée fait 200 de haut, plus 34 de légende.
    assert.equal(200 / outils.ratioAvecPied(1, 200, 34), 234);
});
