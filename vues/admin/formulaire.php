<?php
$retour = $ev === null ? '/admin' : "/admin/evenements/{$ev['id']}";
$photosDossier = array_map(static fn (array $p): string => $v->media($ev['id'], $p['uuid'], 'm'), $apercus);
?>
<header class="entete">
    <a class="retour" href="<?= $v->url($retour) ?>">← <?= $ev === null ? 'Événements' : $v->e($ev['titre']) ?></a>
    <h1><?= $v->e($titre) ?></h1>
</header>
<div class="deux-colonnes deux-colonnes--formulaire">
    <form class="carte formulaire" method="post" data-nb-photos="<?= $ev['nb_photos'] ?? 0 ?>">
        <?= $v->csrf() ?>
        <h2>Les infos de l’événement</h2>
        <p class="discret petit">Établissement, titre et date suffisent. Le reste peut attendre.</p>
        <?= $v->partiel('admin/champs-evenement', ['saisie' => $saisie, 'erreurs' => $erreurs, 'etablissements' => $etablissements, 'focus' => $ev === null]) ?>
        <div class="formulaire__actions">
            <button class="bouton"><?= $ev === null ? 'Créer et envoyer les photos' : 'Enregistrer' ?> <img src="<?= $v->asset('img/connexion/chevron.svg') ?>" width="16" height="16" alt=""></button>
            <a class="lien-discret" href="<?= $v->url($retour) ?>">Annuler</a>
        </div>
    </form>
    <aside class="carte carte--ciel apercu">
        <p class="surtitre">Aperçu du dossier</p>
        <?= $v->partiel('partiels/dossier', ['titreDossier' => $saisie['titre'] ?: 'Ton événement', 'details' => '', 'photosDossier' => $photosDossier, 'statutDossier' => $ev['statut'] ?? 'brouillon']) ?>
        <p class="discret petit">C’est ce que verront les étudiants une fois l’événement publié.</p>
        <p class="apercu__note"><?= $ev === null
            ? 'L’événement reste en brouillon. Après « Créer », tu arrives directement sur l’envoi des photos.'
            : 'L’adresse de la page ne change pas : les liens déjà partagés restent valables.' ?></p>
    </aside>
</div>
