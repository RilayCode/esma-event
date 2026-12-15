"""Service de recherche par visage, à laisser tourner à côté du travailleur : python moteur/rechercher.py

Il n'écoute que sur 127.0.0.1 : seul PHP, sur la même machine, peut l'appeler.
Le port est celui de « adresse » dans la section [visage] de config/esma-photos.ini (8765 par défaut).
"""
import argparse
import logging
from pathlib import Path
from urllib.parse import urlparse

from esma_moteur import config, service

CONFIG = Path(__file__).resolve().parents[1] / "config" / "esma-photos.ini"


def main() -> None:
    arguments = argparse.ArgumentParser(description="Répond aux recherches par selfie envoyées par PHP.")
    arguments.add_argument("--port", type=int, help="remplace le port de la configuration")
    choix = arguments.parse_args()
    reglages = config.charger(str(CONFIG))
    port = choix.port or urlparse(reglages.get("visage", {}).get("adresse", "")).port or 8765
    logging.basicConfig(level=logging.INFO, format="%(asctime)s %(message)s", datefmt="%H:%M:%S")
    print("Recherche par visage en marche. Ctrl+C pour arrêter.")
    try:
        service.demarrer(reglages, port)
    except KeyboardInterrupt:
        print("Recherche arrêtée.")


if __name__ == "__main__":
    main()
