<?php
/**
 * Le dossier ESMA. Attend $titreDossier, $details, $photosDossier (0 à 3 adresses d'images), et $statutDossier (ou null).
 */
?>
<span class="dossier">
    <span class="dossier__scene">
        <img class="dossier__fond" src="<?= $v->asset('img/admin/dossier-fond.png') ?>" alt="" width="338" height="258">
        <?php foreach ([0, 1, 2] as $i): ?>
            <span class="dossier__photo dossier__photo--<?= $i + 1 ?>"<?php if (isset($photosDossier[$i])): ?> style="background-image:url('<?= $v->e($photosDossier[$i]) ?>')"<?php endif ?>></span>
        <?php endforeach ?>
        <span class="dossier__verre" style="--masque:url(<?= $v->asset('img/admin/dossier-face-masque.svg') ?>)"></span>
        <img class="dossier__face" src="<?= $v->asset('img/admin/dossier-face.svg') ?>" alt="" width="338" height="190">
        <span class="dossier__texte">
            <strong data-dossier-titre><?= $v->e($titreDossier) ?></strong>
            <small data-dossier-details><?= $v->e($details) ?></small>
        </span>
        <?php if (($statutDossier ?? null) !== null): ?>
            <span class="statut statut--<?= $statutDossier ?>"><?= $statutDossier === 'publie' ? 'Publié' : 'Brouillon' ?></span>
        <?php endif ?>
    </span>
</span>
