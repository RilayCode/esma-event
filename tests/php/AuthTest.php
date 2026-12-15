<?php
declare(strict_types=1);

namespace EsmaPhotos\Tests;

use EsmaPhotos\Auth;

final class AuthTest extends CasAvecBase
{
    private Auth $auth;

    protected function setUp(): void
    {
        parent::setUp();
        $_SESSION = [];
        $this->pdo->prepare('INSERT INTO admins (nom, email, mot_de_passe) VALUES (?, ?, ?)')
            ->execute(['Awa', 'awa@esma.test', password_hash('bon-mot-de-passe', PASSWORD_BCRYPT, ['cost' => 4])]);
        $this->auth = new Auth($this->pdo);
    }

    public function test_bon_mot_de_passe_connecte_puis_deconnexion(): void
    {
        self::assertTrue($this->auth->connecter('AWA@esma.test', 'bon-mot-de-passe'));
        self::assertTrue($this->auth->estConnecte());
        self::assertSame('Awa', $this->auth->admin()['nom']);
        $this->auth->deconnecter();
        self::assertFalse($this->auth->estConnecte());
    }

    public function test_mauvais_mot_de_passe_refuse(): void
    {
        self::assertFalse($this->auth->connecter('awa@esma.test', 'faux'));
        self::assertFalse($this->auth->connecter('inconnu@esma.test', 'bon-mot-de-passe'));
        self::assertFalse($this->auth->estConnecte());
    }

    public function test_blocage_apres_5_echecs(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->auth->connecter('awa@esma.test', 'faux');
        }
        self::assertFalse($this->auth->connecter('awa@esma.test', 'bon-mot-de-passe'));
    }

    public function test_acces_rendu_apres_15_minutes(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->auth->connecter('awa@esma.test', 'faux');
        }
        $this->pdo->exec('UPDATE admins SET premier_echec_le = NOW() - INTERVAL 16 MINUTE');
        self::assertTrue($this->auth->connecter('awa@esma.test', 'bon-mot-de-passe'));
    }
}
