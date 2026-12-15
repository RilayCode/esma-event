<?php
declare(strict_types=1);

namespace EsmaPhotos\Envoi;

use EsmaPhotos\Depots\PhotoDepot;
use EsmaPhotos\Depots\TacheDepot;
use EsmaPhotos\Stockage\Stockage;
use EsmaPhotos\Uuid;
use finfo;
use PDO;
use PDOException;
use RuntimeException;

/** Reçoit les photos en morceaux de 5 Mo et sait reprendre après une coupure. */
final class ServiceEnvoi
{
    public const TAILLE_MORCEAU = 5 * 1024 * 1024;
    public const TAILLE_MAX = 40 * 1024 * 1024;
    private const TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png'];

    public function __construct(
        private readonly PDO $pdo,
        private readonly PhotoDepot $photos,
        private readonly TacheDepot $taches,
        private readonly Stockage $stockage,
        private readonly string $dossierTemp,
    ) {
    }

    /**
     * @param list<array{nom:string, taille:int, sha1:string}> $fichiers
     * @return list<array{sha1:string, etat:string, morceaux_recus:list<int>, raison?:string}>
     */
    public function preparer(int $evenementId, array $fichiers): array
    {
        return array_map(function (mixed $fichier) use ($evenementId): array {
            $nom = is_string($fichier['nom'] ?? null) ? mb_substr(basename(str_replace('\\', '/', $fichier['nom'])), 0, 255) : '';
            $taille = is_int($fichier['taille'] ?? null) ? $fichier['taille'] : 0;
            $sha1 = is_string($fichier['sha1'] ?? null) ? $fichier['sha1'] : '';
            $etat = static fn (string $etat, array $plus = []): array => ['sha1' => $sha1, 'etat' => $etat, 'morceaux_recus' => []] + $plus;

            if (!self::sha1Valide($sha1) || $nom === '') {
                return $etat('refuse', ['raison' => 'Fichier illisible.']);
            }
            if ($taille <= 0) {
                return $etat('refuse', ['raison' => 'Fichier vide.']);
            }
            if ($taille > self::TAILLE_MAX) {
                return $etat('refuse', ['raison' => 'Plus de 40 Mo.']);
            }
            if ($this->photos->existeParSha1($evenementId, $sha1)) {
                return $etat('deja_la');
            }
            $total = (int) ceil($taille / self::TAILLE_MORCEAU);
            $this->pdo->prepare(
                'INSERT INTO envois (evenement_id, sha1, nom, taille, morceaux_total) VALUES (?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE nom = VALUES(nom), taille = VALUES(taille), morceaux_total = VALUES(morceaux_total)'
            )->execute([$evenementId, $sha1, $nom, $taille, $total]);
            return ['morceaux_recus' => $this->morceauxRecus($evenementId, $sha1)] + $etat('a_envoyer');
        }, array_values($fichiers));
    }

    /** @return array{complet:bool, photo_id?:int, erreur?:string} */
    public function recevoirMorceau(int $evenementId, string $sha1, int $index, int $total, string $cheminTemporaire): array
    {
        $envoi = self::sha1Valide($sha1) ? $this->envoi($evenementId, $sha1) : null;
        if ($envoi === null) {
            // Le fichier vient d'être terminé par un autre onglet : rien à refaire.
            if (self::sha1Valide($sha1) && $this->photos->existeParSha1($evenementId, $sha1)) {
                return ['complet' => true];
            }
            return ['complet' => false, 'erreur' => 'Envoi inconnu : relance le dossier.'];
        }
        if ($total !== $envoi['morceaux_total'] || $index < 0 || $index >= $total) {
            return ['complet' => false, 'erreur' => 'Morceau inattendu : relance le dossier.'];
        }
        $attendu = $index === $total - 1 ? $envoi['taille'] - self::TAILLE_MORCEAU * ($total - 1) : self::TAILLE_MORCEAU;
        if (filesize($cheminTemporaire) !== $attendu) {
            return ['complet' => false, 'erreur' => 'Morceau incomplet.'];
        }

        $dossier = $this->dossier($evenementId, $sha1);
        if (!is_dir($dossier) && !@mkdir($dossier, 0775, true) && !is_dir($dossier)) {
            throw new RuntimeException('Dossier temporaire impossible à créer.');
        }
        // Copie sous un nom provisoire puis renommage : un morceau visible est toujours entier.
        $provisoire = "$dossier/$index." . bin2hex(random_bytes(4)) . '.tmp';
        if (!copy($cheminTemporaire, $provisoire) || !rename($provisoire, "$dossier/$index")) {
            throw new RuntimeException('Morceau impossible à enregistrer.');
        }
        if (count($this->morceauxRecus($evenementId, $sha1)) < $total) {
            return ['complet' => false];
        }
        return $this->terminer($evenementId, $envoi, $dossier);
    }

