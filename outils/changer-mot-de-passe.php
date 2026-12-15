<?php
/** Mot de passe oublié : php outils/changer-mot-de-passe.php email@de-l-admin */
declare(strict_types=1);

use EsmaPhotos\Config;
use EsmaPhotos\Db;
use EsmaPhotos\Depots\AdminDepot;

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require __DIR__ . '/../vendor/autoload.php';

$admins = new AdminDepot(Db::connexion(Config::charger(__DIR__ . '/../config/esma-photos.ini')));
$email = mb_strtolower(trim($argv[1] ?? ''));
$comptes = array_column($admins->lister(), 'id', 'email');
if (!isset($comptes[$email])) {
    echo "Usage : php outils/changer-mot-de-passe.php email\nComptes existants : " . implode(', ', array_keys($comptes)) . "\n";
    exit(1);
}
echo 'Nouveau mot de passe (' . AdminDepot::LONGUEUR_MOT_DE_PASSE . ' caractères au moins) : ';
$motDePasse = rtrim((string) fgets(STDIN), "\r\n");
if (mb_strlen($motDePasse) < AdminDepot::LONGUEUR_MOT_DE_PASSE) {
    echo "Trop court : rien n'a changé.\n";
    exit(1);
}
$admins->changerMotDePasse($comptes[$email], $motDePasse);
echo "Mot de passe changé pour $email.\n";
