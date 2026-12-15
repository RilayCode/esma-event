"""Télécharge les modèles de visage dans moteur/modeles/ (une seule fois, 300 Mo) : python moteur/telecharger_modeles.py

Chaque fichier est vérifié par son empreinte SHA-256 : un fichier abîmé ou remplacé est refusé.
- YuNet (détection) et SFace : OpenCV Zoo, licences MIT et Apache 2.0.
- AuraFace (empreinte) : fal.ai, licence Apache 2.0, entraîné sur des données utilisables commercialement.
"""
import hashlib
import sys
import urllib.request
from pathlib import Path

DOSSIER = Path(__file__).resolve().parent / "modeles"
MODELES = {
    "face_detection_yunet_2023mar.onnx": (
        "https://huggingface.co/opencv/face_detection_yunet/resolve/main/face_detection_yunet_2023mar.onnx",
        "8f2383e4dd3cfbb4553ea8718107fc0423210dc964f9f4280604804ed2552fa4",
    ),
    "auraface_glintr100.onnx": (
        "https://huggingface.co/fal/AuraFace-v1/resolve/main/glintr100.onnx",
        "a7933ea5330113b01c9b60351d8f4c33003f145d8470ac5f0e52ee2effe25c60",
    ),
    "face_recognition_sface_2021dec.onnx": (
        "https://huggingface.co/opencv/face_recognition_sface/resolve/main/face_recognition_sface_2021dec.onnx",
        "0ba9fbfa01b5270c96627c4ef784da859931e02f04419c829e83484087c34e79",
    ),
}


def empreinte(chemin: Path) -> str:
    h = hashlib.sha256()
    with chemin.open("rb") as fichier:
        for bloc in iter(lambda: fichier.read(1 << 20), b""):
            h.update(bloc)
    return h.hexdigest()


def main() -> int:
    DOSSIER.mkdir(exist_ok=True)
    for nom, (adresse, attendue) in MODELES.items():
        cible = DOSSIER / nom
        if cible.is_file() and empreinte(cible) == attendue:
            print(f"{nom} : déjà là")
            continue
        print(f"{nom} : téléchargement…")
        provisoire = cible.with_suffix(".part")
        urllib.request.urlretrieve(adresse, provisoire)
        if empreinte(provisoire) != attendue:
            provisoire.unlink()
            print(f"{nom} : fichier inattendu, refusé.")
            return 1
        provisoire.replace(cible)
    print("Modèles prêts.")
    return 0


if __name__ == "__main__":
    sys.exit(main())
