// Fonctions pures de l'envoi, testées par tests/js/envoi-outils.test.mjs.

const PHOTOS = /\.(jpe?g|png)$/i;
const RAISONS = [
    [/\.(cr2|cr3|nef|arw|dng|raf|orf|rw2)$/i, 'format RAW non accepté'],
    [/\.(mp4|mov|avi|mkv|mts|3gp)$/i, 'vidéo'],
    [/\.(heic|heif)$/i, 'format HEIC non accepté'],
];
const MO = 1024 * 1024;

export function trierFichiers(fichiers, tailleMax) {
    const gardes = [];
    const ignores = [];
    for (const fichier of fichiers) {
        if (fichier.name.startsWith('.')) continue;
        const raison = raisonRefus(fichier, tailleMax);
        if (raison) ignores.push({ nom: fichier.name, raison });
        else gardes.push(fichier);
    }
    return { gardes, ignores };
}

function raisonRefus({ name, size }, tailleMax) {
    if (!PHOTOS.test(name)) return RAISONS.find(([motif]) => motif.test(name))?.[1] ?? 'pas une photo';
    if (size === 0) return 'fichier vide';
    if (size > tailleMax) return `plus de ${Math.round(tailleMax / MO)} Mo`;
    return null;
}

export function decouper(taille, tailleMorceau) {
    return Array.from({ length: Math.ceil(taille / tailleMorceau) }, (_, index) => ({
        index,
        debut: index * tailleMorceau,
        fin: Math.min(taille, (index + 1) * tailleMorceau),
    }));
}

export function morceauxRestants(morceaux, recus) {
    return morceaux.filter(({ index }) => !recus.includes(index));
}

const virgule = (n) => n.toLocaleString('fr-FR', { maximumFractionDigits: 1 });

export function poids(octets) {
    if (octets >= 1000 * MO) return `${virgule(octets / (1024 * MO))} Go`;
    const mo = octets / MO;
    return `${virgule(mo < 10 ? mo : Math.round(mo))} Mo`;
}

export function dureeRestante(secondes) {
    if (!Number.isFinite(secondes)) return '';
    if (secondes < 60) return 'moins d’une minute';
    const minutes = Math.round(secondes / 60);
    if (minutes < 60) return `environ ${minutes} min`;
    return `environ ${Math.floor(minutes / 60)} h ${String(minutes % 60).padStart(2, '0')}`;
}

/** crypto.subtle n'existe qu'en HTTPS ou sur localhost : ailleurs, on calcule nous-mêmes. */
export async function sha1(tampon) {
    if (!globalThis.crypto?.subtle) return sha1Pur(new Uint8Array(tampon));
    const empreinte = await crypto.subtle.digest('SHA-1', tampon);
    return [...new Uint8Array(empreinte)].map((o) => o.toString(16).padStart(2, '0')).join('');
}

export function sha1Pur(octets) {
    const etat = new Uint32Array([0x67452301, 0xefcdab89, 0x98badcfe, 0x10325476, 0xc3d2e1f0]);
    const mots = new Uint32Array(80);
    const entiers = octets.length - (octets.length % 64);
    const vue = new DataView(octets.buffer, octets.byteOffset, octets.byteLength);
    for (let i = 0; i < entiers; i += 64) bloc(etat, mots, vue, i);

    const reste = octets.length - entiers;
    const fin = new Uint8Array(reste < 56 ? 64 : 128);
    fin.set(octets.subarray(entiers));
    fin[reste] = 0x80;
    const vueFin = new DataView(fin.buffer);
    vueFin.setUint32(fin.length - 8, Math.floor(octets.length / 0x20000000));
    vueFin.setUint32(fin.length - 4, (octets.length << 3) >>> 0);
    for (let i = 0; i < fin.length; i += 64) bloc(etat, mots, vueFin, i);
    return [...etat].map((m) => m.toString(16).padStart(8, '0')).join('');
}

function bloc(etat, w, vue, position) {
    for (let t = 0; t < 16; t++) w[t] = vue.getUint32(position + t * 4);
    for (let t = 16; t < 80; t++) {
        const x = w[t - 3] ^ w[t - 8] ^ w[t - 14] ^ w[t - 16];
        w[t] = (x << 1) | (x >>> 31);
    }
    let [a, b, c, d, e] = etat;
    for (let t = 0; t < 80; t++) {
        let f;
        if (t < 20) f = ((b & c) | (~b & d)) + 0x5a827999;
        else if (t < 40) f = (b ^ c ^ d) + 0x6ed9eba1;
        else if (t < 60) f = ((b & c) | (b & d) | (c & d)) + 0x8f1bbcdc;
        else f = (b ^ c ^ d) + 0xca62c1d6;
        const temp = (((a << 5) | (a >>> 27)) + f + e + w[t]) | 0;
        e = d;
        d = c;
        c = (b << 30) | (b >>> 2);
        b = a;
        a = temp;
    }
    etat[0] += a;
    etat[1] += b;
    etat[2] += c;
    etat[3] += d;
    etat[4] += e;
}
