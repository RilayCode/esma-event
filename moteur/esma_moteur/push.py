"""Envoi des notifications push (tables de base/migrations/2026-12-17-notifications-push.sql).

PHP prépare un message dans « envois_push » à la première publication d'un événement ; le travailleur le prend ici
et l'envoie à chaque appareil abonné, signé avec la clé privée VAPID (section [push] de la configuration).
Un appareil qui a désinstallé l'application (réponse 404 ou 410) est oublié.
"""
import json
import logging

import pymysql

journal = logging.getLogger("esma.push")
OUBLIER = {404, 410}


def expedier_webpush(abonnement: dict, message: dict, reglages_push: dict) -> int:
    """Envoi réel, chiffré et signé (bibliothèque pywebpush). Rend le code HTTP du service de push."""
    from pywebpush import WebPushException, webpush

    try:
        reponse = webpush(
            subscription_info=abonnement,
            data=json.dumps(message, ensure_ascii=False),
            vapid_private_key=reglages_push["cle_privee"],
            vapid_claims={"sub": reglages_push.get("contact") or "mailto:photos@esma.test"},
            ttl=86400,
            timeout=15,
        )
        return reponse.status_code
    except WebPushException as erreur:
        if erreur.response is not None:
            return erreur.response.status_code
        raise


def envoyer_en_attente(cnx, reglages: dict, expedier=expedier_webpush) -> bool:
    """Envoie le plus ancien message en attente. Vrai si un message a été pris."""
    reglages_push = reglages.get("push") or {}
    if not reglages_push.get("cle_privee"):
        return False
    try:
        with cnx.cursor() as c:
            c.execute("SELECT id, evenement_id, titre, texte, lien FROM envois_push WHERE envoye_le IS NULL ORDER BY id LIMIT 1 FOR UPDATE SKIP LOCKED")
            envoi = c.fetchone()
            if envoi:
                c.execute("UPDATE envois_push SET envoye_le = NOW() WHERE id = %s", (envoi["id"],))
            cnx.commit()
            if not envoi:
                return False
            c.execute("SELECT id, adresse, cle_p256dh, cle_auth FROM abonnements_push ORDER BY id")
            abonnements = c.fetchall()
        cnx.commit()
    except pymysql.err.ProgrammingError:
        cnx.rollback()
        return False  # migration pas encore appliquée

    message = {"titre": envoi["titre"], "texte": envoi["texte"], "lien": envoi["lien"], "tag": f"evenement-{envoi['evenement_id']}"}
    recus, echecs, oublies = 0, 0, []
    for abonnement in abonnements:
        info = {"endpoint": abonnement["adresse"], "keys": {"p256dh": abonnement["cle_p256dh"], "auth": abonnement["cle_auth"]}}
        try:
            statut = expedier(info, message, reglages_push)
        except Exception as erreur:  # un appareil injoignable ne bloque pas les autres
            journal.warning("Notification non envoyée : %s", erreur)
            echecs += 1
            continue
        if 200 <= statut < 300:
            recus += 1
        else:
            echecs += 1
            if statut in OUBLIER:
                oublies.append(abonnement["id"])

    with cnx.cursor() as c:
        if oublies:
            c.execute(f"DELETE FROM abonnements_push WHERE id IN ({', '.join(['%s'] * len(oublies))})", oublies)
        c.execute("UPDATE envois_push SET nb_recus = %s, nb_echecs = %s WHERE id = %s", (recus, echecs, envoi["id"]))
    cnx.commit()
    journal.info("Notification « %s » : %d reçue(s), %d échec(s).", envoi["texte"], recus, echecs)
    return True
