<?php
declare(strict_types=1);

namespace EsmaPhotos\Stockage;

use InvalidArgumentException;
use RuntimeException;

final class StockageLocal implements Stockage
{
    public function __construct(private readonly string $racine)
    {
    }

    public function ecrireDepuisFichier(string $cle, string $cheminSource): void
    {
        $cible = $this->chemin($cle);
        $dossier = dirname($cible);
        if (!is_dir($dossier) && !@mkdir($dossier, 0775, true) && !is_dir($dossier)) {
            throw new RuntimeException("Impossible de créer le dossier de stockage pour $cle.");
        }
        // rename() échoue d'un disque à l'autre : on copie alors, puis on efface la source.
        if (!@rename($cheminSource, $cible)) {
            if (!copy($cheminSource, $cible)) {
                throw new RuntimeException("Impossible d'enregistrer $cle.");
            }
            unlink($cheminSource);
        }
    }

    public function ouvrirLecture(string $cle)
    {
        $flux = @fopen($this->chemin($cle), 'rb');
        if ($flux === false) {
            throw new RuntimeException("Fichier introuvable : $cle.");
        }
        return $flux;
    }

    public function existe(string $cle): bool
    {
        return is_file($this->chemin($cle));
    }

    public function supprimer(string $cle): void
    {
        $chemin = $this->chemin($cle);
        if (is_file($chemin)) {
            unlink($chemin);
        }
    }

    public function supprimerDossier(string $cle): void
    {
        $this->vider($this->chemin($cle));
    }

    private function vider(string $dossier): void
    {
        if (!is_dir($dossier) || is_link($dossier)) {
            return;
        }
        foreach (array_diff(scandir($dossier) ?: [], ['.', '..']) as $nom) {
            $chemin = "$dossier/$nom";
            if (is_dir($chemin) && !is_link($chemin)) {
                $this->vider($chemin);
                continue;
            }
            // Sous Windows, un fichier que le travailleur est en train de lire ne s'efface pas tout de suite.
            for ($essai = 0; !@unlink($chemin) && is_file($chemin) && $essai < 10; $essai++) {
                usleep(200_000);
            }
            if (is_file($chemin)) {
                error_log("ESMA Photos : fichier impossible à effacer : $chemin");
            }
        }
        @rmdir($dossier);
    }

    public function taille(string $cle): int
    {
        return (int) filesize($this->chemin($cle));
    }

    private function chemin(string $cle): string
    {
        if ($cle === '' || !preg_match('#^[\w.\-]+(/[\w.\-]+)*$#', $cle) || in_array('..', explode('/', $cle), true)) {
            throw new InvalidArgumentException("Clé de stockage invalide : $cle");
        }
        return rtrim($this->racine, '/\\') . '/' . $cle;
    }
}
