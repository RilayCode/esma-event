<?php
declare(strict_types=1);

namespace EsmaPhotos\Depots;

use PDO;

final class AdminDepot
{
    public const LONGUEUR_MOT_DE_PASSE = 10;

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function lister(): array
    {
        return $this->pdo->query('SELECT id, nom, email FROM admins ORDER BY id')->fetchAll();
    }

    /** Faux si l'email est déjà utilisé. */
    public function creer(string $nom, string $email, string $motDePasse): bool
    {
        $ajout = $this->pdo->prepare('INSERT IGNORE INTO admins (nom, email, mot_de_passe) VALUES (?, ?, ?)');
        $ajout->execute([$nom, mb_strtolower($email), password_hash($motDePasse, PASSWORD_DEFAULT)]);
        return $ajout->rowCount() === 1;
    }

    public function retirer(int $id): void
    {
        $this->pdo->prepare('DELETE FROM admins WHERE id = ?')->execute([$id]);
    }

    public function verifierMotDePasse(int $id, string $motDePasse): bool
    {
        $requete = $this->pdo->prepare('SELECT mot_de_passe FROM admins WHERE id = ?');
        $requete->execute([$id]);
        return password_verify($motDePasse, (string) $requete->fetchColumn());
    }

    public function changerMotDePasse(int $id, string $motDePasse): void
    {
        $this->pdo->prepare('UPDATE admins SET mot_de_passe = ?, echecs_connexion = 0, premier_echec_le = NULL WHERE id = ?')
            ->execute([password_hash($motDePasse, PASSWORD_DEFAULT), $id]);
    }
}
