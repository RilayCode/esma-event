<?php
declare(strict_types=1);

namespace EsmaPhotos\Http;

use Closure;

final class Reponse
{
    /** Un corps de type Closure est écrit directement au navigateur (téléchargements). */
    public function __construct(
        public readonly int $statut,
        public readonly string|Closure $corps = '',
        public readonly array $entetes = ['Content-Type' => 'text/html; charset=utf-8'],
    ) {
    }

    public static function json(array $donnees, int $statut = 200): self
    {
        return new self($statut, (string) json_encode($donnees, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), [
            'Content-Type' => 'application/json; charset=utf-8',
            'Cache-Control' => 'no-store',
        ]);
    }

    public static function redirection(string $url): self
    {
        return new self(303, '', ['Location' => $url]);
    }

    public function envoyer(): void
    {
        http_response_code($this->statut);
        foreach ($this->entetes as $nom => $valeur) {
            header("$nom: $valeur");
        }
        if ($_SERVER['REQUEST_METHOD'] === 'HEAD') {
            return;
        }
        if ($this->corps instanceof Closure) {
            ($this->corps)();
        } else {
            echo $this->corps;
        }
    }
}
