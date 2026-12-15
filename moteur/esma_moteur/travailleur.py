"""Traite les photos en attente, une par une."""
import logging
from pathlib import Path

from . import analyse_visages, base, images

TENTATIVES_MAX = 3
journal = logging.getLogger("esma.travailleur")


def traiter_une(cnx, config: dict) -> bool:
    """Renvoie False quand il n'y a plus rien à faire. Les photos à traiter passent avant l'analyse des visages."""
    tache = base.prendre_tache(cnx)
    if tache is None:
        return analyse_visages.analyser_une(cnx, config)
    evenement = str(tache["evenement_id"])
    original = Path(config["chemins"]["stockage"]) / "originaux" / evenement / f"{tache['uuid']}.{tache['extension']}"
    sortie = Path(config["chemins"]["medias"]) / evenement
    try:
        resultat = images.traiter(original, sortie, tache["uuid"], lambda p: base.avancer(cnx, tache["id"], p))
    except Exception as erreur:  # une photo abîmée ne doit jamais arrêter les suivantes
        journal.warning("Photo %s : %s", tache["photo_id"], erreur)
        message = "Fichier original introuvable." if not original.is_file() else "Photo illisible ou abîmée."
        base.echouer(cnx, tache, message, TENTATIVES_MAX)
    else:
        base.reussir(cnx, tache, resultat)
        journal.info("Photo %s traitée", tache["photo_id"])
    # Supprimée par l'admin pendant le traitement : ses fichiers ne doivent pas réapparaître.
    if not base.photo_existe(cnx, tache["photo_id"]):
        for fichier in [original, *sortie.glob(f"{tache['uuid']}-*.webp")]:
            fichier.unlink(missing_ok=True)
        for dossier in (original.parent, sortie):
            if dossier.is_dir() and not any(dossier.iterdir()):
                dossier.rmdir()
    return True
