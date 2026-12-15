<?php
declare(strict_types=1);

namespace EsmaPhotos;

use PDO;

final class Db
{
    /** Sans « nom » de base, on se connecte seulement au serveur (utile à l'installation). */
    public static function connexion(array $config): PDO
    {
        $b = $config['base'];
        $dsn = "mysql:host={$b['hote']};port={$b['port']};charset=utf8mb4";
        if (($b['nom'] ?? '') !== '') {
            $dsn .= ";dbname={$b['nom']}";
        }
        return new PDO($dsn, $b['utilisateur'], $b['mot_de_passe'] ?? '', [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }

    public static function appliquerSchema(PDO $pdo, string $fichier): void
    {
        $sql = preg_replace('/^\s*--.*$/m', '', (string) file_get_contents($fichier));
        foreach (array_filter(array_map('trim', explode(';', $sql))) as $requete) {
            $pdo->exec($requete);
        }
    }
}
