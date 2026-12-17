<?php
declare(strict_types=1);

namespace EsmaPhotos\Depots;

use EsmaPhotos\Texte;
use InvalidArgumentException;
use PDO;

final class EvenementDepot
{
    private const CHAMPS_MODIFIABLES = ['etablissement_id', 'titre', 'date_evenement', 'heure', 'description'];

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function creer(int $etablissementId, string $titre, string $date, ?string $description, ?string $heure = null): int
    {
        $this->pdo->prepare(
            'INSERT INTO evenements (etablissement_id, titre, slug, date_evenement, description, heure) VALUES (?, ?, ?, ?, ?, ?)'
        )->execute([$etablissementId, $titre, $this->slugLibre($titre), $date, $description, $heure]);
        return (int) $this->pdo->lastInsertId();
    }

    public function trouver(int $id): ?array
    {
        return $this->lister('WHERE e.id = ?', [$id])[0] ?? null;
    }

    /** Les événements que les étudiants peuvent voir : publiés, avec au moins une photo prête. */
    public function publies(): array
    {
        return array_values(array_filter($this->lister("WHERE e.statut = 'publie'"), static fn (array $ev): bool => $ev['nb_traitees'] > 0));
    }

    /** Les derniers événements mis en ligne, le plus récent d'abord. */
    public function nouveautes(int $maximum): array
    {
        $evenements = $this->publies();
        usort($evenements, static fn (array $a, array $b): int => [$b['publie_ts'], $b['id']] <=> [$a['publie_ts'], $a['id']]);
        return array_slice($evenements, 0, $maximum);
    }

    /**
     * Le fil des nouveautés, le plus récent d'abord : chaque événement mis en ligne, et chaque journée où des photos
     * ont été ajoutées à un événement déjà en ligne (dix minutes après sa publication au plus tôt, pour ne pas compter
     * la fin de son premier envoi). Seuls les événements publics avec des photos prêtes comptent.
     * Chaque entrée : type ('evenement' ou 'photos'), ts (secondes), evenement_id, titre, slug, nb, uuid et couleur d'une photo.
     */
    public function flux(int $maximum): array
    {
        $publies = array_column($this->publies(), null, 'id');
        if ($publies === []) {
            return [];
        }
        $apercus = $this->apercus(array_keys($publies));
        $entrees = [];
        foreach ($publies as $id => $ev) {
            $photo = $apercus[$id][0] ?? null;
            $entrees[] = ['type' => 'evenement', 'ts' => (int) $ev['publie_ts'], 'evenement_id' => $id, 'titre' => $ev['titre'], 'slug' => $ev['slug'],
                'nb' => (int) $ev['nb_traitees'], 'uuid' => $photo['uuid'] ?? null, 'couleur' => $photo['couleur_attente'] ?? null];
        }
        $ajouts = $this->pdo->query(
            "SELECT p.evenement_id, COUNT(*) AS nb, UNIX_TIMESTAMP(MAX(p.cree_le)) AS ts,
                    SUBSTRING_INDEX(GROUP_CONCAT(p.uuid ORDER BY p.cree_le DESC, p.id DESC), ',', 1) AS uuid,
                    SUBSTRING_INDEX(GROUP_CONCAT(COALESCE(p.couleur_attente, '') ORDER BY p.cree_le DESC, p.id DESC), ',', 1) AS couleur
             FROM photos p JOIN evenements e ON e.id = p.evenement_id
             WHERE e.statut = 'publie' AND p.statut = 'traitee' AND p.cree_le > e.publie_le + INTERVAL 10 MINUTE
             GROUP BY p.evenement_id, DATE(p.cree_le)"
        );
        foreach ($ajouts as $ajout) {
            $ev = $publies[$ajout['evenement_id']] ?? null;
            if ($ev === null) {
                continue;
            }
            $entrees[] = ['type' => 'photos', 'ts' => (int) $ajout['ts'], 'evenement_id' => (int) $ajout['evenement_id'], 'titre' => $ev['titre'],
                'slug' => $ev['slug'], 'nb' => (int) $ajout['nb'], 'uuid' => $ajout['uuid'], 'couleur' => $ajout['couleur'] ?: null];
        }
        usort($entrees, static fn (array $a, array $b): int => [$b['ts'], $b['evenement_id']] <=> [$a['ts'], $a['evenement_id']]);
        return array_slice($entrees, 0, $maximum);
    }

    /** Moment (en secondes) de la dernière mise en ligne, 0 s'il n'y en a pas. */
    public function dernierePublication(): int
    {
        return (int) $this->pdo->query(
            "SELECT UNIX_TIMESTAMP(MAX(publie_le)) FROM evenements e
             WHERE statut = 'publie' AND EXISTS (SELECT 1 FROM photos p WHERE p.evenement_id = e.id AND p.statut = 'traitee')"
        )->fetchColumn();
    }

    public function trouverPublie(string $slug): ?array
    {
        return $this->lister("WHERE e.statut = 'publie' AND e.slug = ?", [$slug])[0] ?? null;
    }

    /** Tous les événements pour l'admin, le plus récent d'abord, avec leurs compteurs. */
    public function lister(string $condition = '', array $parametres = []): array
    {
        $requete = $this->pdo->prepare(
            "SELECT e.*, et.nom AS etablissement, et.slug AS etablissement_slug, UNIX_TIMESTAMP(e.publie_le) AS publie_ts,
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

    /**
     * Les trois photos montrées sur chaque dossier, couverture d'abord.
     * @param list<int> $ids
     * @return array<int, list<array{uuid:string}>>
     */
    public function apercus(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $marques = implode(',', array_fill(0, count($ids), '?'));
        $requete = $this->pdo->prepare(
            "SELECT evenement_id, uuid, couleur_attente FROM (
                SELECT p.evenement_id, p.uuid, p.couleur_attente,
                       ROW_NUMBER() OVER (PARTITION BY p.evenement_id ORDER BY (p.id <=> e.couverture_photo_id) DESC, p.numero) AS rang
                FROM photos p JOIN evenements e ON e.id = p.evenement_id
                WHERE p.statut = 'traitee' AND p.evenement_id IN ($marques)
             ) t WHERE rang <= 3 ORDER BY evenement_id, rang"
        );
        $requete->execute($ids);
        $groupes = [];
        foreach ($requete as $photo) {
            $groupes[$photo['evenement_id']][] = $photo;
        }
        return $groupes;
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
        // Repasser par le brouillon ne refait pas une nouveauté : la première date de publication reste.
        $this->pdo->prepare("UPDATE evenements SET statut = ?, publie_le = IF(? = 'publie', COALESCE(publie_le, NOW()), publie_le) WHERE id = ?")
            ->execute([$statut, $statut, $id]);
        if ($statut === 'publie') {
            (new PushDepot($this->pdo))->annoncerEvenement($id);
        }
    }

    public function definirCouverture(int $id, int $photoId): void
    {
        $this->pdo->prepare(
            'UPDATE evenements SET couverture_photo_id = (SELECT id FROM photos WHERE id = ? AND evenement_id = ?) WHERE id = ?'
        )->execute([$photoId, $id, $id]);
    }

    /** Photos, tâches, envois, demandes de retrait et visages partent avec l'événement (clés étrangères en cascade). */
    public function supprimer(int $id): void
    {
        $this->pdo->prepare('DELETE FROM evenements WHERE id = ?')->execute([$id]);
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
