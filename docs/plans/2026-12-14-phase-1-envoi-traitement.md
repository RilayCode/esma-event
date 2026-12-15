# ESMA Photos — Phase 1 : envoi et traitement — plan de construction

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Objectif :** un admin se connecte, crée un événement, glisse un dossier de photos, et chaque photo est envoyée de façon fiable, puis transformée en miniature et en version écran WebP.

**Architecture :** PHP 8.5 sans framework (un contrôleur frontal `public/index.php`), MariaDB, JS sans framework pour l'envoi en morceaux. Un travailleur Python lit la table `taches` et produit les versions légères avec pyvips. PHP et Python lisent la même configuration `config/esma-photos.ini`.

**Stack :** PHP 8.5 (XAMPP), PHPUnit 12 (Composer), MariaDB 10.11, Python 3.12+ (venv), pyvips[binary], PyMySQL, pytest, Node (`node --test`) pour les fonctions JS pures.

**Spec :** `docs/conception/2026-12-14-espace-photos-design.md`

### Découpage du projet en phases (chaque phase a son propre plan)

1. **Envoi et traitement** (ce plan) : fondations, admin, envoi d'un dossier, travailleur images.
2. **Galerie publique** : accueil, page événement, visionneuse, téléchargements, ZIP. Commence après la maquette Figma.
3. **Recherche par visage** : empreintes (YuNet + SFace), service de recherche, selfie, garde-fous, désinscription, interrupteur.
4. **Archives et retraits** : outil d'import en masse, demandes de retrait, page Vie privée.

## Contraintes globales

- Emplacement : `htdocs/esma/esma-photos` ; URL locale `http://localhost/esma/esma-photos/public/`.
- Couleurs : bleu nuit `#0E1526`, orange `#EF562D`, orange logo `#FD8F2F`, crème `#F6F1EA` ; polices Chillax (titres) et Inter (texte) ; aplats, pas de dégradés.
- Originaux **jamais modifiés**, rangés hors de la racine web : `stockage/originaux/{evenement_id}/{uuid}.{jpg|png}`.
- Versions légères : `public/medias/{evenement_id}/{uuid}-m.webp` (miniature, **480 px de haut**) et `{uuid}-e.webp` (écran, **2048 px sur le grand côté**, qualité **85**, jamais agrandie).
- Envoi : morceaux de **5 Mo**, **3 fichiers en parallèle**, limite de **40 Mo par fichier**, JPEG et PNG seulement (type vérifié avec `finfo`).
- Doublons détectés par **SHA-1** au sein d'un même événement.
- Statuts photo : `en_attente`, `traitee`, `erreur`, `masquee`. Statuts événement : `brouillon`, `publie`.
- Tâches : `tentatives` au plus **3**, ensuite la photo passe en `erreur`.
- Sécurité : PDO avec requêtes préparées, jeton CSRF sur chaque POST admin, `password_hash`/`password_verify`, `session.cookie_httponly`, `SameSite=Lax`.
- Noms en français dans le code (comme le site ESMA).

## Points de vigilance (non couverts par la spec, à tester)

1. **Renvoyer le même dossier** → aucun doublon ; les fichiers déjà présents sont annoncés « déjà là ». *(Tâche 5)*
2. **Coupure au milieu d'un fichier** → au renvoi, seuls les morceaux manquants partent. *(Tâche 5)*
3. **Fichiers parasites dans le dossier** (`Thumbs.db`, `.DS_Store`, `.CR2`, `.mp4`, fichier de 0 octet) → ignorés et listés, sans bloquer l'envoi. *(Tâche 6)*
4. **Photo tournée dans l'appareil** (EXIF orientation 6) → miniature et version écran à l'endroit, dimensions inversées. *(Tâche 7)*
5. **JPEG corrompu ou tronqué** → photo en `erreur` avec un message ; le travailleur passe à la suivante. *(Tâche 8)*

---

### Tâche 1 : squelette, configuration et base de données

**Fichiers :**
- Créer : `.gitignore` (ignore `config/esma-photos.ini`, `stockage/`, `public/medias/`, `vendor/`, `moteur/.venv/`)
- Créer : `composer.json` (autoload PSR-4 `EsmaPhotos\\` → `app/`, dev : `phpunit/phpunit`)
- Créer : `config/esma-photos.exemple.ini`
- Créer : `app/Config.php`, `app/Db.php`
- Créer : `base/schema.sql`
- Créer : `outils/installer.php`
- Créer : `stockage/.htaccess` (`Require all denied`)
- Test : `tests/php/DbTest.php`, `phpunit.xml`

