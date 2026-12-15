<?php
declare(strict_types=1);

namespace EsmaPhotos\Controleurs;

use EsmaPhotos\Depots\DemandeDepot;
use EsmaPhotos\Http\ErreurHttp;
use EsmaPhotos\Http\Reponse;
use EsmaPhotos\Http\Requete;
use EsmaPhotos\Services;

final class DemandesControleur
{
    public function __construct(private readonly Services $s)
    {
    }

    public function liste(Requete $requete): Reponse
    {
        $statut = $requete->texte('statut');
        $statut = in_array($statut, DemandeDepot::STATUTS, true) ? $statut : 'a_traiter';
        return $this->s->vue->page('admin/gabarit', 'admin/demandes', [
            'titre' => 'Demandes de retrait',
            'rubrique' => 'demandes',
            'script' => 'demandes',
            'onglet' => $statut,
            'comptes' => $this->s->demandes->compter(),
            'demandes' => $this->s->demandes->lister($statut),
        ]);
    }

    public function decider(Requete $requete, array $params): Reponse
    {
        $demande = $this->s->demandes->trouver((int) $params['id']) ?? throw new ErreurHttp(404, "Cette demande n'existe plus.");
        switch ($requete->texte('decision')) {
            case 'accepter':
                $this->s->gestionPhotos->masquer($this->s->photo((string) $demande['photo_id']));
                $this->s->demandes->accepterPourPhoto($demande['photo_id']);
                break;
            case 'refuser':
                $this->s->demandes->refuser($demande['id']);
                break;
            default:
                throw new ErreurHttp(422, 'Décision inconnue.');
        }
        return Reponse::json(['comptes' => $this->s->demandes->compter()]);
    }
}
