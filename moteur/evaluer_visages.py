"""Banc d'essai de la reconnaissance : mesure la précision avant de régler les seuils.

Deux sources possibles :
  python moteur/evaluer_visages.py --lfw lfw.parquet            (jeu public LFW, format Hugging Face « logasja/lfw »)
  python moteur/evaluer_visages.py --dossier photos_test/        (un sous-dossier par personne, à faire avec de vraies photos de l'école)

Pour chaque personne, la première image joue le selfie ; les autres jouent les photos d'événement, retouchées au hasard
(étalonnage, contraste, lissage de peau, exposition, compression) comme le ferait un photographe.
On compare chaque « selfie » aux photos de la même personne (paires vraies) et à celles des autres (paires fausses).

Résultat : pour chaque modèle, la part des vraies paires reconnues quand on n'accepte qu'une fausse paire sur 1 000
ou sur 10 000, et le seuil correspondant ; puis, aux seuils réglés dans recherche.py, ce que donne la recherche
avec et sans expansion de requête.

Les empreintes sont calculées une fois avec la fusion : elle contient celles d'AuraFace et de SFace, si bien que
les trois modèles sont comparés sur exactement les mêmes visages. `--cache` les garde pour les mesures suivantes.
"""
import argparse
import io
import random
import sys
from pathlib import Path

import numpy as np

sys.path.insert(0, str(Path(__file__).resolve().parent))
from esma_moteur import visages as V  # noqa: E402
from esma_moteur.recherche import SEUILS, scores_elargis  # noqa: E402

# Personnalités noires présentes dans LFW : les modèles de visage sont souvent moins bons sur les peaux foncées,
# et c'est le public d'ESMA. On mesure donc ce groupe à part.
AFRO = {
    "Kofi_Annan", "Thabo_Mbeki", "Olusegun_Obasanjo", "Laurent_Gbagbo", "Abdoulaye_Wade", "Colin_Powell", "Condoleezza_Rice",
    "Serena_Williams", "Venus_Williams", "Jesse_Jackson", "Nelson_Mandela", "Robert_Mugabe", "Paul_Kagame", "Charles_Taylor",
    "Yoweri_Museveni", "Mwai_Kibaki", "Denzel_Washington", "Halle_Berry", "Will_Smith", "Michael_Jordan", "Tiger_Woods",
    "Kobe_Bryant", "Shaquille_ONeal", "Morgan_Freeman", "Samuel_L_Jackson", "Lauryn_Hill", "Oprah_Winfrey",
    "Alicia_Keys", "Beyonce_Knowles", "Whitney_Houston", "Mary_J_Blige", "Queen_Latifah", "Spike_Lee", "Chris_Rock",
    "Eddie_Murphy", "Jamie_Foxx", "Wesley_Snipes", "Cuba_Gooding_Jr", "Don_King", "Mike_Tyson", "Lennox_Lewis", "Muhammad_Ali",
    "Evander_Holyfield", "Carl_Lewis", "Marion_Jones", "Maurice_Greene", "Michael_Johnson", "Vince_Carter",
    "Allen_Iverson", "Tim_Duncan", "Magic_Johnson", "Clarence_Thomas", "Al_Sharpton", "Louis_Farrakhan", "Barack_Obama",
    "Rod_Paige", "Alphonso_Jackson", "Paul_Biya", "John_Kufuor", "Festus_Mogae", "Benjamin_Mkapa", "Joseph_Kabila",
    "Jean-Bertrand_Aristide", "Kenneth_Kaunda", "Ahmed_Tejan_Kabbah", "Didier_Drogba", "Samuel_Etoo",
    "Patrick_Ewing", "Danny_Glover", "Forest_Whitaker", "Sidney_Poitier", "Angela_Bassett", "Vanessa_Williams",
    "Naomi_Campbell", "Tyra_Banks", "Iman", "Janet_Jackson", "Michael_Jackson", "Ray_Charles", "Stevie_Wonder", "Quincy_Jones",
}


