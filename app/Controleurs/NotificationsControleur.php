<?php
declare(strict_types=1);

namespace EsmaPhotos\Controleurs;

use EsmaPhotos\Http\ErreurHttp;
use EsmaPhotos\Http\Reponse;
use EsmaPhotos\Http\Requete;
use EsmaPhotos\Services;
use PDOException;

/**
 * Abonnement aux notifications push, sans compte ni cookie (installation.js).
 * Le serveur enverra plus tard des messages à l'adresse donnée : elle doit appartenir à un vrai service de push,
 * pour qu'on ne puisse pas lui faire appeler n'importe quelle adresse.
 */
final class NotificationsControleur
{
    /** Google (Chrome, Android), Mozilla (Firefox), Apple (Safari, iPhone), Microsoft (Edge). */
    private const SERVICES = ['fcm.googleapis.com', 'android.googleapis.com', 'push.services.mozilla.com', 'push.apple.com', 'notify.windows.com'];

    public function __construct(private readonly Services $s)
    {
    }

    public function abonner(Requete $requete): Reponse
    {
        $donnees = $requete->json();
        $adresse = self::adresse($donnees['endpoint'] ?? null);
        $cles = is_array($donnees['keys'] ?? null) ? $donnees['keys'] : [];
        $p256dh = self::cle($cles['p256dh'] ?? null, 80, 100);
        $auth = self::cle($cles['auth'] ?? null, 16, 32);
        try {
            $this->s->push->abonner($adresse, $p256dh, $auth);
        } catch (PDOException) {
            throw new ErreurHttp(503, 'Les notifications ne sont pas encore prêtes.');
        }
        return new Reponse(204);
    }

    public function desabonner(Requete $requete): Reponse
    {
        try {
            $this->s->push->desabonner(self::adresse($requete->json()['endpoint'] ?? null));
        } catch (PDOException) {
            // Rien à retirer.
        }
        return new Reponse(204);
    }

    private static function adresse(mixed $adresse): string
    {
        if (!is_string($adresse) || strlen($adresse) > 1000 || parse_url($adresse, PHP_URL_SCHEME) !== 'https') {
            throw new ErreurHttp(422, 'Adresse de notification invalide.');
        }
        $hote = strtolower((string) parse_url($adresse, PHP_URL_HOST));
        foreach (self::SERVICES as $service) {
            if ($hote === $service || str_ends_with($hote, ".$service")) {
                return $adresse;
            }
        }
        throw new ErreurHttp(422, 'Adresse de notification invalide.');
    }

    private static function cle(mixed $cle, int $min, int $max): string
    {
        if (!is_string($cle) || !preg_match("/^[A-Za-z0-9_-]{{$min},{$max}}={0,2}$/", $cle)) {
            throw new ErreurHttp(422, 'Clé de notification invalide.');
        }
        return $cle;
    }
}
