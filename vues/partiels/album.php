<?php
/** Le dossier d'un événement, côté étudiants. Attend $ev, $photosAlbum (0 à 3 photos) et $couleur (0 à 5). */
?>
<span class="album album--<?= $couleur ?>">
    <span class="album__scene">
        <img class="album__fond" src="<?= $v->asset('img/public/dossier-' . $couleur . ($couleur === 0 ? '.webp' : '.svg')) ?>" alt="">
        <?php foreach ($photosAlbum as $i => $photo): ?>
            <img class="album__photo album__photo--<?= $i + 1 ?>" src="<?= $v->media($ev['id'], $photo['uuid'], 'm') ?>" alt="" decoding="async" style="background:<?= $v->e($photo['couleur_attente'] ?? '#eae2d6') ?>">
        <?php endforeach ?>
        <span class="album__verre" style="--masque:url(<?= $v->asset('img/public/dossier-masque.svg') ?>)"></span>
        <img class="album__face" src="<?= $v->asset('img/public/dossier-face.svg') ?>" alt="">
        <strong class="album__titre"><?= $v->e($ev['titre']) ?></strong>
        <small class="album__details"><?= $v->pluriel($ev['nb_traitees'], 'photo') ?> · <?= $v->e(substr($v->date($ev['date_evenement']), 0, -5)) ?></small>
        <span class="album__sigle"><?= $v->e($v->sigle($ev['etablissement'])) ?></span>
    </span>
</span>
