<?php
declare(strict_types=1);

namespace EsmaPhotos;

use EsmaPhotos\Controleurs\ConnexionControleur;
use EsmaPhotos\Controleurs\DemandesControleur;
use EsmaPhotos\Controleurs\EvenementsControleur;
use EsmaPhotos\Controleurs\ExplorerControleur;
use EsmaPhotos\Controleurs\NotificationsControleur;
use EsmaPhotos\Controleurs\GalerieControleur;
use EsmaPhotos\Controleurs\PhotosControleur;
use EsmaPhotos\Controleurs\ReglagesControleur;
use EsmaPhotos\Controleurs\VisagesControleur;
use EsmaPhotos\Http\ErreurHttp;
use EsmaPhotos\Http\Reponse;
use EsmaPhotos\Http\Requete;
use EsmaPhotos\Http\Routeur;
use EsmaPhotos\Visages\MoteurVisages;
use PDO;

final class Application
{
    private readonly Services $services;
    private readonly Routeur $routeur;

    /** @param array{stockage:string, medias:string} $chemins */
    public function __construct(PDO $pdo, array $chemins, string $base, ?MoteurVisages $moteurVisages = null, string $clePush = '')
    {
        $this->services = new Services($pdo, $chemins, $base, $moteurVisages, $clePush);
        $this->routeur = $this->routes();
    }

    public function traiter(Requete $requete): Reponse
    {
        try {
            $reserve = $this->estReserve($requete->chemin);
            if ($reserve && !$this->services->auth->estConnecte()) {
                if ($requete->estApi()) {
                    throw new ErreurHttp(401, 'Ta session a expiré. Reconnecte-toi pour continuer.');
                }
                return Reponse::redirection($this->services->vue->url('/admin/connexion'));
            }
            $route = $this->routeur->resoudre($requete->methode, $requete->chemin)
                ?? throw new ErreurHttp(404, "Cette page n'existe pas.");
            // Le ZIP ne fait que lire des photos publiques : il n'y a rien à protéger, et la galerie reste sans cookie.
            // L'abonnement aux notifications non plus : un autre site ne pourrait abonner que ses propres appareils.
            if ($requete->methode === 'POST' && !str_ends_with($requete->chemin, '/zip') && !str_starts_with($requete->chemin, '/notifications/')) {
                Csrf::verifier($requete->jeton());
            }
            if ($reserve && !$requete->estApi()) {
                $this->services->vue->partager('admin', $this->services->auth->admin());
                $this->services->vue->partager('nbDemandes', $this->services->demandes->compter()['a_traiter']);
            }
            if (!$reserve && !$requete->estApi()) {
                // Les pages publiques savent si « Me retrouver » est ouvert (menu, vie privée, retrait).
                $this->services->vue->partager('rechercheVisage', $this->services->visages->active());
                // Le fil des nouveautés : chaque appareil en tire lui-même ses non-lues (badge, message d'arrivée).
                $this->services->vue->partager('notifications', $this->services->evenements->flux(GalerieControleur::NOUVEAUTES));
            }
            return ($route['action'])($requete, $route['params']);
        } catch (ErreurHttp $e) {
            return $this->reponseErreur($requete, $e->getCode(), $e->getMessage());
        }
    }

    public function reponseErreur(Requete $requete, int $statut, string $message): Reponse
    {
        if ($requete->estApi()) {
            return Reponse::json(['erreur' => $message], $statut);
        }
        return $this->services->vue->page('public/gabarit', 'public/erreur', [
            'titre' => 'Oups',
            'message' => $message,
            'retourAdmin' => $this->estReserve($requete->chemin),
        ], $statut);
    }

    private function estReserve(string $chemin): bool
    {
        return ($chemin === '/admin' || str_starts_with($chemin, '/admin/')) && $chemin !== '/admin/connexion';
    }

