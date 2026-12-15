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
        $this->pdo->prepare("UPDATE taches SET statut = 'a_faire', tentatives = 0, progression = 0 WHERE photo_id = ?")->execute([$photoId]);
        $this->pdo->prepare("UPDATE photos SET statut = 'en_attente', message_erreur = NULL WHERE id = ?")->execute([$photoId]);
    }

    public function relancerErreurs(int $evenementId): void
    {
        $requete = $this->pdo->prepare("SELECT id FROM photos WHERE evenement_id = ? AND statut = 'erreur'");
        $requete->execute([$evenementId]);
        foreach ($requete->fetchAll(PDO::FETCH_COLUMN) as $photoId) {
            $this->relancer($photoId);
        }
    }

    /** Vrai si des photos attendent alors que rien n'a bougé depuis 30 secondes : le travailleur est sans doute éteint. */
    public function travailleurArrete(): bool
    {
        return (bool) $this->pdo->query(
            "SELECT COUNT(IF(statut = 'a_faire', 1, NULL)) > 0 AND MAX(maj_le) < NOW() - INTERVAL 30 SECOND FROM taches"
        )->fetchColumn();
    }
}
