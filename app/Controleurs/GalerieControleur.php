<?php
declare(strict_types=1);

namespace EsmaPhotos\Controleurs;

use EsmaPhotos\Galerie\ArchiveZip;
use EsmaPhotos\Galerie\GestionPhotos;
use EsmaPhotos\Http\ErreurHttp;
use EsmaPhotos\Http\Reponse;
use EsmaPhotos\Http\Requete;
use EsmaPhotos\Services;

/** Le site des étudiants : ouvert à tous, sans compte. Seuls les événements publiés existent ici. */
final class GalerieControleur
{
    public const PHOTOS_PAR_ARCHIVE = 100;
    private const DEMANDES_PAR_PHOTO = 3;
    public const NOUVEAUTES = 20;

    public function __construct(private readonly Services $s)
    {
    }

    /**
     * L'accueil façon Pinterest : les photos de tous les événements en mosaïque, chargées au fil du défilement
     * (js/public/accueil.js, GET /fil), et une pastille par événement pour n'en garder qu'un.
     */
    public function accueil(Requete $requete): Reponse
    {
        $evenements = $this->s->evenements->publies();
        // « Affichage par événement » : les dossiers d'origine, une carte par événement.
        $dossiers = $requete->texte('vue') === 'dossiers';
        $slug = $dossiers ? '' : $requete->texte('evenement');
        $choisi = null;
        foreach ($evenements as $ev) {
            if ($ev['slug'] === $slug) {
                $choisi = $ev;
            }
        }
        return $this->page('accueil', $choisi['titre'] ?? 'Événements', [
            'rubrique' => 'evenements',
            'evenements' => $evenements,
            'apercus' => $this->s->evenements->apercus(array_column($evenements, 'id')),
            'choisi' => $choisi,
            'dossiers' => $dossiers,
            'fil' => $evenements === [] || $dossiers ? ['photos' => [], 'suite' => false] : (new ExplorerControleur($this->s))->pageDuFil($choisi, 0),
            'ecoles' => count(array_unique(array_column($evenements, 'etablissement_slug'))),
        ]);
    }

    public function evenement(Requete $requete, array $params): Reponse
    {
        $ev = $this->publie($params['slug']);
        return $this->page('evenement', $ev['titre'], [
            'rubrique' => 'evenements',
            'script' => 'evenement',
            'ev' => $ev,
            'photos' => $this->s->photos->publiques($ev['id']),
            'apercus' => $this->s->evenements->apercus([$ev['id']])[$ev['id']] ?? [],
            'maximum' => self::PHOTOS_PAR_ARCHIVE,
        ]);
    }

    public function nouveautes(): Reponse
    {
        // Le fil lui-même est partagé à toutes les pages publiques (Application) : la page le montre en entier.
        return $this->page('nouveautes', 'Nouveautés', ['rubrique' => 'nouveautes', 'script' => 'nouveautes']);
    }

    /** La liste vient de la mémoire du navigateur : le serveur ne sait pas qui a téléchargé quoi. */
    public function mesPhotos(): Reponse
    {
        return $this->page('mes-photos', 'Mes photos', ['rubrique' => 'mes-photos', 'script' => 'mes-photos']);
    }

    public function viePrivee(): Reponse
    {
        return $this->page('vie-privee', 'Vie privée', ['rubrique' => 'vie-privee']);
    }

    public function original(Requete $requete, array $params): Reponse
    {
        $photo = $this->photo($params['uuid']);
        $cle = GestionPhotos::cleOriginal($photo);
        if (!$this->s->stockage->existe($cle)) {
            throw new ErreurHttp(404, 'Le fichier de cette photo est introuvable. Préviens l’équipe de l’école.');
        }
        $stockage = $this->s->stockage;
        return $this->telechargement(
            self::nomFichier($photo),
            $photo['extension'] === 'png' ? 'image/png' : 'image/jpeg',
            $stockage->taille($cle),
            static function () use ($stockage, $cle): void {
                fpassthru($stockage->ouvrirLecture($cle));
            },
        );
    }

