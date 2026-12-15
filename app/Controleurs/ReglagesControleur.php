<?php
declare(strict_types=1);

namespace EsmaPhotos\Controleurs;

use EsmaPhotos\Depots\AdminDepot;
use EsmaPhotos\Http\Reponse;
use EsmaPhotos\Http\Requete;
use EsmaPhotos\Services;

final class ReglagesControleur
{
    public function __construct(private readonly Services $s)
    {
    }

    public function page(): Reponse
    {
        $message = $_SESSION['message'] ?? null;
        unset($_SESSION['message']);
        return $this->s->vue->page('admin/gabarit', 'admin/reglages', [
            'titre' => 'Réglages',
            'rubrique' => 'reglages',
            'script' => 'reglages',
            'message' => $message,
            'admins' => $this->s->admins->lister(),
            'etablissements' => $this->s->etablissements->lister(),
            'rechercheVisage' => $this->s->visages->etat() + ['service' => $this->s->moteurVisages->etat()],
        ]);
    }

    public function ajouterAdmin(Requete $requete): Reponse
    {
        $nom = $requete->texte('nom');
        $email = $requete->texte('email');
        $motDePasse = $this->motDePasse($requete, 'mot_de_passe');
        if ($nom === '' || mb_strlen($nom) > 120 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return $this->retour('Donne un nom et un email valables.', false);
        }
        if (strlen($motDePasse) < AdminDepot::LONGUEUR_MOT_DE_PASSE) {
            return $this->retour('Le mot de passe doit avoir au moins 10 caractères.', false);
        }
        return $this->s->admins->creer($nom, $email, $motDePasse)
            ? $this->retour("$nom peut maintenant se connecter.")
            : $this->retour('Cet email a déjà un compte.', false);
    }

    public function retirerAdmin(Requete $requete, array $params): Reponse
    {
        if ((int) $params['id'] === $this->s->auth->admin()['id']) {
            return $this->retour('Tu ne peux pas retirer ton propre compte.', false);
        }
        $this->s->admins->retirer((int) $params['id']);
        return $this->retour('Compte retiré.');
    }

    public function changerMotDePasse(Requete $requete): Reponse
    {
        $id = $this->s->auth->admin()['id'];
        $nouveau = $this->motDePasse($requete, 'nouveau');
        if (!$this->s->admins->verifierMotDePasse($id, $this->motDePasse($requete, 'ancien'))) {
            return $this->retour("L'ancien mot de passe n'est pas le bon.", false);
        }
        if (strlen($nouveau) < AdminDepot::LONGUEUR_MOT_DE_PASSE) {
            return $this->retour('Le mot de passe doit avoir au moins 10 caractères.', false);
        }
        $this->s->admins->changerMotDePasse($id, $nouveau);
        return $this->retour('Mot de passe changé.');
    }

    public function ajouterEtablissement(Requete $requete): Reponse
    {
        $nom = $requete->texte('nom');
        if ($nom === '' || mb_strlen($nom) > 120) {
            return $this->retour("Donne le nom de l'établissement.", false);
        }
        return $this->s->etablissements->creer($nom)
            ? $this->retour("$nom est ajouté.")
            : $this->retour('Cet établissement existe déjà.', false);
    }

    public function modifierEtablissement(Requete $requete, array $params): Reponse
    {
        $id = (int) $params['id'];
        if ($requete->texte('supprimer') === '1') {
            return $this->s->etablissements->supprimer($id)
                ? $this->retour('Établissement supprimé.')
                : $this->retour('Des événements sont rattachés à cet établissement : il reste en place.', false);
        }
        $nom = $requete->texte('nom');
        if ($nom === '' || mb_strlen($nom) > 120) {
            return $this->retour("Donne le nom de l'établissement.", false);
        }
        $this->s->etablissements->renommer($id, $nom);
        return $this->retour('Nom enregistré.');
    }

    /** Un mot de passe n'est jamais rogné : les espaces comptent. */
    private function motDePasse(Requete $requete, string $champ): string
    {
        $valeur = $requete->post[$champ] ?? '';
        return is_string($valeur) ? $valeur : '';
    }

    private function retour(string $texte, bool $ok = true): Reponse
    {
        $_SESSION['message'] = ['texte' => $texte, 'ok' => $ok];
        return Reponse::redirection($this->s->vue->url('/admin/reglages'));
    }
}
