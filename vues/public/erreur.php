<section class="message">
    <?= $v->partiel('public/dossier-vide') ?>
    <h1>Oups.</h1>
    <p><?= $v->e($message) ?></p>
    <a class="bouton bouton--nuit" href="<?= $v->url($retourAdmin ? '/admin' : '/') ?>"><?= $retourAdmin ? 'Retour à l’admin' : 'Voir les événements' ?></a>
</section>
