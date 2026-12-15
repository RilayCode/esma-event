"""Accès à la file d'attente (table « taches »)."""
import pymysql


def connexion(config: dict) -> pymysql.Connection:
    b = config["base"]
    return pymysql.connect(
        host=b["hote"],
        port=int(b["port"]),
        user=b["utilisateur"],
        password=b["mot_de_passe"],
        database=b["nom"],
        charset="utf8mb4",
        cursorclass=pymysql.cursors.DictCursor,
    )


def prendre_tache(cnx) -> dict | None:
    """Réserve la plus ancienne tâche ; SKIP LOCKED permet à plusieurs travailleurs de se partager la file."""
    with cnx.cursor() as c:
        c.execute(
            "SELECT t.id, t.photo_id, t.tentatives, p.uuid, p.evenement_id, p.extension"
            " FROM taches t JOIN photos p ON p.id = t.photo_id"
            " WHERE t.statut = 'a_faire' AND t.type = 'traiter'"
            " ORDER BY t.id LIMIT 1 FOR UPDATE SKIP LOCKED"
        )
        tache = c.fetchone()
        if tache:
            c.execute("UPDATE taches SET statut = 'en_cours', progression = 0 WHERE id = %s", (tache["id"],))
    cnx.commit()
    return tache


def avancer(cnx, tache_id: int, progression: int) -> None:
    with cnx.cursor() as c:
        c.execute("UPDATE taches SET progression = %s WHERE id = %s", (progression, tache_id))
    cnx.commit()


def reprendre_abandonnees(cnx) -> None:
    """Une tâche « en cours » depuis 10 minutes vient d'un travailleur arrêté brutalement."""
    with cnx.cursor() as c:
        c.execute("UPDATE taches SET statut = 'a_faire' WHERE statut = 'en_cours' AND maj_le < NOW() - INTERVAL 10 MINUTE")
    cnx.commit()


def reussir(cnx, tache: dict, resultat) -> None:
    with cnx.cursor() as c:
        # Une photo masquée entre-temps par l'admin doit le rester.
        c.execute(
            "UPDATE photos SET largeur = %s, hauteur = %s, date_prise = %s, couleur_attente = %s, message_erreur = NULL,"
            " statut = IF(statut = 'masquee', 'masquee', 'traitee') WHERE id = %s",
            (resultat.largeur, resultat.hauteur, resultat.date_prise, resultat.couleur_attente, tache["photo_id"]),
        )
        c.execute("UPDATE taches SET statut = 'faite', progression = 100 WHERE id = %s", (tache["id"],))
    cnx.commit()


def photo_existe(cnx, photo_id: int) -> bool:
    with cnx.cursor() as c:
        c.execute("SELECT 1 FROM photos WHERE id = %s", (photo_id,))
        trouvee = c.fetchone() is not None
    cnx.commit()
    return trouvee


def echouer(cnx, tache: dict, message: str, tentatives_max: int) -> None:
    tentatives = tache["tentatives"] + 1
    definitif = tentatives >= tentatives_max
    with cnx.cursor() as c:
        c.execute(
            "UPDATE taches SET tentatives = %s, statut = %s WHERE id = %s",
            (tentatives, "echouee" if definitif else "a_faire", tache["id"]),
        )
        if definitif:
            c.execute("UPDATE photos SET statut = 'erreur', message_erreur = %s WHERE id = %s", (message[:255], tache["photo_id"]))
    cnx.commit()
