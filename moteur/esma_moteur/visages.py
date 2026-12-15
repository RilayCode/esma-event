"""Trouver les visages d'une image et calculer leur empreinte, sur processeur, sans carte graphique.

- Détection : YuNet (OpenCV Zoo, licence MIT). Rapide, donne 5 repères (yeux, nez, coins de la bouche).
- Empreinte : AuraFace (ResNet-100 de type ArcFace, Apache 2.0) et SFace (OpenCV Zoo, Apache 2.0), utilisés
  ensemble (« fusion ») : chacun seul se trompe plus, et AuraFace seul décroche sur les peaux foncées
  (mesures dans docs/visages/recherche-par-visage.md).

Deux réglages rendent l'empreinte plus stable face aux photos retouchées :
- l'alignement sur les 5 repères (le visage est toujours redressé et cadré de la même façon) ;
- l'image retournée gauche-droite est calculée aussi, et les deux empreintes sont additionnées.

Les modèles se téléchargent une fois : `python moteur/telecharger_modeles.py`.
"""
from dataclasses import dataclass
from pathlib import Path

import numpy as np
import pyvips

MODELES = Path(__file__).resolve().parents[1] / "modeles"
DETECTEUR = "face_detection_yunet_2023mar.onnx"
FICHIERS = {
    "auraface": "auraface_glintr100.onnx",
    "sface": "face_recognition_sface_2021dec.onnx",
}
# Un modèle de recherche est un ou plusieurs réseaux dont les empreintes sont mises bout à bout.
COMPOSANTS = {
    "auraface": ("auraface",),
    "sface": ("sface",),
    "fusion": ("auraface", "sface"),
}
TAILLES = {"auraface": 512, "sface": 128, "fusion": 640}
MODELE_PAR_DEFAUT = "fusion"

# Positions des 5 repères dans un visage aligné de 112 × 112 (référence ArcFace).
REPERES_ARCFACE = np.array(
    [[38.2946, 51.6963], [73.5318, 51.5014], [56.0252, 71.7366], [41.5493, 92.3655], [70.7299, 92.2041]], dtype=np.float32
)

# En dessous de cette taille (en pixels, sur l'image analysée), l'empreinte n'est pas fiable.
COTE_MIN_VISAGE = 32
SCORE_MIN_PHOTO = 0.7
SCORE_MIN_SELFIE = 0.6
# Les photos sont analysées un peu plus grandes que la version écran : les visages du fond d'une photo de groupe comptent.
COTE_ANALYSE = 2560
COTE_SELFIE = 1280
OCTETS_MAX_SELFIE = 8 * 1024 * 1024


class ModelesAbsents(RuntimeError):
    pass


class ImageIllisible(ValueError):
    pass


@dataclass
class Visage:
    """Place du visage en fraction de l'image (0 à 1), score de détection et empreinte normalisée."""
    x: float
    y: float
    l: float
    h: float
    score: float
    empreinte: np.ndarray

    def octets(self) -> bytes:
        return empreinte_en_octets(self.empreinte)


def empreinte_en_octets(empreinte: np.ndarray) -> bytes:
    return np.asarray(empreinte, dtype="<f4").tobytes()


def empreinte_depuis_octets(octets: bytes) -> np.ndarray:
    vecteur = np.frombuffer(octets, dtype="<f4")
    if vecteur.size not in TAILLES.values():
        raise ValueError("Empreinte de taille inattendue.")
    return vecteur


def disponible(modele: str, dossier: Path = MODELES) -> bool:
    return (dossier / DETECTEUR).is_file() and all((dossier / FICHIERS[nom]).is_file() for nom in COMPOSANTS[modele])


def declinaisons(modele: str, empreinte: np.ndarray) -> dict[str, np.ndarray]:
    """Une empreinte de fusion contient celles de chaque réseau : on peut les en extraire sans recalculer."""
    resultat = {modele: normaliser(empreinte)}
    debut = 0
    for nom in COMPOSANTS[modele] if len(COMPOSANTS[modele]) > 1 else ():
        resultat[nom] = normaliser(empreinte[debut:debut + TAILLES[nom]])
        debut += TAILLES[nom]
    return resultat


