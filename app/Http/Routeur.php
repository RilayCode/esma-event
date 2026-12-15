<?php
declare(strict_types=1);

namespace EsmaPhotos\Http;

final class Routeur
{
    /** @var list<array{methode:string, regex:string, action:callable}> */
    private array $routes = [];

    /** Motif du type « /admin/evenements/{id} ». */
    public function ajouter(string $methode, string $motif, callable $action): void
    {
        $regex = '#^' . preg_replace('/\\\\\{(\w+)\\\\\}/', '(?<$1>[^/]+)', preg_quote($motif, '#')) . '$#';
        $this->routes[] = ['methode' => $methode, 'regex' => $regex, 'action' => $action];
    }

    /** @return array{action: callable, params: array<string,string>}|null */
    public function resoudre(string $methode, string $chemin): ?array
    {
        foreach ($this->routes as $route) {
            if ($route['methode'] === $methode && preg_match($route['regex'], $chemin, $trouve)) {
                return [
                    'action' => $route['action'],
                    'params' => array_filter($trouve, 'is_string', ARRAY_FILTER_USE_KEY),
                ];
            }
        }
        return null;
    }
}
