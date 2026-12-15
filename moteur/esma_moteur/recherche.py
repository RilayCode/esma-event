"""De quelques images de selfie à la liste des photos où la personne apparaît.

1. Rafale : le navigateur envoie jusqu'à 3 images prises à quelques dixièmes de seconde. Chacune doit montrer
   un seul visage net, et le même : leurs empreintes moyennées donnent une référence plus stable qu'une image seule.
2. Deux niveaux : « sûres » (au-dessus du seuil haut) et « possibles » (entre le seuil bas et le seuil haut).
   L'étudiant voit les secondes à part et choisit lui-même : on gagne des photos sans en montrer d'autres comme siennes.
3. Expansion de requête : les meilleures photos sûres montrent la personne telle qu'elle apparaît *sur les photos
   de l'événement* (retouchées, éclairage de soirée…). On les ajoute à la référence et on recherche une seconde fois.
   C'est ce qui rattrape l'écart entre un selfie au téléphone et une photo travaillée par le photographe.
"""
from dataclasses import dataclass

import numpy as np

from .visages import Analyseur, Index, SCORE_MIN_SELFIE, moyenne, normaliser

IMAGES_MAX = 3


@dataclass(frozen=True)
class Seuils:
    sur: float
    possible: float
    # Seules les photos très ressemblantes servent à élargir la référence, pour ne jamais dériver vers quelqu'un d'autre.
    expansion: float
    # Pour « Ne plus apparaître », on retire large : mieux vaut effacer un visage de trop qu'en oublier un.
    blocage: float


# Réglés avec moteur/evaluer_visages.py (voir docs/visages/recherche-par-visage.md).
SEUILS = {
    # Fusion, réglée sur LFW retouché (voir docs/visages/recherche-par-visage.md). Avec ces seuils :
    # 97 % des photos d'une personne trouvées (92 % sûres), 0,0008 % de fausses « sûres » ;
    # sur les peaux foncées, 99 % trouvées (97 % sûres), 0,05 % de fausses « sûres ».
    "fusion": Seuils(sur=0.45, possible=0.35, expansion=0.60, blocage=0.33),
    # Un seul réseau : moins bons, gardés si la mémoire du serveur manque.
    "auraface": Seuils(sur=0.42, possible=0.32, expansion=0.60, blocage=0.30),
    "sface": Seuils(sur=0.45, possible=0.36, expansion=0.60, blocage=0.36),
}
PHOTOS_EXPANSION = 5
POIDS_SELFIE = 2


class ErreurSelfie(ValueError):
    """`code` : aucun_visage, plusieurs_visages ou images_differentes."""

    def __init__(self, code: str):
        super().__init__(code)
        self.code = code


def visage_du_selfie(analyseur: Analyseur, image: np.ndarray) -> np.ndarray:
    """Le visage principal d'une image de selfie. Un visage lointain derrière (moins de la moitié de la taille)
    ne gêne pas ; deux visages de taille proche, si."""
    lignes = analyseur.detecter(image, score_min=SCORE_MIN_SELFIE, cote_min=48)
    if not lignes:
        raise ErreurSelfie("aucun_visage")
    lignes.sort(key=lambda ligne: ligne[2] * ligne[3], reverse=True)
    if len(lignes) > 1 and lignes[1][2] >= 0.5 * lignes[0][2]:
        raise ErreurSelfie("plusieurs_visages")
    return analyseur.empreintes(image, [lignes[0]])[0]


def empreinte_selfie(analyseur: Analyseur, images: list[np.ndarray]) -> np.ndarray:
    if not images:
        raise ErreurSelfie("aucun_visage")
    erreurs, empreintes = [], []
    for image in images[:IMAGES_MAX]:
        try:
            empreintes.append(visage_du_selfie(analyseur, image))
        except ErreurSelfie as erreur:
            erreurs.append(erreur.code)
    if "plusieurs_visages" in erreurs:
        raise ErreurSelfie("plusieurs_visages")
    if not empreintes:
        raise ErreurSelfie("aucun_visage")
    reference = moyenne(empreintes)
    # Toutes les images de la rafale doivent montrer la même personne.
    if any(float(e @ reference) < 0.6 for e in empreintes):
        raise ErreurSelfie("images_differentes")
    return reference


def scores_elargis(index: Index, reference: np.ndarray, seuils: Seuils, expansion: bool = True) -> np.ndarray:
    """Ressemblance de chaque visage de l'index, après expansion de requête."""
    scores = index.ressemblances(reference)
    if expansion and len(index):
        appuis = [i for i in np.argsort(-scores)[:PHOTOS_EXPANSION] if scores[i] >= seuils.expansion]
        if appuis:
            elargie = normaliser(POIDS_SELFIE * normaliser(reference) + index.matrice[appuis].sum(axis=0))
            # Un visage ne peut que gagner à l'expansion, jamais perdre : on garde le meilleur des deux scores.
            scores = np.maximum(scores, index.ressemblances(elargie))
    return scores


def chercher(index: Index, reference: np.ndarray, seuils: Seuils, expansion: bool = True) -> dict:
    """{"sures": [{photo_id, score}], "possibles": [...]}, du plus ressemblant au moins ressemblant."""
    scores = scores_elargis(index, reference, seuils, expansion)
    photos: dict[int, float] = {}
    for i in np.flatnonzero(scores >= seuils.possible):
        photo = int(index.photos[i])
        photos[photo] = max(photos.get(photo, -1.0), float(scores[i]))
    tri = sorted(photos.items(), key=lambda p: -p[1])
    return {
        "sures": [{"photo_id": p, "score": round(s, 4)} for p, s in tri if s >= seuils.sur],
        "possibles": [{"photo_id": p, "score": round(s, 4)} for p, s in tri if s < seuils.sur],
    }


def visages_a_retirer(index: Index, reference: np.ndarray, seuils: Seuils) -> list[int]:
    """Identifiants des visages à effacer pour « Ne plus apparaître dans la recherche » : on retire large."""
    scores = scores_elargis(index, reference, seuils)
    return [int(index.ids[i]) for i in np.flatnonzero(scores >= seuils.blocage)]
