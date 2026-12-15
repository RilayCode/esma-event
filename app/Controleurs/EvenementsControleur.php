<?php
declare(strict_types=1);

namespace EsmaPhotos\Controleurs;

use DateTimeImmutable;
use EsmaPhotos\Envoi\ServiceEnvoi;
use EsmaPhotos\Http\Reponse;
use EsmaPhotos\Http\Requete;
use EsmaPhotos\Services;

final class EvenementsControleur
{
    public function __construct(private readonly Services $s)
    {
    }

    public function accueil(Requete $requete): Reponse
    {
        $evenements = $this->s->evenements->lister();
        $total = static fn (string $cle): int => array_sum(array_column($evenements, $cle));
        return $this->page('evenements', 'Événements', [
            'evenements' => $evenements,
            'apercus' => $this->s->evenements->apercus(array_column($evenements, 'id')),
            'etablissements' => $this->s->etablissements->lister(),
            'recherche' => $requete->texte('q'),
            'chiffres' => [
                'publies' => count(array_filter($evenements, static fn (array $e): bool => $e['statut'] === 'publie')),
                'photos' => $total('nb_photos'),
                'en_attente' => $total('nb_en_attente'),
            ],
            'enCours' => array_values(array_filter($evenements, static fn (array $e): bool => $e['nb_en_attente'] > 0)),
        ]);
    }

    public function nouveau(): Reponse
    {
        return $this->formulaire(null, ['etablissement_id' => '', 'titre' => '', 'date' => '', 'heure' => '', 'description' => '']);
    }

    public function creer(Requete $requete): Reponse
    {
        [$saisie, $erreurs] = $this->lire($requete);
        if ($erreurs !== []) {
            return $this->formulaire(null, $saisie, $erreurs);
        }
        $id = $this->s->evenements->creer(
            (int) $saisie['etablissement_id'],
            $saisie['titre'],
            $saisie['date'],
            $saisie['description'] ?: null,
            $saisie['heure'] ?: null,
        );
        return Reponse::redirection($this->s->vue->url("/admin/evenements/$id/envoi"));
    }

    public function modifier(Requete $requete, array $params): Reponse
    {
        $ev = $this->s->evenement($params['id']);
        return $this->formulaire($ev, [
            'etablissement_id' => (string) $ev['etablissement_id'],
            'titre' => $ev['titre'],
            'date' => $ev['date_evenement'],
            'heure' => substr((string) $ev['heure'], 0, 5),
            'description' => (string) $ev['description'],
        ]);
    }

    public function enregistrer(Requete $requete, array $params): Reponse
    {
        $ev = $this->s->evenement($params['id']);
        [$saisie, $erreurs] = $this->lire($requete);
        if ($erreurs !== []) {
            return $this->formulaire($ev, $saisie, $erreurs);
        }
        $this->s->evenements->modifier($ev['id'], [
            'etablissement_id' => (int) $saisie['etablissement_id'],
            'titre' => $saisie['titre'],
            'date_evenement' => $saisie['date'],
            'heure' => $saisie['heure'] ?: null,
            'description' => $saisie['description'] ?: null,
        ]);
        return Reponse::redirection($this->s->vue->url("/admin/evenements/{$ev['id']}"));
    }

    public function envoi(Requete $requete, array $params): Reponse
    {
        $ev = $this->s->evenement($params['id']);
        return $this->page('envoi', 'Envoyer les photos', [
            'ev' => $ev,
            'apercus' => $this->s->evenements->apercus([$ev['id']])[$ev['id']] ?? [],
            'tailleMorceau' => ServiceEnvoi::TAILLE_MORCEAU,
            'tailleMax' => ServiceEnvoi::TAILLE_MAX,
        ]);
    }

    public function suivi(Requete $requete, array $params): Reponse
    {
        $ev = $this->s->evenement($params['id']);
        return $this->page('suivi', $ev['titre'], ['ev' => $ev, 'etat' => (new PhotosControleur($this->s))->decrire($ev)]);
    }

    /** @return array{0: array<string,string>, 1: array<string,string>} saisie et erreurs par champ */
    private function lire(Requete $requete): array
    {
        $saisie = [];
        foreach (['etablissement_id', 'titre', 'date', 'heure', 'description'] as $champ) {
            $saisie[$champ] = $requete->texte($champ);
        }
        $erreurs = [];
        if (!$this->s->etablissements->existe((int) $saisie['etablissement_id'])) {
            $erreurs['etablissement_id'] = 'Choisis un établissement.';
        }
        if ($saisie['titre'] === '' || mb_strlen($saisie['titre']) > 160) {
            $erreurs['titre'] = 'Donne un titre (160 caractères au plus).';
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $saisie['date']);
        if ($date === false || $date->format('Y-m-d') !== $saisie['date']) {
            $erreurs['date'] = 'Choisis une date valable.';
        }
        if ($saisie['heure'] !== '' && !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $saisie['heure'])) {
            $erreurs['heure'] = 'Heure attendue : 19:00.';
        }
        if (mb_strlen($saisie['description']) > 600) {
            $erreurs['description'] = '600 caractères au plus.';
        }
        return [$saisie, $erreurs];
    }

    private function formulaire(?array $ev, array $saisie, array $erreurs = []): Reponse
    {
        return $this->page('formulaire', $ev === null ? 'Nouvel événement' : "Modifier l'événement", [
            'ev' => $ev,
            'saisie' => $saisie,
            'erreurs' => $erreurs,
            'etablissements' => $this->s->etablissements->lister(),
            'apercus' => $ev === null ? [] : $this->s->evenements->apercus([$ev['id']])[$ev['id']] ?? [],
        ], $erreurs === [] ? 200 : 422);
    }

    private function page(string $vue, string $titre, array $donnees, int $statut = 200): Reponse
    {
        return $this->s->vue->page('admin/gabarit', "admin/$vue", $donnees + ['titre' => $titre, 'rubrique' => 'evenements', 'script' => $vue], $statut);
    }
}
