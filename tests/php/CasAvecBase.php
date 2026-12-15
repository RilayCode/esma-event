<?php
declare(strict_types=1);

namespace EsmaPhotos\Tests;

use EsmaPhotos\Config;
use EsmaPhotos\Db;
use PDO;
use PHPUnit\Framework\TestCase;

/** Repart d'une base « esma_photos_test » vide avant chaque test. */
abstract class CasAvecBase extends TestCase
{
    protected PDO $pdo;
    protected string $dossier;

    protected function setUp(): void
    {
        $racine = dirname(__DIR__, 2);
        $config = Config::charger($racine . '/config/esma-photos.ini');
        $config['base']['nom'] = '';
        $serveur = Db::connexion($config);
        $serveur->exec('DROP DATABASE IF EXISTS esma_photos_test');
        $serveur->exec('CREATE DATABASE esma_photos_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        $config['base']['nom'] = 'esma_photos_test';
        $this->pdo = Db::connexion($config);
        Db::appliquerSchema($this->pdo, $racine . '/base/schema.sql');

        $this->dossier = sys_get_temp_dir() . '/esma-test-' . bin2hex(random_bytes(6));
        mkdir($this->dossier, 0777, true);
    }

    protected function tearDown(): void
    {
        self::effacer($this->dossier);
    }

    protected function creerEtablissement(string $nom = 'ESMA Plateau'): int
    {
        $slug = strtolower(preg_replace('/\W+/', '-', $nom)) . '-' . bin2hex(random_bytes(3));
        $this->pdo->prepare('INSERT INTO etablissements (nom, slug) VALUES (?, ?)')->execute([$nom, $slug]);
        return (int) $this->pdo->lastInsertId();
    }

    protected static function effacer(string $chemin): void
    {
        if (is_dir($chemin)) {
            foreach (array_diff(scandir($chemin), ['.', '..']) as $enfant) {
                self::effacer("$chemin/$enfant");
            }
            rmdir($chemin);
        } elseif (is_file($chemin)) {
            unlink($chemin);
        }
    }
}