def retoucher(image: np.ndarray, hasard: random.Random) -> np.ndarray:
    """Une à trois retouches au hasard, du genre de celles d'un logiciel photo."""
    import cv2

    def etalonnage_chaud(im):
        return np.clip(im.astype(np.float32) * np.array([0.86, 1.0, 1.14]), 0, 255).astype(np.uint8)

    def etalonnage_froid(im):
        return np.clip(im.astype(np.float32) * np.array([1.12, 1.02, 0.88]), 0, 255).astype(np.uint8)

    def contraste_saturation(im):
        tsv = cv2.cvtColor(im, cv2.COLOR_BGR2HSV).astype(np.float32)
        tsv[..., 1] = np.clip(tsv[..., 1] * 1.4, 0, 255)
        im = cv2.cvtColor(tsv.astype(np.uint8), cv2.COLOR_HSV2BGR)
        return cv2.convertScaleAbs(im, alpha=1.3, beta=-25)

    def lissage_peau(im):
        return cv2.bilateralFilter(cv2.bilateralFilter(im, 9, 60, 60), 9, 60, 60)

    def surexposition(im):
        return np.clip(255 * (im / 255.0) ** 0.65, 0, 255).astype(np.uint8)

    def sous_exposition(im):
        return np.clip(255 * (im / 255.0) ** 1.5, 0, 255).astype(np.uint8)

    def compression(im):
        _, octets = cv2.imencode(".jpg", im, [cv2.IMWRITE_JPEG_QUALITY, 35])
        return cv2.imdecode(octets, cv2.IMREAD_COLOR)

    def nettete(im):
        flou = cv2.GaussianBlur(im, (0, 0), 2)
        return cv2.addWeighted(im, 1.6, flou, -0.6, 0)

    choix = [etalonnage_chaud, etalonnage_froid, contraste_saturation, lissage_peau, surexposition, sous_exposition, compression, nettete]
    for retouche in hasard.sample(choix, hasard.randint(1, 3)):
        image = retouche(image)
    return image


def charger_lfw(chemin: str, personnes_max: int, images_max: int, hasard: random.Random) -> dict[str, list[bytes]]:
    import pyarrow.parquet as pq

    table = pq.read_table(chemin)
    noms = __import__("json").loads(table.schema.metadata[b"huggingface"])["info"]["features"]["label"]["names"]
    par_personne: dict[str, list[bytes]] = {}
    for ligne in table.to_pylist():
        par_personne.setdefault(noms[ligne["label"]], []).append(ligne["image"]["bytes"])
    plusieurs = {n: imgs for n, imgs in par_personne.items() if len(imgs) >= 2}
    afro = [n for n in plusieurs if n in AFRO]
    autres = [n for n in plusieurs if n not in AFRO]
    hasard.shuffle(autres)
    retenus = afro + autres[: max(0, personnes_max - len(afro))]
    return {n: plusieurs[n][:images_max] for n in retenus}


def charger_dossier(chemin: str, images_max: int) -> dict[str, list[bytes]]:
    personnes = {}
    for dossier in sorted(Path(chemin).iterdir()):
        fichiers = sorted(f for f in dossier.iterdir() if f.suffix.lower() in (".jpg", ".jpeg", ".png", ".webp"))[:images_max]
        if dossier.is_dir() and len(fichiers) >= 2:
            personnes[dossier.name] = [f.read_bytes() for f in fichiers]
    return personnes


def empreintes(analyseur: V.Analyseur, personnes: dict, hasard_seed: int) -> dict[str, list[np.ndarray | None]]:
    """Le plus grand visage de chaque image ; les images 2 et suivantes sont retouchées."""
    resultat = {}
    for nom, images in personnes.items():
        hasard = random.Random(f"{hasard_seed}-{nom}")
        liste = []
        for i, octets in enumerate(images):
            image = V.lire_octets(octets)
            if i > 0:
                image = retoucher(image, hasard)
            trouves = analyseur.visages(image, score_min=0.5, cote_min=20)
            liste.append(max(trouves, key=lambda v: v.l * v.h).empreinte if trouves else None)
        resultat[nom] = liste
    return resultat


def galerie(emp: dict, noms: list[str]):
    lignes = [(n, e) for n in noms for e in emp[n][1:] if e is not None]
    return np.array([n for n, _ in lignes]), np.vstack([e for _, e in lignes])


