# ESMA Photos

Les photos des événements des écoles ESMA : les étudiants parcourent les albums et téléchargent les originaux,
l'équipe envoie un dossier entier d'un coup.

- Site des étudiants : `http://localhost/esma/esma-photos/`
- Admin : `http://localhost/esma/esma-photos/admin`

## Démarrer sur ce poste

1. Lancer Apache et MySQL dans XAMPP.
2. Ouvrir `outils/lancer-travailleur.bat` et laisser la fenêtre ouverte : c'est lui qui fabrique les versions légères des photos.
   Sans lui, l'envoi marche mais les photos restent « En attente ».

Le premier compte admin est dans `config/esma-photos.ini`, section `[admin_initial]`. Change son mot de passe dans Réglages.
Mot de passe oublié : `php outils/changer-mot-de-passe.php email`.

## Installer ailleurs

Il faut PHP 8.2 ou plus (pdo_mysql, exif, mbstring), MySQL ou MariaDB, Apache avec mod_rewrite et mod_headers, Python 3.11 ou plus.

1. `composer install --no-dev`
2. `python -m venv moteur/.venv` puis `pip install -r moteur/requirements.txt` dans cet environnement.
3. Copier `config/esma-photos.exemple.ini` en `config/esma-photos.ini` et l'adapter.
4. `php outils/installer.php`
5. Faire tourner `moteur/travailler.py --boucle` en permanence (service Windows, systemd…).

## Où sont les fichiers

- `stockage/originaux/` : les photos d'origine, jamais modifiées, jamais accessibles directement. **À sauvegarder, avec la base.**
- `public/medias/` : les versions légères (480 px de haut et 2048 px), fabriquées par le travailleur.

## Tests

`vendor/bin/phpunit` · `node --test "tests/js/*.test.mjs"` · `pytest moteur` (avec le Python de `moteur/.venv`)
