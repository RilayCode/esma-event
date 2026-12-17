<?php
declare(strict_types=1);

namespace EsmaPhotos\Tests;

use EsmaPhotos\Application;
use EsmaPhotos\Csrf;
use EsmaPhotos\Db;
use EsmaPhotos\Depots\EvenementDepot;
use EsmaPhotos\Depots\PhotoDepot;
use EsmaPhotos\Depots\VisageDepot;
use EsmaPhotos\Http\Reponse;
use EsmaPhotos\Http\Requete;
use EsmaPhotos\Visages\MoteurIndisponible;
use EsmaPhotos\Visages\MoteurVisages;
use EsmaPhotos\Visages\SelfieRefuse;

/** Un moteur qui répond ce qu'on lui dit : la recherche elle-même est testée côté Python. */
final class FauxMoteur implements MoteurVisages
{
    public array $reponse = ['sures' => [], 'possibles' => [], 'bloque' => false];
    public array $retrait = ['visages' => [], 'empreintes' => []];
    public ?\Throwable $erreur = null;
    public array $recues = [];
    public array $semblables = [];
    public ?int $visageDemande = null;

    public function rechercher(array $images): array
    {
        $this->recues = $images;
        if ($this->erreur) {
            throw $this->erreur;
        }
        return $this->reponse;
    }

    public function retirer(array $images): array
    {
        $this->recues = $images;
        if ($this->erreur) {
            throw $this->erreur;
        }
        return $this->retrait;
    }

    public function semblables(int $visageId): array
    {
        $this->visageDemande = $visageId;
        if ($this->erreur) {
            throw $this->erreur;
        }
        return $this->semblables;
    }

    public function etat(): ?array
    {
        return ['modele' => 'fusion', 'visages' => 3];
    }
}

