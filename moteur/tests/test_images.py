import hashlib
import re
from datetime import datetime

import pytest
import pyvips
from PIL import Image

from esma_moteur import images


def creer_jpeg(chemin, largeur, hauteur, orientation=None, date=None):
    image = Image.new("RGB", (largeur, hauteur), (239, 86, 45))
    exif = image.getexif()
    if orientation:
        exif[0x0112] = orientation
    if date:
        exif.get_ifd(0x8769)[0x9003] = date
    image.save(chemin, "JPEG", quality=85, exif=exif)
    return chemin


def taille(chemin):
    image = pyvips.Image.new_from_file(str(chemin))
    return image.width, image.height


@pytest.fixture
def traiter(tmp_path):
    def _traiter(*args, **options):
        original = creer_jpeg(tmp_path / "original.jpg", *args, **options)
        return images.traiter(original, tmp_path / "sortie", "abc")

    return _traiter


def test_miniature_fait_480_de_haut(traiter):
    assert taille(traiter(6000, 4000).miniature) == (720, 480)


def test_ecran_2048_sur_le_grand_cote(traiter):
    resultat = traiter(6000, 4000)
    assert taille(resultat.ecran) == (2048, 1365)
    assert (resultat.largeur, resultat.hauteur) == (6000, 4000)


def test_petite_image_jamais_agrandie(traiter):
    resultat = traiter(1000, 800)
    assert taille(resultat.ecran) == (1000, 800)


def test_miniature_de_tres_petite_image_jamais_agrandie(traiter):
    assert taille(traiter(300, 200).miniature) == (300, 200)


def test_panorama_garde_une_miniature_de_480_de_haut(traiter):
    assert taille(traiter(6000, 1000).miniature) == (2880, 480)


def test_orientation_exif_6_redresse(traiter):
    resultat = traiter(6000, 4000, orientation=6)
    assert (resultat.largeur, resultat.hauteur) == (4000, 6000)
    assert taille(resultat.miniature) == (320, 480)
    assert taille(resultat.ecran) == (1365, 2048)


def test_sorties_en_webp_et_original_intact(tmp_path):
    original = creer_jpeg(tmp_path / "o.jpg", 1200, 900)
    avant = hashlib.sha1(original.read_bytes()).hexdigest()
    resultat = images.traiter(original, tmp_path / "s", "abc")
    assert hashlib.sha1(original.read_bytes()).hexdigest() == avant
    for sortie, nom in ((resultat.miniature, "abc-m.webp"), (resultat.ecran, "abc-e.webp")):
        assert sortie.name == nom
        assert sortie.read_bytes()[8:12] == b"WEBP"


def test_versions_legeres_sans_metadonnees(tmp_path):
    original = creer_jpeg(tmp_path / "o.jpg", 1200, 900, orientation=6, date="2026:12:12 20:15:00")
    ecran = images.traiter(original, tmp_path / "s", "abc").ecran
    assert "exif-data" not in pyvips.Image.new_from_file(str(ecran)).get_fields()


def test_date_prise_lue_dans_exif(traiter):
    assert traiter(800, 600, date="2026:12:12 20:15:00").date_prise == datetime(2026, 12, 12, 20, 15)


def test_sans_exif_date_none(traiter):
    assert traiter(800, 600).date_prise is None


def test_date_exif_invalide_ignoree(traiter):
    assert traiter(800, 600, date="0000:00:00 00:00:00").date_prise is None


def test_couleur_attente_format_hex(traiter):
    couleur = traiter(800, 600).couleur_attente
    assert re.fullmatch(r"#[0-9a-f]{6}", couleur)
    assert abs(int(couleur[1:3], 16) - 239) < 8


def test_png_transparent_accepte(tmp_path):
    original = tmp_path / "t.png"
    Image.new("RGBA", (900, 700), (0, 0, 255, 0)).save(original)
    assert re.fullmatch(r"#[0-9a-f]{6}", images.traiter(original, tmp_path / "s", "abc").couleur_attente)


def test_jpeg_tronque_leve_une_erreur(tmp_path):
    entier = tmp_path / "e.jpg"
    Image.effect_noise((2000, 1500), 80).convert("RGB").save(entier, "JPEG", quality=90)
    coupe = tmp_path / "c.jpg"
    coupe.write_bytes(entier.read_bytes()[:200_000])
    with pytest.raises(Exception):
        images.traiter(coupe, tmp_path / "s", "abc")
    assert not list((tmp_path / "s").glob("*.webp"))
