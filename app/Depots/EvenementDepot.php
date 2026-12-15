<?php
declare(strict_types=1);

namespace EsmaPhotos\Depots;

use EsmaPhotos\Texte;
use InvalidArgumentException;
use PDO;

final class EvenementDepot
{
    private const CHAMPS_MODIFIABLES = ['etablissement_id', 'titre', 'date_evenement', 'description'];

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function creer(int $etablissementId, string $titre, string $date, ?string $description): int
    {
        $this->pdo->prepare(
            'INSERT INTO evenements (etablissement_id, titre, slug, date_evenement, description) VALUES (?, ?, ?, ?, ?)'
        )->execute([$etablissementId, $titre, $this->slugLibre($titre), $date, $description]);
        return (int) $this->pdo->lastInsertId();
    }

    public function trouver(int $id): ?array
    {
        return $this->lister('WHERE e.id = ?', [$id])[0] ?? null;
    }

    /** Tous les événements pour l'admin, le plus récent d'abord, avec leurs compteurs. */
    public function lister(string $condition = '', array $parametres = []): array
    {
        $requete = $this->pdo->prepare(
            "SELECT e.*, et.nom AS etablissement,
                    COUNT(p.id) AS nb_photos,
                    COUNT(IF(p.statut = 'en_attente', 1, NULL)) AS nb_en_attente,
                    COUNT(IF(p.statut = 'traitee', 1, NULL)) AS nb_traitees,
                    COUNT(IF(p.statut = 'erreur', 1, NULL)) AS nb_erreurs
             FROM evenements e
             JOIN etablissements et ON et.id = e.etablissement_id
             LEFT JOIN photos p ON p.evenement_id = e.id
             $condition
             GROUP BY e.id
             ORDER BY e.date_evenement DESC, e.id DESC"
        );
        $requete->execute($parametres);
        return $requete->fetchAll();
    }

    public function modifier(int $id, array $champs): void
    {
        $inconnus = array_diff(array_keys($champs), self::CHAMPS_MODIFIABLES);
        if ($inconnus !== [] || $champs === []) {
            throw new InvalidArgumentException('Champs non modifiables : ' . implode(', ', $inconnus));
        }
        $affectations = implode(', ', array_map(static fn (string $c): string => "$c = ?", array_keys($champs)));
        $this->pdo->prepare("UPDATE evenements SET $affectations WHERE id = ?")->execute([...array_values($champs), $id]);
    }

    public function changerStatut(int $id, string $statut): void
    {
        $this->pdo->prepare('UPDATE evenements SET statut = ? WHERE id = ?')->execute([$statut, $id]);
    }

    public function definirCouverture(int $id, int $photoId): void
    {
        $this->pdo->prepare(
            'UPDATE evenements SET couverture_photo_id = (SELECT id FROM photos WHERE id = ? AND evenement_id = ?) WHERE id = ?'
        )->execute([$photoId, $id, $id]);
    }

    private function slugLibre(string $titre): string
    {
        $base = Texte::slug($titre);
        $existe = $this->pdo->prepare('SELECT 1 FROM evenements WHERE slug = ?');
        for ($n = 1; ; $n++) {
            $slug = $n === 1 ? $base : "$base-$n";
            $existe->execute([$slug]);
            if ($existe->fetchColumn() === false) {
                return $slug;
            }
        }
    }
}
