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