**Interfaces :**
- Produit : `Config::charger(string $chemin): array` (sections `[base]`, `[chemins]`) ; `Db::connexion(array $config): PDO` (ERRMODE_EXCEPTION, FETCH_ASSOC, utf8mb4).
- Produit : le fichier ini, lu aussi par Python :
  ```ini
  [base]
  hote = 127.0.0.1
  port = 3306
  nom = esma_photos
  utilisateur = root
  mot_de_passe =
  [chemins]
  stockage = C:/Users/esmel/Documents/xampp/htdocs/esma/esma-photos/stockage
  medias = C:/Users/esmel/Documents/xampp/htdocs/esma/esma-photos/public/medias
  ```
- Produit : les tables `etablissements`, `evenements`, `photos`, `taches`, `admins`, `envois` (colonnes de la spec, section 6). `envois` sert à la reprise : `id`, `evenement_id`, `sha1`, `nom`, `taille`, `morceaux_total`, `cree_le`, avec une clé unique `(evenement_id, sha1)`. `photos` a une clé unique `(evenement_id, sha1)`. Les tables `visages`, `demandes_retrait` et `limites_recherche` seront créées dans les phases 3 et 4.

- [ ] **Étape 1 :** `git init` dans `esma-photos`, puis `composer init` et `composer require --dev phpunit/phpunit`.
- [ ] **Étape 2 : écrire le test en échec.** `DbTest::test_le_schema_cree_toutes_les_tables` : il charge `base/schema.sql` dans `esma_photos_test`, puis vérifie que `SHOW TABLES` contient exactement les six tables. `DbTest::test_sha1_unique_par_evenement` : deux insertions avec le même `(evenement_id, sha1)` → `PDOException` avec le code `23000`.
- [ ] **Étape 3 :** lancer `vendor/bin/phpunit tests/php/DbTest.php`. Attendu : FAIL.
- [ ] **Étape 4 :** écrire `schema.sql` (InnoDB, utf8mb4), `Config`, `Db`, puis `outils/installer.php`. Le script crée la base, applique le schéma, insère trois établissements d'exemple et demande en console le nom, l'email et le mot de passe du premier admin.
- [ ] **Étape 5 :** relancer les tests. Attendu : PASS.
- [ ] **Étape 6 :** commit `feat: squelette, configuration et schéma`.

### Tâche 2 : stockage

**Fichiers :** Créer : `app/Stockage/Stockage.php` (interface), `app/Stockage/StockageLocal.php` · Test : `tests/php/StockageLocalTest.php`

**Interfaces :**
- Produit : `interface Stockage { ecrireDepuisFichier(string $cle, string $cheminSource): void; ouvrirLecture(string $cle) /* resource */; existe(string $cle): bool; supprimer(string $cle): void; taille(string $cle): int; }`. La clé est relative, par exemple `originaux/12/uuid.jpg`.
- Produit : `new StockageLocal(string $racine)`.

- [ ] **Étape 1 : tests en échec.**
  - `test_ecrire_puis_lire_restitue_les_memes_octets`
  - `test_ecrire_cree_les_dossiers_manquants`
  - `test_cle_avec_point_point_est_refusee` : la clé `../x` lève `InvalidArgumentException`.
  - `test_supprimer_une_cle_absente_ne_plante_pas`
- [ ] **Étape 2 :** lancer, attendu FAIL.
- [ ] **Étape 3 :** implémenter `StockageLocal`. `ecrireDepuisFichier` utilise `rename`, ou `copy` puis `unlink` si les deux chemins sont sur des disques différents.
- [ ] **Étape 4 :** lancer, attendu PASS.
- [ ] **Étape 5 :** commit `feat: couche stockage locale`.

### Tâche 3 : dépôts (événements, photos, tâches)

**Fichiers :** Créer : `app/Depots/EvenementDepot.php`, `app/Depots/PhotoDepot.php`, `app/Depots/TacheDepot.php` · Test : `tests/php/DepotsTest.php`

