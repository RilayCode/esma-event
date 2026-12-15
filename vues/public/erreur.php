<section class="page-erreur">
    <h1>Oups.</h1>
    <p><?= $v->e($message) ?></p>
    <a class="bouton" href="<?= $v->url($retourAdmin ? '/admin' : '/') ?>"><?= $retourAdmin ? 'Retour à l’admin' : 'Voir les événements' ?></a>
</section>
