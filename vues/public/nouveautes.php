<?php
// Le fil vient de Application (partagé à toutes les pages publiques) : nouveaux événements et photos ajoutées.
$notifications ??= [];
?>
<section class="liste-page">
    <h1>Nouveautés</h1>
    <p class="chapo">Les derniers événements mis en ligne et les photos ajoutées.</p>
    <?php if ($notifications === []): ?>
        <div class="message message--court"><?= $v->partiel('public/dossier-vide') ?><h2>Rien de neuf pour l’instant</h2><p>Les prochains événements s’afficheront ici dès leur publication.</p></div>
    <?php else: ?>
    <ul class="nouveautes">
        <?php foreach ($notifications as $n): ?>
            <li data-publie="<?= $n['ts'] ?>" class="nouveautes__<?= $n['type'] ?>"><a href="<?= $v->url('/evenements/' . $v->e($n['slug'])) ?>">
                <?php if ($n['uuid'] !== null): ?><img src="<?= $v->media($n['evenement_id'], $n['uuid'], 'm') ?>" alt="" loading="lazy" style="background:<?= $v->e($n['couleur'] ?? '#eae2d6') ?>"><?php endif ?>
                <span>
                    <?php if ($n['type'] === 'photos'): ?>
                        <small class="nouveautes__genre"><?= $v->nombre($n['nb']) ?> <?= $n['nb'] > 1 ? 'nouvelles photos' : 'nouvelle photo' ?></small>
                        <strong><?= $v->e($n['titre']) ?></strong>
                        <small>Ajoutées le <?= $v->date(date('Y-m-d', $n['ts'])) ?></small>
                    <?php else: ?>
                        <small class="nouveautes__genre">Nouvel événement</small>
                        <strong><?= $v->e($n['titre']) ?></strong>
                        <small><?= $v->pluriel($n['nb'], 'photo') ?> · Publié le <?= $v->date(date('Y-m-d', $n['ts'])) ?></small>
                    <?php endif ?>
                </span>
                <em class="nouveau">Nouveau</em>
            </a></li>
        <?php endforeach ?>
    </ul>
    <?php endif ?>
</section>
