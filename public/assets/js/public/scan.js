// Le scanner du selfie : il suit le visage en direct, dessine son maillage, cale le cadre de visée dessus
// et dit si la tête est bien placée. Tout tourne dans le navigateur (MediaPipe, assets/vendor/mediapipe) :
// aucune image ne part pendant le cadrage. Sans le détecteur (trop vieux téléphone, chargement raté),
// creerScan répond null et la page garde son cadrage simple.
import { angles, boite, couvrir, evaluer, luminance, visee } from './selfie-outils.js';

const VIOLET = '160, 132, 255';
const LISSAGE_POINTS = 0.55;
const LISSAGE_VISEE = 0.22;

let detecteur = null;

/** Charge le détecteur une seule fois. GPU d'abord ; s'il refuse (certains Android), le processeur. */
async function charger(base) {
    if (detecteur) return detecteur;
    const { FaceLandmarker, FilesetResolver } = await import(`${base}/vision_bundle.js`);
    const fichiers = await FilesetResolver.forVisionTasks(`${base}/wasm`);
    const options = (delegate) => ({
        baseOptions: { modelAssetPath: `${base}/face_landmarker.task`, delegate },
        runningMode: 'VIDEO',
        numFaces: 2,
        outputFacialTransformationMatrixes: true,
        minFaceDetectionConfidence: 0.6,
        minTrackingConfidence: 0.6,
    });
    let instance;
    try {
        instance = await FaceLandmarker.createFromOptions(fichiers, options('GPU'));
    } catch {
        instance = await FaceLandmarker.createFromOptions(fichiers, options('CPU'));
    }
    detecteur = { instance, mailles: FaceLandmarker.FACE_LANDMARKS_TESSELATION, contour: FaceLandmarker.FACE_LANDMARKS_FACE_OVAL };
    return detecteur;
}

/**
 * @param {{ base: string, video: HTMLVideoElement, toile: HTMLCanvasElement, cadre: HTMLElement, quandAvis: (avis) => void }} o
 * @returns {Promise<{ demarrer(): void, arreter(): void, figer(): void, effacer(): void } | null>}
 */
