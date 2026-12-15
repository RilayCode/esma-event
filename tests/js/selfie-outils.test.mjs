import test from 'node:test';
import assert from 'node:assert/strict';
import {
    apercu, carteErreur, conseil, details, luminance, mouvement, pluriel, reduire, resume, sansPrefixe, texteRetrait,
} from '../../public/assets/js/public/selfie-outils.js';

const pixels = (r, g, b, n = 16) => Uint8ClampedArray.from({ length: n * 4 }, (_, i) => [r, g, b, 255][i % 4]);

test('reduire garde les proportions et n’agrandit jamais', () => {
    assert.deepEqual(reduire(4000, 3000), { largeur: 1280, hauteur: 960 });
    assert.deepEqual(reduire(1080, 1920), { largeur: 720, hauteur: 1280 });
    assert.deepEqual(reduire(640, 480), { largeur: 640, hauteur: 480 });
});

test('luminance distingue le noir, le blanc et le vert', () => {
    assert.equal(luminance(pixels(0, 0, 0)), 0);
    assert.equal(Math.round(luminance(pixels(255, 255, 255))), 255);
    assert.ok(luminance(pixels(0, 255, 0)) > luminance(pixels(255, 0, 0)));
    assert.equal(luminance(new Uint8ClampedArray()), 0);
});

test('mouvement vaut 0 pour deux images identiques, le maximum si l’une manque', () => {
    assert.equal(mouvement(pixels(10, 20, 30), pixels(10, 20, 30)), 0);
    assert.equal(mouvement(pixels(0, 0, 0), pixels(30, 30, 30)), 30);
    assert.equal(mouvement(null, pixels(0, 0, 0)), 255);
});

test('conseil : la lumière passe avant le mouvement', () => {
    assert.equal(conseil({ lumiere: 20, bouge: 40 }).code, 'sombre');
    assert.equal(conseil({ lumiere: 120, bouge: 40 }).code, 'bouge');
    assert.equal(conseil({ lumiere: 120, bouge: 2 }).code, 'pret');
});

test('sansPrefixe enlève l’en-tête data:', () => {
    assert.equal(sansPrefixe('data:image/jpeg;base64,QUJD'), 'QUJD');
    assert.equal(sansPrefixe('QUJD'), 'QUJD');
});

test('carteErreur choisit la bonne carte', () => {
    assert.deepEqual(carteErreur(422, { erreur: 'plusieurs_visages' }), { cas: 'plusieurs_visages', texte: null });
    assert.deepEqual(carteErreur(429, { erreur: 'Réessaie dans 35 min.' }), { cas: 'pause', texte: 'Réessaie dans 35 min.' });
    assert.equal(carteErreur(503, { erreur: 'indisponible' }).cas, 'indisponible');
    assert.equal(carteErreur(0, null).cas, 'indisponible');
    assert.deepEqual(carteErreur(419, { erreur: 'Ta session a expiré.' }), { cas: 'refuse', texte: 'Ta session a expiré.' });
    assert.equal(carteErreur(422, { erreur: 'Coche la case.' }).cas, 'refuse');
});

test('resume et details accordent au pluriel', () => {
    assert.equal(pluriel(1, 'photo'), '1 photo');
    assert.deepEqual(resume({ total: 23, evenements: [{}, {}, {}] }), { titre: 'On t’a trouvé sur 23 photos', sousTitre: 'dans 3 événements' });
    assert.deepEqual(resume({ total: 1, evenements: [{}] }), { titre: 'On t’a trouvé sur 1 photo', sousTitre: 'dans 1 événement' });
    assert.equal(details({ photos: Array(12), jour: '12 déc.' }), '12 photos · 12 déc.');
    assert.equal(details({ photos: [1], jour: '' }), '1 photo');
});

test('apercu montre trois vignettes et compte le reste', () => {
    assert.deepEqual(apercu([1, 2, 3, 4, 5]), { visibles: [1, 2, 3], reste: 2 });
    assert.deepEqual(apercu([1]), { visibles: [1], reste: 0 });
});

test('texteRetrait parle des photos passées et futures', () => {
    assert.match(texteRetrait(0), /aucune photo/);
    assert.match(texteRetrait(4), /4 photos/);
    assert.match(texteRetrait(1), /1 photo\./);
});
