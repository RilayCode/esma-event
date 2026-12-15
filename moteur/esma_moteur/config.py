"""Lit le même fichier ini que PHP."""
import configparser


def charger(chemin: str) -> dict:
    lecteur = configparser.ConfigParser(interpolation=None, comment_prefixes=(";",))
    with open(chemin, encoding="utf-8") as fichier:
        lecteur.read_file(fichier)
    return {section: {cle: valeur.strip('"') for cle, valeur in lecteur[section].items()} for section in ("base", "chemins")}
