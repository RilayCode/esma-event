<?php
declare(strict_types=1);

namespace EsmaPhotos;

use EsmaPhotos\Http\ErreurHttp;

final class Csrf
{
    public static function jeton(): string
    {
        return $_SESSION['csrf'] ??= bin2hex(random_bytes(24));
    }

    public static function verifier(?string $jeton): void
    {
        if ($jeton === null || !isset($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $jeton)) {
            throw new ErreurHttp(419, 'Ta session a expiré. Recharge la page, puis recommence.');
        }
    }
}
