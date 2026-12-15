<header class="entete">
    <a class="retour" href="<?= $v->url('/admin') ?>">← Événements</a>
    <h1><?= $v->e($ev['titre']) ?> <span class="statut statut--<?= $ev['statut'] ?>" data-statut-evenement><?= $ev['statut'] === 'publie' ? 'Publié' : 'Brouillon' ?></span></h1>
</header>
<?= $v->donnees('etat-initial', [
    'api' => $v->url("/admin/api/evenements/{$ev['id']}"),
    'apiPhotos' => $v->url('/admin/api/photos'),
    'connexion' => $v->url('/admin/connexion'),
    'etat' => $etat,
]) ?>
<div class="sous-entete">
    <p class="discret"><?= $v->e($ev['etablissement']) ?> · <?= $v->date($ev['date_evenement']) ?><?= $ev['heure'] ? ' à ' . substr($ev['heure'], 0, 5) : '' ?> · <a class="lien-orange" href="<?= $v->url("/admin/evenements/{$ev['id']}/modifier") ?>">Modifier les infos</a></p>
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
