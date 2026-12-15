import uuid
from pathlib import Path

import pymysql
import pytest
from PIL import Image

from esma_moteur import base, config, travailleur

RACINE = Path(__file__).resolve().parents[2]


@pytest.fixture
def cadre(tmp_path):
    reglages = config.charger(str(RACINE / "config" / "esma-photos.ini"))
    reglages["base"]["nom"] = "esma_photos_test_py"
    reglages["chemins"] = {"stockage": str(tmp_path / "stockage"), "medias": str(tmp_path / "medias")}
    b = reglages["base"]
    serveur = pymysql.connect(host=b["hote"], port=int(b["port"]), user=b["utilisateur"], password=b["mot_de_passe"], autocommit=True)
    with serveur.cursor() as c:
        c.execute("DROP DATABASE IF EXISTS esma_photos_test_py")
        c.execute("CREATE DATABASE esma_photos_test_py CHARACTER SET utf8mb4")
    cnx = base.connexion(reglages)
    schema = "\n".join(l for l in (RACINE / "base" / "schema.sql").read_text("utf-8").splitlines() if not l.startswith("--"))
    with cnx.cursor() as c:
        for requete in filter(str.strip, schema.split(";")):
            c.execute(requete)
        c.execute("INSERT INTO etablissements (nom, slug) VALUES ('ESMA', 'esma')")
        c.execute("INSERT INTO evenements (etablissement_id, titre, slug, date_evenement) VALUES (1, 'Gala', 'gala', '2026-12-12')")
    cnx.commit()
    yield cnx, reglages
    cnx.close()
    with serveur.cursor() as c:
        c.execute("DROP DATABASE esma_photos_test_py")
    serveur.close()


def ajouter_photo(cnx, reglages, numero, tronquee=False):
    ident = str(uuid.uuid4())
    chemin = Path(reglages["chemins"]["stockage"]) / "originaux" / "1" / f"{ident}.jpg"
    chemin.parent.mkdir(parents=True, exist_ok=True)
    Image.effect_noise((1500, 1000), 60).convert("RGB").save(chemin, "JPEG", quality=90)
    if tronquee:
        chemin.write_bytes(chemin.read_bytes()[:60_000])
    with cnx.cursor() as c:
        c.execute(
            "INSERT INTO photos (uuid, evenement_id, numero, nom_origine, extension, sha1, poids) VALUES (%s, 1, %s, 'a.jpg', 'jpg', %s, 10)",
            (ident, numero, f"{numero:040d}"),
        )
        photo_id = c.lastrowid
        c.execute("INSERT INTO taches (photo_id) VALUES (%s)", (photo_id,))
    cnx.commit()
    return photo_id, ident


def lire(cnx, table, colonne, valeur):
    with cnx.cursor() as c:
        c.execute(f"SELECT * FROM {table} WHERE {colonne} = %s", (valeur,))
        ligne = c.fetchone()
    cnx.commit()
    return ligne


def test_photo_valide_passe_en_traitee_avec_dimensions(cadre):
    cnx, reglages = cadre
    photo_id, ident = ajouter_photo(cnx, reglages, 1)
    assert travailleur.traiter_une(cnx, reglages) is True
    photo = lire(cnx, "photos", "id", photo_id)
    assert (photo["statut"], photo["largeur"], photo["hauteur"]) == ("traitee", 1500, 1000)
    assert photo["couleur_attente"].startswith("#")
    assert lire(cnx, "taches", "photo_id", photo_id)["statut"] == "faite"
    medias = Path(reglages["chemins"]["medias"]) / "1"
    assert (medias / f"{ident}-m.webp").is_file() and (medias / f"{ident}-e.webp").is_file()


def test_jpeg_tronque_trois_echecs_puis_erreur(cadre):
    cnx, reglages = cadre
    photo_id, _ = ajouter_photo(cnx, reglages, 1, tronquee=True)
    for attendu in ("en_attente", "en_attente", "erreur"):
        assert travailleur.traiter_une(cnx, reglages) is True
        assert lire(cnx, "photos", "id", photo_id)["statut"] == attendu
    assert lire(cnx, "photos", "id", photo_id)["message_erreur"]
    assert lire(cnx, "taches", "photo_id", photo_id)["statut"] == "echouee"
    assert travailleur.traiter_une(cnx, reglages) is False


def test_continue_apres_une_erreur(cadre):
    cnx, reglages = cadre
    ajouter_photo(cnx, reglages, 1, tronquee=True)
    valide, _ = ajouter_photo(cnx, reglages, 2)
    while travailleur.traiter_une(cnx, reglages):
        pass
    assert lire(cnx, "photos", "id", valide)["statut"] == "traitee"


def test_file_vide_renvoie_false(cadre):
    cnx, reglages = cadre
    assert travailleur.traiter_une(cnx, reglages) is False


def test_photo_masquee_avant_traitement_reste_masquee(cadre):
    cnx, reglages = cadre
    photo_id, _ = ajouter_photo(cnx, reglages, 1)
    with cnx.cursor() as c:
        c.execute("UPDATE photos SET statut = 'masquee' WHERE id = %s", (photo_id,))
    cnx.commit()
    travailleur.traiter_une(cnx, reglages)
    photo = lire(cnx, "photos", "id", photo_id)
    assert (photo["statut"], photo["largeur"]) == ("masquee", 1500)


def test_tache_abandonnee_par_un_travailleur_arrete_est_reprise(cadre):
    cnx, reglages = cadre
    photo_id, _ = ajouter_photo(cnx, reglages, 1)
    assert base.prendre_tache(cnx)["photo_id"] == photo_id
    assert base.prendre_tache(cnx) is None
    with cnx.cursor() as c:
        c.execute("UPDATE taches SET maj_le = NOW() - INTERVAL 11 MINUTE")
    cnx.commit()
    base.reprendre_abandonnees(cnx)
    assert base.prendre_tache(cnx)["photo_id"] == photo_id


def test_photo_supprimee_pendant_le_traitement_ne_laisse_aucun_fichier(cadre, monkeypatch):
    cnx, reglages = cadre
    _, ident = ajouter_photo(cnx, reglages, 1)
    traiter = travailleur.images.traiter

    def traiter_puis_supprimer(*args):
        resultat = traiter(*args)
        with cnx.cursor() as c:
            c.execute("DELETE FROM evenements WHERE id = 1")
        cnx.commit()
        return resultat

    monkeypatch.setattr(travailleur.images, "traiter", traiter_puis_supprimer)
    assert travailleur.traiter_une(cnx, reglages) is True
    assert not (Path(reglages["chemins"]["medias"]) / "1").exists()
    assert not (Path(reglages["chemins"]["stockage"]) / "originaux" / "1").exists()
