<?php
declare(strict_types=1);

namespace EsmaPhotos\Depots;

use PDO;

/** Tables de la recherche par visage (base/migrations/2026-12-15-recherche-visage.sql). */
final class VisageDepot
{
    public const LIMITE_NAVIGATEUR = 5;
    public const LIMITE_IP = 60;

    public function __construct(private readonly PDO $pdo)
    {
    }

    /** Interrupteur des Réglages. Sans la migration, la recherche reste simplement fermée. */
    public function active(): bool
    {
        return $this->reglage('recherche_visage') === '1';
    }

    public function activer(bool $oui): void
    {
        $this->ecrireReglage('recherche_visage', $oui ? '1' : '0');
    }

    /**
     * Minutes à attendre avant une nouvelle recherche (0 si c'est possible tout de suite).
     * 5 par heure et par navigateur ; 60 par heure et par adresse IP, pour qu'une promo entière derrière le Wi-Fi de l'école passe.
     */
    public function attente(string $navigateur, string $ip): int
    {
        $attente = 0;
        foreach (['navigateur' => [$this->hacher($navigateur), self::LIMITE_NAVIGATEUR], 'ip' => [$this->hacher($ip), self::LIMITE_IP]] as $colonne => [$valeur, $limite]) {
            $requete = $this->pdo->prepare(
                "SELECT TIMESTAMPDIFF(SECOND, NOW(), cree_le + INTERVAL 1 HOUR) FROM recherches_visage
                 WHERE $colonne = ? AND cree_le > NOW() - INTERVAL 1 HOUR ORDER BY cree_le DESC LIMIT 1 OFFSET " . ($limite - 1)
            );
            $requete->execute([$valeur]);
            $secondes = $requete->fetchColumn();
            if ($secondes !== false) {
                $attente = max($attente, (int) ceil(max(1, (int) $secondes) / 60));
            }
        }
        return $attente;
    }

    /** On ne garde que des empreintes du navigateur et de l'IP, et seulement une journée. */
    public function noterRecherche(string $navigateur, string $ip): void
    {
        $this->pdo->prepare('INSERT INTO recherches_visage (navigateur, ip) VALUES (?, ?)')->execute([$this->hacher($navigateur), $this->hacher($ip)]);
        $this->pdo->exec('DELETE FROM recherches_visage WHERE cree_le < NOW() - INTERVAL 1 DAY');
    }

    /**
     * Les photos trouvées que tout le monde peut voir (photo traitée, événement publié), dans l'ordre des scores.
     * @param list<array{photo_id:int, score:float}> $trouvees
     */
    public function photosVisibles(array $trouvees, ?int $evenementId = null): array
    {
        if ($trouvees === []) {
            return [];
        }
        $scores = array_column($trouvees, 'score', 'photo_id');
        $marques = implode(',', array_fill(0, count($scores), '?'));
        $requete = $this->pdo->prepare(
            "SELECT p.id, p.uuid, p.evenement_id, p.largeur, p.hauteur, p.couleur_attente, p.poids,
                    e.titre, e.slug, e.date_evenement, et.nom AS etablissement
             FROM photos p JOIN evenements e ON e.id = p.evenement_id JOIN etablissements et ON et.id = e.etablissement_id
             WHERE p.id IN ($marques) AND p.statut = 'traitee' AND e.statut = 'publie'" . ($evenementId !== null ? ' AND e.id = ?' : '')
        );
        $requete->execute([...array_keys($scores), ...($evenementId !== null ? [$evenementId] : [])]);
        $photos = $requete->fetchAll();
        foreach ($photos as &$photo) {
            $photo['score'] = $scores[$photo['id']];
        }
        usort($photos, static fn (array $a, array $b): int => $b['score'] <=> $a['score']);
        return $photos;
    }

