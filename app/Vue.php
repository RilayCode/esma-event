<?php
declare(strict_types=1);

namespace EsmaPhotos;

use EsmaPhotos\Http\Reponse;

/** Affiche les fichiers du dossier « vues ». Dans une vue, $v donne accès aux aides ci-dessous. */
final class Vue
{
    private const MOIS = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];

    private const MOIS_ENTIERS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];

    /** @param array<string,mixed> $communs variables données à toutes les vues */
    public function __construct(private readonly string $base, private array $communs = [])
    {
    }

    public function partager(string $cle, mixed $valeur): void
    {
        $this->communs[$cle] = $valeur;
    }

    public function page(string $gabarit, string $vue, array $donnees = [], int $statut = 200): Reponse
    {
        $contenu = $this->partiel($vue, $donnees);
        return new Reponse($statut, $this->partiel($gabarit, $donnees + ['contenu' => $contenu]), [
            'Content-Type' => 'text/html; charset=utf-8',
            'Cache-Control' => 'no-cache',
            'X-Frame-Options' => 'DENY',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'same-origin',
            'Content-Security-Policy' => "default-src 'self'; script-src 'self' 'inline-speculation-rules'; img-src 'self' blob: data:; style-src 'self' 'unsafe-inline'; object-src 'none'; frame-ancestors 'none'; form-action 'self'; base-uri 'self'",
        ]);
    }

    public function partiel(string $__vue, array $__donnees = []): string
    {
        $v = $this;
        extract($this->communs);
        extract($__donnees);
        ob_start();
        try {
            require dirname(__DIR__) . "/vues/$__vue.php";
            return (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }
    }

    public function e(string|int|null $texte): string
    {
        return htmlspecialchars((string) $texte, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public function url(string $chemin): string
    {
        return $this->base . $chemin;
    }

    /** Ajoute la date du fichier : le navigateur recharge dès qu'il change. */
    public function asset(string $chemin): string
    {
        $fichier = dirname(__DIR__) . "/public/assets/$chemin";
        return $this->url("/assets/$chemin") . (is_file($fichier) ? '?v=' . filemtime($fichier) : '');
    }

    public function media(int $evenementId, string $uuid, string $version): string
    {
        return $this->url("/medias/$evenementId/$uuid-$version.webp");
    }

    /** Icône teintée par la couleur du texte. */
    public function icone(string $fichier, string $classe = ''): string
    {
        return '<span class="icone ' . $this->e($classe) . '" style="--i:url(' . $this->e($this->asset("img/$fichier.svg")) . ')" aria-hidden="true"></span>';
    }

    /** Données lues par le JavaScript de la page. */
    public function donnees(string $id, array $donnees): string
    {
        $json = json_encode($donnees, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        return '<script type="application/json" id="' . $this->e($id) . '">' . $json . '</script>';
    }

    public function csrf(): string
    {
        return '<input type="hidden" name="_csrf" value="' . $this->e(Csrf::jeton()) . '">';
    }

    public function date(string $date, bool $enEntier = false): string
    {
        [$annee, $mois, $jour] = array_map('intval', explode('-', substr($date, 0, 10)));
        return ($jour === 1 ? '1er' : $jour) . ' ' . ($enEntier ? self::MOIS_ENTIERS : self::MOIS)[$mois - 1] . ' ' . $annee;
    }

    public function nombre(int $n): string
    {
        return number_format($n, 0, ',', "\u{202F}");
    }

    public function poids(int $octets): string
    {
        $mo = $octets / 1048576;
        return $mo >= 1000 ? number_format($mo / 1024, 1, ',', '') . "\u{A0}Go" : ($mo >= 1 ? round($mo) . "\u{A0}Mo" : max(1, round($octets / 1024)) . "\u{A0}Ko");
    }

    /** « ESMA Plateau » → « ESMA » : le nom court écrit dans la pastille du dossier. */
    public function sigle(string $nom): string
    {
        $premier = explode(' ', trim($nom))[0];
        return mb_strlen($premier) <= 5 ? $premier : $this->initiales($nom);
    }

    public function pluriel(int $n, string $mot): string
    {
        return $this->nombre($n) . "\u{A0}" . $mot . ($n > 1 ? 's' : '');
    }

    public function initiales(string $nom): string
    {
        $mots = preg_split('/[\s\-]+/u', trim($nom)) ?: [''];
        return mb_strtoupper(mb_substr($mots[0], 0, 1) . (count($mots) > 1 ? mb_substr(end($mots), 0, 1) : ''));
    }

    public function ilYA(string $date): string
    {
        $secondes = max(0, time() - strtotime($date));
        return match (true) {
            $secondes < 3600 => 'il y a ' . max(1, intdiv($secondes, 60)) . ' min',
            $secondes < 86400 => 'il y a ' . intdiv($secondes, 3600) . ' h',
            $secondes < 172800 => 'hier',
            default => 'le ' . $this->date($date),
        };
    }
}