export async function creerScan({ base, video, toile, cadre, quandAvis }) {
    let outils;
    try {
        outils = await charger(base);
    } catch {
        return null;
    }
    const { instance, mailles, contour } = outils;
    const ctx = toile.getContext('2d');
    const sonde = document.createElement('canvas');
    sonde.width = sonde.height = 32;
    const ctxSonde = sonde.getContext('2d', { willReadFrequently: true });

    let actif = false;
    let image = 0;
    let dernierCalcul = 0;
    let intervalle = 66;
    let lumiere;
    let dernierePeseeLumiere = 0;
    let points = null;
    let viseeActuelle = visee(null);
    let viseeCible = visee(null);

    const ecran = () => ({ l: toile.clientWidth, h: toile.clientHeight });

    function dimensionner() {
        const { l, h } = ecran();
        const dpr = Math.min(devicePixelRatio || 1, 2);
        if (toile.width !== Math.round(l * dpr) || toile.height !== Math.round(h * dpr)) {
            toile.width = Math.round(l * dpr);
            toile.height = Math.round(h * dpr);
        }
        return dpr;
    }

    /** Les points du visage, placés dans l'écran (0 à 1) : même cadrage que la vidéo, et en miroir comme elle. */
    function placer(reperes) {
        const { l, h } = ecran();
        const { echelle, dx, dy } = couvrir(video.videoWidth, video.videoHeight, l, h);
        return reperes.map((p) => ({ x: 1 - (p.x * video.videoWidth * echelle + dx) / l, y: (p.y * video.videoHeight * echelle + dy) / h }));
    }

    function dessiner() {
        const dpr = dimensionner();
        const L = toile.width;
        const H = toile.height;
        ctx.clearRect(0, 0, L, H);
        if (!points) return;
        const px = (i) => points[i].x * L;
        const py = (i) => points[i].y * H;
        // Le maillage : des triangles fins, un seul tracé pour rester léger.
        ctx.lineWidth = 0.6 * dpr;
        ctx.strokeStyle = `rgba(${VIOLET}, .42)`;
        ctx.beginPath();
        for (const { start, end } of mailles) {
            ctx.moveTo(px(start), py(start));
            ctx.lineTo(px(end), py(end));
        }
        ctx.stroke();
        // Le contour du visage, plus marqué, avec une lueur.
        ctx.lineWidth = 1.4 * dpr;
        ctx.strokeStyle = `rgba(${VIOLET}, .9)`;
        ctx.shadowColor = `rgba(${VIOLET}, .8)`;
        ctx.shadowBlur = 8 * dpr;
        ctx.beginPath();
        for (const { start, end } of contour) {
            ctx.moveTo(px(start), py(start));
            ctx.lineTo(px(end), py(end));
        }
        ctx.stroke();
        ctx.shadowBlur = 0;
        // Quelques points lumineux sur les sommets.
        ctx.fillStyle = 'rgba(236, 228, 255, .85)';
        for (let i = 0; i < points.length; i += 6) {
            ctx.beginPath();
            ctx.arc(px(i), py(i), 1.1 * dpr, 0, Math.PI * 2);
            ctx.fill();
        }
    }

    function peserLumiere() {
        const c = Math.min(video.videoWidth, video.videoHeight) * 0.6;
        ctxSonde.drawImage(video, (video.videoWidth - c) / 2, (video.videoHeight - c) / 2, c, c, 0, 0, 32, 32);
        lumiere = luminance(ctxSonde.getImageData(0, 0, 32, 32).data);
    }

    function analyser(maintenant) {
        const debut = performance.now();
        const resultat = instance.detectForVideo(video, maintenant);
        // Un téléphone lent espace ses calculs : l'image reste fluide, le maillage suit un peu moins souvent.
        const duree = performance.now() - debut;
        intervalle = Math.min(160, Math.max(50, duree * 2.2));
        if (maintenant - dernierePeseeLumiere > 400) {
            peserLumiere();
            dernierePeseeLumiere = maintenant;
        }
        const nombre = resultat.faceLandmarks.length;
        let visage = null;
        let tete = null;
        if (nombre) {
            const nouveaux = placer(resultat.faceLandmarks[0]);
            // Lissage : le maillage ne tremble pas, sans traîner derrière le visage.
            points = points && points.length === nouveaux.length
                ? nouveaux.map((p, i) => ({ x: points[i].x + (p.x - points[i].x) * LISSAGE_POINTS, y: points[i].y + (p.y - points[i].y) * LISSAGE_POINTS }))
                : nouveaux;
            visage = boite(points);
            const matrice = resultat.facialTransformationMatrixes?.[0]?.data;
            if (matrice) tete = angles(matrice);
        } else points = null;
        viseeCible = visee(nombre === 1 ? visage : null);
        dessiner();
        quandAvis(evaluer({ visage, tete, nombre, lumiere }));
    }

    function boucle(maintenant) {
        if (!actif) return;
        image = requestAnimationFrame(boucle);
        if (video.readyState >= 2 && video.videoWidth && maintenant - dernierCalcul >= intervalle) {
            dernierCalcul = maintenant;
            try { analyser(maintenant); } catch { /* une image ratée : on passe à la suivante */ }
        }
        // Le cadre de visée glisse vers le visage à chaque image, même entre deux calculs.
        const v = viseeActuelle;
        const c = viseeCible;
        viseeActuelle = { x: v.x + (c.x - v.x) * LISSAGE_VISEE, y: v.y + (c.y - v.y) * LISSAGE_VISEE, l: v.l + (c.l - v.l) * LISSAGE_VISEE, h: v.h + (c.h - v.h) * LISSAGE_VISEE };
        const { l, h } = ecran();
        cadre.style.setProperty('--x', `${viseeActuelle.x * l}px`);
        cadre.style.setProperty('--y', `${viseeActuelle.y * h}px`);
        cadre.style.setProperty('--l', `${viseeActuelle.l * l}px`);
        cadre.style.setProperty('--h', `${viseeActuelle.h * h}px`);
    }

    return {
        demarrer() {
            if (actif) return;
            actif = true;
            image = requestAnimationFrame(boucle);
        },
        /** Arrête le suivi ; le dernier maillage reste dessiné (pendant l'analyse, sur l'image figée). */
        figer() {
            actif = false;
            cancelAnimationFrame(image);
        },
        arreter() {
            this.figer();
            this.effacer();
        },
        effacer() {
            points = null;
            ctx.clearRect(0, 0, toile.width, toile.height);
            viseeCible = visee(null);
        },
    };
}