    /** Efface les morceaux reçus pour un événement supprimé pendant un envoi. */
    public function abandonner(int $evenementId): void
    {
        foreach (glob("{$this->dossierTemp}/$evenementId-*", GLOB_ONLYDIR) ?: [] as $dossier) {
            array_map(static fn (string $fichier): bool => @unlink($fichier), glob("$dossier/*") ?: []);
            @rmdir($dossier);
        }
    }

    private function terminer(int $evenementId, array $envoi, string $dossier): array
    {
        $assemble = "$dossier/assemble." . bin2hex(random_bytes(4)) . '.tmp';
        try {
            $sortie = fopen($assemble, 'wb');
            for ($i = 0; $i < $envoi['morceaux_total']; $i++) {
                $morceau = fopen("$dossier/$i", 'rb');
                stream_copy_to_stream($morceau, $sortie);
                fclose($morceau);
            }
            fclose($sortie);

            if (sha1_file($assemble) !== $envoi['sha1']) {
                return ['complet' => false, 'erreur' => "Fichier abîmé pendant l'envoi : relance le dossier."];
            }
            $extension = self::TYPES[(new finfo(FILEINFO_MIME_TYPE))->file($assemble)] ?? null;
            if ($extension === null) {
                return ['complet' => false, 'erreur' => "Ce fichier n'est pas une vraie photo JPEG ou PNG."];
            }
            $uuid = Uuid::v4();
            $cle = "originaux/$evenementId/$uuid.$extension";
            $this->stockage->ecrireDepuisFichier($cle, $assemble);
            try {
                $this->pdo->beginTransaction();
                $photoId = $this->photos->creerEnAttente($evenementId, $uuid, $envoi['sha1'], $envoi['nom'], $envoi['taille'], $extension);
                $this->taches->ajouter($photoId);
                $this->pdo->commit();
            } catch (PDOException $e) {
                $this->pdo->rollBack();
                $this->stockage->supprimer($cle);
                if ($e->getCode() === '23000') {
                    return ['complet' => true];
                }
                throw $e;
            }
            return ['complet' => true, 'photo_id' => $photoId];
        } finally {
            $this->nettoyer($evenementId, $envoi['sha1'], $dossier);
        }
    }

    private function envoi(int $evenementId, string $sha1): ?array
    {
        $requete = $this->pdo->prepare('SELECT * FROM envois WHERE evenement_id = ? AND sha1 = ?');
        $requete->execute([$evenementId, $sha1]);
        return $requete->fetch() ?: null;
    }

    /** @return list<int> */
    private function morceauxRecus(int $evenementId, string $sha1): array
    {
        $dossier = $this->dossier($evenementId, $sha1);
        $recus = is_dir($dossier) ? array_map('intval', array_filter(scandir($dossier), 'ctype_digit')) : [];
        sort($recus);
        return $recus;
    }

    private function nettoyer(int $evenementId, string $sha1, string $dossier): void
    {
        foreach (glob("$dossier/*") ?: [] as $fichier) {
            @unlink($fichier);
        }
        @rmdir($dossier);
        $this->pdo->prepare('DELETE FROM envois WHERE evenement_id = ? AND sha1 = ?')->execute([$evenementId, $sha1]);
    }

    private function dossier(int $evenementId, string $sha1): string
    {
        return "{$this->dossierTemp}/$evenementId-$sha1";
    }

    private static function sha1Valide(string $sha1): bool
    {
        return preg_match('/^[0-9a-f]{40}$/D', $sha1) === 1;
    }
}
