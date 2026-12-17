"""Recherche par visage : la logique avec un faux analyseur (rapide, sans modèles), puis la base, le travailleur et le service.

Le faux analyseur lit la couleur de l'image : rouge = qui est sur la photo, vert = combien de visages.
Un vrai test avec les modèles est à la fin ; il est sauté si les modèles ne sont pas téléchargés.
"""
import base64
import io
import json
import threading
import urllib.error
import urllib.request
from http.server import HTTPServer
from pathlib import Path

import numpy as np
import pytest
from PIL import Image

from esma_moteur import analyse_visages, visages_base
from esma_moteur import visages as V
from esma_moteur.recherche import SEUILS, ErreurSelfie, Seuils, chercher, empreinte_selfie, scores_elargis, visages_a_retirer
from esma_moteur.service import Moteur, gestionnaire
from test_travailleur import RACINE, ajouter_photo, cadre  # noqa: F401 (cadre est une fixture)

DIM = 640


def personne(k: int, bruit: float = 0.0, graine: int = 0) -> np.ndarray:
    """Une empreinte stable par personne ; `bruit` imite une autre photo de la même personne."""
    base = np.random.default_rng(1000 + k).normal(size=DIM)
    if bruit:
        base = base / np.linalg.norm(base) + bruit * np.random.default_rng(graine).normal(size=DIM) / np.sqrt(DIM)
    return V.normaliser(base)


class FauxAnalyseur:
    modele = "fusion"

    def detecter(self, image, score_min=0.0, cote_min=0):
        b, g, r = (int(x) for x in image[0, 0])
        largeurs = [200, 180, 60][: round(g / 100)] if g < 250 else [200, 40]
        return [np.array([10, 10, l, l] + [0] * 10 + [0.9], dtype=np.float32) for l in largeurs]

    def empreintes(self, image, lignes):
        r = int(image[0, 0][2])
        return [personne(round(r / 40)) for _ in lignes]

    def visages(self, image, score_min=0.0, cote_min=0):
        lignes = self.detecter(image)
        return [V.Visage(0.1, 0.1, 0.2, 0.2, 0.9, e) for e in self.empreintes(image, lignes)]


def image(qui: int, visages: int = 1) -> np.ndarray:
    tableau = np.zeros((8, 8, 3), np.uint8)
    tableau[:, :, 2] = 40 * qui
    tableau[:, :, 1] = 100 * visages if visages <= 2 else 255
    return tableau


def jpeg(qui: int, visages: int = 1) -> bytes:
    sortie = io.BytesIO()
    Image.fromarray(image(qui, visages)[:, :, ::-1].copy()).resize((64, 64)).save(sortie, "JPEG", quality=95)
    return sortie.getvalue()


# ---------- Logique de recherche ----------

def test_selfie_sans_visage_ou_a_plusieurs():
    a = FauxAnalyseur()
    with pytest.raises(ErreurSelfie) as erreur:
        empreinte_selfie(a, [image(1, visages=0)])
    assert erreur.value.code == "aucun_visage"
    with pytest.raises(ErreurSelfie) as erreur:
        empreinte_selfie(a, [image(1), image(1, visages=2)])
    assert erreur.value.code == "plusieurs_visages"
    # Un visage lointain derrière (bien plus petit) ne gêne pas.
    assert empreinte_selfie(a, [image(1, visages=3)]) @ personne(1) > 0.99


def test_rafale_moyennee_et_coherente():
    a = FauxAnalyseur()
    assert empreinte_selfie(a, [image(2), image(2, visages=0), image(2)]) @ personne(2) > 0.99
    with pytest.raises(ErreurSelfie) as erreur:
        empreinte_selfie(a, [image(2), image(3), image(2)])
    assert erreur.value.code == "images_differentes"


def test_chercher_separe_sures_et_possibles_et_garde_le_meilleur_visage_par_photo():
    moi = personne(1)
    index = V.Index(
        ids=[1, 2, 3, 4],
        photos=[10, 10, 20, 30],
        empreintes=[personne(1, 0.4, 1), personne(5), personne(1, 1.4, 2), personne(6)],
    )
    seuils = Seuils(sur=0.6, possible=0.3, expansion=0.99, blocage=0.3)
    resultat = chercher(index, moi, seuils, expansion=False)
    assert [p["photo_id"] for p in resultat["sures"]] == [10]
    assert [p["photo_id"] for p in resultat["possibles"]] == [20]
    assert all(p["photo_id"] != 30 for p in resultat["sures"] + resultat["possibles"])


