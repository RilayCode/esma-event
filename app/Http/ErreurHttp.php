<?php
declare(strict_types=1);

namespace EsmaPhotos\Http;

use RuntimeException;

/** Le code de l'exception est le statut HTTP, le message s'affiche tel quel à l'utilisateur. */
final class ErreurHttp extends RuntimeException
{
    public function __construct(int $statut, string $message)
    {
        parent::__construct($message, $statut);
    }
}
