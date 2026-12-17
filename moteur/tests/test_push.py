from pathlib import Path

import pymysql
import pytest

from esma_moteur import base, config, push

RACINE = Path(__file__).resolve().parents[2]


def executer_fichier(cnx, chemin):
    texte = "\n".join(l for l in chemin.read_text("utf-8").splitlines() if not l.strip().startswith("--"))
    with cnx.cursor() as c:
        for requete in filter(str.strip, texte.split(";")):
            c.execute(requete)
    cnx.commit()


@pytest.fixture
def cadre():
    reglages = config.charger(str(RACINE / "config" / "esma-photos.ini"))
    reglages["base"]["nom"] = "esma_photos_test_push"
    reglages["push"] = {"cle_privee": "cle-de-test", "contact": "mailto:photos@esma.test"}
    b = reglages["base"]
    serveur = pymysql.connect(host=b["hote"], port=int(b["port"]), user=b["utilisateur"], password=b["mot_de_passe"], autocommit=True)
    with serveur.cursor() as c:
        c.execute("DROP DATABASE IF EXISTS esma_photos_test_push")
        c.execute("CREATE DATABASE esma_photos_test_push CHARACTER SET utf8mb4")
    cnx = base.connexion(reglages)
    executer_fichier(cnx, RACINE / "base" / "schema.sql")
    executer_fichier(cnx, RACINE / "base" / "migrations" / "2026-12-17-notifications-push.sql")
    with cnx.cursor() as c:
        c.execute("INSERT INTO etablissements (nom, slug) VALUES ('ESMA', 'esma')")
        c.execute("INSERT INTO evenements (etablissement_id, titre, slug, date_evenement) VALUES (1, 'Gala', 'gala', '2026-12-12')")
        for n in range(3):
            c.execute(
                "INSERT INTO abonnements_push (empreinte, adresse, cle_p256dh, cle_auth) VALUES (%s, %s, 'p', 'a')",
                (f"{n:064d}", f"https://fcm.googleapis.com/fcm/send/{n}"),
            )
        c.execute("INSERT INTO envois_push (evenement_id, titre, texte, lien) VALUES (1, 'Nouvelles photos', '« Gala » : les photos sont en ligne.', '/evenements/gala')")
    cnx.commit()
    yield cnx, reglages
    cnx.close()
    with serveur.cursor() as c:
        c.execute("DROP DATABASE esma_photos_test_push")
    serveur.close()


def lignes(cnx, requete):
    with cnx.cursor() as c:
        c.execute(requete)
        resultat = c.fetchall()
    cnx.commit()
    return resultat


def test_un_message_part_une_fois_vers_chaque_appareil(cadre):
    cnx, reglages = cadre
    recus = []

    def expedier(abonnement, message, reglages_push):
        recus.append((abonnement["endpoint"], message))
        return 201

    assert push.envoyer_en_attente(cnx, reglages, expedier) is True
    assert push.envoyer_en_attente(cnx, reglages, expedier) is False
    assert len(recus) == 3
    assert recus[0][1] == {"titre": "Nouvelles photos", "texte": "« Gala » : les photos sont en ligne.", "lien": "/evenements/gala", "tag": "evenement-1"}
    envoi = lignes(cnx, "SELECT envoye_le, nb_recus, nb_echecs FROM envois_push")[0]
    assert envoi["envoye_le"] is not None and envoi["nb_recus"] == 3 and envoi["nb_echecs"] == 0


def test_un_appareil_desinstalle_est_oublie(cadre):
    cnx, reglages = cadre

    def expedier(abonnement, message, reglages_push):
        return 410 if abonnement["endpoint"].endswith("/1") else 201

    push.envoyer_en_attente(cnx, reglages, expedier)
    restants = [l["adresse"] for l in lignes(cnx, "SELECT adresse FROM abonnements_push ORDER BY id")]
    assert restants == ["https://fcm.googleapis.com/fcm/send/0", "https://fcm.googleapis.com/fcm/send/2"]
    assert lignes(cnx, "SELECT nb_echecs FROM envois_push")[0]["nb_echecs"] == 1


def test_une_panne_d_un_appareil_n_arrete_pas_les_autres(cadre):
    cnx, reglages = cadre

    def expedier(abonnement, message, reglages_push):
        if abonnement["endpoint"].endswith("/0"):
            raise OSError("réseau coupé")
        return 201

    push.envoyer_en_attente(cnx, reglages, expedier)
    envoi = lignes(cnx, "SELECT nb_recus, nb_echecs FROM envois_push")[0]
    assert (envoi["nb_recus"], envoi["nb_echecs"]) == (2, 1)
    assert len(lignes(cnx, "SELECT id FROM abonnements_push")) == 3


def test_sans_cle_ni_migration_rien_ne_part(cadre):
    cnx, reglages = cadre
    sans_cle = {k: v for k, v in reglages.items() if k != "push"}
    assert push.envoyer_en_attente(cnx, sans_cle, lambda *a: 201) is False
    with cnx.cursor() as c:
        c.execute("DROP TABLE envois_push")
    cnx.commit()
    assert push.envoyer_en_attente(cnx, reglages, lambda *a: 201) is False