    /**
     * « Ne plus apparaître » : efface les visages trouvés et garde l'empreinte de blocage, avec l'accord de la personne.
     * @param list<int> $visages
     * @param array<string,string> $empreintes modèle => octets
     * @return int nombre de photos dont un visage a été effacé
     */
    public function retirer(array $visages, array $empreintes): int
    {
        $this->pdo->beginTransaction();
        try {
            $photos = 0;
            if ($visages !== []) {
                $marques = implode(',', array_fill(0, count($visages), '?'));
                $compte = $this->pdo->prepare("SELECT COUNT(DISTINCT photo_id) FROM visages WHERE id IN ($marques)");
                $compte->execute($visages);
                $photos = (int) $compte->fetchColumn();
                $this->pdo->prepare("DELETE FROM visages WHERE id IN ($marques)")->execute($visages);
            }
            $ajout = $this->pdo->prepare('INSERT INTO visages_bloques (modele, empreinte) VALUES (?, ?)');
            foreach ($empreintes as $modele => $octets) {
                $ajout->execute([$modele, $octets]);
            }
            $this->pdo->commit();
            return $photos;
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    /**
     * Les visages repérés sur une photo (place en fraction de l'image), le plus grand d'abord.
     * @return list<array{id:int, x:float, y:float, l:float, h:float}>
     */
    public function surLaPhoto(int $photoId): array
    {
        try {
            $requete = $this->pdo->prepare('SELECT id, x, y, l, h FROM visages WHERE photo_id = ? ORDER BY l * h DESC, id');
            $requete->execute([$photoId]);
        } catch (\PDOException) {
            return []; // migration pas encore passée
        }
        return array_map(static fn (array $v): array => [
            'id' => (int) $v['id'], 'x' => round((float) $v['x'], 4), 'y' => round((float) $v['y'], 4),
            'l' => round((float) $v['l'], 4), 'h' => round((float) $v['h'], 4),
        ], $requete->fetchAll());
    }

    /** Pour la carte des Réglages. « installee » est faux tant que la migration n'a pas été passée. */
    public function etat(): array
    {
        try {
            return ['installee' => true] + $this->compteurs();
        } catch (\PDOException) {
            return ['installee' => false, 'active' => false];
        }
    }

    private function compteurs(): array
    {
        $file = $this->pdo->query(
            "SELECT COUNT(IF(a.statut = 'faite', 1, NULL)) AS analysees, COUNT(IF(a.statut IN ('a_faire','en_cours'), 1, NULL)) AS en_attente,
                    COUNT(IF(a.statut = 'echouee', 1, NULL)) AS echouees
             FROM analyses_visages a"
        )->fetch();
        $nonPlanifiees = (int) $this->pdo->query(
            "SELECT COUNT(*) FROM photos p LEFT JOIN analyses_visages a ON a.photo_id = p.id WHERE p.statut = 'traitee' AND a.photo_id IS NULL"
        )->fetchColumn();
        return [
            'active' => $this->active(),
            'analysees' => (int) $file['analysees'],
            'en_attente' => (int) $file['en_attente'] + $nonPlanifiees,
            'echouees' => (int) $file['echouees'],
            'visages' => (int) $this->pdo->query('SELECT COUNT(*) FROM visages')->fetchColumn(),
            // Chaque demande garde une empreinte par modèle : le modèle le plus représenté donne le nombre de demandes.
            'retraits' => (int) $this->pdo->query('SELECT COUNT(*) AS n FROM visages_bloques GROUP BY modele ORDER BY n DESC LIMIT 1')->fetchColumn(),
        ];
    }

    private function reglage(string $cle): ?string
    {
        try {
            $requete = $this->pdo->prepare('SELECT valeur FROM reglages WHERE cle = ?');
            $requete->execute([$cle]);
            $valeur = $requete->fetchColumn();
            return $valeur === false ? null : (string) $valeur;
        } catch (\PDOException) {
            return null;
        }
    }

    private function ecrireReglage(string $cle, string $valeur): void
    {
        $this->pdo->prepare('INSERT INTO reglages (cle, valeur) VALUES (?, ?) ON DUPLICATE KEY UPDATE valeur = VALUES(valeur)')->execute([$cle, $valeur]);
    }

    /** Le sel est tiré au hasard une fois : une empreinte d'IP ne peut pas être retrouvée en essayant toutes les adresses. */
    private function hacher(string $valeur): string
    {
        $sel = $this->reglage('sel_recherche');
        if ($sel === null) {
            $this->pdo->prepare('INSERT IGNORE INTO reglages (cle, valeur) VALUES (?, ?)')->execute(['sel_recherche', bin2hex(random_bytes(16))]);
            $sel = (string) $this->reglage('sel_recherche');
        }
        return hash_hmac('sha256', $valeur, $sel);
    }
}
