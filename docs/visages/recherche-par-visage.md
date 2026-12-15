# Recherche par visage (« Me retrouver »)

Un étudiant prend un selfie et voit toutes les photos publiées où il apparaît. Tout tourne sur le VPS, sur processeur,
avec des outils libres et gratuits. Aucune image ne quitte le serveur, et le selfie n'est jamais écrit sur le disque.

## Comment ça marche

```
Navigateur ──selfie (3 images, JSON)──▶ PHP /me-retrouver/api/recherche ──▶ service Python 127.0.0.1:8765
                                         │ limites, CSRF, interrupteur           │ empreinte du selfie
                                         │ photos visibles seulement             │ comparaison en mémoire
                                         ◀──────── photo_id + score ─────────────┘
Travailleur Python (file vide) ──▶ analyse des photos traitées ──▶ table `visages` (empreintes)
```

1. **Analyse des photos** : `moteur/travailler.py` analyse les visages des photos dès que la file de traitement
   est vide (photos envoyées et archives). Une seule photo à la fois, de la plus ancienne à la plus récente. File :
   table `analyses_visages`, 3 essais maximum par photo. Rien ne se passe tant que l'interrupteur est éteint.
2. **Recherche** : `moteur/rechercher.py` garde toutes les empreintes en mémoire. Comparer un selfie à 15 000
   visages prend quelques millisecondes ; le calcul de l'empreinte du selfie prend environ 1 à 2 s.
3. **PHP** (`VisagesControleur`, `VisageDepot`) vérifie l'interrupteur, le jeton CSRF et les limites, transmet les
   images au service puis ne garde que les photos **traitées** d'événements **publiés**.

## Modèles

| Rôle | Modèle | Licence | Taille |
|---|---|---|---|
| Détection + 5 repères | YuNet (OpenCV Zoo) | MIT | 0,2 Mo |
| Empreinte | AuraFace v1 (ResNet-100, type ArcFace) | Apache 2.0, usage commercial permis | 250 Mo |
| Empreinte | SFace (OpenCV Zoo) | Apache 2.0 | 37 Mo |

Tout passe par OpenCV (`opencv-python-headless`), sans onnxruntime ni carte graphique.
Réglage `modele` de la section `[visage]` : `fusion` (par défaut, conseillé), `auraface` ou `sface`.

**Fusion** : chaque visage reçoit les deux empreintes mises bout à bout (640 nombres). Le produit scalaire de
deux empreintes de fusion vaut alors exactement la moyenne des deux ressemblances. Les deux réseaux se trompent
sur des visages différents, donc leur moyenne se trompe moins que chacun seul. Voir les mesures ci-dessous.

## Ce qui rend la recherche robuste aux photos retouchées

- **Alignement sur 5 repères** (yeux, nez, coins de la bouche) : le visage est redressé et cadré comme à l'entraînement.
- **Image retournée** : l'empreinte est la somme de celle du visage et de son miroir (plus stable, sans coût mémoire).
- **Selfie en rafale** : 3 images, prises quand la personne ne bouge plus, moyennées. Si elles ne montrent pas la
  même personne, le selfie est refusé (`images_differentes`).