def mesurer(emp: dict, noms: list[str]) -> dict:
    proprietaires, matrice = galerie(emp, noms)
    vraies, fausses = [], []
    for nom in noms:
        selfie = emp[nom][0]
        if selfie is None:
            continue
        scores = matrice @ selfie
        vraies.extend(scores[proprietaires == nom])
        fausses.extend(scores[proprietaires != nom])
    vraies, fausses = np.array(vraies), np.sort(np.array(fausses))[::-1]
    mesures = {"paires vraies": len(vraies), "paires fausses": len(fausses)}
    for taux in (1e-3, 1e-4):
        seuil = float(fausses[max(0, int(len(fausses) * taux) - 1)])
        mesures[f"reconnues à 1 fausse sur {int(1 / taux)}"] = f"{(vraies > seuil).mean():.1%} (seuil {seuil:.3f})"
    for seuil in (0.30, 0.35, 0.40, 0.45):
        mesures[f"à {seuil:.2f}"] = f"reconnues {(vraies >= seuil).mean():.1%}, fausses {(fausses >= seuil).mean():.4%}"
    return mesures


def mesurer_recherche(emp: dict, noms: list[str], seuils) -> dict:
    """La recherche telle que le service la fait, aux seuils de recherche.py : sûres, possibles, et l'effet de l'expansion."""
    proprietaires, matrice = galerie(emp, noms)
    index = V.Index(range(len(matrice)), range(len(matrice)), list(matrice))
    mesures = {}
    for expansion in (False, True):
        sures_v = sures_f = possibles_v = possibles_f = vraies = fausses = 0
        for nom in noms:
            if emp[nom][0] is None:
                continue
            scores = scores_elargis(index, emp[nom][0], seuils, expansion)
            a_lui = proprietaires == nom
            vraies += a_lui.sum()
            fausses += (~a_lui).sum()
            sures_v += (scores[a_lui] >= seuils.sur).sum()
            sures_f += (scores[~a_lui] >= seuils.sur).sum()
            possibles_v += ((scores[a_lui] >= seuils.possible) & (scores[a_lui] < seuils.sur)).sum()
            possibles_f += ((scores[~a_lui] >= seuils.possible) & (scores[~a_lui] < seuils.sur)).sum()
        cle = "avec expansion" if expansion else "sans expansion"
        mesures[cle] = (
            f"sûres : {sures_v / vraies:.1%} des siennes, {sures_f / fausses:.4%} d'autres ; "
            f"+ possibles : {possibles_v / vraies:.1%} des siennes, {possibles_f / fausses:.4%} d'autres"
        )
    return mesures


def main() -> None:
    arguments = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    source = arguments.add_mutually_exclusive_group(required=True)
    source.add_argument("--lfw")
    source.add_argument("--dossier")
    arguments.add_argument("--personnes", type=int, default=400)
    arguments.add_argument("--images", type=int, default=6)
    arguments.add_argument("--modeles", default="auraface,sface,fusion")
    arguments.add_argument("--graine", type=int, default=7)
    arguments.add_argument("--cache", help="fichier .npz où garder les empreintes calculées")
    choix = arguments.parse_args()

    hasard = random.Random(choix.graine)
    personnes = charger_lfw(choix.lfw, choix.personnes, choix.images, hasard) if choix.lfw else charger_dossier(choix.dossier, choix.images)
    afro = [n for n in personnes if n in AFRO]
    print(f"{len(personnes)} personnes, {sum(map(len, personnes.values()))} images ; groupe peaux foncées : {len(afro)} personnes")

    if choix.cache and Path(choix.cache).is_file():
        stock = np.load(choix.cache, allow_pickle=True)
        fusion = stock["empreintes"].item()
    else:
        fusion = empreintes(V.Analyseur(modele="fusion"), personnes, choix.graine)
        if choix.cache:
            np.savez(choix.cache, empreintes=np.array(fusion, dtype=object))

    for modele in choix.modeles.split(","):
        emp = {n: [None if e is None else V.declinaisons("fusion", e)[modele] for e in liste] for n, liste in fusion.items()}
        print(f"\n== {modele}")
        for groupe, noms in (("tout le monde", list(personnes)), ("peaux foncées", afro)):
            if len(noms) >= 2:
                print(f"  {groupe} :")
                for cle, valeur in mesurer(emp, noms).items():
                    print(f"    {cle} : {valeur}")
                if modele in SEUILS:
                    s = SEUILS[modele]
                    print(f"    recherche (sûres ≥ {s.sur}, possibles ≥ {s.possible}, expansion ≥ {s.expansion}) :")
                    for cle, valeur in mesurer_recherche(emp, noms, s).items():
                        print(f"      {cle} : {valeur}")


if __name__ == "__main__":
    main()
