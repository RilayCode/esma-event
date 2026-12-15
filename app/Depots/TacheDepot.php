<?php
declare(strict_types=1);

namespace EsmaPhotos\Depots;

use PDO;

final class TacheDepot
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function ajouter(int $photoId, string $type = 'traiter'): void
    {
        $this->pdo->prepare('INSERT INTO taches (photo_id, type) VALUES (?, ?)')->execute([$photoId, $type]);
    }

    public function relancer(int $photoId): void
    {
        $this->pdo->prepare("UPDATE taches SET statut = 'a_faire', tentatives = 0 WHERE photo_id = ?")->execute([$photoId]);
        $this->pdo->prepare("UPDATE photos SET statut = 'en_attente', message_erreur = NULL WHERE id = ?")->execute([$photoId]);
    }
}
