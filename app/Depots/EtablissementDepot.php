<?php
declare(strict_types=1);

namespace EsmaPhotos\Depots;

use EsmaPhotos\Texte;
use PDO;

final class EtablissementDepot
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function lister(): array
    {
        return $this->pdo->query(
            'SELECT et.*, COUNT(e.id) AS nb_evenements FROM etablissements et
             LEFT JOIN evenements e ON e.etablissement_id = et.id GROUP BY et.id ORDER BY et.nom'
        )->fetchAll();
    }

    public function existe(int $id): bool
    {
        return in_array($id, array_column($this->lister(), 'id'), true);
    }

    /** Faux si le nom est déjà pris. */
    public function creer(string $nom): bool
    {
        $ajout = $this->pdo->prepare('INSERT IGNORE INTO etablissements (nom, slug) VALUES (?, ?)');
        $ajout->execute([$nom, Texte::slug($nom)]);
        return $ajout->rowCount() === 1;
    }

    /** Le slug ne change pas : les liens déjà partagés restent valables. */
    public function renommer(int $id, string $nom): void
    {
        $this->pdo->prepare('UPDATE etablissements SET nom = ? WHERE id = ?')->execute([$nom, $id]);
    }

    /** Faux si des événements y sont rattachés. */
    public function supprimer(int $id): bool
    {
        $suppression = $this->pdo->prepare(
            'DELETE FROM etablissements WHERE id = ? AND NOT EXISTS (SELECT 1 FROM evenements WHERE etablissement_id = ?)'
        );
        $suppression->execute([$id, $id]);
        return $suppression->rowCount() === 1;
    }
}