**Interfaces :**
- `EvenementDepot::creer(int $etablissementId, string $titre, string $date, ?string $description): int`. Le slug vient du titre (accents retirés, minuscules, tirets) et devient unique avec le suffixe `-2`, `-3`… Statut initial : `brouillon`.
- `EvenementDepot::trouver(int $id): ?array` ; `lister(): array` (le plus récent d'abord, avec `nb_photos`) ; `modifier(int $id, array $champs): void` ; `changerStatut(int $id, string $statut): void` ; `definirCouverture(int $id, int $photoId): void`.
- `PhotoDepot::creerEnAttente(int $evenementId, string $uuid, string $sha1, string $nomOrigine, int $poids, string $extension): int`.
- `PhotoDepot::existeParSha1(int $evenementId, string $sha1): bool`.
- `PhotoDepot::compterParStatut(int $evenementId): array`, au format `['en_attente'=>n,'traitee'=>n,'erreur'=>n,'masquee'=>n]`.
- `PhotoDepot::listerPourAdmin(int $evenementId, int $page, int $parPage = 60): array` ; `changerStatut(int $id, string $statut, ?string $message = null): void` ; `supprimer(int $id): void`.
- `TacheDepot::ajouter(int $photoId, string $type = 'traiter'): void` ; `relancer(int $photoId): void` (remet `tentatives` à 0, statut `a_faire`, et la photo en `en_attente`).

- [ ] **Étape 1 : tests en échec.**
  - `test_slug_unique` : deux événements « Gala 2026 » → slugs `gala-2026` et `gala-2026-2`.
  - `test_slug_sans_accents` : « Journée Portes Ouvertes » → `journee-portes-ouvertes`.
  - `test_compter_par_statut_renvoie_tous_les_statuts_meme_a_zero`
  - `test_relancer_remet_la_photo_en_attente`
- [ ] **Étape 2 :** FAIL.
- [ ] **Étape 3 :** implémenter.
- [ ] **Étape 4 :** PASS.
- [ ] **Étape 5 :** commit `feat: dépôts événements, photos, tâches`.

### Tâche 4 : contrôleur frontal, connexion admin, CSRF et gestion des événements

**Fichiers :**
- Créer : `public/index.php`, `public/.htaccess` (tout renvoyer vers `index.php`, sauf les fichiers existants), `app/Routeur.php`, `app/Auth.php`, `app/Csrf.php`, `app/Vue.php`
- Créer : `app/Controleurs/Admin/ConnexionControleur.php`, `app/Controleurs/Admin/EvenementsControleur.php`
- Créer : `vues/admin/gabarit.php`, `connexion.php`, `evenements.php`, `evenement-formulaire.php`, `public/assets/css/admin.css`, `public/assets/fonts/` (copiés depuis `../assets/fonts` du site ESMA)
- Test : `tests/php/RouteurTest.php`, `tests/php/AuthTest.php`, `tests/php/CsrfTest.php`

**Interfaces :**
- `Routeur::ajouter(string $methode, string $motif, callable $action): void`. Les motifs ont la forme `/admin/evenements/{id}`. `Routeur::resoudre(string $methode, string $chemin): array{action, params}|null`.
- `Auth::connecter(string $email, string $motDePasse): bool` ; `Auth::estConnecte(): bool` ; `Auth::exiger(): void` (redirige vers `/admin/connexion`). Après 5 échecs en 15 minutes pour un même email, la connexion est refusée.
- `Csrf::jeton(): string` ; `Csrf::verifier(?string $jeton): void` (réponse 419 si invalide). Le jeton est lu dans le champ `_csrf` ou dans l'en-tête `X-CSRF`.
- Routes : `GET|POST /admin/connexion`, `POST /admin/deconnexion`, `GET /admin` (liste), `GET|POST /admin/evenements/nouveau`, `GET|POST /admin/evenements/{id}/modifier`.

- [ ] **Étape 1 : tests en échec.**
  - `RouteurTest::test_motif_avec_parametre` : `/admin/evenements/{id}` résout `/admin/evenements/42` avec `['id'=>'42']`.
  - `RouteurTest::test_chemin_inconnu_renvoie_null`
  - `AuthTest::test_mauvais_mot_de_passe_refuse`
  - `AuthTest::test_blocage_apres_5_echecs`
  - `CsrfTest::test_jeton_different_refuse`
- [ ] **Étape 2 :** FAIL.
- [ ] **Étape 3 :** implémenter. `public/index.php` gère le préfixe `/esma/esma-photos/public` à partir de `SCRIPT_NAME`. Les vues sont sobres, aux couleurs ESMA ; elles seront restylées d'après Figma.
- [ ] **Étape 4 :** PASS.
- [ ] **Étape 5 : vérifier dans le navigateur.** Se connecter avec l'admin créé à la tâche 1, créer « Gala 2026 », puis le retrouver dans la liste en `brouillon`.
- [ ] **Étape 6 :** commit `feat: connexion admin et gestion des événements`.

### Tâche 5 : API d'envoi en morceaux (serveur)

**Fichiers :** Créer : `app/Envoi/ServiceEnvoi.php`, `app/Controleurs/Admin/EnvoiControleur.php` · Test : `tests/php/ServiceEnvoiTest.php`

**Interfaces :**
- `ServiceEnvoi::preparer(int $evenementId, array $fichiers): array`. Entrée : `[{nom, taille, sha1}]`. Sortie : `[{sha1, etat: 'deja_la'|'a_envoyer'|'refuse', morceaux_recus: int[], raison?: string}]`. `refuse` si la taille dépasse 40 Mo ou vaut 0. Pour un fichier `a_envoyer`, la ligne `envois` est créée.
- `ServiceEnvoi::recevoirMorceau(int $evenementId, string $sha1, int $index, int $total, string $cheminTemporaire): array{complet: bool, photo_id?: int, erreur?: string}`. Les morceaux sont rangés dans `stockage/temp/{evenementId}-{sha1}/{index}`. Quand les `total` morceaux sont là : assemblage, contrôle du SHA-1, contrôle `finfo` (`image/jpeg` ou `image/png`), déplacement vers `originaux/{evenementId}/{uuid}.{ext}`, `creerEnAttente`, `TacheDepot::ajouter`, puis suppression du dossier temporaire et de la ligne `envois`.
- Routes JSON, avec CSRF et admin connecté : `POST /admin/api/evenements/{id}/envois/preparer` (corps JSON) et `POST /admin/api/evenements/{id}/envois/morceau` (multipart : `sha1`, `index`, `total`, `morceau`).

- [ ] **Étape 1 : tests en échec** (avec un vrai JPEG de test de 12 Mo généré dans `setUp` par GD, découpé en 3 morceaux).
  - `test_envoi_complet_cree_photo_et_tache`
  - `test_renvoyer_le_meme_fichier_donne_deja_la` *(vigilance 1)*
  - `test_reprise_renvoie_les_morceaux_deja_recus` : on envoie les morceaux 0 et 1, puis `preparer` renvoie `morceaux_recus == [0,1]` *(vigilance 2)*
  - `test_sha1_different_apres_assemblage_rejete_et_nettoie`
  - `test_faux_jpeg_rejete` : un texte renommé `.jpg` → erreur, aucune photo créée.
  - `test_fichier_de_41_mo_refuse`
  - `test_nom_avec_accents_et_espaces_conserve` : « Remise des diplômes (12).JPG » se retrouve tel quel dans `nom_origine`.
- [ ] **Étape 2 :** FAIL.
- [ ] **Étape 3 :** implémenter.
- [ ] **Étape 4 :** PASS.
- [ ] **Étape 5 :** commit `feat: envoi en morceaux avec reprise`.

### Tâche 6 : page d'envoi admin (navigateur)

**Fichiers :**
- Créer : `public/assets/js/admin/envoi-outils.js` (fonctions pures, module ES), `public/assets/js/admin/envoi.js`, `vues/admin/evenement-envoi.php`
- Test : `tests/js/envoi-outils.test.mjs`

**Interfaces :**
- Consomme : les routes de la tâche 5.
- `trierFichiers(fichiers: {name, size, type}[]): {gardes, ignores: {name, raison}[]}`. On garde `.jpg`, `.jpeg` et `.png` (insensible à la casse) de taille > 0 et ≤ 40 Mo. Raisons : `format`, `vide`, `trop_lourd`.
- `decouper(taille: number, tailleMorceau = 5*1024*1024): {index, debut, fin}[]`.
- `morceauxRestants(total: number, recus: number[]): number[]`.
- `envoi.js` : sélection du dossier (`<input webkitdirectory multiple>`) et glisser-déposer d'un dossier (`webkitGetAsEntry`, lecture récursive), SHA-1 avec `crypto.subtle.digest`, appel de `preparer` par lots de 50, envoi de 3 fichiers à la fois, morceaux envoyés à la suite, 3 nouveaux essais par morceau (attente de 1 s, 3 s, 9 s). Barre globale et liste des fichiers (`en attente / envoi n % / déjà là / terminé / erreur`), liste des fichiers ignorés, `beforeunload` tant que l'envoi tourne.

- [ ] **Étape 1 : tests en échec** (`node --test tests/js`).
  - `trierFichiers` : `Thumbs.db`, `.DS_Store`, `IMG_1.CR2` et `clip.mp4` sont ignorés avec la raison `format`, un JPG de 0 octet avec `vide`, `IMG_2.JPG` est gardé *(vigilance 3)*.
  - `decouper(12 Mo)` → 3 morceaux, et le dernier se termine à 12 Mo exactement.
  - `morceauxRestants(3, [0,1])` → `[2]`.
- [ ] **Étape 2 :** FAIL.
- [ ] **Étape 3 :** implémenter.
- [ ] **Étape 4 :** PASS.
- [ ] **Étape 5 : vérifier dans le navigateur.**
  - Glisser un dossier de 20 photos réelles avec un `Thumbs.db` : 20 terminées, 1 ignorée.
  - Glisser à nouveau le même dossier : 20 « déjà là ».
  - Couper Apache pendant un envoi, le relancer, renvoyer le dossier : l'envoi reprend.
- [ ] **Étape 6 :** commit `feat: page d'envoi de dossier`.

### Tâche 7 : traitement d'une image (Python)

**Fichiers :** Créer : `moteur/requirements.txt` (`pyvips[binary]`, `PyMySQL`, `pytest`), `moteur/esma_moteur/__init__.py`, `moteur/esma_moteur/config.py`, `moteur/esma_moteur/images.py` · Test : `moteur/tests/test_images.py`

**Interfaces :**
- `config.charger(chemin: str) -> dict`, qui lit le même ini que PHP (`configparser`).
- `images.traiter(original: Path, dossier_sortie: Path, uuid: str) -> Resultat`. `Resultat` est une dataclass : `largeur: int, hauteur: int, date_prise: datetime | None, couleur_attente: str` (au format `#rrggbb`), `miniature: Path, ecran: Path`. Les dimensions sont celles de l'original une fois redressé.

- [ ] **Étape 1 :** créer le venv : `py -3.12 -m venv moteur/.venv` (ou 3.14 si toutes les dépendances s'installent), puis `pip install -r moteur/requirements.txt`.
- [ ] **Étape 2 : tests en échec** (images générées par pyvips dans `tmp_path`).
  - `test_miniature_fait_480_de_haut` (original 6000×4000 → miniature 720×480)
  - `test_ecran_2048_sur_le_grand_cote` (6000×4000 → 2048×1365)
  - `test_petite_image_jamais_agrandie` (1000×800 → écran 1000×800)
  - `test_orientation_exif_6_redresse` : original 6000×4000 avec orientation 6 → `largeur == 4000`, `hauteur == 6000` et miniature 320×480 *(vigilance 4)*
  - `test_sorties_en_webp_et_original_intact` : SHA-1 de l'original identique avant et après.
  - `test_date_prise_lue_dans_exif` et `test_sans_exif_date_none`
  - `test_couleur_attente_format_hex`
- [ ] **Étape 3 :** `moteur/.venv/Scripts/python -m pytest moteur/tests/test_images.py`. Attendu : FAIL.
- [ ] **Étape 4 :** implémenter avec `pyvips.Image.thumbnail` (qui applique l'orientation EXIF), `webpsave(Q=85)` pour la version écran et `Q=80` pour la miniature. Pour la couleur d'attente, réduire l'image à 1×1 pixel et prendre sa moyenne.
- [ ] **Étape 5 :** PASS.
- [ ] **Étape 6 :** commit `feat: traitement d'image (miniature, écran, attente)`.

### Tâche 8 : travailleur Python

**Fichiers :** Créer : `moteur/esma_moteur/base.py`, `moteur/esma_moteur/travailleur.py`, `moteur/travailler.py` (point d'entrée), `outils/lancer-travailleur.bat` · Test : `moteur/tests/test_travailleur.py`

**Interfaces :**
- Consomme : les tables `taches` et `photos` (tâche 1), `images.traiter` (tâche 7).
- `base.prendre_tache(cnx) -> dict | None` : une seule tâche `a_faire`, la plus ancienne, prise avec `SELECT … FOR UPDATE SKIP LOCKED`, puis passée en `en_cours`.
- `travailleur.traiter_une(cnx, config) -> bool` : `False` s'il n'y a rien à faire. Si tout va bien : remplir `largeur`, `hauteur`, `date_prise`, `couleur_attente`, passer la photo en `traitee` et la tâche en `faite`. En cas d'exception : `tentatives += 1` ; la tâche repasse en `a_faire` si `tentatives < 3`, sinon la tâche passe en `echouee` et la photo en `erreur` avec le message.
- `travailler.py --une-fois | --boucle` (en boucle : pause de 2 s quand la file est vide, arrêt propre sur Ctrl+C).

- [ ] **Étape 1 : tests en échec** (base `esma_photos_test`).
  - `test_photo_valide_passe_en_traitee_avec_dimensions`
  - `test_jpeg_tronque_trois_echecs_puis_erreur` : après trois appels, photo en `erreur` avec un message non vide *(vigilance 5)*
  - `test_continue_apres_une_erreur` : une photo corrompue puis une valide → la valide passe en `traitee`.
  - `test_file_vide_renvoie_false`
- [ ] **Étape 2 :** FAIL.
- [ ] **Étape 3 :** implémenter.
- [ ] **Étape 4 :** PASS.
- [ ] **Étape 5 : vérifier pour de vrai.** Lancer `outils/lancer-travailleur.bat` après l'envoi de la tâche 6 : les 20 photos passent en `traitee`, et les fichiers `-m.webp` et `-e.webp` existent dans `public/medias/{id}/`.
- [ ] **Étape 6 :** commit `feat: travailleur de traitement`.

### Tâche 9 : suivi et gestion d'un événement (admin)

**Fichiers :** Modifier : `app/Controleurs/Admin/EvenementsControleur.php` · Créer : `vues/admin/evenement-suivi.php`, `public/assets/js/admin/suivi.js`, `public/medias/.htaccess` · Test : `tests/php/SuiviTest.php`

**Interfaces :**
- Consomme : `PhotoDepot`, `TacheDepot`, `EvenementDepot` (tâche 3).
- `GET /admin/api/evenements/{id}/etat` → `{compteurs: {…}, photos: [{id, uuid, statut, miniature_url, message}], page, pages}`.
- `POST /admin/api/photos/{id}/relancer` ; `POST /admin/api/photos/{id}/masquer` (et `/afficher`) ; `POST /admin/api/photos/{id}/supprimer` (supprime aussi l'original et les versions légères) ; `POST /admin/api/evenements/{id}/couverture` (`photo_id`) ; `POST /admin/api/evenements/{id}/statut` (`brouillon|publie`).
- On ne peut pas publier un événement qui n'a aucune photo `traitee` : réponse 422 avec un message.
- `public/medias/.htaccess` : `Cache-Control: public, max-age=31536000, immutable` sur les `.webp`.
- `suivi.js` interroge `/etat` toutes les 3 s tant qu'il reste des photos `en_attente`, puis s'arrête.

- [ ] **Étape 1 : tests en échec.**
  - `test_supprimer_efface_les_trois_fichiers`
  - `test_publier_sans_photo_traitee_refuse_422`
  - `test_relancer_une_photo_en_erreur`
  - `test_route_sans_csrf_refusee_419`
- [ ] **Étape 2 :** FAIL.
- [ ] **Étape 3 :** implémenter.
- [ ] **Étape 4 :** PASS.
- [ ] **Étape 5 : vérifier dans le navigateur.** Le compteur avance pendant que le travailleur tourne. Masquer une photo, choisir la couverture, publier.
- [ ] **Étape 6 :** commit `feat: suivi et gestion d'un événement`.

---

**Fin de la phase 1 :** `vendor/bin/phpunit`, `node --test tests/js` et `moteur/.venv/Scripts/python -m pytest moteur/tests` passent tous. Le parcours complet a été vérifié à la main : un dossier réel de 200 à 300 photos est envoyé puis traité.
