<?php
declare(strict_types=1);

namespace EsmaPhotos\Depots;

use PDO;

final class PhotoDepot
{
    public const STATUTS = ['en_attente', 'traitee', 'erreur', 'masquee'];

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function creerEnAttente(int $evenementId, string $uuid, string $sha1, string $nomOrigine, int $poids, string $extension): int
    {
        // LAST_INSERT_ID(expr) donne un numéro unique même si plusieurs photos arrivent en même temps.
        $this->pdo->prepare('UPDATE evenements SET dernier_numero = LAST_INSERT_ID(dernier_numero + 1) WHERE id = ?')
            ->execute([$evenementId]);
        $numero = (int) $this->pdo->query('SELECT LAST_INSERT_ID()')->fetchColumn();
        $this->pdo->prepare(
            'INSERT INTO photos (evenement_id, uuid, numero, sha1, nom_origine, poids, extension) VALUES (?, ?, ?, ?, ?, ?, ?)'
        )->execute([$evenementId, $uuid, $numero, $sha1, $nomOrigine, $poids, $extension]);
        return (int) $this->pdo->lastInsertId();
    }

    public function trouver(int $id): ?array
    {
        $requete = $this->pdo->prepare('SELECT * FROM photos WHERE id = ?');
        $requete->execute([$id]);
        return $requete->fetch() ?: null;
    }

    /** Une photo que tout le monde peut voir, avec l'événement dont elle vient. */
    public function trouverPublique(string $uuid): ?array
    {
        $requete = $this->pdo->prepare(
            "SELECT p.*, e.titre, e.slug FROM photos p JOIN evenements e ON e.id = p.evenement_id
             WHERE p.uuid = ? AND p.statut = 'traitee' AND e.statut = 'publie'"
        );
        $requete->execute([$uuid]);
        return $requete->fetch() ?: null;
    }

    /**
     * « Dans le même style » : d'abord le même événement, puis le même établissement, puis le reste du site.
     * Dans chaque groupe, un ordre au hasard mais stable pour une photo donnée (la page suivante continue la même liste).
     * @param list<int> $exclues
     */
    public function auHasard(array $depart, array $exclues, int $debut, int $nombre): array
    {
        $exclues = array_map('intval', [$depart['id'], ...$exclues]);
        $marques = implode(',', array_fill(0, count($exclues), '?'));
        $requete = $this->pdo->prepare(
            "SELECT p.id, p.uuid, p.evenement_id, p.largeur, p.hauteur, p.couleur_attente, p.poids, e.titre, e.slug
             FROM photos p JOIN evenements e ON e.id = p.evenement_id
             WHERE p.statut = 'traitee' AND e.statut = 'publie' AND p.id NOT IN ($marques)
             ORDER BY p.evenement_id = ? DESC, e.etablissement_id = ? DESC, CRC32(CONCAT(p.uuid, ?)), p.id
             LIMIT " . max(0, $nombre) . ' OFFSET ' . max(0, $debut)
        );
        $requete->execute([...$exclues, $depart['evenement_id'], $depart['etablissement_id'], $depart['uuid']]);
        return $requete->fetchAll();
    }

