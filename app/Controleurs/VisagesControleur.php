<?php
declare(strict_types=1);

namespace EsmaPhotos\Controleurs;

use EsmaPhotos\Http\ErreurHttp;
use EsmaPhotos\Http\Reponse;
use EsmaPhotos\Http\Requete;
use EsmaPhotos\Services;
use EsmaPhotos\Visages\MoteurIndisponible;
use EsmaPhotos\Visages\SelfieRefuse;

/**
 * « Me retrouver » : un selfie, et les photos publiées où l'étudiant apparaît.
 * Le selfie arrive en JSON (pas en fichier envoyé) : PHP ne l'écrit donc jamais sur le disque, il le transmet au moteur.
 */
final class VisagesControleur
{
    private const IMAGES_MAX = 3;
    private const OCTETS_MAX_IMAGE = 3 * 1024 * 1024;

    public function __construct(private readonly Services $s)
    {
    }

    public function page(Requete $requete): Reponse
    {
        return $this->pageSelfie($requete, 'recherche');
    }

    public function pageRetrait(Requete $requete): Reponse
    {
        return $this->pageSelfie($requete, 'retrait');
    }

    public function rechercher(Requete $requete): Reponse
    {
        $images = $this->debut($requete);
        $evenement = null;
        if (is_string($slug = $requete->json()['evenement'] ?? null) && $slug !== '') {
            $evenement = $this->s->evenements->trouverPublie($slug);
        }
        try {
            $resultat = $this->s->moteurVisages->rechercher($images);
        } catch (SelfieRefuse $e) {
            return Reponse::json(['erreur' => $e->raison], 422);
        } catch (MoteurIndisponible) {
            return $this->indisponible();
        }
        $sures = $this->s->visages->photosVisibles($resultat['sures'], $evenement['id'] ?? null);
        $possibles = $this->s->visages->photosVisibles($resultat['possibles'], $evenement['id'] ?? null);
        return Reponse::json([
            'total' => count($sures),
            'evenements' => $this->parEvenement($sures),
            'possibles' => array_map($this->photo(...), $possibles),
        ]);
    }

    public function retirer(Requete $requete): Reponse
    {
        $images = $this->debut($requete);
        if (($requete->json()['accord'] ?? false) !== true) {
            throw new ErreurHttp(422, 'Coche la case pour accepter que l’école garde l’empreinte qui t’exclut de la recherche.');
        }
        try {
            $resultat = $this->s->moteurVisages->retirer($images);
        } catch (SelfieRefuse $e) {
            return Reponse::json(['erreur' => $e->raison], 422);
        } catch (MoteurIndisponible) {
            return $this->indisponible();
        }
        return Reponse::json(['photos' => $this->s->visages->retirer($resultat['visages'], $resultat['empreintes'])]);
    }

    public function basculer(Requete $requete): Reponse
    {
        $active = $requete->texte('active') === '1';
        $this->s->visages->activer($active);
        $_SESSION['message'] = [
            'texte' => $active
                ? 'Recherche par visage ouverte. Les photos déjà publiées sont analysées en arrière-plan.'
                : 'Recherche par visage fermée. La galerie reste accessible.',
            'ok' => true,
        ];
        return Reponse::redirection($this->s->vue->url('/admin/reglages'));
    }

    private function pageSelfie(Requete $requete, string $mode): Reponse
    {
        $active = $this->s->visages->active();
        $evenement = $requete->texte('evenement') !== '' ? $this->s->evenements->trouverPublie($requete->texte('evenement')) : null;
        // Un jeton propre à ce navigateur, gardé dans la session : il sert à la limite de 5 recherches par heure.
        $_SESSION['visage_navigateur'] ??= bin2hex(random_bytes(16));
        $page = $this->s->vue->page('public/gabarit', 'public/me-retrouver', [
            'titre' => $mode === 'retrait' ? 'Ne plus apparaître' : 'Me retrouver',
            'rubrique' => $mode === 'retrait' ? 'vie-privee' : 'me-retrouver',
            'script' => $active ? 'selfie' : null,
            'mode' => $mode,
            'active' => $active,
            'evenement' => $evenement,
            'derniere' => $this->s->evenements->dernierePublication(),
        ]);
        if (!$active) {
            return $page;
        }
        // Le maillage du visage en direct tourne en WebAssembly (assets/vendor/mediapipe) : permis sur cette page seulement.
        $entetes = $page->entetes;
        $entetes['Content-Security-Policy'] = str_replace("script-src 'self'", "script-src 'self' 'wasm-unsafe-eval'", $entetes['Content-Security-Policy']);
        return new Reponse($page->statut, $page->corps, $entetes);
    }

