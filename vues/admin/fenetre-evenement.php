<?php
/** Créer ou modifier un événement dans une fenêtre. Attend $ev (null pour créer), $saisie, $etablissements. */
$action = $ev === null ? '/admin/evenements/nouveau' : "/admin/evenements/{$ev['id']}/modifier";
?>
<dialog class="fenetre fenetre--large" id="fenetre-evenement" aria-labelledby="titre-fenetre-evenement">
    <form class="formulaire" method="post" action="<?= $v->url($action) ?>" data-json>
        <?= $v->csrf() ?>
        <h2 id="titre-fenetre-evenement"><?= $ev === null ? 'Nouvel événement' : 'Modifier les infos' ?></h2>
        <p class="discret petit"><?= $ev === null
            ? 'Établissement, titre et date suffisent. L’événement reste en brouillon : tu passes ensuite à l’envoi des photos.'
            : 'L’adresse de la page ne change pas : les liens déjà partagés restent valables.' ?></p>
        <?= $v->partiel('admin/champs-evenement', ['saisie' => $saisie, 'erreurs' => [], 'etablissements' => $etablissements, 'focus' => false]) ?>
        <p class="fenetre__aide" data-erreur-generale aria-live="polite"></p>
        <div class="fenetre__actions">
            <button class="bouton bouton--creme" type="button" data-fermer>Annuler</button>
            <button class="bouton"><?= $ev === null ? 'Créer et envoyer les photos' : 'Enregistrer' ?></button>
        </div>
    </form>
</dialog>
