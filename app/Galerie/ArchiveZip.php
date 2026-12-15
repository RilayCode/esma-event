<?php
declare(strict_types=1);

namespace EsmaPhotos\Galerie;

use EsmaPhotos\Stockage\Stockage;

/**
 * Écrit une archive ZIP directement au navigateur, sans fichier temporaire.
 * Les photos sont déjà compressées : on les range telles quelles, ce qui permet d'annoncer le poids total d'avance.
 */
final class ArchiveZip
{
    private const ENTETE_LOCAL = 30;
    private const ENTETE_CENTRAL = 46;
    private const FIN = 22;

    /** @param list<array{nom:string, cle:string, taille:int}> $fichiers noms en ASCII uniquement */
    public function __construct(private readonly Stockage $stockage, private readonly array $fichiers)
    {
    }

    public function taille(): int
    {
        $total = self::FIN;
        foreach ($this->fichiers as $fichier) {
            $total += self::ENTETE_LOCAL + self::ENTETE_CENTRAL + 2 * strlen($fichier['nom']) + $fichier['taille'];
        }
        return $total;
    }

    public function ecrire(): void
    {
        // Date DOS : le format ZIP compte les années depuis 1980 et les secondes deux par deux.
        $d = getdate();
        $heure = $d['hours'] << 11 | $d['minutes'] << 5 | $d['seconds'] >> 1;
        $jour = ($d['year'] - 1980) << 9 | $d['mon'] << 5 | $d['mday'];

        $central = '';
        $position = 0;
        foreach ($this->fichiers as $fichier) {
            $flux = $this->stockage->ouvrirLecture($fichier['cle']);
            $somme = hash_init('crc32b');
            hash_update_stream($somme, $flux);
            $crc = (int) hexdec(hash_final($somme));
            rewind($flux);

            // Commun aux deux en-têtes : version, options, sans compression, date, somme de contrôle, tailles, nom.
            $commun = pack('vvvvvVVVvv', 20, 0, 0, $heure, $jour, $crc, $fichier['taille'], $fichier['taille'], strlen($fichier['nom']), 0);
            echo "PK\x03\x04", $commun, $fichier['nom'];
            fpassthru($flux);
            fclose($flux);
            flush();

            $central .= "PK\x01\x02" . pack('v', 20) . $commun . pack('vvvVV', 0, 0, 0, 0, $position) . $fichier['nom'];
            $position += self::ENTETE_LOCAL + strlen($fichier['nom']) + $fichier['taille'];
        }
        $nombre = count($this->fichiers);
        echo $central, "PK\x05\x06", pack('vvvvVVv', 0, 0, $nombre, $nombre, strlen($central), $position, 0);
    }
}