    /**
     * Le fil de l'accueil, façon Pinterest. Un événement : ses photos dans l'ordre de la prise de vue.
     * Tout : les événements alternent (une photo de chacun, du plus récent au plus ancien, puis on recommence),
     * et dans chaque événement l'ordre change chaque jour (« graine ») mais reste le même d'une page à l'autre.
     */
    public function fil(?int $evenementId, string $graine, int $debut, int $nombre): array
    {
        $champs = 'p.id, p.uuid, p.evenement_id, p.largeur, p.hauteur, p.couleur_attente, p.poids, e.titre, e.slug';
        $limite = ' LIMIT ' . max(0, $nombre) . ' OFFSET ' . max(0, $debut);
        if ($evenementId !== null) {
            $requete = $this->pdo->prepare(
                "SELECT $champs FROM photos p JOIN evenements e ON e.id = p.evenement_id
                 WHERE p.evenement_id = ? AND p.statut = 'traitee' AND e.statut = 'publie'
                 ORDER BY p.date_prise IS NULL, p.date_prise, p.nom_origine, p.id" . $limite
            );
            $requete->execute([$evenementId]);
            return $requete->fetchAll();
        }
        $requete = $this->pdo->prepare(
            "SELECT $champs FROM (
                SELECT p.*, ROW_NUMBER() OVER (PARTITION BY p.evenement_id ORDER BY CRC32(CONCAT(p.uuid, ?)), p.id) AS tour
                FROM photos p WHERE p.statut = 'traitee'
             ) p JOIN evenements e ON e.id = p.evenement_id
             WHERE e.statut = 'publie'
             ORDER BY p.tour, e.date_evenement DESC, e.id DESC" . $limite
        );
        $requete->execute([$graine]);
        return $requete->fetchAll();
    }

    /** La photo d'où part « Explorer davantage », avec son établissement. */
    public function pourExplorer(string $uuid): ?array
    {
        $requete = $this->pdo->prepare(
            "SELECT p.id, p.uuid, p.evenement_id, e.etablissement_id FROM photos p JOIN evenements e ON e.id = p.evenement_id
             WHERE p.uuid = ? AND p.statut = 'traitee' AND e.statut = 'publie'"
        );
        $requete->execute([$uuid]);
        return $requete->fetch() ?: null;
    }

    /** Les photos visibles d'un événement, dans l'ordre où elles ont été prises. */
    public function publiques(int $evenementId): array
    {
        $requete = $this->pdo->prepare(
            "SELECT id, uuid, evenement_id, numero, extension, poids, largeur, hauteur, couleur_attente FROM photos
             WHERE evenement_id = ? AND statut = 'traitee' ORDER BY date_prise IS NULL, date_prise, nom_origine, id"
        );
        $requete->execute([$evenementId]);
        return $requete->fetchAll();
    }

    /**
     * Des photos publiques choisies par leur uuid, dans plusieurs événements (le dossier « Résultats de recherche »),
     * dans l'ordre demandé. Les photos masquées ou d'un événement hors ligne sont ignorées.
     * @param list<string> $uuids
     */
    public function publiquesParUuid(array $uuids): array
    {
        if ($uuids === []) {
            return [];
        }
        $marques = implode(',', array_fill(0, count($uuids), '?'));
        $requete = $this->pdo->prepare(
            "SELECT p.id, p.uuid, p.evenement_id, p.numero, p.extension, p.poids, e.slug FROM photos p JOIN evenements e ON e.id = p.evenement_id
             WHERE p.uuid IN ($marques) AND p.statut = 'traitee' AND e.statut = 'publie'"
        );
        $requete->execute(array_values($uuids));
        $parUuid = array_column($requete->fetchAll(), null, 'uuid');
        return array_values(array_filter(array_map(static fn (string $u): ?array => $parUuid[$u] ?? null, $uuids)));
    }

    public function existeParSha1(int $evenementId, string $sha1): bool
    {
        $requete = $this->pdo->prepare('SELECT 1 FROM photos WHERE evenement_id = ? AND sha1 = ?');
        $requete->execute([$evenementId, $sha1]);
        return $requete->fetchColumn() !== false;
    }

    /** @return array{en_attente:int,traitee:int,erreur:int,masquee:int} */
    public function compterParStatut(int $evenementId): array
    {
        $requete = $this->pdo->prepare('SELECT statut, COUNT(*) FROM photos WHERE evenement_id = ? GROUP BY statut');
        $requete->execute([$evenementId]);
        return array_replace(array_fill_keys(self::STATUTS, 0), $requete->fetchAll(PDO::FETCH_KEY_PAIR));
    }

    public function listerPourAdmin(int $evenementId, int $page, int $parPage = 60): array
    {
        $requete = $this->pdo->prepare('SELECT * FROM photos WHERE evenement_id = ? ORDER BY numero LIMIT ? OFFSET ?');
        $requete->execute([$evenementId, $parPage, max(0, $page - 1) * $parPage]);
        return $requete->fetchAll();
    }

    /** Toutes les photos d'un événement avec l'avancement de leur traitement. */
    public function suivre(int $evenementId): array
    {
        $requete = $this->pdo->prepare(
            'SELECT p.*, t.statut AS etape, t.progression FROM photos p LEFT JOIN taches t ON t.photo_id = p.id
             WHERE p.evenement_id = ? ORDER BY p.numero'
        );
        $requete->execute([$evenementId]);
        return $requete->fetchAll();
    }

    public function changerStatut(int $id, string $statut, ?string $message = null): void
    {
        $this->pdo->prepare('UPDATE photos SET statut = ?, message_erreur = ? WHERE id = ?')->execute([$statut, $message, $id]);
    }

    public function supprimer(int $id): void
    {
        $this->pdo->prepare('UPDATE evenements SET couverture_photo_id = NULL WHERE couverture_photo_id = ?')->execute([$id]);
        $this->pdo->prepare('DELETE FROM photos WHERE id = ?')->execute([$id]);
    }
}