final class VisagesTest extends CasAvecBase
{
    private Application $app;
    private FauxMoteur $moteur;
    private VisageDepot $visages;
    private EvenementDepot $evenements;
    private int $plateau;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (glob(dirname(__DIR__, 2) . '/base/migrations/*.sql') as $migration) {
            Db::appliquerSchema($this->pdo, $migration);
        }
        $this->moteur = new FauxMoteur();
        $this->app = new Application($this->pdo, ['stockage' => $this->dossier . '/stockage', 'medias' => $this->dossier . '/medias'], '', $this->moteur);
        $this->visages = new VisageDepot($this->pdo);
        $this->evenements = new EvenementDepot($this->pdo);
        $this->plateau = $this->creerEtablissement();
        $_SESSION = [];
        $_SERVER['REMOTE_ADDR'] = '10.0.0.1';
    }

    private function obtenir(string $chemin, array $get = []): Reponse
    {
        return $this->app->traiter(new Requete('GET', $chemin, $get));
    }

    private function api(string $chemin, array $donnees, ?string $jeton = null): Reponse
    {
        return $this->app->traiter(new Requete('POST', $chemin, [], [], [], json_encode($donnees), $jeton ?? Csrf::jeton()));
    }

    private function chercher(array $extra = []): Reponse
    {
        return $this->api('/me-retrouver/api/recherche', ['images' => [base64_encode('jpeg')]] + $extra);
    }

    private static function json(Reponse $reponse): array
    {
        return json_decode((string) $reponse->corps, true, flags: JSON_THROW_ON_ERROR);
    }

    private function evenement(string $titre, string $date = '2026-12-12', string $statut = 'publie'): int
    {
        $id = $this->evenements->creer($this->plateau, $titre, $date, null);
        $this->evenements->changerStatut($id, $statut);
        return $id;
    }

    private function photo(int $ev, string $statut = 'traitee'): int
    {
        $uuid = sprintf('%08x-0000-4000-8000-%012x', random_int(0, 0xffffffff), random_int(0, 0xffffffffffff));
        $id = (new PhotoDepot($this->pdo))->creerEnAttente($ev, $uuid, sha1($uuid), 'DSC.jpg', 10, 'jpg');
        $this->pdo->prepare('UPDATE photos SET statut = ?, largeur = 300, hauteur = 200 WHERE id = ?')->execute([$statut, $id]);
        return $id;
    }

    private function visage(int $photo): int
    {
        $this->pdo->prepare("INSERT INTO visages (photo_id, x, y, l, h, score, modele, empreinte) VALUES (?, .1, .1, .2, .2, .9, 'fusion', ?)")
            ->execute([$photo, str_repeat("\0", 2560)]);
        return (int) $this->pdo->lastInsertId();
    }

    /** La page est servie une fois : elle donne le jeton de navigateur gardé en session. */
    private function ouvrir(): void
    {
        $this->visages->activer(true);
        $this->obtenir('/me-retrouver');
    }

    public function testFermeeParDefautLaPageAnnonceLOuverturePlusTard(): void
    {
        $page = $this->obtenir('/me-retrouver');
        self::assertSame(200, $page->statut);
        self::assertStringContainsString('pas encore ouverte', (string) $page->corps);
        self::assertStringNotContainsString('selfie.js', (string) $page->corps);

        $reponse = $this->chercher();
        self::assertSame(403, $reponse->statut);
        self::assertSame([], $this->moteur->recues);
    }

    public function testOuverteLaPageMontreLaCameraEtLesDeuxModes(): void
    {
        $this->visages->activer(true);
        $page = (string) $this->obtenir('/me-retrouver')->corps;
        self::assertStringContainsString('data-camera', $page);
        self::assertStringContainsString('Prendre le selfie', $page);
        self::assertStringContainsString('selfie.js', $page);
        self::assertStringContainsString('Ton selfie n’est jamais enregistré.', $page);
        self::assertStringNotContainsString('data-accord', $page);
        // Le scanner : consignes en direct, détecteur du navigateur, dossier des résultats avec sa visionneuse.
        foreach (['Position de la tête', 'Regarde devant', 'data-maillage', 'data-visee', '/assets/vendor/mediapipe', 'Résultats de recherche', 'class="visionneuse"', 'Retour aux résultats'] as $morceau) {
            self::assertStringContainsString($morceau, $page);
        }
        $csp = $this->obtenir('/me-retrouver')->entetes['Content-Security-Policy'];
        self::assertStringContainsString("'wasm-unsafe-eval'", $csp);
        // MediaPipe tente d'envoyer des statistiques à Google : la page ne doit pouvoir parler qu'à notre serveur.
        self::assertStringContainsString("default-src 'self';", $csp);
        self::assertStringNotContainsString('connect-src', $csp);
        self::assertStringNotContainsString('http', $csp);
        self::assertStringNotContainsString("'wasm-unsafe-eval'", $this->obtenir('/')->entetes['Content-Security-Policy']);

        $retrait = (string) $this->obtenir('/me-retrouver/ne-plus-apparaitre')->corps;
        self::assertStringContainsString('data-accord', $retrait);
        self::assertStringContainsString('/me-retrouver/api/ne-plus-apparaitre', $retrait);
    }

    public function testSurTelephoneLeScanEtLeDossierNeDebordentPas(): void
    {
        $this->visages->activer(true);
        $page = (string) $this->obtenir('/me-retrouver')->corps;
        // Les boutons du dossier sont hors du bloc de texte : sur téléphone, ils passent dessous, sur toute la largeur.
        $texte = substr($page, strpos($page, 'dossier-trouve__texte'));
        $texte = substr($texte, 0, strpos($texte, '</div>'));
        self::assertStringNotContainsString('data-tout', $texte);
        self::assertStringContainsString('data-tout-poids', $page);
        self::assertStringContainsString('selection__zip', $page);

        $css = (string) file_get_contents(dirname(__DIR__, 2) . '/public/assets/css/visage.css');
        // Pendant le scan plein écran, la barre d'onglets et le bouton du profil disparaissent.
        self::assertMatchesRegularExpression('/html\.scan-ouvert :is\(\.onglets, \.moi[^)]*\) \{ display: none/', $css);
        // Les consignes commencent à droite du bouton ✕ (14 px + 40 px), jamais par-dessus.
        self::assertMatchesRegularExpression('/\.scan--plein \.scan__consignes \{[^}]*left: 66px/', $css);
        self::assertStringContainsString('white-space: normal', $css);
    }

    public function testLaPageDUnEvenementProposeDeChercherDedans(): void
    {
        $this->visages->activer(true);
        $this->evenement('Gala de fin d’année');
        $slug = $this->pdo->query('SELECT slug FROM evenements')->fetchColumn();
        $page = (string) $this->obtenir('/me-retrouver', ['evenement' => $slug])->corps;
        self::assertStringContainsString('Tout l’espace', $page);
        self::assertStringContainsString('data-evenement="' . $slug . '"', $page);
    }

    public function testLaRechercheRegroupeLesPhotosVisiblesParEvenement(): void
    {
        $this->ouvrir();
        $gala = $this->evenement('Gala', '2026-12-12');
        $sport = $this->evenement('Tournoi', '2026-11-03');
        $brouillon = $this->evenement('Brouillon', '2026-12-01', 'brouillon');
        [$g1, $g2, $s1] = [$this->photo($gala), $this->photo($gala), $this->photo($sport)];
        $cachee = $this->photo($brouillon);
        $masquee = $this->photo($gala, 'masquee');
        $this->moteur->reponse = [
            'sures' => [['photo_id' => $s1, 'score' => .8], ['photo_id' => $g2, 'score' => .7], ['photo_id' => $g1, 'score' => .6], ['photo_id' => $cachee, 'score' => .9], ['photo_id' => $masquee, 'score' => .9]],
            'possibles' => [['photo_id' => $g1 + 1000, 'score' => .35]],
            'bloque' => false,
        ];

        $reponse = $this->chercher();
        self::assertSame(200, $reponse->statut);
        self::assertSame(['jpeg'], $this->moteur->recues);
        $json = self::json($reponse);
        self::assertSame(3, $json['total']);
        self::assertSame(['Gala', 'Tournoi'], array_column($json['evenements'], 'titre'));
        self::assertCount(2, $json['evenements'][0]['photos']);
        self::assertStringEndsWith('/zip', $json['evenements'][0]['zip']);
        self::assertSame(10, $json['evenements'][0]['photos'][0]['poids']);
        self::assertStringContainsString('#photo-', $json['evenements'][0]['photos'][0]['lien']);
        // De quoi feuilleter le dossier des résultats sans ouvrir l'événement.
        self::assertStringContainsString('/medias/', $json['evenements'][0]['photos'][0]['ecran']);
        self::assertStringEndsWith('/evenements/gala', $json['evenements'][0]['photos'][0]['page']);
        self::assertSame([], $json['possibles']);
    }

    public function testLaRechercheSeLimiteALEvenementChoisi(): void
    {
        $this->ouvrir();
        $gala = $this->evenement('Gala');
        $sport = $this->evenement('Tournoi');
        $this->moteur->reponse['sures'] = [['photo_id' => $this->photo($gala), 'score' => .8], ['photo_id' => $this->photo($sport), 'score' => .8]];
        $slug = $this->pdo->query("SELECT slug FROM evenements WHERE titre = 'Tournoi'")->fetchColumn();

        $json = self::json($this->chercher(['evenement' => $slug]));
        self::assertSame(['Tournoi'], array_column($json['evenements'], 'titre'));
    }

    public function testUnSelfieRefuseOuUnMoteurArreteDonnentUnCodeClair(): void
    {
        $this->ouvrir();
        $this->moteur->erreur = new SelfieRefuse('plusieurs_visages');
        $reponse = $this->chercher();
        self::assertSame(422, $reponse->statut);
        self::assertSame(['erreur' => 'plusieurs_visages'], self::json($reponse));

        $this->moteur->erreur = new MoteurIndisponible('arrêté');
        $reponse = $this->chercher();
        self::assertSame(503, $reponse->statut);
        self::assertSame(['erreur' => 'indisponible'], self::json($reponse));
    }

    public function testLesImagesSontVerifieesAvantDAllerAuMoteur(): void
    {
        $this->ouvrir();
        foreach ([[], ['a', 'b', 'c', 'd'], ['pas du base64 !'], [base64_encode(str_repeat('x', 3 * 1024 * 1024 + 1))]] as $images) {
            self::assertSame(422, $this->api('/me-retrouver/api/recherche', ['images' => $images])->statut);
        }
        self::assertSame([], $this->moteur->recues);

        // Le préfixe « data: » d'un canvas est accepté.
        self::assertSame(200, $this->api('/me-retrouver/api/recherche', ['images' => ['data:image/jpeg;base64,' . base64_encode('jpeg')]])->statut);
        self::assertSame(['jpeg'], $this->moteur->recues);
    }

    public function testSansJetonCsrfNiSessionLaRechercheEstRefusee(): void
    {
        $this->ouvrir();
        self::assertSame(419, $this->api('/me-retrouver/api/recherche', ['images' => [base64_encode('x')]], 'faux')->statut);

        unset($_SESSION['visage_navigateur']);
        self::assertSame(419, $this->chercher()->statut);
    }

    public function testCinqRecherchesParHeureEtParNavigateur(): void
    {
        $this->ouvrir();
        for ($i = 0; $i < VisageDepot::LIMITE_NAVIGATEUR; $i++) {
            self::assertSame(200, $this->chercher()->statut);
        }
        $reponse = $this->chercher();
        self::assertSame(429, $reponse->statut);
        self::assertMatchesRegularExpression('/Réessaie dans \d+ min\./', self::json($reponse)['erreur']);

        // Un autre navigateur sur la même adresse peut encore chercher.
        $_SESSION['visage_navigateur'] = 'un-autre';
        self::assertSame(200, $this->chercher()->statut);
    }

    public function testRienDeLIpNiDuNavigateurNEstGardeEnClair(): void
    {
        $this->ouvrir();
        $this->chercher();
        $ligne = $this->pdo->query('SELECT navigateur, ip FROM recherches_visage')->fetch();
        self::assertSame(64, strlen($ligne['ip']));
        self::assertNotSame(hash('sha256', '10.0.0.1'), $ligne['ip']);
        self::assertStringNotContainsString('10.0.0.1', implode(' ', $ligne));
    }

    public function testNePlusApparaitreDemandeLAccordPuisEffaceEtBloque(): void
    {
        $this->ouvrir();
        $gala = $this->evenement('Gala');
        $v1 = $this->visage($this->photo($gala));
        $v2 = $this->visage($p2 = $this->photo($gala));
        $v3 = $this->visage($p2);
        $autre = $this->visage($this->photo($gala));
        $this->moteur->retrait = ['visages' => [$v1, $v2, $v3], 'empreintes' => ['fusion' => 'f', 'auraface' => 'a', 'sface' => 's']];

        $sansAccord = $this->api('/me-retrouver/api/ne-plus-apparaitre', ['images' => [base64_encode('x')]]);
        self::assertSame(422, $sansAccord->statut);
        self::assertSame([], $this->moteur->recues);

        $reponse = $this->api('/me-retrouver/api/ne-plus-apparaitre', ['images' => [base64_encode('x')], 'accord' => true]);
        self::assertSame(200, $reponse->statut);
        self::assertSame(['photos' => 2], self::json($reponse));
        self::assertSame([$autre], array_map('intval', $this->pdo->query('SELECT id FROM visages')->fetchAll(\PDO::FETCH_COLUMN)));
        self::assertSame(['auraface', 'fusion', 'sface'], $this->pdo->query('SELECT modele FROM visages_bloques ORDER BY modele')->fetchAll(\PDO::FETCH_COLUMN));
        self::assertSame(1, $this->visages->etat()['retraits']);
    }

    public function testLAdminOuvreEtFermeLaRechercheDepuisLesReglages(): void
    {
        $this->pdo->exec("INSERT INTO admins (nom, email, mot_de_passe) VALUES ('Awa Koné', 'awa@esma.test', 'x')");
        $_SESSION['admin_id'] = (int) $this->pdo->lastInsertId();

        $reglages = (string) $this->app->traiter(new Requete('GET', '/admin/reglages'))->corps;
        self::assertStringContainsString('Recherche par visage', $reglages);

        $reponse = $this->app->traiter(new Requete('POST', '/admin/reglages/recherche-visage', [], ['active' => '1', '_csrf' => Csrf::jeton()]));
        self::assertSame(303, $reponse->statut);
        self::assertTrue($this->visages->active());

        $this->app->traiter(new Requete('POST', '/admin/reglages/recherche-visage', [], ['active' => '0', '_csrf' => Csrf::jeton()]));
        self::assertFalse($this->visages->active());
    }

    public function testViePriveeEtRetraitParlentDuVisageSeulementQuandLaRechercheEstOuverte(): void
    {
        $ev = $this->evenement('Gala');
        $uuid = $this->pdo->query('SELECT uuid FROM photos WHERE id = ' . $this->photo($ev))->fetchColumn();

        self::assertStringContainsString('Elle n’existe pas encore ici', (string) $this->obtenir('/vie-privee')->corps);
        self::assertStringNotContainsString('ne-plus-apparaitre', (string) $this->obtenir("/photos/$uuid/retrait")->corps);

        $this->visages->activer(true);
        $viePrivee = (string) $this->obtenir('/vie-privee')->corps;
        self::assertStringContainsString('Ce qu’on fait de ton selfie', $viePrivee);
        self::assertStringContainsString('/me-retrouver/ne-plus-apparaitre', $viePrivee);
        self::assertStringContainsString('/me-retrouver/ne-plus-apparaitre', (string) $this->obtenir("/photos/$uuid/retrait")->corps);
    }

    public function testSansMigrationLaRechercheResteFermeeSansErreur(): void
    {
        $this->pdo->exec('DROP TABLE reglages, recherches_visage, visages_bloques, visages, analyses_visages');
        self::assertFalse($this->visages->active());
        self::assertSame(['installee' => false, 'active' => false], $this->visages->etat());
        self::assertSame(200, $this->obtenir('/me-retrouver')->statut);
    }

    private function uuid(int $photo): string
    {
        $requete = $this->pdo->prepare('SELECT uuid FROM photos WHERE id = ?');
        $requete->execute([$photo]);
        return (string) $requete->fetchColumn();
    }

    private function explorer(int $photo, array $get = []): array
    {
        $reponse = $this->obtenir('/photos/' . $this->uuid($photo) . '/semblables', $get);
        self::assertSame(200, $reponse->statut);
        return self::json($reponse);
    }

    public function testExplorerMontreDAbordLaPersonnePuisLeMemeEvenementPuisLeReste(): void
    {
        $soiree = $this->evenement('Soirée');
        $gala = $this->evenement('Gala');
        $brouillon = $this->evenement('Brouillon', statut: 'brouillon');
        $depart = $this->photo($soiree);
        $petit = $this->visage($depart);
        $this->pdo->prepare('UPDATE visages SET l = .05, h = .05 WHERE id = ?')->execute([$petit]);
        $grand = $this->visage($depart);
        $memeSoiree = $this->photo($soiree);
        $deLaPersonne = $this->photo($gala);
        $ailleurs = $this->photo($gala);
        $cachee = $this->photo($brouillon);
        $enCours = $this->photo($soiree, 'en_attente');
        $this->visages->activer(true);
        $this->moteur->semblables = [
            ['photo_id' => $deLaPersonne, 'score' => .8],
            ['photo_id' => $depart, 'score' => 1.0],
            ['photo_id' => $cachee, 'score' => .7],
        ];

        $page = $this->explorer($depart);
        self::assertSame($grand, $this->moteur->visageDemande, 'le plus grand visage est choisi');
        self::assertSame($grand, $page['visage']);
        self::assertSame([$grand, $petit], array_column($page['visages'], 'id'));
        self::assertSame(1, $page['personne']);
        $uuids = array_column($page['photos'], 'uuid');
        self::assertSame([$this->uuid($deLaPersonne), $this->uuid($memeSoiree), $this->uuid($ailleurs)], $uuids);
        self::assertSame([true, false, false], array_column($page['photos'], 'personne'));
        self::assertStringContainsString('#photo-' . $this->uuid($ailleurs), $page['photos'][2]['lien']);
        self::assertFalse($page['suite']);
        self::assertNotContains($this->uuid($cachee), $uuids);
        self::assertNotContains($this->uuid($enCours), $uuids);

        $this->explorer($depart, ['visage' => (string) $petit]);
        self::assertSame($petit, $this->moteur->visageDemande, 'toucher un autre visage change de personne');
    }

    public function testExplorerSansRechercheParVisageOuSansServiceMontreQuandMemeDesPhotos(): void
    {
        $soiree = $this->evenement('Soirée');
        $depart = $this->photo($soiree);
        $this->visage($depart);
        $autre = $this->photo($soiree);

        $fermee = $this->explorer($depart);
        self::assertSame([], $fermee['visages']);
        self::assertNull($this->moteur->visageDemande);
        self::assertSame([$this->uuid($autre)], array_column($fermee['photos'], 'uuid'));

        $this->visages->activer(true);
        $this->moteur->erreur = new MoteurIndisponible('éteint');
        $enPanne = $this->explorer($depart);
        self::assertSame(0, $enPanne['personne']);
        self::assertSame([$this->uuid($autre)], array_column($enPanne['photos'], 'uuid'));

        self::assertSame(404, $this->obtenir('/photos/00000000-0000-4000-8000-000000000000/semblables')->statut);
    }

    public function testExplorerSeLitPageApresPageSansDoublon(): void
    {
        $soiree = $this->evenement('Soirée');
        $depart = $this->photo($soiree);
        for ($i = 0; $i < 30; $i++) {
            $this->photo($soiree);
        }
        $premiere = $this->explorer($depart);
        $seconde = $this->explorer($depart, ['page' => '1']);
        self::assertCount(24, $premiere['photos']);
        self::assertTrue($premiere['suite']);
        self::assertCount(6, $seconde['photos']);
        self::assertFalse($seconde['suite']);
        $toutes = [...array_column($premiere['photos'], 'uuid'), ...array_column($seconde['photos'], 'uuid')];
        self::assertCount(30, array_unique($toutes));
        self::assertSame($premiere, $this->explorer($depart), 'même ordre à chaque visite');
    }
}
