"""Fabrique les versions légères d'une photo. L'original n'est jamais modifié."""
from collections.abc import Callable
from dataclasses import dataclass
from datetime import datetime
from pathlib import Path

import pyvips

# Sans cache, libvips ne garde pas les fichiers ouverts (Windows refuserait de les effacer).
pyvips.cache_set_max(0)

HAUTEUR_MINIATURE = 480
COTE_ECRAN = 2048
SANS_LIMITE = 100_000


@dataclass
class Resultat:
    largeur: int
    hauteur: int
    date_prise: datetime | None
    couleur_attente: str
    miniature: Path
    ecran: Path


def traiter(original: Path, dossier_sortie: Path, uuid: str, avancer: Callable[[int], None] = lambda _: None) -> Resultat:
    """`avancer` reçoit un pourcentage à chaque étape terminée."""
    dossier_sortie.mkdir(parents=True, exist_ok=True)
    entete = pyvips.Image.new_from_file(str(original))
    largeur, hauteur = entete.width, entete.height
    if _champ(entete, "orientation", 1) >= 5:
        largeur, hauteur = hauteur, largeur
    avancer(10)

    ecran = _reduire(original, COTE_ECRAN, COTE_ECRAN)
    avancer(45)
    # Les panoramas donnent une version écran trop basse : on repart alors de l'original.
    if ecran.height >= HAUTEUR_MINIATURE:
        miniature = ecran.thumbnail_image(SANS_LIMITE, height=HAUTEUR_MINIATURE, size="down")
    else:
        miniature = _reduire(original, SANS_LIMITE, HAUTEUR_MINIATURE)
    couleur = _couleur_moyenne(miniature)
    avancer(55)

    sortie_miniature = dossier_sortie / f"{uuid}-m.webp"
    sortie_ecran = dossier_sortie / f"{uuid}-e.webp"
    _enregistrer(miniature, sortie_miniature, 80)
    avancer(70)
    _enregistrer(ecran, sortie_ecran, 85)
    avancer(95)
    return Resultat(largeur, hauteur, _date_prise(entete), couleur, sortie_miniature, sortie_ecran)


def _reduire(original: Path, largeur: int, hauteur: int) -> pyvips.Image:
    """Redresse selon l'EXIF, convertit en sRGB, et échoue si le fichier est tronqué."""
    return pyvips.Image.thumbnail(
        str(original), largeur, height=hauteur, size="down", export_profile="srgb", fail_on="truncated"
    ).copy_memory()


def _enregistrer(image: pyvips.Image, sortie: Path, qualite: int) -> None:
    provisoire = sortie.with_suffix(".tmp.webp")
    try:
        image.webpsave(str(provisoire), Q=qualite, keep="none")
        provisoire.replace(sortie)
    finally:
        provisoire.unlink(missing_ok=True)


def _couleur_moyenne(image: pyvips.Image) -> str:
    if image.hasalpha():
        image = image.flatten(background=[246, 241, 234])
    moyennes = [image.extract_band(b).avg() for b in range(min(image.bands, 3))]
    if len(moyennes) < 3:
        moyennes = [moyennes[0]] * 3
    return "#" + "".join(f"{round(min(255, max(0, m))):02x}" for m in moyennes)


def _champ(image: pyvips.Image, nom: str, defaut):
    return image.get(nom) if nom in image.get_fields() else defaut


def _date_prise(image: pyvips.Image) -> datetime | None:
    brut = str(_champ(image, "exif-ifd2-DateTimeOriginal", ""))
    try:
        return datetime.strptime(brut[:19], "%Y:%m:%d %H:%M:%S")
    except ValueError:
        return None
