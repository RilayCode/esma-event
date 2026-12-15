"""Tables de la recherche par visage (voir base/migrations/2026-12-15-recherche-visage.sql)."""
import pymysql

from .visages import empreinte_depuis_octets


def recherche_active(cnx) -> bool:
    """Interrupteur des Réglages admin. Sans la migration, la recherche est simplement éteinte."""
    try:
        with cnx.cursor() as c:
            c.execute("SELECT valeur FROM reglages WHERE cle = 'recherche_visage'")
            ligne = c.fetchone()
        cnx.commit()
    except pymysql.err.ProgrammingError:
        cnx.rollback()
        return False
    return bool(ligne) and ligne["valeur"] == "1"


def planifier(cnx, modele: str) -> None:
    """Met en file les photos traitées jamais analysées (nouveaux envois comme archives),
    et celles analysées avec un autre modèle."""
    with cnx.cursor() as c:
        c.execute(
            "INSERT IGNORE INTO analyses_visages (photo_id)"
            " SELECT p.id FROM photos p LEFT JOIN analyses_visages a ON a.photo_id = p.id"
            " WHERE p.statut = 'traitee' AND a.photo_id IS NULL"
        )
        c.execute(
            "UPDATE analyses_visages SET statut = 'a_faire', tentatives = 0"
            " WHERE statut IN ('faite', 'echouee') AND modele <> %s",
            (modele,),
        )
    cnx.commit()


def reprendre_abandonnees(cnx) -> None:
    with cnx.cursor() as c:
        c.execute("UPDATE analyses_visages SET statut = 'a_faire' WHERE statut = 'en_cours' AND maj_le < NOW() - INTERVAL 10 MINUTE")
    cnx.commit()


def prendre(cnx) -> dict | None:
    with cnx.cursor() as c:
        c.execute(
            "SELECT a.photo_id, a.tentatives, p.uuid, p.evenement_id, p.extension"
            " FROM analyses_visages a JOIN photos p ON p.id = a.photo_id"
            " WHERE a.statut = 'a_faire' ORDER BY a.photo_id LIMIT 1 FOR UPDATE SKIP LOCKED"
        )
        analyse = c.fetchone()
        if analyse:
            c.execute("UPDATE analyses_visages SET statut = 'en_cours' WHERE photo_id = %s", (analyse["photo_id"],))
    cnx.commit()
    return analyse


def enregistrer(cnx, photo_id: int, visages: list, modele: str) -> None:
    """Remplace les visages de la photo : relancer l'analyse ne crée jamais de doublon."""
    with cnx.cursor() as c:
        c.execute("DELETE FROM visages WHERE photo_id = %s", (photo_id,))
        if visages:
            c.executemany(
                "INSERT INTO visages (photo_id, x, y, l, h, score, modele, empreinte) VALUES (%s, %s, %s, %s, %s, %s, %s, %s)",
                [(photo_id, v.x, v.y, v.l, v.h, v.score, modele, v.octets()) for v in visages],
            )
        c.execute(
            "UPDATE analyses_visages SET statut = 'faite', nb_visages = %s, modele = %s WHERE photo_id = %s",
            (len(visages), modele, photo_id),
        )
    cnx.commit()


def echouer(cnx, analyse: dict, modele: str, tentatives_max: int) -> None:
    tentatives = analyse["tentatives"] + 1
    with cnx.cursor() as c:
        c.execute(
            "UPDATE analyses_visages SET tentatives = %s, statut = %s, modele = %s WHERE photo_id = %s",
            (tentatives, "echouee" if tentatives >= tentatives_max else "a_faire", modele, analyse["photo_id"]),
        )
    cnx.commit()


def bloques(cnx, modele: str) -> list:
    with cnx.cursor() as c:
        c.execute("SELECT empreinte FROM visages_bloques WHERE modele = %s", (modele,))
        lignes = c.fetchall()
    cnx.commit()
    return [empreinte_depuis_octets(l["empreinte"]) for l in lignes]


def version(cnx, table: str, modele: str) -> tuple:
    """Change dès qu'une ligne est ajoutée ou retirée : sert à rafraîchir le cache du service."""
    with cnx.cursor() as c:
        c.execute(f"SELECT COUNT(*) AS n, COALESCE(MAX(id), 0) AS m FROM {table} WHERE modele = %s", (modele,))
        ligne = c.fetchone()
    cnx.commit()
    return ligne["n"], ligne["m"]


def visages(cnx, modele: str) -> tuple[list, list, list]:
    with cnx.cursor() as c:
        c.execute("SELECT id, photo_id, empreinte FROM visages WHERE modele = %s ORDER BY id", (modele,))
        lignes = c.fetchall()
    cnx.commit()
    return [l["id"] for l in lignes], [l["photo_id"] for l in lignes], [empreinte_depuis_octets(l["empreinte"]) for l in lignes]