def normaliser(vecteur: np.ndarray) -> np.ndarray:
    vecteur = np.asarray(vecteur, dtype=np.float32).ravel()
    norme = float(np.linalg.norm(vecteur))
    return vecteur / norme if norme > 0 else vecteur


def moyenne(empreintes: list[np.ndarray]) -> np.ndarray:
    """Plusieurs images d'une même personne donnent une empreinte plus stable que chacune prise seule."""
    return normaliser(np.sum([normaliser(e) for e in empreintes], axis=0))


def reperes(ligne: np.ndarray) -> np.ndarray:
    """Les 5 repères YuNet, rangés comme la référence : œil gauche puis droit à l'écran, nez, bouche gauche puis droite."""
    points = np.asarray(ligne[4:14], dtype=np.float32).reshape(5, 2)
    yeux = points[[0, 1]][np.argsort(points[[0, 1], 0])]
    bouche = points[[3, 4]][np.argsort(points[[3, 4], 0])]
    return np.vstack([yeux, points[2:3], bouche])


class Analyseur:
    """Charge les modèles une fois ; `visages()` peut ensuite être appelé autant qu'on veut."""

    def __init__(self, dossier: Path = MODELES, modele: str = MODELE_PAR_DEFAUT, retourner: bool = True):
        import cv2  # importé ici : le reste du moteur marche sans OpenCV

        if modele not in COMPOSANTS:
            raise ValueError(f"Modèle inconnu : {modele}")
        if not disponible(modele, dossier):
            raise ModelesAbsents(f"Modèles de visage absents dans {dossier} : lancer « python moteur/telecharger_modeles.py ».")
        self.modele = modele
        self.retourner = retourner
        self._cv2 = cv2
        self._detecteur = cv2.FaceDetectorYN.create(str(dossier / DETECTEUR), "", (320, 320), SCORE_MIN_SELFIE, 0.3, 5000)
        self._encodeurs = {}
        for nom in COMPOSANTS[modele]:
            chemin = str(dossier / FICHIERS[nom])
            self._encodeurs[nom] = cv2.FaceRecognizerSF.create(chemin, "") if nom == "sface" else cv2.dnn.readNetFromONNX(chemin)

    def detecter(self, image: np.ndarray, score_min: float = SCORE_MIN_PHOTO, cote_min: int = COTE_MIN_VISAGE) -> list[np.ndarray]:
        """Lignes YuNet (cadre, 5 repères, score) des visages assez nets et assez grands."""
        hauteur, largeur = image.shape[:2]
        self._detecteur.setInputSize((largeur, hauteur))
        _, trouves = self._detecteur.detect(image)
        if trouves is None:
            return []
        return [ligne for ligne in trouves if ligne[14] >= score_min and min(ligne[2], ligne[3]) >= cote_min]

    def _aligner(self, nom: str, image: np.ndarray, ligne: np.ndarray) -> np.ndarray:
        if nom == "sface":
            return self._encodeurs[nom].alignCrop(image, ligne)
        matrice, _ = self._cv2.estimateAffinePartial2D(reperes(ligne), REPERES_ARCFACE, method=self._cv2.LMEDS)
        return self._cv2.warpAffine(image, matrice, (112, 112), borderMode=self._cv2.BORDER_REPLICATE)

    def _encoder(self, nom: str, alignes: list[np.ndarray]) -> list[np.ndarray]:
        """Empreintes normalisées de visages alignés (112 × 112, BGR), calculées par lots."""
        lots = alignes + ([v[:, ::-1] for v in alignes] if self.retourner else [])
        encodeur = self._encodeurs[nom]
        if nom == "sface":
            brutes = [encodeur.feature(np.ascontiguousarray(v)).ravel() for v in lots]
        else:
            encodeur.setInput(self._cv2.dnn.blobFromImages(lots, 1 / 127.5, (112, 112), (127.5, 127.5, 127.5), swapRB=True))
            brutes = list(encodeur.forward())
        n = len(alignes)
        if self.retourner:
            return [normaliser(normaliser(brutes[i]) + normaliser(brutes[n + i])) for i in range(n)]
        return [normaliser(b) for b in brutes]

    def empreintes(self, image: np.ndarray, lignes: list[np.ndarray]) -> list[np.ndarray]:
        """Une empreinte par visage détecté. En fusion, les empreintes des deux modèles sont mises bout à bout :
        le produit scalaire de deux empreintes vaut alors la moyenne des deux ressemblances."""
        if not len(lignes):
            return []
        parties = [self._encoder(nom, [self._aligner(nom, image, l) for l in lignes]) for nom in self._encodeurs]
        return [normaliser(np.concatenate(morceaux)) for morceaux in zip(*parties)]

    def visages(self, image: np.ndarray, score_min: float = SCORE_MIN_PHOTO, cote_min: int = COTE_MIN_VISAGE) -> list[Visage]:
        """`image` : tableau BGR (hauteur, largeur, 3) en uint8."""
        hauteur, largeur = image.shape[:2]
        lignes = self.detecter(image, score_min, cote_min)
        return [
            Visage(
                x=max(0.0, float(ligne[0]) / largeur), y=max(0.0, float(ligne[1]) / hauteur),
                l=min(1.0, float(ligne[2]) / largeur), h=min(1.0, float(ligne[3]) / hauteur),
                score=float(ligne[14]), empreinte=empreinte,
            )
            for ligne, empreinte in zip(lignes, self.empreintes(image, lignes))
        ]


