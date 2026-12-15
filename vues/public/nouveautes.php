<section class="liste-page">
    <h1>Nouveautés</h1>
    <p class="chapo">Les derniers événements mis en ligne.</p>
    <?php if ($evenements === []): ?>
        <div class="message message--court"><?= $v->partiel('public/dossier-vide') ?><h2>Rien de neuf pour l’instant</h2><p>Les prochains événements s’afficheront ici dès leur publication.</p></div>
    <?php else: ?>
    <ul class="nouveautes">
        <?php foreach ($evenements as $ev): $photo = $apercus[$ev['id']][0] ?? null ?>
            <li data-publie="<?= (int) $ev['publie_ts'] ?>"><a href="<?= $v->url('/evenements/' . $v->e($ev['slug'])) ?>">
                <?php if ($photo !== null): ?><img src="<?= $v->media($ev['id'], $photo['uuid'], 'm') ?>" alt="" loading="lazy" style="background:<?= $v->e($photo['couleur_attente'] ?? '#eae2d6') ?>"><?php endif ?>
                <span><strong><?= $v->e($ev['titre']) ?></strong>
                <small><?= $v->pluriel($ev['nb_traitees'], 'photo') ?> · <?= $v->e($ev['etablissement']) ?></small>
                <small>Publié le <?= $v->date(date('Y-m-d', (int) $ev['publie_ts'])) ?></small></span>
                <em class="nouveau">Nouveau</em>
            </a></li>
        <?php endforeach ?>
    </ul>
    <?php endif ?>
</section>