    /** Soit une sélection (« photos » : identifiants séparés par des virgules), soit un « lot » de cent photos. */
    public function zip(Requete $requete, array $params): Reponse
    {
        $ev = $this->publie($params['slug']);
        $photos = $this->s->photos->publiques($ev['id']);
        $nom = "ESMA-{$ev['slug']}";
        if (($lot = (int) $requete->texte('lot')) > 0) {
            if (count($photos) > self::PHOTOS_PAR_ARCHIVE) {
                $nom .= "-partie-$lot";
            }
            $photos = array_slice($photos, ($lot - 1) * self::PHOTOS_PAR_ARCHIVE, self::PHOTOS_PAR_ARCHIVE);
        } else {
            $demandees = array_filter(explode(',', $requete->texte('photos')));
            if (count($demandees) > self::PHOTOS_PAR_ARCHIVE) {
                throw new ErreurHttp(422, 'Choisis au plus ' . self::PHOTOS_PAR_ARCHIVE . ' photos à la fois.');
            }
            $photos = array_filter($photos, static fn (array $p): bool => in_array($p['uuid'], $demandees, true));
        }

        return $this->archive($nom, array_map(static fn (array $p): array => $p + ['slug' => $ev['slug']], $photos), 'Reviens à l’événement et choisis-en au moins une.');
    }

    /** Le dossier « Résultats de recherche » : des photos de plusieurs événements dans une seule archive. */
    public function zipRecherche(Requete $requete): Reponse
    {
        $demandees = array_values(array_unique(array_filter(explode(',', $requete->texte('photos')))));
        if (count($demandees) > self::PHOTOS_PAR_ARCHIVE) {
            throw new ErreurHttp(422, 'Choisis au plus ' . self::PHOTOS_PAR_ARCHIVE . ' photos à la fois.');
        }
        return $this->archive('ESMA-mes-photos-retrouvees', $this->s->photos->publiquesParUuid($demandees), 'Reviens aux résultats et choisis-en au moins une.');
    }

    /** @param list<array> $photos avec le slug de leur événement */
    private function archive(string $nom, array $photos, string $conseil): Reponse
    {
        $fichiers = [];
        foreach ($photos as $photo) {
            $cle = GestionPhotos::cleOriginal($photo);
            if ($this->s->stockage->existe($cle)) {
                $fichiers[] = ['nom' => self::nomFichier($photo), 'cle' => $cle, 'taille' => $this->s->stockage->taille($cle)];
            }
        }
        if ($fichiers === []) {
            throw new ErreurHttp(422, "Aucune photo à télécharger. $conseil");
        }
        $archive = new ArchiveZip($this->s->stockage, $fichiers);
        return $this->telechargement("$nom.zip", 'application/zip', $archive->taille(), $archive->ecrire(...));
    }

    public function formulaireRetrait(Requete $requete, array $params): Reponse
    {
        return $this->page('retrait', 'Retirer une photo', [
            'photo' => $this->photo($params['uuid']),
            'envoyee' => $requete->texte('envoyee') === '1',
        ]);
    }

    public function demanderRetrait(Requete $requete, array $params): Reponse
    {
        $photo = $this->photo($params['uuid']);
        // « site » est invisible à l'écran : seul un robot le remplit. Au-delà de trois demandes, l'équipe est déjà prévenue.
        if ($requete->texte('site') === '' && $this->s->demandes->enAttentePourPhoto($photo['id']) < self::DEMANDES_PAR_PHOTO) {
            $this->s->demandes->creer(
                $photo['id'],
                mb_substr($requete->texte('motif'), 0, 600) ?: null,
                mb_substr($requete->texte('contact'), 0, 190) ?: null,
            );
        }
        return Reponse::redirection($this->s->vue->url("/photos/{$photo['uuid']}/retrait?envoyee=1"));
    }

    private function page(string $vue, string $titre, array $donnees): Reponse
    {
        return $this->s->vue->page('public/gabarit', "public/$vue", ['titre' => $titre, 'derniere' => $this->s->evenements->dernierePublication()] + $donnees);
    }

    private function publie(string $slug): array
    {
        return $this->s->evenements->trouverPublie($slug) ?? throw new ErreurHttp(404, "Cet événement n'existe pas ou n'est pas encore publié.");
    }

    private function photo(string $uuid): array
    {
        return $this->s->photos->trouverPublique($uuid) ?? throw new ErreurHttp(404, "Cette photo n'est plus disponible.");
    }

    private static function nomFichier(array $photo): string
    {
        return sprintf('ESMA-%s-%03d.%s', $photo['slug'], $photo['numero'], $photo['extension']);
    }

    private function telechargement(string $nom, string $type, int $taille, \Closure $ecrire): Reponse
    {
        return new Reponse(200, static function () use ($ecrire): void {
            // Un gros téléchargement sur une petite connexion peut durer bien plus que les 30 secondes habituelles.
            set_time_limit(0);
            $ecrire();
        }, [
            'Content-Type' => $type,
            'Content-Length' => (string) $taille,
            'Content-Disposition' => "attachment; filename=\"$nom\"",
            'Cache-Control' => 'private, no-cache',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
