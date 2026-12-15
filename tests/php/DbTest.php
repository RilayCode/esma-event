<?php
declare(strict_types=1);

namespace EsmaPhotos\Tests;

use PDO;
use PDOException;

final class DbTest extends CasAvecBase
{
    public function test_le_schema_cree_toutes_les_tables(): void
    {
        $tables = $this->pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
        sort($tables);
        self::assertSame(
            ['admins', 'demandes_retrait', 'envois', 'etablissements', 'evenements', 'photos', 'taches'],
            $tables
        );
    }

    public function test_sha1_unique_par_evenement(): void
    {
        $etab = $this->creerEtablissement();
        $this->pdo->exec("INSERT INTO evenements (etablissement_id, titre, slug, date_evenement) VALUES ($etab, 'Gala', 'gala', '2026-12-12')");
        $ev = (int) $this->pdo->lastInsertId();
        $ajout = $this->pdo->prepare('INSERT INTO photos (uuid, evenement_id, numero, nom_origine, extension, sha1, poids) VALUES (?, ?, ?, ?, ?, ?, ?)');
        $ajout->execute(['uuid-1', $ev, 1, 'a.jpg', 'jpg', str_repeat('a', 40), 10]);
        try {
            $ajout->execute(['uuid-2', $ev, 2, 'b.jpg', 'jpg', str_repeat('a', 40), 10]);
            self::fail('Le doublon aurait dû être refusé.');
        } catch (PDOException $e) {
            self::assertSame('23000', $e->getCode());
        }
    }
}
