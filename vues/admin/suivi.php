<header class="entete">
    <a class="retour" href="<?= $v->url('/admin') ?>">← Événements</a>
    <h1><?= $v->e($ev['titre']) ?> <span class="statut statut--<?= $ev['statut'] ?>" data-statut-evenement><?= $ev['statut'] === 'publie' ? 'Publié' : 'Brouillon' ?></span></h1>
</header>
<?php if ($message !== null): ?><p class="alerte<?= $message['ok'] ? ' alerte--ok' : '' ?>" role="status"><?= $v->e($message['texte']) ?></p><?php endif ?>
<?= $v->donnees('etat-initial', [
    'api' => $v->url("/admin/api/evenements/{$ev['id']}"),
    'apiPhotos' => $v->url('/admin/api/photos'),
    'connexion' => $v->url('/admin/connexion'),
    'etat' => $etat,
]) ?>
<div class="sous-entete">
    <p class="discret"><?= $v->e($ev['etablissement']) ?> · <?= $v->date($ev['date_evenement']) ?><?= $ev['heure'] ? ' à ' . substr($ev['heure'], 0, 5) : '' ?> · <a class="lien-orange" href="<?= $v->url("/admin/evenements/{$ev['id']}/modifier") ?>" data-fenetre="fenetre-evenement">Modifier les infos</a></p>
    <div class="sous-entete__actions">
        <a class="bouton bouton--creme" href="<?= $v->url("/evenements/{$ev['slug']}") ?>" target="_blank" data-voir-page <?= $ev['statut'] === 'publie' ? '' : 'hidden' ?>>Voir la page</a>
        <a class="bouton bouton--creme" href="<?= $v->url("/admin/evenements/{$ev['id']}/envoi") ?>">+&ensp;Ajouter des photos</a>
        <button class="bouton" data-publier><span>Publier</span> <img src="<?= $v->asset('img/connexion/chevron.svg') ?>" width="16" height="16" alt=""></button>
    </div>
</div>
<p class="alerte" data-travailleur-arrete role="alert" hidden>Les photos attendent mais le traitement ne tourne pas. Ouvre <code>outils/lancer-travailleur.bat</code> sur l’ordinateur du site et laisse sa fenêtre ouverte.</p>
<div class="compteurs">
    <section class="compteur compteur--ciel"><b data-compteur="traitee"></b><span>Traitées</span><div class="piste"><i data-piste></i></div></section>
    <section class="compteur compteur--orange"><b data-compteur="en_attente"></b><span>En attente</span><small data-note-attente></small></section>
    <section class="compteur compteur--rouge"><b data-compteur="erreur"></b><span>En erreur</span><small data-note-erreur></small><button class="bouton bouton--rouge" data-relancer hidden></button></section>
    <section class="compteur compteur--creme"><b data-compteur="masquee"></b><span>Masquées</span><small data-note-masquee></small></section>
</div>
<div class="barre-filtres"><h2>Photos</h2></div>
<ul class="grille-suivi" data-grille></ul>
<div class="vide" data-vide hidden><p>Ce dossier est encore vide.</p><a class="bouton" href="<?= $v->url("/admin/evenements/{$ev['id']}/envoi") ?>">Envoyer des photos</a></div>
<section class="danger">
    <div>
        <h2>Supprimer cet événement</h2>
        <p class="discret petit">L’événement, ses photos et leurs originaux seront effacés pour toujours. Pour seulement le cacher aux étudiants, repasse-le en brouillon.</p>
    </div>
    <button class="bouton bouton--supprimer" type="button" data-ouvrir-suppression>Supprimer l’événement</button>
</section>
<dialog class="fenetre" data-suppression aria-labelledby="titre-suppression">
    <form method="post" action="<?= $v->url("/admin/evenements/{$ev['id']}/supprimer") ?>">
        <?= $v->csrf() ?>
        <h2 id="titre-suppression">Supprimer « <?= $v->e($ev['titre']) ?> » ?</h2>
        <p><b data-nb-supprimees><?= $v->pluriel($ev['nb_photos'], 'photo') ?></b> et leurs originaux seront effacés. <strong>Tu ne pourras pas revenir en arrière.</strong></p>
        <label class="champ"><span>Pour confirmer, tape le mot <b>supprimer</b></span>
            <input name="confirmation" required autocomplete="off" autocapitalize="off" spellcheck="false" placeholder="supprimer" aria-describedby="aide-suppression">
            <small class="fenetre__aide" id="aide-suppression" data-aide-suppression aria-live="polite"></small>
        </label>
        <div class="fenetre__actions">
            <button class="bouton bouton--creme" type="button" data-fermer-suppression>Garder l’événement</button>
            <button class="bouton bouton--supprimer" disabled>Supprimer pour toujours</button>
        </div>
    </form>
</dialog>
<?= $v->partiel('admin/fenetre-evenement', ['ev' => $ev, 'saisie' => $saisie, 'etablissements' => $etablissements]) ?>
