<?php
$nb = count($photos);
$lots = (int) ceil($nb / $maximum);
$zip = $v->url("/evenements/{$ev['slug']}/zip");
$poidsTotal = array_sum(array_column($photos, 'poids'));
?>
<article class="evenement" data-maximum="<?= $maximum ?>" data-photos="<?= $v->url('/photos/') ?>" data-titre="<?= $v->e($ev['titre']) ?>" data-page="<?= $v->url('/evenements/' . $v->e($ev['slug'])) ?>">
    <div class="evenement__barre">
        <a class="retour" href="<?= $v->url('/') ?>"><?= $v->icone('public/chevron-bas') ?><span>Tous les événements</span></a>
        <a class="rond evenement__mes-photos" href="<?= $v->url('/mes-photos') ?>" aria-label="Mes photos"><?= $v->icone('public/dossiers') ?></a>
    </div>
    <div class="evenement__heros" aria-hidden="true"><?= $v->partiel('partiels/album', ['ev' => ['nb_traitees' => $nb] + $ev, 'photosAlbum' => $apercus, 'couleur' => 0]) ?></div>
    <div class="evenement__tete">
        <h1><?= $v->e($ev['titre']) ?></h1>
        <p class="evenement__infos"><?= $v->e($ev['etablissement']) ?> · <?= $v->date($ev['date_evenement'], true) ?> · <?= $v->pluriel($nb, 'photo') ?></p>
        <?php if (($ev['description'] ?? '') !== '' && $ev['description'] !== null): ?><p class="evenement__description"><?= $v->e($ev['description']) ?></p><?php endif ?>
    </div>

    <?php if ($nb === 0): ?>
        <div class="message message--court"><?= $v->partiel('public/dossier-vide') ?><p>Les photos de cet événement arrivent bientôt.</p></div>
    <?php else: ?>
    <div class="outils">
        <p class="outils__compteur" data-compteur hidden></p>
        <button class="bouton bouton--contour" type="button" data-selectionner>Sélectionner</button>
        <?php if ($lots === 1): ?>
            <form class="tout" method="post" action="<?= $zip ?>"><input type="hidden" name="lot" value="1">
                <button class="bouton bouton--nuit" aria-label="Tout télécharger, <?= $v->poids($poidsTotal) ?>"><?= $v->icone('public/dossiers') ?><span>Tout <i>télécharger </i>· <?= $v->poids($poidsTotal) ?></span></button>
            </form>
        <?php else: ?>
            <details class="menu tout">
                <summary class="bouton bouton--nuit" aria-label="Tout télécharger"><?= $v->icone('public/dossiers') ?><span>Tout télécharger</span></summary>
                <form class="menu__liste" method="post" action="<?= $zip ?>">
                    <p><?= $v->poids($poidsTotal) ?> au total, en <?= $lots ?> archives</p>
                    <?php for ($lot = 1; $lot <= $lots; $lot++): $tranche = array_slice($photos, ($lot - 1) * $maximum, $maximum) ?>
                        <button name="lot" value="<?= $lot ?>">Photos <?= ($lot - 1) * $maximum + 1 ?> à <?= ($lot - 1) * $maximum + count($tranche) ?> <small><?= $v->poids(array_sum(array_column($tranche, 'poids'))) ?></small></button>
                    <?php endfor ?>
                </form>
            </details>
        <?php endif ?>
    </div>

    <form class="selection" method="post" action="<?= $zip ?>" hidden data-selection>
        <input type="hidden" name="photos">
        <p aria-live="polite"><strong><span data-nombre></span><span class="selection__suite" data-suite></span></strong> <small data-poids></small></p>
        <button class="selection__annuler" type="button" data-annuler>Annuler</button>
        <button class="bouton">↓ Télécharger<span class="selection__zip"> (.zip)</span></button>
    </form>

    <ul class="grille" data-grille>
        <?php foreach ($photos as $i => $p): $l = $p['largeur'] ?: 3; $h = $p['hauteur'] ?: 2 ?>
            <li class="vignette" style="--r:<?= round($l / $h, 4) ?>;--fond:<?= $v->e($p['couleur_attente'] ?? '#eae2d6') ?>" data-uuid="<?= $v->e($p['uuid']) ?>" data-poids="<?= $p['poids'] ?>">
                <a href="<?= $v->media($ev['id'], $p['uuid'], 'e') ?>"><img src="<?= $v->media($ev['id'], $p['uuid'], 'm') ?>" alt="Photo <?= $i + 1 ?>" width="<?= $l ?>" height="<?= $h ?>" loading="lazy" decoding="async"></a>
                <button class="coche" type="button" role="checkbox" aria-checked="false" aria-label="Choisir la photo <?= $i + 1 ?>"></button>
            </li>
        <?php endforeach ?>
    </ul>

    <?= $v->partiel('partiels/visionneuse', ['titre' => $ev['titre']]) ?>
    <?php endif ?>
    <p class="annonce" role="status" hidden></p>
</article>