    /** Ce que les deux appels ont en commun : interrupteur, limite, et images valables. @return list<string> */
    private function debut(Requete $requete): array
    {
        if (!$this->s->visages->active()) {
            throw new ErreurHttp(403, 'La recherche par visage n’est pas ouverte.');
        }
        $navigateur = $_SESSION['visage_navigateur'] ?? null;
        if (!is_string($navigateur)) {
            throw new ErreurHttp(419, 'Ta session a expiré. Recharge la page, puis recommence.');
        }
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        if (($minutes = $this->s->visages->attente($navigateur, $ip)) > 0) {
            throw new ErreurHttp(429, "Tu as fait beaucoup de recherches. Réessaie dans $minutes min.");
        }

        $brutes = $requete->json()['images'] ?? null;
        if (!is_array($brutes) || $brutes === [] || count($brutes) > self::IMAGES_MAX) {
            throw new ErreurHttp(422, 'Selfie illisible. Réessaie.');
        }
        $images = [];
        foreach ($brutes as $brute) {
            // « data:image/jpeg;base64,… » ou base64 seul.
            $octets = is_string($brute) ? base64_decode(preg_replace('#^data:image/\w+;base64,#', '', $brute), true) : false;
            if ($octets === false || $octets === '' || strlen($octets) > self::OCTETS_MAX_IMAGE) {
                throw new ErreurHttp(422, 'Selfie illisible. Réessaie.');
            }
            $images[] = $octets;
        }
        $this->s->visages->noterRecherche($navigateur, $ip);
        return $images;
    }

    private function indisponible(): Reponse
    {
        return Reponse::json(['erreur' => 'indisponible'], 503);
    }

    /** Regroupe par événement, le plus récent d'abord. */
    private function parEvenement(array $photos): array
    {
        $groupes = [];
        foreach ($photos as $photo) {
            $groupes[$photo['evenement_id']] ??= [
                'titre' => $photo['titre'],
                'slug' => $photo['slug'],
                'lien' => $this->s->vue->url('/evenements/' . rawurlencode($photo['slug'])),
                'zip' => $this->s->vue->url('/evenements/' . rawurlencode($photo['slug']) . '/zip'),
                'date' => $photo['date_evenement'],
                'jour' => substr($this->s->vue->date($photo['date_evenement']), 0, -5),
                'etablissement' => $photo['etablissement'],
                'photos' => [],
            ];
            $groupes[$photo['evenement_id']]['photos'][] = $this->photo($photo);
        }
        usort($groupes, static fn (array $a, array $b): int => [$b['date'], $a['titre']] <=> [$a['date'], $b['titre']]);
        foreach ($groupes as &$groupe) {
            unset($groupe['date']);
        }
        return $groupes;
    }

    private function photo(array $photo): array
    {
        return [
            'uuid' => $photo['uuid'],
            'miniature' => $this->s->vue->media($photo['evenement_id'], $photo['uuid'], 'm'),
            'ecran' => $this->s->vue->media($photo['evenement_id'], $photo['uuid'], 'e'),
            'page' => $this->s->vue->url('/evenements/' . rawurlencode($photo['slug'])),
            'lien' => $this->s->vue->url('/evenements/' . rawurlencode($photo['slug'])) . '#photo-' . $photo['uuid'],
            'titre' => $photo['titre'],
            'poids' => (int) $photo['poids'],
            'couleur' => $photo['couleur_attente'] ?? '#eae2d6',
            'ratio' => $photo['largeur'] && $photo['hauteur'] ? round($photo['largeur'] / $photo['hauteur'], 4) : 1.5,
        ];
    }
}