def test_l_expansion_retrouve_une_photo_tres_retouchee_grace_aux_photos_sures():
    """Le selfie ressemble peu à la photo retouchée ; les photos sûres, elles, lui ressemblent : elle remonte."""
    rng = np.random.default_rng(3)
    commun, propre_selfie, propre_photos = (V.normaliser(rng.normal(size=DIM)) for _ in range(3))
    selfie = V.normaliser(commun + 0.9 * propre_selfie)
    sures = [V.normaliser(commun + 0.8 * propre_photos + 0.3 * V.normaliser(rng.normal(size=DIM))) for _ in range(4)]
    retouchee = V.normaliser(0.45 * commun + propre_photos)
    autres = [V.normaliser(rng.normal(size=DIM)) for _ in range(50)]
    index = V.Index(range(55), range(55), sures + [retouchee] + autres)
    seuils = Seuils(sur=0.45, possible=0.35, expansion=0.5, blocage=0.35)

    sans = scores_elargis(index, selfie, seuils, expansion=False)
    avec = scores_elargis(index, selfie, seuils)
    assert sans[4] < seuils.possible <= avec[4]
    assert (avec >= sans).all()
    assert (avec[5:] < seuils.possible).all()


def test_visages_a_retirer_retire_large():
    index = V.Index([7, 8, 9], [1, 2, 3], [personne(1, 0.4, 1), personne(1, 1.2, 2), personne(2)])
    ids = visages_a_retirer(index, personne(1), SEUILS["fusion"])
    assert 7 in ids and 9 not in ids


def test_index_refuse_des_empreintes_d_un_autre_modele():
    index = V.Index([1], [1], [np.ones(512)])
    with pytest.raises(ValueError):
        index.ressemblances(np.ones(128))


def test_la_fusion_vaut_la_moyenne_des_deux_ressemblances():
    rng = np.random.default_rng(0)
    a1, a2 = V.normaliser(rng.normal(size=512)), V.normaliser(rng.normal(size=512))
    s1, s2 = V.normaliser(rng.normal(size=128)), V.normaliser(rng.normal(size=128))
    f1, f2 = V.normaliser(np.concatenate([a1, s1])), V.normaliser(np.concatenate([a2, s2]))
    assert f1 @ f2 == pytest.approx((a1 @ a2 + s1 @ s2) / 2, abs=1e-5)
    parts = V.declinaisons("fusion", f1)
    assert parts["auraface"] @ a1 == pytest.approx(1, abs=1e-5)
    assert parts["sface"] @ s1 == pytest.approx(1, abs=1e-5)
    assert V.declinaisons("sface", s1).keys() == {"sface"}


def test_empreinte_en_octets_aller_retour():
    e = personne(4)
    assert np.allclose(V.empreinte_depuis_octets(V.empreinte_en_octets(e)), e)
    with pytest.raises(ValueError):
        V.empreinte_depuis_octets(b"\0" * 12)


# ---------- Base, travailleur et service ----------

@pytest.fixture
def base_visages(cadre):  # noqa: F811
    cnx, reglages = cadre
    migration = "\n".join(l for l in (RACINE / "base" / "migrations" / "2026-12-15-recherche-visage.sql").read_text("utf-8").splitlines() if not l.startswith("--"))
    with cnx.cursor() as c:
        for requete in filter(str.strip, migration.split(";")):
            c.execute(requete)
    cnx.commit()
    analyse_visages._bloques = None
    yield cnx, reglages


def executer(cnx, sql, *parametres):
    with cnx.cursor() as c:
        c.execute(sql, parametres)
        lignes = c.fetchall()
    cnx.commit()
    return lignes


def photo_traitee(cnx, reglages, numero, qui, visages=1):
    photo_id, ident = ajouter_photo(cnx, reglages, numero)
    chemin = Path(reglages["chemins"]["stockage"]) / "originaux" / "1" / f"{ident}.jpg"
    chemin.write_bytes(jpeg(qui, visages))
    executer(cnx, "UPDATE photos SET statut = 'traitee' WHERE id = %s", photo_id)
    executer(cnx, "DELETE FROM taches WHERE photo_id = %s", photo_id)
    return photo_id


