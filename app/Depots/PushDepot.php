<?php
declare(strict_types=1);

namespace EsmaPhotos\Depots;

use PDO;
use PDOException;

/**
 * Notifications push (base/migrations/2026-12-17-notifications-push.sql). Sans la migration, rien ne casse :
 * les abonnements sont refusés poliment et aucune annonce n'est préparée.
 * L'envoi lui-même est fait par le travailleur Python (moteur/esma_moteur/push.py), qui garde la clé privée.
 */
final class PushDepot
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function abonner(string $adresse, string $p256dh, string $auth): void
    {
        $this->pdo->prepare(
            'INSERT INTO abonnements_push (empreinte, adresse, cle_p256dh, cle_auth) VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE cle_p256dh = VALUES(cle_p256dh), cle_auth = VALUES(cle_auth)'
        )->execute([hash('sha256', $adresse), $adresse, $p256dh, $auth]);
    }

    public function desabonner(string $adresse): void
    {
        $this->pdo->prepare('DELETE FROM abonnements_push WHERE empreinte = ?')->execute([hash('sha256', $adresse)]);
    }

    /** La première publication d'un événement l'annonce à tous les abonnés ; une republication ne refait rien. */
    public function annoncerEvenement(int $evenementId): void
    {
        try {
            $this->pdo->prepare(
                "INSERT IGNORE INTO envois_push (evenement_id, titre, texte, lien)
                 SELECT id, 'Nouvelles photos', LEFT(CONCAT('« ', titre, ' » : les photos sont en ligne.'), 240), CONCAT('/evenements/', slug)
                 FROM evenements WHERE id = ? AND statut = 'publie'"
            )->execute([$evenementId]);
        } catch (PDOException) {
            // Migration pas encore appliquée : pas de notifications, la publication continue.
        }
    }
}
