"""Service de recherche, appelé seulement par PHP sur 127.0.0.1. Il n'est jamais exposé sur Internet.

Il garde les modèles et les empreintes en mémoire. Les images reçues ne sont jamais écrites sur le disque :
elles sont décodées en mémoire, comparées, puis oubliées à la fin de la requête.

  POST /rechercher  {"images": [base64…]}   → {"sures": [...], "possibles": [...], "bloque": false}
  POST /retirer     {"images": [base64…]}   → {"visages": [ids], "empreintes": {"fusion": base64, "auraface": ..., "sface": ...}}
  POST /semblables  {"visage_id": n}        → {"sures": [{photo_id, score}]} : les autres photos de la personne de ce visage
  GET  /etat                                  → {"modele": ..., "visages": n, ...}
Erreur de selfie : 422 {"erreur": "aucun_visage" | "plusieurs_visages" | "images_differentes" | "image_illisible"}
"""
import base64
import binascii
import json
import logging
import threading
from http.server import BaseHTTPRequestHandler, HTTPServer
from pathlib import Path

import numpy as np
import pymysql

from . import base, visages_base
from .recherche import IMAGES_MAX, SEUILS, ErreurSelfie, chercher, empreinte_selfie, visages_a_retirer
from .visages import (
    MODELE_PAR_DEFAUT, MODELES, Analyseur, ImageIllisible, Index, declinaisons, empreinte_en_octets, lire_octets,
)

OCTETS_MAX_REQUETE = 12 * 1024 * 1024
journal = logging.getLogger("esma.recherche")


class Moteur:
    """La logique du service, sans HTTP : c'est elle que les tests appellent."""

    def __init__(self, config: dict, dossier_modeles: Path = MODELES, analyseur: Analyseur | None = None, cnx=None):
        """`analyseur` et `cnx` se remplacent dans les tests."""
        self.config = config
        self.modele = analyseur.modele if analyseur else config.get("visage", {}).get("modele") or MODELE_PAR_DEFAUT
        self.principal = analyseur or Analyseur(dossier_modeles, self.modele)
        self._cnx = cnx
        self._caches: dict[str, tuple] = {}
        self._verrou = threading.Lock()

    def _connexion(self):
        """Le service tourne des semaines : MariaDB peut avoir fermé la connexion entre deux recherches."""
        if self._cnx is not None:
            try:
                with self._cnx.cursor() as c:
                    c.execute("SELECT 1")
                return self._cnx
            except pymysql.err.Error:
                self._cnx = None
        self._cnx = base.connexion(self.config)
        return self._cnx

    def _index(self, table: str) -> Index:
        """Rechargé seulement quand des visages ont été ajoutés ou retirés."""
        cnx = self._connexion()
        cle = visages_base.version(cnx, table, self.modele)
        if self._caches.get(table, (None,))[0] != cle:
            if table == "visages":
                index = Index(*visages_base.visages(cnx, self.modele))
            else:
                empreintes = visages_base.bloques(cnx, self.modele)
                index = Index(range(len(empreintes)), range(len(empreintes)), empreintes)
            self._caches[table] = (cle, index)
        return self._caches[table][1]

    @staticmethod
    def _images(donnees: dict) -> list:
        brutes = donnees.get("images")
        if not isinstance(brutes, list) or not 1 <= len(brutes) <= IMAGES_MAX:
            raise ImageIllisible("Une à trois images attendues.")
        try:
            return [lire_octets(base64.b64decode(b, validate=True)) for b in brutes]
        except (binascii.Error, TypeError) as erreur:
            raise ImageIllisible("Image mal encodée.") from erreur

    def rechercher(self, donnees: dict) -> dict:
        with self._verrou:
            reference = empreinte_selfie(self.principal, self._images(donnees))
            seuils = SEUILS[self.modele]
            if self._index("visages_bloques").contient(reference, seuils.blocage):
                # La personne a demandé à ne plus apparaître : on ne montre rien, sans dire pourquoi à un tiers.
                return {"sures": [], "possibles": [], "bloque": True}
            return chercher(self._index("visages"), reference, seuils) | {"bloque": False}

    def retirer(self, donnees: dict) -> dict:
        with self._verrou:
            images = self._images(donnees)
            # Le selfie n'est pas gardé : on enregistre l'empreinte de chaque réseau que contient le modèle,
            # pour que la personne reste exclue si l'école passe un jour de la fusion à un seul réseau.
            empreintes = declinaisons(self.modele, empreinte_selfie(self.principal, images))
            ids = visages_a_retirer(self._index("visages"), empreintes[self.modele], SEUILS[self.modele])
            return {
                "visages": ids,
                "empreintes": {nom: base64.b64encode(empreinte_en_octets(e)).decode() for nom, e in empreintes.items()},
            }

    def semblables(self, donnees: dict) -> dict:
        """Les photos où l'on retrouve la personne d'un visage déjà analysé (« Explorer davantage » sous une photo).
        Aucune image ne passe : l'empreinte est déjà en mémoire. Seules les photos « sûres » comptent."""
        visage = donnees.get("visage_id")
        if not isinstance(visage, int) or isinstance(visage, bool):
            raise ImageIllisible("visage_id attendu.")
        with self._verrou:
            index = self._index("visages")
            lignes = np.flatnonzero(index.ids == visage)
            if not lignes.size:
                return {"sures": []}
            reference = index.matrice[lignes[0]]
            seuils = SEUILS[self.modele]
            if self._index("visages_bloques").contient(reference, seuils.blocage):
                return {"sures": []}
            return {"sures": chercher(index, reference, seuils)["sures"]}

    def etat(self) -> dict:
        with self._verrou:
            return {"modele": self.modele, "visages": len(self._index("visages"))}


