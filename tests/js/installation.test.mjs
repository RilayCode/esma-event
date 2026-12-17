import test from 'node:test';
import assert from 'node:assert/strict';
import { estIphone, quoiProposer } from '../../public/assets/js/public/installation-outils.js';

const JOUR = 86400000;
const base = { mobile: true, installee: false, ios: false, androidPret: false, permission: 'default', pushPossible: true, refusLe: null, maintenant: 10 * JOUR };

test('sur iPhone, dans Safari : le tutoriel d’installation', () => {
    assert.equal(quoiProposer({ ...base, ios: true, pushPossible: false }), 'tuto-ios');
});

test('sur Android, quand le navigateur est prêt : le bouton Installer', () => {
    assert.equal(quoiProposer({ ...base, androidPret: true }), 'installer-android');
    assert.equal(quoiProposer(base), null);
});

test('une fois installée : les notifications, seulement si on ne les a jamais demandées', () => {
    const installee = { ...base, installee: true };
    assert.equal(quoiProposer(installee), 'notifications');
    assert.equal(quoiProposer({ ...installee, permission: 'granted' }), null);
    assert.equal(quoiProposer({ ...installee, permission: 'denied' }), null);
    assert.equal(quoiProposer({ ...installee, pushPossible: false }), null);
});

test('« Plus tard » laisse tranquille trois jours ; jamais sur ordinateur', () => {
    assert.equal(quoiProposer({ ...base, ios: true, refusLe: 8 * JOUR }), null);
    assert.equal(quoiProposer({ ...base, ios: true, refusLe: 6 * JOUR }), 'tuto-ios');
    assert.equal(quoiProposer({ ...base, ios: true, mobile: false }), null);
});

test('estIphone reconnaît l’iPhone, l’iPad récent et pas Android', () => {
    assert.equal(estIphone('Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15', 0), true);
    assert.equal(estIphone('Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15', 5), true);
    assert.equal(estIphone('Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15', 0), false);
    assert.equal(estIphone('Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 Chrome/131 Mobile', 5), false);
});
