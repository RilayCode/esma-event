<?php
declare(strict_types=1);

namespace EsmaPhotos\Controleurs;

use EsmaPhotos\Http\Reponse;
use EsmaPhotos\Http\Requete;
use EsmaPhotos\Services;

final class ConnexionControleur
{
    public const DUREE_SOUVENIR = 30 * 86400;

    public function __construct(private readonly Services $s)
    {
    }

    public function formulaire(): Reponse
    {
        if ($this->s->auth->estConnecte()) {
            return Reponse::redirection($this->s->vue->url('/admin'));
        }
        return $this->afficher();
    }

    public function connecter(Requete $requete): Reponse
    {
        $email = $requete->texte('email');
        $motDePasse = $requete->post['mot_de_passe'] ?? '';
        if (!$this->s->auth->connecter($email, is_string($motDePasse) ? $motDePasse : '')) {
            return $this->afficher(['email' => $email, 'erreur' => 'Email ou mot de passe incorrect. Après 5 essais, il faut attendre 15 minutes.'], 422);
        }
        if ($requete->texte('souvenir') === '1' && session_status() === PHP_SESSION_ACTIVE) {
            $cookie = session_get_cookie_params();
            unset($cookie['lifetime']);
            setcookie(session_name(), session_id(), ['expires' => time() + self::DUREE_SOUVENIR] + $cookie);
        }
        return Reponse::redirection($this->s->vue->url('/admin'));
    }

    public function deconnecter(): Reponse
    {
        $this->s->auth->deconnecter();
        return Reponse::redirection($this->s->vue->url('/admin/connexion'));
    }

    private function afficher(array $donnees = [], int $statut = 200): Reponse
    {
        return $this->s->vue->page('admin/gabarit-connexion', 'admin/connexion', $donnees + ['email' => '', 'erreur' => null], $statut);
    }
}