def gestionnaire(moteur: Moteur) -> type[BaseHTTPRequestHandler]:
    class Gestionnaire(BaseHTTPRequestHandler):
        def _repondre(self, statut: int, donnees: dict) -> None:
            corps = json.dumps(donnees).encode()
            self.send_response(statut)
            self.send_header("Content-Type", "application/json")
            self.send_header("Content-Length", str(len(corps)))
            self.end_headers()
            self.wfile.write(corps)

        def do_GET(self) -> None:
            if self.path == "/etat":
                self._repondre(200, moteur.etat())
            else:
                self._repondre(404, {"erreur": "introuvable"})

        def do_POST(self) -> None:
            actions = {"/rechercher": moteur.rechercher, "/retirer": moteur.retirer, "/semblables": moteur.semblables}
            if self.path not in actions:
                return self._repondre(404, {"erreur": "introuvable"})
            taille = int(self.headers.get("Content-Length") or 0)
            if not 0 < taille <= OCTETS_MAX_REQUETE:
                return self._repondre(413, {"erreur": "image_illisible"})
            try:
                donnees = json.loads(self.rfile.read(taille))
                self._repondre(200, actions[self.path](donnees if isinstance(donnees, dict) else {}))
            except ErreurSelfie as erreur:
                self._repondre(422, {"erreur": erreur.code})
            except (ImageIllisible, json.JSONDecodeError, UnicodeDecodeError):
                self._repondre(422, {"erreur": "image_illisible"})
            except Exception:  # le service doit survivre à tout : PHP affichera « indisponible »
                journal.exception("Recherche impossible")
                self._repondre(500, {"erreur": "indisponible"})

        def log_message(self, *args) -> None:  # pas de journal par requête : rien sur les visiteurs
            pass

    return Gestionnaire


def demarrer(config: dict, port: int) -> None:
    moteur = Moteur(config)
    serveur = HTTPServer(("127.0.0.1", port), gestionnaire(moteur))
    journal.info("Recherche par visage prête sur 127.0.0.1:%d (modèle %s).", port, moteur.modele)
    serveur.serve_forever()