def _en_tableau(image: pyvips.Image) -> np.ndarray:
    """Image libvips → tableau BGR uint8, comme OpenCV l'attend."""
    if image.hasalpha():
        image = image.flatten(background=[255, 255, 255])
    if image.interpretation not in ("srgb", "b-w"):
        image = image.colourspace("srgb")
    if image.bands == 1:
        image = image.bandjoin([image, image])
    image = image.extract_band(0, n=3).cast("uchar")
    return np.ascontiguousarray(image.numpy()[:, :, ::-1])


def lire_fichier(chemin: Path, cote: int = COTE_ANALYSE) -> np.ndarray:
    """Redresse selon l'EXIF et réduit si besoin."""
    return _en_tableau(pyvips.Image.thumbnail(str(chemin), cote, height=cote, size="down", fail_on="truncated"))


def lire_octets(donnees: bytes, cote: int = COTE_SELFIE) -> np.ndarray:
    """Le selfie reste en mémoire : il n'est jamais écrit sur le disque."""
    if not donnees or len(donnees) > OCTETS_MAX_SELFIE:
        raise ImageIllisible("Image vide ou trop lourde.")
    try:
        return _en_tableau(pyvips.Image.thumbnail_buffer(donnees, cote, height=cote, size="down"))
    except pyvips.Error as erreur:
        raise ImageIllisible("Image illisible.") from erreur


class Index:
    """Empreintes en mémoire : comparer un selfie à 15 000 visages prend quelques millisecondes."""

    def __init__(self, ids=(), photos=(), empreintes=()):
        self.ids = np.asarray(ids, dtype=np.int64)
        self.photos = np.asarray(photos, dtype=np.int64)
        self.matrice = np.vstack([normaliser(e) for e in empreintes]) if len(empreintes) else np.zeros((0, 1), np.float32)

    def __len__(self) -> int:
        return len(self.ids)

    def ressemblances(self, empreinte: np.ndarray) -> np.ndarray:
        if not len(self):
            return np.zeros(0, np.float32)
        empreinte = normaliser(empreinte)
        if empreinte.size != self.matrice.shape[1]:
            raise ValueError("Empreintes de modèles différents : relancer l'analyse des photos.")
        return self.matrice @ empreinte

    def contient(self, empreinte: np.ndarray, seuil: float) -> bool:
        scores = self.ressemblances(empreinte)
        return bool(scores.size and scores.max() >= seuil)
