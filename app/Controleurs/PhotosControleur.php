<?php
declare(strict_types=1);

namespace EsmaPhotos\Controleurs;

use EsmaPhotos\Http\ErreurHttp;
use EsmaPhotos\Http\Reponse;
use EsmaPhotos\Http\Requete;
use EsmaPhotos\Services;

/** Envoi, suivi et actions sur les photos, appelés par le JavaScript de l'admin. */
final class PhotosControleur
{
    public function __construct(private readonly Services $s)
    {
    }

    public function preparerEnvoi(Requete $requete, array $params): Reponse
    {
        $ev = $this->s->evenement($params['id']);
        $fichiers = $requete->json()['fichiers'] ?? null;
        if (!is_array($fichiers) || count($fichiers) > 50 || array_filter($fichiers, 'is_array') !== $fichiers) {
            throw new ErreurHttp(400, 'Requête illisible.');
        }
        return Reponse::json(['fichiers' => $this->s->envoi->preparer($ev['id'], $fichiers)]);
    }

    public function recevoirMorceau(Requete $requete, array $params): Reponse
    {
        $ev = $this->s->evenement($params['id']);
        $morceau = $requete->fichiers['morceau'] ?? null;
        if (!is_array($morceau) || $morceau['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($morceau['tmp_name'])) {
            throw new ErreurHttp(400, 'Morceau non reçu.');
        }
        $resultat = $this->s->envoi->recevoirMorceau(
            $ev['id'],
            $requete->texte('sha1'),
            (int) $requete->texte('index'),
            (int) $requete->texte('total'),
            $morceau['tmp_name'],
        );
        return Reponse::json($resultat, isset($resultat['erreur']) ? 422 : 200);
    }

    public function etat(Requete $requete, array $params): Reponse
    {
        return Reponse::json($this->decrire($this->s->evenement($params['id'])));
    }

    public function decrire(array $ev): array
    {
        $vue = $this->s->vue;
        $compteurs = $this->s->photos->compterParStatut($ev['id']);
        return [
            'statut' => $ev['statut'],
            'couverture' => $ev['couverture_photo_id'],
            'compteurs' => $compteurs,
            'travailleur_arrete' => $compteurs['en_attente'] > 0 && $this->s->taches->travailleurArrete(),
            'photos' => array_map(static fn (array $p): array => [
                'id' => $p['id'],
                'numero' => $p['numero'],
                'nom' => $p['nom_origine'],
                'statut' => $p['statut'],
                'etape' => $p['etape'],
                'progression' => (int) $p['progression'],
                'erreur' => $p['message_erreur'],
                'couleur' => $p['couleur_attente'],
                'miniature_url' => match ($p['statut']) {
                    'traitee' => $vue->media($p['evenement_id'], $p['uuid'], 'm'),
                    'masquee' => $vue->url("/admin/photos/{$p['id']}/miniature"),
                    default => null,
                },
                'apercu_url' => in_array($p['statut'], ['en_attente', 'erreur'], true) ? $vue->url("/admin/photos/{$p['id']}/apercu") : null,
            ], $this->s->photos->suivre($ev['id'])),
        ];
    }

    public function relancerErreurs(Requete $requete, array $params): Reponse
    {
        $this->s->taches->relancerErreurs($this->s->evenement($params['id'])['id']);
        return $this->etat($requete, $params);
    }

    public function changerStatutEvenement(Requete $requete, array $params): Reponse
    {
        $ev = $this->s->evenement($params['id']);
        $statut = $requete->texte('statut');
        if (!in_array($statut, ['brouillon', 'publie'], true)) {
            throw new ErreurHttp(422, 'Statut inconnu.');
        }
        if ($statut === 'publie' && $ev['nb_traitees'] === 0) {
            throw new ErreurHttp(422, 'Attends au moins une photo traitée avant de publier.');
        }
        $this->s->evenements->changerStatut($ev['id'], $statut);
        return $this->etat($requete, $params);
    }

    public function definirCouverture(Requete $requete, array $params): Reponse
    {
        $ev = $this->s->evenement($params['id']);
        $photo = $this->s->photos->trouver((int) $requete->texte('photo_id'));
        if ($photo === null || $photo['evenement_id'] !== $ev['id'] || $photo['statut'] !== 'traitee') {
            throw new ErreurHttp(422, 'Choisis une photo traitée de cet événement.');
        }
        $this->s->evenements->definirCouverture($ev['id'], $photo['id']);
        return $this->etat($requete, $params);
    }

    public function agir(Requete $requete, array $params): Reponse
    {
        $photo = $this->s->photo($params['id']);
        match ($params['action']) {
            'masquer' => $this->s->gestionPhotos->masquer($photo),
            'afficher' => $this->s->gestionPhotos->afficher($photo),
            'supprimer' => $this->s->gestionPhotos->supprimer($photo),
            'relancer' => $photo['statut'] === 'erreur' ? $this->s->taches->relancer($photo['id']) : null,
            default => throw new ErreurHttp(404, 'Action inconnue.'),
        };
        return $this->etat($requete, ['id' => (string) $photo['evenement_id']]);
    }

    public function miniature(Requete $requete, array $params): Reponse
    {
        $flux = $this->s->gestionPhotos->ouvrirMiniature($this->s->photo($params['id']))
            ?? throw new ErreurHttp(404, 'Miniature absente.');
        return new Reponse(200, static function () use ($flux): void {
            fpassthru($flux);
        }, ['Content-Type' => 'image/webp', 'Cache-Control' => 'private, max-age=3600']);
    }

    public function apercu(Requete $requete, array $params): Reponse
    {
        $image = $this->s->gestionPhotos->apercuImmediat($this->s->photo($params['id']));
        return $image === null
            ? new Reponse(404, '', ['Cache-Control' => 'private, max-age=3600'])
            : new Reponse(200, $image, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, max-age=3600']);
    }
}
