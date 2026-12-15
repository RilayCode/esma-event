<?php
declare(strict_types=1);

namespace EsmaPhotos\Tests;

use EsmaPhotos\Http\Routeur;
use PHPUnit\Framework\TestCase;

final class RouteurTest extends TestCase
{
    public function test_motif_avec_parametre(): void
    {
        $routeur = new Routeur();
        $action = static fn () => 'ok';
        $routeur->ajouter('GET', '/admin/evenements/{id}', $action);
        $route = $routeur->resoudre('GET', '/admin/evenements/42');
        self::assertSame(['id' => '42'], $route['params']);
        self::assertSame($action, $route['action']);
    }

    public function test_chemin_inconnu_renvoie_null(): void
    {
        $routeur = new Routeur();
        $routeur->ajouter('GET', '/admin', static fn () => 'ok');
        self::assertNull($routeur->resoudre('GET', '/admin/inconnu'));
        self::assertNull($routeur->resoudre('POST', '/admin'));
    }
}
