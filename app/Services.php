<?php
declare(strict_types=1);

namespace EsmaPhotos;

use EsmaPhotos\Depots\AdminDepot;
use EsmaPhotos\Depots\DemandeDepot;
use EsmaPhotos\Depots\EtablissementDepot;
use EsmaPhotos\Depots\EvenementDepot;
use EsmaPhotos\Depots\PhotoDepot;
use EsmaPhotos\Depots\TacheDepot;
use EsmaPhotos\Depots\PushDepot;
use EsmaPhotos\Depots\VisageDepot;
use EsmaPhotos\Envoi\ServiceEnvoi;
use EsmaPhotos\Galerie\GestionPhotos;
use EsmaPhotos\Http\ErreurHttp;
use EsmaPhotos\Stockage\Stockage;
use EsmaPhotos\Stockage\StockageLocal;
use EsmaPhotos\Visages\MoteurVisages;
use EsmaPhotos\Visages\MoteurVisagesHttp;
use PDO;

/** Assemble une seule fois les objets partagés par les contrôleurs. */
final class Services
{
    public readonly Auth $auth;
    public readonly AdminDepot $admins;
    public readonly EtablissementDepot $etablissements;
    public readonly EvenementDepot $evenements;
    public readonly PhotoDepot $photos;
    public readonly TacheDepot $taches;
    public readonly DemandeDepot $demandes;
    public readonly Stockage $stockage;
    public readonly GestionPhotos $gestionPhotos;
    public readonly ServiceEnvoi $envoi;
    public readonly Vue $vue;
    public readonly VisageDepot $visages;
    public readonly MoteurVisages $moteurVisages;
    public readonly PushDepot $push;

    /** @param array{stockage:string, medias:string} $chemins */
    public function __construct(PDO $pdo, array $chemins, string $base, ?MoteurVisages $moteurVisages = null, string $clePush = '')
    {
        $this->auth = new Auth($pdo);
        $this->admins = new AdminDepot($pdo);
        $this->etablissements = new EtablissementDepot($pdo);
        $this->evenements = new EvenementDepot($pdo);
        $this->photos = new PhotoDepot($pdo);
        $this->taches = new TacheDepot($pdo);
        $this->demandes = new DemandeDepot($pdo);
        $this->stockage = new StockageLocal($chemins['stockage']);
        $this->gestionPhotos = new GestionPhotos($this->photos, $this->stockage, $chemins['medias']);
        $this->envoi = new ServiceEnvoi($pdo, $this->photos, $this->taches, $this->stockage, $chemins['stockage'] . '/temp');
        $this->vue = new Vue($base);
        $this->vue->partager('clePush', $clePush);
        $this->visages = new VisageDepot($pdo);
        $this->moteurVisages = $moteurVisages ?? new MoteurVisagesHttp();
        $this->push = new PushDepot($pdo);
    }

    public function evenement(string $id): array
    {
        return $this->evenements->trouver((int) $id) ?? throw new ErreurHttp(404, "Cet événement n'existe pas.");
    }

    public function photo(string $id): array
    {
        return $this->photos->trouver((int) $id) ?? throw new ErreurHttp(404, "Cette photo n'existe plus.");
    }
}
