<?php
declare(strict_types=1);

namespace EsmaPhotos\Tests;

use EsmaPhotos\Stockage\StockageLocal;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class StockageLocalTest extends TestCase
{
    private string $dossier;
    private StockageLocal $stockage;

    protected function setUp(): void
    {
        $this->dossier = sys_get_temp_dir() . '/esma-stockage-' . bin2hex(random_bytes(6));
        mkdir($this->dossier);
        $this->stockage = new StockageLocal($this->dossier . '/racine');
    }

    private function source(string $contenu): string
    {
        $chemin = $this->dossier . '/source-' . bin2hex(random_bytes(4));
        file_put_contents($chemin, $contenu);
        return $chemin;
    }

    public function test_ecrire_puis_lire_restitue_les_memes_octets(): void
    {
        $octets = random_bytes(5000);
        $this->stockage->ecrireDepuisFichier('a.jpg', $this->source($octets));
        self::assertSame($octets, stream_get_contents($this->stockage->ouvrirLecture('a.jpg')));
        self::assertSame(5000, $this->stockage->taille('a.jpg'));
    }

    public function test_ecrire_cree_les_dossiers_manquants(): void
    {
        $this->stockage->ecrireDepuisFichier('originaux/12/x.jpg', $this->source('abc'));
        self::assertTrue($this->stockage->existe('originaux/12/x.jpg'));
    }

    public function test_cle_avec_point_point_est_refusee(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->stockage->existe('../x');
    }

    public function test_supprimer_une_cle_absente_ne_plante_pas(): void
    {
        $this->stockage->supprimer('rien.jpg');
        self::assertFalse($this->stockage->existe('rien.jpg'));
    }

    public function test_supprimer_un_dossier_efface_son_contenu_et_pas_le_voisin(): void
    {
        foreach (['photos/1/a.jpg', 'photos/1/sous/b.jpg', 'photos/12/c.jpg'] as $cle) {
            $this->stockage->ecrireDepuisFichier($cle, $this->source('x'));
        }
        $this->stockage->supprimerDossier('photos/1');
        $this->stockage->supprimerDossier('photos/absent');
        self::assertDirectoryDoesNotExist($this->dossier . '/racine/photos/1');
        self::assertTrue($this->stockage->existe('photos/12/c.jpg'));
        $this->expectException(InvalidArgumentException::class);
        $this->stockage->supprimerDossier('photos/../photos');
    }
}