def allumer(cnx):
    executer(cnx, "INSERT INTO reglages (cle, valeur) VALUES ('recherche_visage', '1')")


def test_le_travailleur_attend_l_interrupteur_puis_analyse_toutes_les_photos(base_visages):
    cnx, reglages = base_visages
    a = photo_traitee(cnx, reglages, 1, qui=1)
    b = photo_traitee(cnx, reglages, 2, qui=2, visages=2)
    analyseur = FauxAnalyseur()

    assert analyse_visages.analyser_une(cnx, reglages, analyseur) is False
    allumer(cnx)
    assert analyse_visages.analyser_une(cnx, reglages, analyseur)
    assert analyse_visages.analyser_une(cnx, reglages, analyseur)
    assert analyse_visages.analyser_une(cnx, reglages, analyseur) is False

    lignes = executer(cnx, "SELECT photo_id, statut, nb_visages, modele FROM analyses_visages ORDER BY photo_id")
    assert [tuple(l.values()) for l in lignes] == [(a, "faite", 1, "fusion"), (b, "faite", 2, "fusion")]
    empreinte = executer(cnx, "SELECT empreinte FROM visages WHERE photo_id = %s", a)[0]["empreinte"]
    assert V.empreinte_depuis_octets(empreinte) @ personne(1) > 0.99


def test_le_travailleur_n_enregistre_pas_une_personne_qui_a_demande_a_ne_plus_apparaitre(base_visages):
    cnx, reglages = base_visages
    allumer(cnx)
    executer(cnx, "INSERT INTO visages_bloques (modele, empreinte) VALUES ('fusion', %s)", V.empreinte_en_octets(personne(3)))
    photo = photo_traitee(cnx, reglages, 1, qui=3)
    assert analyse_visages.analyser_une(cnx, reglages, FauxAnalyseur())
    assert executer(cnx, "SELECT COUNT(*) AS n FROM visages WHERE photo_id = %s", photo)[0]["n"] == 0


def test_une_photo_illisible_est_abandonnee_apres_trois_essais(base_visages):
    cnx, reglages = base_visages
    allumer(cnx)
    photo, _ = ajouter_photo(cnx, reglages, 1, tronquee=True)
    executer(cnx, "UPDATE photos SET statut = 'traitee' WHERE id = %s", photo)
    executer(cnx, "DELETE FROM taches")
    analyseur = FauxAnalyseur()
    analyseur.visages = lambda image, **_: (_ for _ in ()).throw(ValueError("abîmée"))
    for _ in range(3):
        assert analyse_visages.analyser_une(cnx, reglages, analyseur)
    assert executer(cnx, "SELECT statut, tentatives FROM analyses_visages")[0] == {"statut": "echouee", "tentatives": 3}
    assert analyse_visages.analyser_une(cnx, reglages, analyseur) is False


def peupler(cnx, reglages):
    allumer(cnx)
    photos = {qui: photo_traitee(cnx, reglages, qui, qui=qui) for qui in (1, 2, 3)}
    while analyse_visages.analyser_une(cnx, reglages, FauxAnalyseur()):
        pass
    return photos


def test_le_service_retrouve_les_photos_d_une_personne(base_visages):
    cnx, reglages = base_visages
    photos = peupler(cnx, reglages)
    moteur = Moteur(reglages, analyseur=FauxAnalyseur(), cnx=cnx)
    resultat = moteur.rechercher({"images": [base64.b64encode(jpeg(2)).decode()] * 3})
    assert [p["photo_id"] for p in resultat["sures"]] == [photos[2]]
    assert resultat["bloque"] is False
    assert moteur.etat() == {"modele": "fusion", "visages": 3}


