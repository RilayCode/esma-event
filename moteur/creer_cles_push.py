"""Crée les clés VAPID des notifications push et les ajoute à config/esma-photos.ini (section [push]).

Une seule fois par installation : changer de clés oblige chaque appareil à se réabonner.
"""
import base64
from pathlib import Path

from cryptography.hazmat.primitives import serialization
from py_vapid import Vapid01

CONFIG = Path(__file__).resolve().parents[1] / "config" / "esma-photos.ini"


def b64(octets: bytes) -> str:
    return base64.urlsafe_b64encode(octets).decode().rstrip("=")


def main() -> None:
    texte = CONFIG.read_text("utf-8")
    if "[push]" in texte and "cle_privee = \"\"" not in texte:
        print("Les clés existent déjà dans", CONFIG)
        return
    cles = Vapid01()
    cles.generate_keys()
    prive = b64(cles.private_key.private_numbers().private_value.to_bytes(32, "big"))
    public = b64(cles.public_key.public_bytes(serialization.Encoding.X962, serialization.PublicFormat.UncompressedPoint))
    section = f"[push]\ncle_publique = {public}\ncle_privee = {prive}\ncontact = mailto:photos@esma.test\n"
    if "[push]" in texte:
        debut = texte.index("[push]")
        fin = texte.find("\n[", debut + 1)
        texte = texte[:debut] + section + (texte[fin + 1:] if fin != -1 else "")
    else:
        texte = texte.rstrip("\n") + "\n\n" + section
    CONFIG.write_text(texte, "utf-8")
    print("Clés créées dans", CONFIG)


if __name__ == "__main__":
    main()
