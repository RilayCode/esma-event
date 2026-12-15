<?php
declare(strict_types=1);

namespace EsmaPhotos;

use PDO;

final class Auth
{
    private const ECHECS_MAX = 5;
    private const FENETRE_MINUTES = 15;
    // Empreinte factice : le temps de réponse reste le même quand l'email n'existe pas.
    private const EMPREINTE_FACTICE = '$2y$12$7qg0rD3QX8hO8r5o3vM2muVb1Hc0w7dS3m0W1u5oG2bQe8xqjE1xK';

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function connecter(string $email, string $motDePasse): bool
    {
        $requete = $this->pdo->prepare(
            'SELECT id, mot_de_passe, echecs_connexion,
                    premier_echec_le > NOW() - INTERVAL ' . self::FENETRE_MINUTES . ' MINUTE AS fenetre_ouverte
             FROM admins WHERE email = ?'
        );
        $requete->execute([mb_strtolower(trim($email))]);
        $admin = $requete->fetch();
        $correct = password_verify($motDePasse, $admin['mot_de_passe'] ?? self::EMPREINTE_FACTICE);
        if ($admin === false) {
            return false;
        }
        $echecs = $admin['fenetre_ouverte'] ? $admin['echecs_connexion'] : 0;
        if ($echecs >= self::ECHECS_MAX) {
            return false;
        }
        if (!$correct) {
            $this->pdo->prepare(
                'UPDATE admins SET echecs_connexion = ?, premier_echec_le = IF(? = 1, NOW(), premier_echec_le) WHERE id = ?'
            )->execute([$echecs + 1, $echecs + 1, $admin['id']]);
            return false;
        }
        $this->pdo->prepare('UPDATE admins SET echecs_connexion = 0, premier_echec_le = NULL WHERE id = ?')->execute([$admin['id']]);
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        unset($_SESSION['csrf']);
        $_SESSION['admin_id'] = $admin['id'];
        return true;
    }

    public function estConnecte(): bool
    {
        return $this->admin() !== null;
    }

    /** @return array{id:int, nom:string, email:string}|null */
    public function admin(): ?array
    {
        if (!isset($_SESSION['admin_id'])) {
            return null;
        }
        $requete = $this->pdo->prepare('SELECT id, nom, email FROM admins WHERE id = ?');
        $requete->execute([$_SESSION['admin_id']]);
        return $requete->fetch() ?: null;
    }

    public function deconnecter(): void
    {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
    }
}
