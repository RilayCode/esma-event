<?php
declare(strict_types=1);

namespace EsmaPhotos\Http;

final class Requete
{
    public function __construct(
        public readonly string $methode,
        public readonly string $chemin,
        public readonly array $get = [],
        public readonly array $post = [],
        public readonly array $fichiers = [],
        public readonly string $corps = '',
        public readonly ?string $jetonCsrf = null,
    ) {
    }

    public static function depuisGlobales(string $base): self
    {
        $chemin = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
        $chemin = '/' . trim(substr($chemin, strlen($base)), '/');
        return new self(
            $_SERVER['REQUEST_METHOD'] === 'HEAD' ? 'GET' : $_SERVER['REQUEST_METHOD'],
            $chemin,
            $_GET,
            $_POST,
            $_FILES,
            str_starts_with($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') ? (string) file_get_contents('php://input') : '',
            $_SERVER['HTTP_X_CSRF'] ?? null,
        );
    }

    public function jeton(): ?string
    {
        $jeton = $this->jetonCsrf ?? $this->post['_csrf'] ?? null;
        return is_string($jeton) ? $jeton : null;
    }

    public function texte(string $cle): string
    {
        $valeur = $this->post[$cle] ?? $this->get[$cle] ?? '';
        return is_string($valeur) ? trim($valeur) : '';
    }

    public function json(): array
    {
        $donnees = json_decode($this->corps, true);
        if (!is_array($donnees)) {
            throw new ErreurHttp(400, 'Requête illisible.');
        }
        return $donnees;
    }

    public function estApi(): bool
    {
        return str_contains($this->chemin, '/api/');
    }
}
