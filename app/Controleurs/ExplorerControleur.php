<?php
declare(strict_types=1);

namespace EsmaPhotos\Controleurs;

use EsmaPhotos\Http\ErreurHttp;
use EsmaPhotos\Http\Reponse;
use EsmaPhotos\Http\Requete;
use EsmaPhotos\Services;
use EsmaPhotos\Visages\MoteurIndisponible;

/**
 * « Explorer davantage » sous une photo en grand, page après page au fil du défilement :
 * 1. les autres photos de la personne (le plus grand visage, ou celui qu'on a touché), trouvées par la reconnaissance faciale ;
 * 2. puis, quand il n'y en a plus, d'autres photos « dans le même style » : même événement, même établissement, puis le reste.
 */
final class ExplorerControleur
{
    public const PAR_PAGE = 24;
    public const FIL_PAR_PAGE = 30;

    public function __construct(private readonly Services $s)
    {
    }

    public function semblables(Requete $requete, array $params): Reponse
    {
        $depart = $this->s->photos->pourExplorer($params['uuid'])
            ?? throw new ErreurHttp(404, "Cette photo n'est plus disponible.");
        $page = max(0, min(200, (int) ($requete->get['page'] ?? 0)));
        $demande = isset($requete->get['visage']) ? (int) $requete->get['visage'] : null;

        // La recherche par visage fermée : pas de visages, seulement le même style.
        $visages = $this->s->visages->active() ? $this->s->visages->surLaPhoto((int) $depart['id']) : [];
        $choisi = null;
        foreach ($visages as $visage) {
            if ($demande === null || $visage['id'] === $demande) {
                $choisi = $visage['id'];
                break;
            }
        }
        $personne = $this->personne($choisi, (int) $depart['id']);

        $debut = $page * self::PAR_PAGE;
        $dePersonne = array_slice($personne, $debut, self::PAR_PAGE);
        $reste = self::PAR_PAGE - count($dePersonne);
        $autres = $reste > 0
            ? $this->s->photos->auHasard($depart, array_column($personne, 'id'), max(0, $debut - count($personne)), $reste + 1)
            : [];
        $suite = $debut + self::PAR_PAGE < count($personne) || count($autres) > $reste;

        return Reponse::json([
            'visages' => $visages,
            'visage' => $choisi,
            'personne' => count($personne),
            'photos' => [
                ...array_map(fn (array $p): array => $this->photo($p) + ['personne' => true], $dePersonne),
                ...array_map(fn (array $p): array => $this->photo($p) + ['personne' => false], array_slice($autres, 0, max(0, $reste))),
            ],
            'suite' => $suite,
        ]);
    }

    /** GET /fil?page=&evenement= : la suite du fil de l'accueil, au fil du défilement. */
    public function fil(Requete $requete): Reponse
    {
        $slug = $requete->texte('evenement');
        $ev = $slug !== '' ? $this->s->evenements->trouverPublie($slug) : null;
        return Reponse::json($this->pageDuFil($ev, max(0, min(500, (int) ($requete->get['page'] ?? 0)))));
    }

    /** Une page du fil : tout le site, ou un seul événement. La première est aussi posée dans la page d'accueil. */
    public function pageDuFil(?array $evenement, int $page): array
    {
        $photos = $this->s->photos->fil($evenement ? (int) $evenement['id'] : null, date('Y-m-d'), $page * self::FIL_PAR_PAGE, self::FIL_PAR_PAGE + 1);
        return [
            'photos' => array_map($this->photo(...), array_slice($photos, 0, self::FIL_PAR_PAGE)),
            'suite' => count($photos) > self::FIL_PAR_PAGE,
        ];
    }

    /** Les photos visibles de la personne, de la plus ressemblante à la moins, sans la photo de départ. */
    private function personne(?int $visage, int $photoId): array
    {
        if ($visage === null) {
            return [];
        }
        try {
            $trouvees = $this->s->moteurVisages->semblables($visage);
        } catch (MoteurIndisponible) {
            return [];
        }
        $trouvees = array_values(array_filter($trouvees, static fn (array $t): bool => $t['photo_id'] !== $photoId));
        return $this->s->visages->photosVisibles($trouvees);
    }

    private function photo(array $photo): array
    {
        $page = $this->s->vue->url('/evenements/' . rawurlencode($photo['slug']));
        return [
            'uuid' => $photo['uuid'],
            'miniature' => $this->s->vue->media((int) $photo['evenement_id'], $photo['uuid'], 'm'),
            'ecran' => $this->s->vue->media((int) $photo['evenement_id'], $photo['uuid'], 'e'),
            'page' => $page,
            'lien' => $page . '#photo-' . $photo['uuid'],
            'titre' => $photo['titre'],
            'poids' => (int) $photo['poids'],
            'couleur' => $photo['couleur_attente'] ?? '#eae2d6',
            'fond' => $photo['couleur_attente'] ?? '#eae2d6',
            'ratio' => $photo['largeur'] && $photo['hauteur'] ? round($photo['largeur'] / $photo['hauteur'], 4) : 1.5,
        ];
    }
}
