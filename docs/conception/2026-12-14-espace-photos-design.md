# ESMA Photos — document de conception

*14 décembre 2026 · statut : approuvé*

## 1. Pourquoi ce projet

Le groupe ESMA, qui compte plusieurs établissements, organise des événements et prend régulièrement des photos de ses étudiants. Une petite partie seulement est publiée sur les réseaux. L'école veut un espace où les étudiants retrouvent et téléchargent **leurs** photos, en qualité d'origine. Il doit être très simple à utiliser et rester fluide, alors que les fichiers sortent d'appareils professionnels et sont lourds.

## 2. Objectifs, non-objectifs, anti-objectifs

**Objectifs**
- Parcourir toutes les photos, rangées par événement et filtrables par établissement et par année.
- Retrouver ses photos par reconnaissance faciale à partir d'un selfie.
- Télécharger l'original, en pleine qualité, d'une photo seule ou d'une sélection.
- Côté admin, envoyer **un dossier entier** d'un coup, puis laisser le traitement se faire tout seul.
- Rester fluide sur un téléphone en 4G.

**Non-objectifs (première version)**
- Comptes étudiants, likes, commentaires, partage social intégré.
- Vidéos.
- Retouche des photos.
- Formats RAW (on reçoit des JPEG déjà traités).

**Anti-objectifs** (ce qui ferait échouer le projet, même s'il « marche »)
- Une galerie lente parce qu'elle charge les originaux.
- Un selfie conservé, ou des visages envoyés à un service tiers.
- Un envoi admin qui casse à la moindre coupure et oblige à tout recommencer.
- Une interface qui demande une explication pour être utilisée.

## 3. Contraintes

- **Accès** : ouvert à tous, sans compte (décision de l'utilisateur). L'admin est protégé par mot de passe.
- **Budget** : aucun pour l'instant. On développe en local avec des outils gratuits. Les abonnements seront pris une fois le projet prêt, sur la base d'un rapport de budget (section 11).
- **Hébergement** : inconnu, réponse attendue de la direction.
- **Volume** : 10 événements par an au plus, 200 à 300 photos traitées par événement, environ 10 à 25 Mo par photo. Cela fait **environ 30 à 40 Go d'originaux par an**, plus environ 4 Go de versions légères.
- **Poste de développement** : XAMPP (PHP 8.5, MariaDB 10.11, Apache) et Python 3.14 sous Windows.
- **Emplacement** : `htdocs/esma/esma-photos`, traité comme un site autonome. On reprend seulement l'identité du site ESMA : bleu nuit `#0E1526`, orange `#EF562D` et `#FD8F2F`, crème `#F6F1EA`, polices Chillax et Inter, logo, aplats sans dégradés.
- **Loi** : la reconnaissance faciale traite des données biométriques, encadrées en Côte d'Ivoire par la loi n° 2013-450 et par l'ARTCI.

## 4. Approches envisagées

| | Approche | Avantages | Inconvénients | Verdict |
|---|---|---|---|---|
| 1 | **Tout chez nous** : PHP/MySQL + JS sans framework, avec un moteur Python (libvips pour les images, OpenCV YuNet + SFace pour les visages) | Gratuit, dans la stack habituelle, visages jamais envoyés à un tiers, aucun quota | Il faudra un VPS en ligne (le mutualisé ne fait pas tourner Python), plus de code à maintenir | **Retenue** |
| 2 | Services en ligne : Cloudinary pour les images, AWS Rekognition pour les visages | Moins de code | Quotas gratuits trop petits pour des originaux de 12 Mo, vite payant, visages envoyés chez Amazon | Écartée |
| 3 | Stack JS (Next.js + Supabase) | Moderne | 1 Go de stockage gratuit, changement complet de façon de travailler | Écartée |

## 5. Architecture

```
 Navigateur (étudiant / admin)
        │  HTML + JS sans framework
        ▼
 Apache + PHP ── pages publiques, admin, API JSON
        │   │
        │   └──► MariaDB (événements, photos, visages, tâches…)
        │                 ▲
        │                 │ lit et écrit les tâches
        ▼                 │
 Service Python (localhost, uniquement appelé par PHP)
   • « travailleur » : traite les photos en file d'attente
   • « recherche » : reçoit un selfie et renvoie les photos correspondantes
        │
        ▼
 Stockage fichiers (disque, déplaçable vers Cloudflare R2 plus tard)
   originaux/   (hors de la racine web)
   ecran/  miniatures/   (servis directement, cache long)
```

**PHP** gère tout ce que voit l'utilisateur : les pages, l'API, la réception des envois et les téléchargements.
**Python** ne fait que le travail lourd. Il n'est jamais exposé sur Internet.

### Traitement d'une photo (travailleur Python)

Pour chaque photo en attente :
1. Il redresse l'image selon l'EXIF et lit ses dimensions, sa date de prise de vue et son appareil.
2. Il crée une **miniature** (environ 480 px de haut, WebP, ~30 à 60 Ko) pour la grille.
3. Il crée une **version écran** (2048 px sur le grand côté, WebP qualité ~85, ~300 à 600 Ko) pour la visionneuse.
4. Il calcule une **image d'attente** (couleur dominante ou micro-flou de quelques octets), affichée avant le chargement de la miniature.
5. Il **détecte les visages** (YuNet), calcule une empreinte pour chacun (SFace, 128 valeurs) et l'enregistre en base.
6. Il marque la photo `traitee`, ou `erreur` avec le message.

**L'original n'est jamais modifié.** Le travailleur lit la table `taches` en boucle (pas de Redis), ce qui suffit largement pour ce volume.

### Recherche par visage

1. L'étudiant prend un selfie **en direct avec la caméra** (`getUserMedia`). Sur ordinateur sans caméra, on lui propose d'importer une photo à la place (décision prise par Claude, voir section 12).
2. PHP vérifie la limite de recherches, puis transmet l'image au service Python.
3. Python détecte **un seul** visage. S'il en trouve zéro ou plusieurs, il renvoie un message clair : « place-toi seul face à la caméra ».
4. Il compare l'empreinte du selfie à toutes les empreintes en mémoire (environ 15 000 visages par an : une comparaison directe prend quelques millisecondes) et garde celles qui dépassent le seuil de ressemblance.
5. Il renvoie les photos trouvées, regroupées par événement. La recherche peut porter sur tout l'espace ou sur un seul événement.
6. **Le selfie n'est jamais écrit sur le disque.** Il reste en mémoire le temps de la requête.

### Garde-fous (accès ouvert)

- Selfie pris en direct de préférence : c'est un frein, pas une barrière, à la recherche avec la photo de quelqu'un d'autre.
- **Limite** : 5 recherches par heure **par navigateur** (jeton dans un cookie), plus un plafond large de 60 par heure **par adresse IP**. Toute une promo derrière le Wi-Fi de l'école ne se bloque donc pas en quelques recherches. On n'enregistre que des empreintes (hash) du jeton et de l'IP avec l'heure, jamais l'image.
- Un lien **« Retirer cette photo »** sur chaque image ouvre une demande, traitée par l'admin, qui masque la photo.
- Une option **« Ne plus apparaître dans la recherche par visage »** : la personne fait un selfie, ses empreintes de visage sont supprimées partout, et une empreinte de blocage (gardée avec son accord) empêche les photos suivantes de la faire ressortir.
- **Interrupteur** : la recherche par visage peut être coupée pour tout le site et pour chaque événement, sans toucher à la galerie. On peut donc lancer la galerie avant d'avoir le feu vert de l'ARTCI.
- Une page **« Vie privée »** explique ce qui est fait du selfie et comment demander un retrait.

## 6. Données (tables principales)

- `etablissements` : id, nom, slug.
- `evenements` : id, etablissement_id, titre, slug, date, description courte, photo de couverture, statut (`brouillon` / `publie`), créé le.
- `photos` : id, uuid, evenement_id, nom d'origine, empreinte SHA-1 (pour les doublons), poids, largeur, hauteur, date de prise, image d'attente, statut (`en_attente` / `traitee` / `erreur` / `masquee`), message d'erreur.
- `visages` : id, photo_id, cadre (x, y, l, h), empreinte (BLOB de 128 nombres).
- `taches` : id, photo_id, type, statut, tentatives, dates.
- `demandes_retrait` : id, photo_id, motif, contact facultatif, statut, date.
- `admins` : id, nom, email, mot de passe (`password_hash`).
- `limites_recherche` : hash de l'IP, horodatage.

Un événement en `brouillon` est invisible au public : l'admin peut envoyer ses photos tranquillement, puis publier.

## 7. Parcours étudiant

```
Accueil
 ├─ en-tête : logo ESMA Photos · [ Me retrouver ]
 ├─ filtres : établissement ▾ · année ▾
 └─ cartes d'événements (couverture, titre, date, établissement, nb de photos)

Page événement
 ├─ titre · date · établissement · nb de photos · [ Me retrouver ici ]
 ├─ grille « justifiée » (rangées de hauteur égale, proportions respectées)
 │   chargement par paquets de ~60 au défilement, image d'attente immédiate
 └─ mode sélection → [ Télécharger la sélection (.zip) ]

Visionneuse (clic sur une photo)
 ├─ version écran, flèches et balayage, clavier
 ├─ [ Télécharger l'original ] · [ Retirer cette photo ]
 └─ la photo suivante est préchargée

Me retrouver
 └─ caméra → selfie → résultats regroupés par événement → mêmes actions
```

- **Téléchargement d'un original** : PHP envoie le fichier avec le nom `ESMA-<evenement>-<n>.jpg`.
- **ZIP** : il est créé à la volée en flux, sans stockage temporaire, pour éviter de remplir le disque. On le limite à 100 photos par archive (environ 1,2 Go).

## 8. Parcours admin

1. Connexion.
2. **Créer un événement** : établissement, titre, date, description.
3. **Envoyer les photos** : on glisse le dossier sur la page ou on le choisit (`webkitdirectory`, et `webkitGetAsEntry` pour le glisser-déposer). Seules les images JPEG/PNG sont gardées ; le reste est ignoré et listé.
   - Envoi **en morceaux** de 5 Mo, avec 3 fichiers en parallèle.
   - Une barre de progression globale, plus une liste des fichiers avec leur état.
   - **Reprise** : si la connexion coupe, ou si on relance le même dossier, le serveur dit ce qu'il a déjà, et seul le reste est envoyé. Les doublons sont détectés par SHA-1.
   - Un avertissement apparaît si on ferme l'onglet pendant l'envoi.
4. **Suivi du traitement** : compteur « traitées / en attente / erreurs » qui se met à jour tout seul, et bouton pour relancer une photo en erreur.
5. **Gérer l'événement** : choisir la couverture, masquer ou supprimer des photos, publier ou repasser en brouillon.
6. **Demandes de retrait** : une liste de demandes, à accepter (photo masquée) ou à refuser.

## 8 bis. Import des archives (au lancement)

L'école a des archives d'anciens événements à mettre en ligne dès le départ. Les envoyer une par une par le navigateur serait trop long, d'où un **outil d'import en masse** lancé directement sur le serveur ou sur le PC qui contient les photos :

- Il lit une arborescence `Établissement/Année/Événement/photos…`.
- Il crée les événements **en brouillon**, avec un titre tiré du nom du dossier et une date tirée de l'EXIF, que l'admin corrige ensuite.
- Il copie les originaux dans le stockage et met les photos en file d'attente pour le travailleur. Les doublons sont ignorés grâce au SHA-1.
- On peut le relancer sans risque : il reprend là où il s'était arrêté.
- Il écrit un rapport à la fin : événements créés, photos importées, fichiers ignorés.

L'admin relit ensuite chaque événement importé et le publie.

## 9. Fluidité (objectifs mesurables)

- Première rangée de la grille visible en **moins de 2 s** en 4G, sur un téléphone moyen.
- Aucune requête vers un original pendant la navigation : seulement au téléchargement.
- Miniatures et versions écran servies avec un cache long (`Cache-Control: immutable`, noms uniques).
- `loading="lazy"`, `width` et `height` renseignés (pas de saut de mise en page), image d'attente affichée tout de suite.
- Résultats de la recherche par visage en moins de 3 s.

## 10. Sécurité

- Requêtes préparées (PDO), jeton CSRF sur toutes les actions admin, sessions sécurisées.
- Type de fichier vérifié par son contenu (`finfo`), pas par son extension ; fichiers renommés en UUID.
- Originaux **hors de la racine web**, servis uniquement par PHP.
- Le service Python n'écoute que sur `127.0.0.1`.
- Limite de taille par fichier (40 Mo) côté serveur.

## 11. Mise en ligne et rapport de budget (à préparer en fin de projet)

| Poste | Gratuit possible ? | Estimation |
|---|---|---|
| VPS (PHP, MariaDB, Python) | Non (le mutualisé ne fait pas tourner Python) | ~5 à 12 €/mois, avec 80 à 160 Go de disque |
| Stockage des originaux (si le disque du VPS ne suffit plus) | Cloudflare R2 : 10 Go gratuits | ~0,5 €/mois pour 40 Go, sans frais de téléchargement |
| Accélération des images (CDN) | Cloudflare : offre gratuite | 0 € |
| Nom de domaine | Sous-domaine du site ESMA | 0 € |
| Déclaration ou autorisation ARTCI (biométrie) | — | À vérifier par l'administration |

Le code accède aux fichiers à travers une petite couche « stockage » (disque local maintenant, R2 plus tard), pour qu'on puisse changer de stockage sans toucher au reste.

## 12. Décisions prises par Claude (à vérifier)

- OpenCV **YuNet + SFace** plutôt qu'InsightFace : la licence d'InsightFace interdit l'usage commercial, et une école privée pourrait être concernée.
- Import d'une photo autorisé quand il n'y a pas de caméra, sinon les ordinateurs fixes seraient exclus.
- Limite de 5 recherches par heure ; ZIP limité à 100 photos ; morceaux de 5 Mo ; 3 envois en parallèle.
- Un seul rôle admin pour la première version.
- File d'attente dans MariaDB plutôt que Redis.
- Limite de recherches par navigateur plutôt que par IP seule (Wi-Fi partagé de l'école).
- Désinscription de la recherche par visage pour toute une personne, en plus du retrait photo par photo.
- Recherche par visage coupable par interrupteur, pour lancer la galerie seule en attendant l'ARTCI.
- **Plan de secours sans VPS** : le travailleur Python est un script autonome qui ne parle qu'à la base de données et au stockage. Si l'école n'a qu'un mutualisé, on peut le lancer depuis un PC de l'école, mais il faudra alors une autre solution pour la recherche par visage en ligne.

## 14. En attente de réponses

- Hébergement : VPS possible ou non (réponse de la direction attendue).
- ARTCI et consentement : voir les questions posées à l'administration.
- Archives : nombre d'années, nombre de photos et forme actuelle du rangement. Ces chiffres donnent la taille de disque et le budget, et disent si l'outil d'import doit savoir lire une autre organisation de dossiers.

## 13. Laissé au développeur

L'arborescence exacte des dossiers, le routage PHP, les bibliothèques précises (lecture EXIF, ZIP en flux, serveur HTTP Python), le seuil de ressemblance exact (à calibrer sur de vraies photos), la mise en page détaillée (elle viendra de la maquette Figma), et l'environnement Python : si certaines dépendances ne s'installent pas encore sous Python 3.14, utiliser 3.12 dans un environnement virtuel.