def test_semblables_retrouve_la_personne_d_un_visage_deja_analyse(base_visages):
    cnx, reglages = base_visages
    photos = peupler(cnx, reglages)
    autre = photo_traitee(cnx, reglages, 4, qui=2)  # la personne 2 sur une deuxième photo
    while analyse_visages.analyser_une(cnx, reglages, FauxAnalyseur()):
        pass
    moteur = Moteur(reglages, analyseur=FauxAnalyseur(), cnx=cnx)
    visage = executer(cnx, "SELECT id FROM visages WHERE photo_id = %s", photos[2])[0]["id"]
    trouvees = [p["photo_id"] for p in moteur.semblables({"visage_id": visage})["sures"]]
    assert sorted(trouvees) == sorted([photos[2], autre])
    assert moteur.semblables({"visage_id": 999999}) == {"sures": []}
    with pytest.raises(V.ImageIllisible):
        moteur.semblables({"visage_id": "1"})


def test_ne_plus_apparaitre_donne_les_visages_et_une_empreinte_par_reseau(base_visages):
    cnx, reglages = base_visages
    photos = peupler(cnx, reglages)
    moteur = Moteur(reglages, analyseur=FauxAnalyseur(), cnx=cnx)
    resultat = moteur.retirer({"images": [base64.b64encode(jpeg(1)).decode()]})
    ids = executer(cnx, "SELECT id FROM visages WHERE photo_id = %s", photos[1])
    assert resultat["visages"] == [ids[0]["id"]]
    tailles = {nom: len(base64.b64decode(e)) // 4 for nom, e in resultat["empreintes"].items()}
    assert tailles == {"fusion": 640, "auraface": 512, "sface": 128}

    # Ce que PHP fait ensuite : effacer et bloquer. La personne n'est plus trouvée, même par elle-même.
    executer(cnx, "DELETE FROM visages WHERE id = %s", ids[0]["id"])
    for nom, e in resultat["empreintes"].items():
        executer(cnx, "INSERT INTO visages_bloques (modele, empreinte) VALUES (%s, %s)", nom, base64.b64decode(e))
    assert moteur.rechercher({"images": [base64.b64encode(jpeg(1)).decode()]}) == {"sures": [], "possibles": [], "bloque": True}


def test_le_service_http_repond_avec_des_codes_clairs(base_visages):
    cnx, reglages = base_visages
    peupler(cnx, reglages)
    serveur = HTTPServer(("127.0.0.1", 0), gestionnaire(Moteur(reglages, analyseur=FauxAnalyseur(), cnx=cnx)))
    fil = threading.Thread(target=serveur.serve_forever, daemon=True)
    fil.start()
    adresse = f"http://127.0.0.1:{serveur.server_port}"
    sans_proxy = urllib.request.build_opener(urllib.request.ProxyHandler({}))

    def poster(chemin, donnees):
        requete = urllib.request.Request(adresse + chemin, json.dumps(donnees).encode(), {"Content-Type": "application/json"})
        try:
            with sans_proxy.open(requete, timeout=10) as reponse:
                return reponse.status, json.loads(reponse.read())
        except urllib.error.HTTPError as erreur:
            return erreur.code, json.loads(erreur.read())

    try:
        assert poster("/rechercher", {"images": ["pas une image"]}) == (422, {"erreur": "image_illisible"})
        assert poster("/rechercher", {"images": [base64.b64encode(jpeg(1, visages=2)).decode()]}) == (422, {"erreur": "plusieurs_visages"})
        statut, corps = poster("/rechercher", {"images": [base64.b64encode(jpeg(3)).decode()]})
        assert statut == 200 and len(corps["sures"]) == 1
        with sans_proxy.open(adresse + "/etat", timeout=10) as reponse:
            assert json.loads(reponse.read())["visages"] == 3
    finally:
        serveur.shutdown()


# ---------- Avec les vrais modèles ----------

@pytest.mark.skipif(not V.disponible("fusion"), reason="modèles absents : python moteur/telecharger_modeles.py")
def test_les_vrais_modeles_ne_voient_aucun_visage_dans_du_bruit_et_tiennent_le_retournement():
    a = V.Analyseur(modele="fusion")
    bruit = np.random.default_rng(0).integers(0, 255, (480, 640, 3), dtype=np.uint8)
    assert a.visages(bruit) == []
    # Un « visage » aligné et son miroir donnent la même empreinte grâce au retournement.
    aligne = np.random.default_rng(1).integers(0, 255, (112, 112, 3), dtype=np.uint8)
    e1 = a._encoder("auraface", [aligne])[0]
    e2 = a._encoder("auraface", [np.ascontiguousarray(aligne[:, ::-1])])[0]
    assert e1 @ e2 > 0.999
