"""Analyse des visages en tâche de fond, quand la file des photos à traiter est vide.

Rien ne se passe tant que l'interrupteur des Réglages admin est éteint. Dès qu'il est allumé, toutes les photos
traitées (envois récents comme archives) sont analysées une à une, la plus ancienne d'abord.
"""
import logging
from pathlib import Path

from . import visages_base
from .recherche import SEUILS
from .visages import MODELE_PAR_DEFAUT, Analyseur, Index, ModelesAbsents, lire_fichier

TENTATIVES_MAX = 3
journal = logging.getLogger("esma.travailleur")

# Un analyseur par processus : charger les modèles prend une seconde, on ne le fait qu'une fois.
_analyseur: Analyseur | None = None
_absents_signales = False
_bloques: tuple[tuple, Index] | None = None


def _obtenir_analyseur(modele: str) -> Analyseur | None:
    global _analyseur, _absents_signales
    if _analyseur is None or _analyseur.modele != modele:
        try:
            _analyseur = Analyseur(modele=modele)
        except ModelesAbsents as erreur:
            if not _absents_signales:
                journal.warning("%s La recherche par visage attend.", erreur)
                _absents_signales = True
            return None
    return _analyseur


def _index_bloques(cnx, modele: str) -> Index:
    """Empreintes « Ne plus apparaître », rechargées seulement quand la table change."""
    global _bloques
    cle = visages_base.version(cnx, "visages_bloques", modele)
    if _bloques is None or _bloques[0] != (modele, cle):
        empreintes = visages_base.bloques(cnx, modele)
        _bloques = ((modele, cle), Index(range(len(empreintes)), range(len(empreintes)), empreintes))
    return _bloques[1]


def analyser_une(cnx, config: dict, analyseur: Analyseur | None = None) -> bool:
    """Analyse une photo. Renvoie False quand il n'y a rien à faire (file vide, interrupteur éteint, modèles absents)."""
    if not visages_base.recherche_active(cnx):
        return False
    modele = (analyseur.modele if analyseur else config.get("visage", {}).get("modele")) or MODELE_PAR_DEFAUT
    analyseur = analyseur or _obtenir_analyseur(modele)
    if analyseur is None:
        return False
    analyse = visages_base.prendre(cnx)
    if analyse is None:
        visages_base.reprendre_abandonnees(cnx)
        visages_base.planifier(cnx, modele)
        analyse = visages_base.prendre(cnx)
        if analyse is None:
            return False

    original = Path(config["chemins"]["stockage"]) / "originaux" / str(analyse["evenement_id"]) / f"{analyse['uuid']}.{analyse['extension']}"
    try:
        trouves = analyseur.visages(lire_fichier(original))
    except Exception as erreur:  # une photo abîmée ne doit jamais arrêter les suivantes
        journal.warning("Visages de la photo %s : %s", analyse["photo_id"], erreur)
        visages_base.echouer(cnx, analyse, modele, TENTATIVES_MAX)
        return True

    bloques = _index_bloques(cnx, modele)
    gardes = [v for v in trouves if not bloques.contient(v.empreinte, SEUILS[modele].blocage)]
    visages_base.enregistrer(cnx, analyse["photo_id"], gardes, modele)
    journal.info("Photo %s : %d visage(s)", analyse["photo_id"], len(gardes))
    return True