- **Photos analysées en grand** (2 560 px depuis l'original) : les visages du fond d'une photo de groupe comptent.
- **Expansion de requête** : les 5 photos les plus sûres (au-dessus du seuil « expansion ») sont ajoutées au selfie
  (le selfie compte double), puis on cherche à nouveau. Une photo très retouchée, qui ressemble peu au selfie mais
  beaucoup aux autres photos de la personne, remonte ainsi. Un score ne peut que monter, jamais descendre.
- **Deux niveaux** : « sûres » (montrées comme trouvées) et « possibles » (« Peut-être toi aussi », à vérifier).

## Vie privée

- Le selfie passe en mémoire (JSON → PHP → Python) et n'est jamais écrit sur le disque, ni dans les journaux.
- Le service n'écoute que sur 127.0.0.1.
- Limites : 5 recherches par heure et par navigateur, 60 par adresse IP (une promo derrière le Wi-Fi de l'école).
  Le navigateur et l'IP ne sont gardés que sous forme d'empreinte HMAC avec un sel tiré au hasard, et pendant un jour.
- **Ne plus apparaître** (`/me-retrouver/ne-plus-apparaitre`, liens dans Vie privée et Retrait) : avec l'accord
  explicite de la personne, les visages qui lui ressemblent sont effacés et une empreinte de blocage est gardée
  (des nombres, pas la photo), pour chaque réseau. Les photos analysées ensuite ne l'enregistrent plus, et si elle
  cherche elle-même, la recherche ne renvoie rien. Le seuil de blocage est plus bas que celui de la recherche :
  on retire large.
- **Interrupteur** dans Réglages (admin). Éteint : page d'attente, aucune analyse, API refusée (403).

## Installation sur le serveur

```bash
cd moteur
.venv/bin/pip install -r requirements.txt          # ajoute opencv-python-headless et numpy
.venv/bin/python telecharger_modeles.py            # 3 modèles, ~290 Mo, vérifiés par SHA-256
cd .. && php outils/installer.php                  # applique base/migrations/*.sql
```

Dans `config/esma-photos.ini` :

```ini
[visage]
adresse = http://127.0.0.1:8765
modele = fusion
```

Lancer le service en permanence à côté du travailleur (systemd par exemple) :

```ini
# /etc/systemd/system/esma-recherche.service
[Unit]
Description=ESMA Photos - recherche par visage
After=network.target mariadb.service

[Service]
WorkingDirectory=/var/www/esma-event
ExecStart=/var/www/esma-event/moteur/.venv/bin/python moteur/rechercher.py
Restart=always
User=www-data

[Install]
WantedBy=multi-user.target
```

Sous Windows (poste de test) : `outils/lancer-recherche-visage.bat`.

**HTTPS est obligatoire** pour que les téléphones donnent accès à la caméra (sinon seul l'import de photo marche).

Mémoire : environ 510 Mo pour le service (deux réseaux chargés), autant pour le travailleur pendant l'analyse.
Temps : environ 0,16 s par visage sur 4 cœurs (deux réseaux, avec le miroir) ; une photo de groupe de
20 personnes prend environ 4 s, et 5 000 photos d'archives quelques heures, en arrière-plan.

## Mesures et seuils

Banc d'essai : `moteur/evaluer_visages.py`. Les photos d'« événement » y sont retouchées au hasard : étalonnage
chaud ou froid, contraste et saturation, lissage de peau, sur- ou sous-exposition, compression JPEG forte, netteté.

Jeu LFW (400 personnes, 1 362 images ; sous-groupe « peaux foncées » de 37 personnes, car c'est le public d'ESMA
et les modèles y sont souvent moins bons) :

Part des vraies paires reconnues quand on n'accepte qu'une fausse paire sur 1 000 :

| Modèle | Tout le monde | Peaux foncées |
|---|---|---|
| AuraFace seul | 97,4 % | **86,0 %** |
| SFace seul | 97,7 % | 97,4 % |
| **Fusion** | **98,5 %** | **99,1 %** |

À une fausse paire sur 10 000 : 92,8 % / 94,9 % / **96,9 %** (tout le monde).

AuraFace seul, pourtant le plus gros réseau, décroche nettement sur les peaux foncées (sa fiche le signale) :
c'est la raison de la fusion. Le sous-groupe ne compte que 37 personnes (114 vraies paires) : ces chiffres donnent
une tendance, pas une garantie.

Recherche complète avec les seuils retenus (fusion : sûres ≥ 0,45, possibles ≥ 0,35, expansion ≥ 0,60,
blocage ≥ 0,33) :

| | Sûres (siennes) | + Possibles | Fausses « sûres » | Fausses « possibles » |
|---|---|---|---|---|
| Tout le monde | 92,0 % | 5,4 % | 0,0008 % | 0,025 % |
| Peaux foncées | 97,4 % | 1,8 % | 0,049 % | 0,39 % |

Avec 15 000 visages analysés, 0,049 % de fausses « sûres » font environ 7 photos d'une autre personne par recherche
dans le pire cas : c'est pour cela que le seuil « sûres » n'est pas plus bas. L'expansion est réglée à 0,60 et non
plus bas : à 0,52, elle trouvait 2 points de plus mais multipliait par 4 les fausses « sûres » sur les peaux foncées.

**À refaire avec de vraies photos de l'école** : un dossier par personne (le premier fichier joue le selfie),
puis `python moteur/evaluer_visages.py --dossier photos_test/`. Ajuster ensuite `SEUILS` dans
`moteur/esma_moteur/recherche.py`.

## Fichiers

- `moteur/esma_moteur/visages.py` : détection, alignement, empreintes, index en mémoire.
- `moteur/esma_moteur/recherche.py` : selfie, seuils, expansion, retrait.
- `moteur/esma_moteur/visages_base.py`, `analyse_visages.py` : file d'analyse et travail de fond.
- `moteur/esma_moteur/service.py`, `moteur/rechercher.py` : le service local.
- `app/Controleurs/VisagesControleur.php`, `app/Depots/VisageDepot.php`, `app/Visages/` : côté PHP.
- `vues/public/me-retrouver.php`, `public/assets/{css/visage.css,js/public/selfie*.js}` : la page.
- `base/migrations/2026-12-15-recherche-visage.sql` : tables `reglages`, `analyses_visages`, `visages`,
  `visages_bloques`, `recherches_visage`.
