import test from 'node:test';
import assert from 'node:assert/strict';
import { createHash, randomBytes } from 'node:crypto';
import { dureeRestante, decouper, morceauxRestants, poids, sha1Pur, trierFichiers } from '../../public/assets/js/admin/envoi-outils.js';

const MO = 1024 * 1024;
const f = (name, size = 100) => ({ name, size });

test('trierFichiers garde les JPEG et PNG, quelle que soit la casse', () => {
    const { gardes, ignores } = trierFichiers([f('a.jpg'), f('B.JPEG'), f('c.PNG')], 40 * MO);
    assert.deepEqual(gardes.map((x) => x.name), ['a.jpg', 'B.JPEG', 'c.PNG']);
    assert.equal(ignores.length, 0);
});

test('trierFichiers explique pourquoi un fichier est ignoré', () => {
    const { ignores } = trierFichiers([f('Thumbs.db'), f('DSC_1.CR2'), f('clip.mp4'), f('lourd.jpg', 41 * MO), f('vide.jpg', 0), f('tel.HEIC')], 40 * MO);
    assert.deepEqual(ignores.map((x) => x.raison), [
        'pas une photo', 'format RAW non accepté', 'vidéo', 'plus de 40 Mo', 'fichier vide', 'format HEIC non accepté',
    ]);
});

test('trierFichiers ne cite pas les fichiers cachés du système', () => {
    const { gardes, ignores } = trierFichiers([f('.DS_Store'), f('._DSC_1.jpg')], 40 * MO);
    assert.deepEqual([gardes, ignores], [[], []]);
});

test('decouper donne des bornes qui couvrent tout le fichier', () => {
    assert.deepEqual(decouper(12 * MO, 5 * MO), [
        { index: 0, debut: 0, fin: 5 * MO },
        { index: 1, debut: 5 * MO, fin: 10 * MO },
        { index: 2, debut: 10 * MO, fin: 12 * MO },
    ]);
    assert.equal(decouper(5 * MO, 5 * MO).length, 1);
});

test('morceauxRestants saute ce que le serveur a déjà', () => {
    assert.deepEqual(morceauxRestants(decouper(12 * MO, 5 * MO), [0, 2]).map((m) => m.index), [1]);
});

test('sha1Pur donne le même résultat que Node', () => {
    for (const taille of [0, 1, 55, 56, 63, 64, 65, 1000, 70_001]) {
        const donnees = randomBytes(taille);
        assert.equal(sha1Pur(new Uint8Array(donnees)), createHash('sha1').update(donnees).digest('hex'), `taille ${taille}`);
    }
});

test('poids et durée se lisent facilement', () => {
    assert.equal(poids(2.1 * 1024 * MO), '2,1 Go');
    assert.equal(poids(350 * MO), '350 Mo');
    assert.equal(poids(0.4 * MO), '0,4 Mo');
    assert.equal(dureeRestante(30), 'moins d’une minute');
    assert.equal(dureeRestante(350), 'environ 6 min');
    assert.equal(dureeRestante(7500), 'environ 2 h 05');
    assert.equal(dureeRestante(Infinity), '');
});
