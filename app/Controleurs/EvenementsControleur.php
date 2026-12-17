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
            'message' => $this->message(),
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
            return $this->depuisFenetre($requete) ? Reponse::json(['erreurs' => $erreurs], 422) : $this->formulaire(null, $saisie, $erreurs);
        }
        $id = $this->s->evenements->creer(
            (int) $saisie['etablissement_id'],
            $saisie['titre'],
            $saisie['date'],
            $saisie['description'] ?: null,
            $saisie['heure'] ?: null,
        );
        return $this->vers($requete, "/admin/evenements/$id/envoi");
    }

    public function modifier(Requete $requete, array $params): Reponse
    {
        $ev = $this->s->evenement($params['id']);
        return $this->formulaire($ev, $this->saisieDe($ev));
    }

    public function enregistrer(Requete $requete, array $params): Reponse
    {
        $ev = $this->s->evenement($params['id']);
        [$saisie, $erreurs] = $this->lire($requete);
        if ($erreurs !== []) {
            return $this->depuisFenetre($requete) ? Reponse::json(['erreurs' => $erreurs], 422) : $this->formulaire($ev, $saisie, $erreurs);
        }
        $this->s->evenements->modifier($ev['id'], [
            'etablissement_id' => (int) $saisie['etablissement_id'],
            'titre' => $saisie['titre'],
            'date_evenement' => $saisie['date'],
            'heure' => $saisie['heure'] ?: null,
            'description' => $saisie['description'] ?: null,
        ]);
        $_SESSION['message'] = ['texte' => 'Infos enregistrées.', 'ok' => true];
        return $this->vers($requete, "/admin/evenements/{$ev['id']}");
    }

    /** La fenêtre envoie « fenetre=1 » : elle attend du JSON, pas une page. */
    private function depuisFenetre(Requete $requete): bool
    {
        return $requete->texte('fenetre') === '1';
    }

    private function vers(Requete $requete, string $chemin): Reponse
    {
        $url = $this->s->vue->url($chemin);
        return $this->depuisFenetre($requete) ? Reponse::json(['vers' => $url]) : Reponse::redirection($url);
    }

    /** @return array<string,string> les champs du formulaire, remplis avec l'événement */
    private function saisieDe(array $ev): array
    {
        return [
            'etablissement_id' => (string) $ev['etablissement_id'],
            'titre' => $ev['titre'],
            'date' => $ev['date_evenement'],
            'heure' => substr((string) $ev['heure'], 0, 5),
            'description' => (string) $ev['description'],
        ];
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
        return $this->page('suivi', $ev['titre'], [
            'ev' => $ev,
            'message' => $this->message(),
            'etat' => (new PhotosControleur($this->s))->decrire($ev),
            'saisie' => $this->saisieDe($ev),
            'etablissements' => $this->s->etablissements->lister(),
        ]);
    }

    /** Suppression définitive : l'admin tape le mot « supprimer », et le serveur le vérifie aussi. */
    public function supprimer(Requete $requete, array $params): Reponse
    {
        $ev = $this->s->evenement($params['id']);
        if (mb_strtolower(trim($requete->texte('confirmation'))) !== 'supprimer') {
            $_SESSION['message'] = ['texte' => 'Tape le mot « supprimer » pour confirmer : rien n’a été supprimé.', 'ok' => false];
            return Reponse::redirection($this->s->vue->url("/admin/evenements/{$ev['id']}"));
        }
        // Une suppression commencée va au bout, même si l'admin ferme la page.
        ignore_user_abort(true);
        set_time_limit(0);
        // La base d'abord : une photo sans fichier serait pire qu'un fichier orphelin.
        $this->s->evenements->supprimer($ev['id']);
        $this->s->gestionPhotos->supprimerFichiers($ev['id']);
        $this->s->envoi->abandonner($ev['id']);
        $_SESSION['message'] = [
            'texte' => "« {$ev['titre']} » est supprimé" . ($ev['nb_photos'] > 0 ? ', avec ' . $this->s->vue->pluriel($ev['nb_photos'], 'photo') : '') . '.',
            'ok' => true,
        ];
        return Reponse::redirection($this->s->vue->url('/admin'));
    }

    /** Message laissé par l'action précédente, montré une seule fois. */
    private function message(): ?array
    {
        $message = $_SESSION['message'] ?? null;
        unset($_SESSION['message']);
        return $message;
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