    private function routes(): Routeur
    {
        $s = $this->services;
        $galerie = new GalerieControleur($s);
        $connexion = new ConnexionControleur($s);
        $evenements = new EvenementsControleur($s);
        $photos = new PhotosControleur($s);
        $demandes = new DemandesControleur($s);
        $reglages = new ReglagesControleur($s);
        $visages = new VisagesControleur($s);
        $explorer = new ExplorerControleur($s);
        $notifications = new NotificationsControleur($s);

        $r = new Routeur();
        $r->ajouter('GET', '/', $galerie->accueil(...));
        $r->ajouter('GET', '/evenements/{slug}', $galerie->evenement(...));
        $r->ajouter('POST', '/evenements/{slug}/zip', $galerie->zip(...));
        $r->ajouter('GET', '/photos/{uuid}/original', $galerie->original(...));
        $r->ajouter('GET', '/fil', $explorer->fil(...));
        $r->ajouter('POST', '/notifications/abonnement', $notifications->abonner(...));
        $r->ajouter('POST', '/notifications/desabonnement', $notifications->desabonner(...));
        $r->ajouter('GET', '/photos/{uuid}/semblables', $explorer->semblables(...));
        $r->ajouter('GET', '/photos/{uuid}/retrait', $galerie->formulaireRetrait(...));
        $r->ajouter('POST', '/photos/{uuid}/retrait', $galerie->demanderRetrait(...));
        $r->ajouter('GET', '/mes-photos', $galerie->mesPhotos(...));
        $r->ajouter('GET', '/nouveautes', $galerie->nouveautes(...));
        $r->ajouter('GET', '/vie-privee', $galerie->viePrivee(...));
        $r->ajouter('GET', '/me-retrouver', $visages->page(...));
        $r->ajouter('GET', '/me-retrouver/ne-plus-apparaitre', $visages->pageRetrait(...));
        $r->ajouter('POST', '/me-retrouver/api/recherche', $visages->rechercher(...));
        $r->ajouter('POST', '/me-retrouver/zip', $galerie->zipRecherche(...));
        $r->ajouter('POST', '/me-retrouver/api/ne-plus-apparaitre', $visages->retirer(...));

        $r->ajouter('GET', '/admin/connexion', $connexion->formulaire(...));
        $r->ajouter('POST', '/admin/connexion', $connexion->connecter(...));
        $r->ajouter('POST', '/admin/deconnexion', $connexion->deconnecter(...));

        $r->ajouter('GET', '/admin', $evenements->accueil(...));
        $r->ajouter('GET', '/admin/evenements/nouveau', $evenements->nouveau(...));
        $r->ajouter('POST', '/admin/evenements/nouveau', $evenements->creer(...));
        $r->ajouter('GET', '/admin/evenements/{id}', $evenements->suivi(...));
        $r->ajouter('GET', '/admin/evenements/{id}/modifier', $evenements->modifier(...));
        $r->ajouter('POST', '/admin/evenements/{id}/modifier', $evenements->enregistrer(...));
        $r->ajouter('POST', '/admin/evenements/{id}/supprimer', $evenements->supprimer(...));
        $r->ajouter('GET', '/admin/evenements/{id}/envoi', $evenements->envoi(...));

        $r->ajouter('POST', '/admin/api/evenements/{id}/envois/preparer', $photos->preparerEnvoi(...));
        $r->ajouter('POST', '/admin/api/evenements/{id}/envois/morceau', $photos->recevoirMorceau(...));
        $r->ajouter('GET', '/admin/api/evenements/{id}/etat', $photos->etat(...));
        $r->ajouter('POST', '/admin/api/evenements/{id}/relancer', $photos->relancerErreurs(...));
        $r->ajouter('POST', '/admin/api/evenements/{id}/statut', $photos->changerStatutEvenement(...));
        $r->ajouter('POST', '/admin/api/evenements/{id}/couverture', $photos->definirCouverture(...));
        $r->ajouter('POST', '/admin/api/photos/{id}/{action}', $photos->agir(...));
        $r->ajouter('GET', '/admin/photos/{id}/miniature', $photos->miniature(...));
        $r->ajouter('GET', '/admin/photos/{id}/apercu', $photos->apercu(...));

        $r->ajouter('GET', '/admin/demandes', $demandes->liste(...));
        $r->ajouter('POST', '/admin/api/demandes/{id}', $demandes->decider(...));

        $r->ajouter('GET', '/admin/reglages', $reglages->page(...));
        $r->ajouter('POST', '/admin/reglages/admins', $reglages->ajouterAdmin(...));
        $r->ajouter('POST', '/admin/reglages/admins/{id}/retirer', $reglages->retirerAdmin(...));
        $r->ajouter('POST', '/admin/reglages/mot-de-passe', $reglages->changerMotDePasse(...));
        $r->ajouter('POST', '/admin/reglages/etablissements', $reglages->ajouterEtablissement(...));
        $r->ajouter('POST', '/admin/reglages/etablissements/{id}', $reglages->modifierEtablissement(...));
        $r->ajouter('POST', '/admin/reglages/recherche-visage', $visages->basculer(...));
        return $r;
    }
}
