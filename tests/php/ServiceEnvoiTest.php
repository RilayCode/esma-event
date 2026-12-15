<?php
declare(strict_types=1);

namespace EsmaPhotos\Tests;

use EsmaPhotos\Depots\EvenementDepot;
use EsmaPhotos\Depots\PhotoDepot;
use EsmaPhotos\Depots\TacheDepot;
use EsmaPhotos\Envoi\ServiceEnvoi;
use EsmaPhotos\Stockage\StockageLocal;

final class ServiceEnvoiTest extends CasAvecBase
{
    private const MORCEAU = 5 * 1024 * 1024;
    private ServiceEnvoi $service;
    private StockageLocal $stockage;
    private int $ev;
    private string $jpeg;

    protected function setUp(): void
    {
        parent::setUp();
        $this->stockage = new StockageLocal($this->dossier . '/stockage');
        $this->service = new ServiceEnvoi(
            $this->pdo, new PhotoDepot($this->pdo), new TacheDepot($this->pdo), $this->stockage, $this->dossier . '/stockage/temp'
        );
        $this->ev = (new EvenementDepot($this->pdo))->creer($this->creerEtablissement(), 'Gala', '2026-12-12', null);
        // Vrai JPEG suivi d'octets de remplissage, pour atteindre 12 Mo sans calcul lourd.
        $image = imagecreatetruecolor(300, 200);
        imagefill($image, 0, 0, imagecolorallocate($image, 239, 86, 45));
        ob_start();
        imagejpeg($image);
        $this->jpeg = str_pad((string) ob_get_clean(), 12 * 1024 * 1024, random_bytes(64));
    }

    private function fichier(string $octets, string $nom = 'IMG_1.JPG'): array
    {
        return ['nom' => $nom, 'taille' => strlen($octets), 'sha1' => sha1($octets)];
    }

    private function envoyer(string $octets, string $sha1, ?array $index = null): array
    {
        $morceaux = str_split($octets, self::MORCEAU);
        $resultat = [];
        foreach ($index ?? array_keys($morceaux) as $i) {
            $temp = tempnam($this->dossier, 'm');
            file_put_contents($temp, $morceaux[$i]);
            $resultat = $this->service->recevoirMorceau($this->ev, $sha1, $i, count($morceaux), $temp);
        }
        return $resultat;
    }

    private function nombre(string $table): int
    {
        return (int) $this->pdo->query("SELECT COUNT(*) FROM $table")->fetchColumn();
    }

    public function test_envoi_complet_cree_photo_et_tache(): void
    {
        $fichier = $this->fichier($this->jpeg);
        $etat = $this->service->preparer($this->ev, [$fichier])[0];
        self::assertSame(['a_envoyer', []], [$etat['etat'], $etat['morceaux_recus']]);

        $resultat = $this->envoyer($this->jpeg, $fichier['sha1']);

        self::assertTrue($resultat['complet']);
        $photo = (new PhotoDepot($this->pdo))->trouver($resultat['photo_id']);
        self::assertSame('en_attente', $photo['statut']);
        self::assertSame(strlen($this->jpeg), $photo['poids']);
        self::assertSame(1, $this->nombre('taches'));
        self::assertSame(0, $this->nombre('envois'));
        $cle = "originaux/{$this->ev}/{$photo['uuid']}.jpg";
        self::assertSame($fichier['sha1'], sha1(stream_get_contents($this->stockage->ouvrirLecture($cle))));
        self::assertDirectoryDoesNotExist($this->dossier . "/stockage/temp/{$this->ev}-{$fichier['sha1']}");
    }

    public function test_renvoyer_le_meme_fichier_donne_deja_la(): void
    {
        $fichier = $this->fichier($this->jpeg);
        $this->service->preparer($this->ev, [$fichier]);
        $this->envoyer($this->jpeg, $fichier['sha1']);
        self::assertSame('deja_la', $this->service->preparer($this->ev, [$fichier])[0]['etat']);
    }

    public function test_reprise_renvoie_les_morceaux_deja_recus(): void
    {
        $fichier = $this->fichier($this->jpeg);
        $this->service->preparer($this->ev, [$fichier]);
        $this->envoyer($this->jpeg, $fichier['sha1'], [0, 1]);
        self::assertSame([0, 1], $this->service->preparer($this->ev, [$fichier])[0]['morceaux_recus']);
        self::assertTrue($this->envoyer($this->jpeg, $fichier['sha1'], [2])['complet']);
    }

    public function test_morceau_coupe_en_route_nest_pas_compte_comme_recu(): void
    {
        $fichier = $this->fichier($this->jpeg);
        $this->service->preparer($this->ev, [$fichier]);
        $temp = tempnam($this->dossier, 'm');
        file_put_contents($temp, substr($this->jpeg, 0, 1000));
        $resultat = $this->service->recevoirMorceau($this->ev, $fichier['sha1'], 0, 3, $temp);
        self::assertNotEmpty($resultat['erreur']);
        self::assertSame([], $this->service->preparer($this->ev, [$fichier])[0]['morceaux_recus']);
    }

    public function test_sha1_different_apres_assemblage_rejete_et_nettoie(): void
    {
        $faux = sha1('autre chose');
        $this->service->preparer($this->ev, [['nom' => 'a.jpg', 'taille' => strlen($this->jpeg), 'sha1' => $faux]]);
        $resultat = $this->envoyer($this->jpeg, $faux);
        self::assertFalse($resultat['complet']);
        self::assertNotEmpty($resultat['erreur']);
        self::assertSame([0, 0], [$this->nombre('photos'), $this->nombre('envois')]);
        self::assertDirectoryDoesNotExist($this->dossier . "/stockage/temp/{$this->ev}-$faux");
    }

    public function test_faux_jpeg_rejete(): void
    {
        $texte = str_repeat('Ceci est un texte. ', 100);
        $fichier = $this->fichier($texte, 'faux.jpg');
        $this->service->preparer($this->ev, [$fichier]);
        $resultat = $this->envoyer($texte, $fichier['sha1']);
        self::assertFalse($resultat['complet']);
        self::assertNotEmpty($resultat['erreur']);
        self::assertSame(0, $this->nombre('photos'));
    }

    public function test_fichier_de_41_mo_refuse(): void
    {
        $etats = $this->service->preparer($this->ev, [
            ['nom' => 'lourd.jpg', 'taille' => 41 * 1024 * 1024, 'sha1' => sha1('a')],
            ['nom' => 'vide.jpg', 'taille' => 0, 'sha1' => sha1('b')],
        ]);
        self::assertSame(['refuse', 'refuse'], array_column($etats, 'etat'));
        self::assertSame(0, $this->nombre('envois'));
    }

    public function test_sha1_invalide_refuse(): void
    {
        self::assertSame('refuse', $this->service->preparer($this->ev, [['nom' => 'a.jpg', 'taille' => 10, 'sha1' => '../../x']])[0]['etat']);
        $temp = tempnam($this->dossier, 'm');
        self::assertNotEmpty($this->service->recevoirMorceau($this->ev, '../../x', 0, 1, $temp)['erreur']);
    }

    public function test_nom_avec_accents_et_espaces_conserve(): void
    {
        $nom = 'Remise des diplômes (12).JPG';
        $fichier = $this->fichier($this->jpeg, $nom);
        $this->service->preparer($this->ev, [$fichier]);
        $resultat = $this->envoyer($this->jpeg, $fichier['sha1']);
        self::assertSame($nom, (new PhotoDepot($this->pdo))->trouver($resultat['photo_id'])['nom_origine']);
    }
}
