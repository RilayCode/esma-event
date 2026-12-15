<?php
declare(strict_types=1);

namespace EsmaPhotos\Galerie;

use EsmaPhotos\Depots\PhotoDepot;
use EsmaPhotos\Http\ErreurHttp;
use EsmaPhotos\Stockage\Stockage;
use EsmaPhotos\Stockage\StockageLocal;

/** Actions qui touchent à la fois la base et les fichiers d'une photo. */
final class GestionPhotos
{
    private const VERSIONS = ['m', 'e'];

    public function __construct(
        private readonly PhotoDepot $photos,
        private readonly Stockage $stockage,
        private readonly string $dossierMedias,
    ) {
    }

    /** Les versions légères quittent le dossier public : leur adresse directe ne répond plus. */
    public function masquer(array $photo): void
    {
        if ($photo['statut'] === 'masquee') {
            return;
        }
        if ($photo['statut'] !== 'traitee') {
            throw new ErreurHttp(422, 'Attends la fin du traitement pour masquer cette photo.');
        }
        foreach (self::VERSIONS as $version) {
            $public = $this->cheminPublic($photo, $version);
            if (is_file($public)) {
                $this->stockage->ecrireDepuisFichier(self::cleMasquee($photo, $version), $public);
            }
        }
        $this->photos->changerStatut($photo['id'], 'masquee');
    }

    public function afficher(array $photo): void
    {
        if ($photo['statut'] !== 'masquee') {
            return;
        }
        foreach (self::VERSIONS as $version) {
            $cle = self::cleMasquee($photo, $version);
            if ($this->stockage->existe($cle)) {
                $cible = $this->cheminPublic($photo, $version);
                is_dir(dirname($cible)) || mkdir(dirname($cible), 0775, true);
                $flux = $this->stockage->ouvrirLecture($cle);
                file_put_contents($cible, $flux);
                fclose($flux);
                $this->stockage->supprimer($cle);
            }
        }
        $this->photos->changerStatut($photo['id'], 'traitee');
    }

    public function supprimer(array $photo): void
    {
        // La ligne d'abord : une photo sans fichier serait pire qu'un fichier orphelin.
        $this->photos->supprimer($photo['id']);
        $this->stockage->supprimer(self::cleOriginal($photo));
        foreach (self::VERSIONS as $version) {
            $public = $this->cheminPublic($photo, $version);
            is_file($public) && unlink($public);
            $this->stockage->supprimer(self::cleMasquee($photo, $version));
        }
    }

    /** Tous les fichiers d'un événement, une fois l'événement retiré de la base. */
    public function supprimerFichiers(int $evenementId): void
    {
        // Les versions publiques d'abord : leur adresse directe doit cesser de répondre au plus vite.
        (new StockageLocal($this->dossierMedias))->supprimerDossier((string) $evenementId);
        $this->stockage->supprimerDossier("masquees/$evenementId");
        $this->stockage->supprimerDossier("originaux/$evenementId");
    }

    /** @return resource|null miniature d'une photo, même masquée (réservé à l'admin) */
    public function ouvrirMiniature(array $photo)
    {
        $public = $this->cheminPublic($photo, 'm');
        $cle = self::cleMasquee($photo, 'm');
        return match (true) {
            is_file($public) => fopen($public, 'rb'),
            $this->stockage->existe($cle) => $this->stockage->ouvrirLecture($cle),
            default => null,
        };
    }

    /** Petite image que l'appareil photo glisse dans le JPEG : visible avant tout traitement. */
    public function apercuImmediat(array $photo): ?string
    {
        $cle = self::cleOriginal($photo);
        if ($photo['extension'] !== 'jpg' || !function_exists('exif_thumbnail') || !$this->stockage->existe($cle)) {
            return null;
        }
        $flux = $this->stockage->ouvrirLecture($cle);
        $image = @exif_thumbnail($flux);
        fclose($flux);
        return $image ?: null;
    }

    public static function cleOriginal(array $photo): string
    {
        return "originaux/{$photo['evenement_id']}/{$photo['uuid']}.{$photo['extension']}";
    }

    private static function cleMasquee(array $photo, string $version): string
    {
        return "masquees/{$photo['evenement_id']}/{$photo['uuid']}-$version.webp";
    }

    private function cheminPublic(array $photo, string $version): string
    {
        return "{$this->dossierMedias}/{$photo['evenement_id']}/{$photo['uuid']}-$version.webp";
    }
}
