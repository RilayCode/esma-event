<?php
declare(strict_types=1);

namespace EsmaPhotos\Tests;

use EsmaPhotos\Application;
use EsmaPhotos\Db;
use EsmaPhotos\Depots\EvenementDepot;
use EsmaPhotos\Http\Reponse;
use EsmaPhotos\Http\Requete;

/** Notifications push : un appareil s'abonne sans compte ni cookie, et chaque première publication prépare un message. */
final class PushTest extends CasAvecBase
{
    private Application $app;
    private EvenementDepot $evenements;

    private const ABONNEMENT = [
        'endpoint' => 'https://fcm.googleapis.com/fcm/send/abc123',
        'keys' => [
            'p256dh' => 'BNcRdreALRFXTkOOUHK1EtK2wtaz5Ry4YfYCA_0QTpQtUbVlUls0VJXg7A8u-Ts1XbjhazAkj7I99e8QcYP7DkM',
            'auth' => 'tBHItJI5svbpez7KI4CCXg',
        ],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        Db::appliquerSchema($this->pdo, dirname(__DIR__, 2) . '/base/migrations/2026-12-17-notifications-push.sql');
        $this->app = new Application($this->pdo, ['stockage' => $this->dossier . '/stockage', 'medias' => $this->dossier . '/medias'], '', null, 'CLE-PUBLIQUE-TEST');
        $this->evenements = new EvenementDepot($this->pdo);
        $_SESSION = [];
    }

    /** Sans jeton : l'abonnement se fait sans session ni cookie. */
    private function envoyer(string $chemin, array $json): Reponse
    {
        return $this->app->traiter(new Requete('POST', $chemin, [], [], [], json_encode($json)));
    }

    private function compter(string $table): int
    {
        return (int) $this->pdo->query("SELECT COUNT(*) FROM $table")->fetchColumn();
    }

    public function test_un_appareil_s_abonne_une_seule_fois(): void
    {
        self::assertSame(204, $this->envoyer('/notifications/abonnement', self::ABONNEMENT)->statut);
        self::assertSame(204, $this->envoyer('/notifications/abonnement', self::ABONNEMENT)->statut);
        self::assertSame(1, $this->compter('abonnements_push'));
        self::assertSame([], $_SESSION);
    }

    public function test_une_adresse_d_envoi_douteuse_est_refusee(): void
    {
        foreach ([
            ['endpoint' => 'http://fcm.googleapis.com/x'] + self::ABONNEMENT,
            ['endpoint' => 'https://127.0.0.1/x'] + self::ABONNEMENT,
            ['endpoint' => 'https://exemple.com/' . str_repeat('a', 1100)] + self::ABONNEMENT,
            ['keys' => ['p256dh' => 'pas une clé !', 'auth' => 'x']] + self::ABONNEMENT,
        ] as $abonnement) {
            self::assertSame(422, $this->envoyer('/notifications/abonnement', $abonnement)->statut);
        }
        self::assertSame(0, $this->compter('abonnements_push'));
    }

    public function test_un_appareil_peut_se_desabonner(): void
    {
        $this->envoyer('/notifications/abonnement', self::ABONNEMENT);
        self::assertSame(204, $this->envoyer('/notifications/desabonnement', ['endpoint' => self::ABONNEMENT['endpoint']])->statut);
        self::assertSame(0, $this->compter('abonnements_push'));
    }

    public function test_la_premiere_publication_prepare_un_seul_message(): void
    {
        $ev = $this->evenements->creer($this->creerEtablissement(), 'Gala de fin d’année', '2026-12-12', null);
        $this->evenements->changerStatut($ev, 'publie');
        $this->evenements->changerStatut($ev, 'brouillon');
        $this->evenements->changerStatut($ev, 'publie');

        $envois = $this->pdo->query('SELECT titre, texte, lien FROM envois_push')->fetchAll();
        self::assertCount(1, $envois);
        self::assertSame('Nouvelles photos', $envois[0]['titre']);
        self::assertStringContainsString('Gala de fin d’année', $envois[0]['texte']);
        self::assertMatchesRegularExpression('#^/evenements/gala-de-fin#', $envois[0]['lien']);
    }

    public function test_les_pages_donnent_la_cle_publique_et_le_manifeste(): void
    {
        $page = (string) $this->app->traiter(new Requete('GET', '/vie-privee'))->corps;
        self::assertStringContainsString('<meta name="esma-push" content="CLE-PUBLIQUE-TEST">', $page);
        self::assertStringContainsString('rel="manifest"', $page);
        self::assertStringContainsString('apple-touch-icon', $page);
    }
}
