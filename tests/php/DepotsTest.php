<?php
declare(strict_types=1);

namespace EsmaPhotos\Tests;

use EsmaPhotos\Depots\EvenementDepot;
use EsmaPhotos\Depots\PhotoDepot;
use EsmaPhotos\Depots\TacheDepot;

final class DepotsTest extends CasAvecBase
{
    private EvenementDepot $evenements;
    private PhotoDepot $photos;
    private TacheDepot $taches;
    private int $etab;

    protected function setUp(): void
    {
        parent::setUp();
        $this->evenements = new EvenementDepot($this->pdo);
        $this->photos = new PhotoDepot($this->pdo);
        $this->taches = new TacheDepot($this->pdo);
        $this->etab = $this->creerEtablissement();
    }

    private function photo(int $ev, string $sha1): int
    {
        return $this->photos->creerEnAttente($ev, 'uuid-' . $sha1, str_pad($sha1, 40, '0'), "$sha1.jpg", 100, 'jpg');
    }

    public function test_slug_unique(): void
    {
        $a = $this->evenements->creer($this->etab, 'Gala 2026', '2026-12-12', null);
        $b = $this->evenements->creer($this->etab, 'Gala 2026', '2026-12-13', null);
        self::assertSame('gala-2026', $this->evenements->trouver($a)['slug']);
        self::assertSame('gala-2026-2', $this->evenements->trouver($b)['slug']);
        self::assertSame('brouillon', $this->evenements->trouver($a)['statut']);
    }

    public function test_slug_sans_accents(): void
    {
        $id = $this->evenements->creer($this->etab, 'Journée Portes Ouvertes', '2026-12-12', null);
        self::assertSame('journee-portes-ouvertes', $this->evenements->trouver($id)['slug']);
    }

    public function test_compter_par_statut_renvoie_tous_les_statuts_meme_a_zero(): void
    {
        $ev = $this->evenements->creer($this->etab, 'Gala', '2026-12-12', null);
        $this->photo($ev, 'a');
        self::assertSame(
            ['en_attente' => 1, 'traitee' => 0, 'erreur' => 0, 'masquee' => 0],
            $this->photos->compterParStatut($ev)
        );
    }

    public function test_relancer_remet_la_photo_en_attente(): void
    {
        $ev = $this->evenements->creer($this->etab, 'Gala', '2026-12-12', null);
        $id = $this->photo($ev, 'a');
        $this->taches->ajouter($id);
        $this->pdo->exec("UPDATE taches SET statut = 'echouee', tentatives = 3");
        $this->photos->changerStatut($id, 'erreur', 'Fichier abîmé');

        $this->taches->relancer($id);

        $tache = $this->pdo->query('SELECT statut, tentatives FROM taches')->fetch();
        self::assertSame(['statut' => 'a_faire', 'tentatives' => 0], $tache);
        $photo = $this->photos->trouver($id);
        self::assertSame('en_attente', $photo['statut']);
        self::assertNull($photo['message_erreur']);
    }

    public function test_numeros_des_photos_se_suivent_par_evenement(): void
    {
        $a = $this->evenements->creer($this->etab, 'Gala', '2026-12-12', null);
        $b = $this->evenements->creer($this->etab, 'Sport', '2026-12-12', null);
        $this->photo($a, 'a');
        $this->photos->supprimer($this->photo($a, 'b'));
        self::assertSame(3, $this->photos->trouver($this->photo($a, 'c'))['numero']);
        self::assertSame(1, $this->photos->trouver($this->photo($b, 'd'))['numero']);
    }

    public function test_lister_les_evenements_du_plus_recent_au_plus_ancien_avec_nb_photos(): void
    {
        $vieux = $this->evenements->creer($this->etab, 'Vieux', '2025-01-01', null);
        $recent = $this->evenements->creer($this->etab, 'Récent', '2026-12-12', null);
        $this->photo($vieux, 'a');
        $liste = $this->evenements->lister();
        self::assertSame([$recent, $vieux], array_column($liste, 'id'));
        self::assertSame([0, 1], array_column($liste, 'nb_photos'));
    }
}
