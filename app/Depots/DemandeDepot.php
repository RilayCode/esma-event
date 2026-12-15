<?php
declare(strict_types=1);

namespace EsmaPhotos\Depots;

use PDO;

final class DemandeDepot
{
    public const STATUTS = ['a_traiter', 'acceptee', 'refusee'];

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function creer(int $photoId, ?string $motif, ?string $contact): void
    {
        $this->pdo->prepare('INSERT INTO demandes_retrait (photo_id, motif, contact) VALUES (?, ?, ?)')
            ->execute([$photoId, $motif, $contact]);
    }

    public function enAttentePourPhoto(int $photoId): int
    {
        $requete = $this->pdo->prepare("SELECT COUNT(*) FROM demandes_retrait WHERE photo_id = ? AND statut = 'a_traiter'");
        $requete->execute([$photoId]);
        return (int) $requete->fetchColumn();
    }

    public function trouver(int $id): ?array
    {
        $requete = $this->pdo->prepare('SELECT * FROM demandes_retrait WHERE id = ?');
        $requete->execute([$id]);
        return $requete->fetch() ?: null;
    }

    public function lister(string $statut): array
    {
        $requete = $this->pdo->prepare(
            'SELECT d.*, p.numero, p.statut AS statut_photo, e.titre, e.id AS evenement_id
             FROM demandes_retrait d JOIN photos p ON p.id = d.photo_id JOIN evenements e ON e.id = p.evenement_id
             WHERE d.statut = ? ORDER BY d.cree_le DESC, d.id DESC LIMIT 200'
        );
        $requete->execute([$statut]);
        return $requete->fetchAll();
    }

    /** @return array{a_traiter:int, acceptee:int, refusee:int} */
    public function compter(): array
    {
        $comptes = $this->pdo->query('SELECT statut, COUNT(*) FROM demandes_retrait GROUP BY statut')->fetchAll(PDO::FETCH_KEY_PAIR);
        return array_replace(array_fill_keys(self::STATUTS, 0), $comptes);
    }

    public function refuser(int $id): void
    {
        $this->pdo->prepare("UPDATE demandes_retrait SET statut = 'refusee', traitee_le = NOW() WHERE id = ?")->execute([$id]);
    }

    /** La photo étant masquée, toutes ses demandes en attente sont réglées d'un coup. */
    public function accepterPourPhoto(int $photoId): void
    {
        $this->pdo->prepare(
            "UPDATE demandes_retrait SET statut = 'acceptee', traitee_le = NOW() WHERE photo_id = ? AND statut = 'a_traiter'"
        )->execute([$photoId]);
    }
}
