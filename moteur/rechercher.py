"""Service de recherche par visage, à laisser tourner à côté du travailleur : python moteur/rechercher.py [--port 8765]

Il n'écoute que sur 127.0.0.1 : seul PHP, sur la même machine, peut l'appeler.
"""
import argparse
import logging
from pathlib import Path

from esma_moteur import config, service

CONFIG = Path(__file__).resolve().parents[1] / "config" / "esma-photos.ini"


def main() -> None:
    arguments = argparse.ArgumentParser(description="Répond aux recherches par selfie envoyées par PHP.")
    arguments.add_argument("--port", type=int, default=8765)
    choix = arguments.parse_args()
    logging.basicConfig(level=logging.INFO, format="%(asctime)s %(message)s", datefmt="%H:%M:%S")
    print("Recherche par visage en marche. Ctrl+C pour arrêter.")
    try:
        service.demarrer(config.charger(str(CONFIG)), choix.port)
    except KeyboardInterrupt:
        print("Recherche arrêtée.")


if __name__ == "__main__":
    main()
