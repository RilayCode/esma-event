import { test } from 'node:test';
import assert from 'node:assert/strict';
import { aAnnoncer, chiffre, message, nonLues } from '../../public/assets/js/public/notifications-outils.js';

const MAINTENANT = 1_800_000_000;
const JOUR = 86400;
const fil = [
    { type: 'photos', ts: MAINTENANT - 3600, titre: 'Gala', nb: 12, lien: '/evenements/gala' },
    { type: 'evenement', ts: MAINTENANT - 2 * JOUR, titre: 'Tournoi', nb: 80, lien: '/evenements/tournoi' },
    { type: 'evenement', ts: MAINTENANT - 30 * JOUR, titre: 'Rentrée', nb: 40, lien: '/evenements/rentree' },
];

test('sans visite des nouveautés, seule la dernière semaine compte', () => {
    assert.deepEqual(nonLues(fil, null, MAINTENANT).map((n) => n.titre), ['Gala', 'Tournoi']);
});

test('après une visite, seul ce qui est arrivé depuis compte', () => {
    assert.deepEqual(nonLues(fil, MAINTENANT - JOUR, MAINTENANT).map((n) => n.titre), ['Gala']);
    assert.deepEqual(nonLues(fil, MAINTENANT, MAINTENANT), []);
});

test('un message d’arrivée ne montre jamais deux fois la même nouveauté', () => {
    const lues = nonLues(fil, null, MAINTENANT);
    assert.equal(aAnnoncer(lues, null).length, 2);
    assert.deepEqual(aAnnoncer(lues, MAINTENANT - 2 * JOUR).map((n) => n.titre), ['Gala']);
    assert.deepEqual(aAnnoncer(lues, MAINTENANT), []);
});

test('le badge compte jusqu’à neuf', () => {
    assert.equal(chiffre(0), '');
    assert.equal(chiffre(3), '3');
    assert.equal(chiffre(12), '9+');
});

test('le message parle de la plus récente et compte les autres', () => {
    const m = message(fil.slice(0, 2).reverse());
    assert.equal(m.genre, '12 nouvelles photos');
    assert.equal(m.titre, 'Gala');
    assert.equal(m.suite, 'et 1 autre nouveauté');
    assert.equal(message([fil[1]]).genre, 'Nouvel événement');
    assert.equal(message([{ ...fil[0], nb: 1 }]).genre, '1 nouvelle photo');
    assert.equal(message([]), null);
});
