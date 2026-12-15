<?php
/** Prépare la base et le premier compte admin : php outils/installer.php */
declare(strict_types=1);

use EsmaPhotos\Config;
use EsmaPhotos\Db;

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require __DIR__ . '/../vendor/autoload.php';

$demander = static function (string $question): string {
    echo $question . ' : ';
    return trim((string) fgets(STDIN));
};

$config = Config::charger(__DIR__ . '/../config/esma-photos.ini');
$nomBase = $config['base']['nom'];
if (!preg_match('/^\w+$/', $nomBase)) {
    exit("Nom de base invalide dans la configuration.\n");
}
$serveur = Db::connexion(['base' => ['nom' => ''] + $config['base']]);
$serveur->exec("CREATE DATABASE IF NOT EXISTS `$nomBase` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$pdo = Db::connexion($config);
Db::appliquerSchema($pdo, __DIR__ . '/../base/schema.sql');
foreach (glob(__DIR__ . '/../base/migrations/*.sql') ?: [] as $migration) {
    Db::appliquerSchema($pdo, $migration);
}
echo "Base « $nomBase » prête.\n";

if ((int) $pdo->query('SELECT COUNT(*) FROM etablissements')->fetchColumn() === 0) {
    // Exemples : à remplacer par la vraie liste des établissements du groupe.
    $ajout = $pdo->prepare('INSERT INTO etablissements (nom, slug) VALUES (?, ?)');
    foreach (['ESMA Plateau' => 'esma-plateau', 'ESMA Cocody' => 'esma-cocody', 'ESMA Yopougon' => 'esma-yopougon'] as $nom => $slug) {
        $ajout->execute([$nom, $slug]);
    }
    echo "Trois établissements d'exemple ajoutés.\n";
}

if ((int) $pdo->query('SELECT COUNT(*) FROM admins')->fetchColumn() === 0) {
    $initial = $config['admin_initial'] ?? [];
    $nom = ($initial['nom'] ?? '') ?: $demander("Nom de l'admin");
    $email = ($initial['email'] ?? '') ?: $demander('Email');
    $motDePasse = ($initial['mot_de_passe'] ?? '') ?: $demander('Mot de passe (10 caractères au moins)');
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($motDePasse) < 10) {
        exit("Email invalide ou mot de passe trop court : aucun admin créé. Relance la commande.\n");
    }
    $pdo->prepare('INSERT INTO admins (nom, email, mot_de_passe) VALUES (?, ?, ?)')
        ->execute([$nom, mb_strtolower($email), password_hash($motDePasse, PASSWORD_DEFAULT)]);
    echo "Compte admin créé pour $email.\n";
}

foreach (['stockage', 'medias'] as $cle) {
    if (!is_dir($config['chemins'][$cle])) {
        mkdir($config['chemins'][$cle], 0775, true);
    }
}
echo "Installation terminée.\n";
