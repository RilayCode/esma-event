"""Point d'entrée du travailleur : python moteur/travailler.py --boucle [--processus 2]"""
import argparse
import logging
import multiprocessing
import time
from pathlib import Path

import pymysql

from esma_moteur import base, config, push, travailleur

CONFIG = Path(__file__).resolve().parents[1] / "config" / "esma-photos.ini"
PAUSE = 2
journal = logging.getLogger("esma.travailleur")


def vider_la_file(cnx, reglages) -> None:
    while travailleur.traiter_une(cnx, reglages):
        pass
    # Les notifications d'un album publié partent dès qu'un travailleur est libre.
    while push.envoyer_en_attente(cnx, reglages):
        pass


def boucle() -> None:
    logging.basicConfig(level=logging.INFO, format="%(asctime)s %(message)s", datefmt="%H:%M:%S")
    reglages = config.charger(str(CONFIG))
    cnx = None
    try:
        while True:
            try:
                cnx = cnx or base.connexion(reglages)
                base.reprendre_abandonnees(cnx)
                vider_la_file(cnx, reglages)
            except pymysql.err.Error as erreur:
                journal.warning("Base de données injoignable, nouvel essai bientôt : %s", erreur)
                cnx = None
            time.sleep(PAUSE)
    except KeyboardInterrupt:
        pass


def main() -> None:
    arguments = argparse.ArgumentParser(description="Traite les photos en attente.")
    mode = arguments.add_mutually_exclusive_group(required=True)
    mode.add_argument("--une-fois", action="store_true", help="vide la file puis s'arrête")
    mode.add_argument("--boucle", action="store_true", help="attend les nouvelles photos en continu")
    arguments.add_argument("--processus", type=int, default=2, help="photos traitées en même temps (avec --boucle)")
    choix = arguments.parse_args()

    if choix.une_fois:
        logging.basicConfig(level=logging.INFO, format="%(asctime)s %(message)s", datefmt="%H:%M:%S")
        reglages = config.charger(str(CONFIG))
        cnx = base.connexion(reglages)
        base.reprendre_abandonnees(cnx)
        vider_la_file(cnx, reglages)
        return

    print("Travailleur ESMA Photos en marche. Ctrl+C pour arrêter.")
    enfants = [multiprocessing.Process(target=boucle) for _ in range(max(1, choix.processus))]
    for enfant in enfants:
        enfant.start()
    try:
        for enfant in enfants:
            enfant.join()
    except KeyboardInterrupt:
        for enfant in enfants:
            enfant.join()
        print("Travailleur arrêté.")


if __name__ == "__main__":
    main()
