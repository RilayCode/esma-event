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

test('le scanner : image qui couvre l’écran', async () => {
    const { couvrir } = await import('../../public/assets/js/public/selfie-outils.js');
    // Vidéo 4:3 dans un écran 3:4 : on agrandit jusqu'à la hauteur, les côtés débordent.
    const c = couvrir(640, 480, 300, 400);
    assert.equal(c.echelle, 400 / 480);
    assert.equal(c.dy, 0);
    assert.ok(c.dx < 0);
    assert.equal(c.dx * 2 + 640 * c.echelle, 300);
});

test('le scanner : angles de la tête depuis la matrice de MediaPipe', async () => {
    const { angles } = await import('../../public/assets/js/public/selfie-outils.js');
    const identite = [1, 0, 0, 0, 0, 1, 0, 0, 0, 0, 1, 0, 0, 0, 0, 1];
    const a = angles(identite);
    for (const v of Object.values(a)) assert.ok(Math.abs(v) < 1e-9);
    // Tête tournée de 30° (rotation autour de l'axe vertical), écrite colonne par colonne.
    const t = (30 * Math.PI) / 180;
    const tourne = [Math.cos(t), 0, -Math.sin(t), 0, 0, 1, 0, 0, Math.sin(t), 0, Math.cos(t), 0, 0, 0, 0, 1];
    assert.ok(Math.abs(Math.abs(angles(tourne).lacet) - 30) < 1e-6);
    // Repère retourné (visage « de dos » à 180°) : on lit quand même une tête de face.
    const retourne = [1, 0, 0, 0, 0, -1, 0, 0, 0, 0, -1, 0, 0, 0, 0, 1];
    assert.ok(Math.abs(angles(retourne).tangage) < 1e-6);
});

test('le scanner : pastilles et bulle', async () => {
    const { evaluer, boite, visee } = await import('../../public/assets/js/public/selfie-outils.js');
    const face = { lacet: 2, tangage: -3, roulis: 1 };
    const centre = { x: 0.3, y: 0.24, l: 0.4, h: 0.44 };
    assert.deepEqual(evaluer({ visage: centre, tete: face, nombre: 1, lumiere: 120 }), { position: true, regard: true, code: 'pret', texte: 'Parfait, ne bouge plus…' });
    assert.equal(evaluer({ visage: null, tete: null, nombre: 0 }).code, 'absent');
    assert.equal(evaluer({ visage: centre, tete: face, nombre: 2 }).code, 'plusieurs');
    assert.equal(evaluer({ visage: { ...centre, l: 0.2, x: 0.4 }, tete: face, nombre: 1 }).code, 'loin');
    assert.equal(evaluer({ visage: { ...centre, l: 0.9, x: 0.05 }, tete: face, nombre: 1 }).code, 'pres');
    assert.equal(evaluer({ visage: { ...centre, x: 0.02 }, tete: face, nombre: 1 }).code, 'decentre');
    const tourne = evaluer({ visage: centre, tete: { ...face, lacet: 25 }, nombre: 1 });
    assert.deepEqual([tourne.position, tourne.regard, tourne.code], [true, false, 'tourne']);
    assert.equal(evaluer({ visage: centre, tete: { ...face, roulis: -20 }, nombre: 1 }).code, 'penche');
    assert.equal(evaluer({ visage: centre, tete: face, nombre: 1, lumiere: 20 }).code, 'sombre');
    assert.deepEqual(boite([{ x: 0.2, y: 0.3 }, { x: 0.6, y: 0.1 }, { x: 0.4, y: 0.8 }]), { x: 0.2, y: 0.1, l: 0.39999999999999997, h: 0.7000000000000001 });
    const v = visee(centre);
    assert.ok(v.l > centre.l && v.h > centre.h);
    assert.ok(Math.abs(v.x + v.l / 2 - 0.5) < 1e-9);
});

test('prise automatique : il faut rester bien cadré MAINTIEN ms d’affilée', async () => {
    const { maintien, MAINTIEN } = await import('../../public/assets/js/public/selfie-outils.js');
    let suivi = maintien(null, true, 1000);
    assert.deepEqual(suivi, { debut: 1000, declencher: false });
    suivi = maintien(suivi.debut, true, 1000 + MAINTIEN - 1);
    assert.equal(suivi.declencher, false);
    assert.deepEqual(maintien(suivi.debut, true, 1000 + MAINTIEN), { debut: 1000, declencher: true });
    // Le moindre écart remet le compte à zéro.
    assert.deepEqual(maintien(suivi.debut, false, 1500), { debut: null, declencher: false });
    assert.deepEqual(maintien(null, true, 1600), { debut: 1600, declencher: false });
});
