<?php
/**
 * L'accueil façon Pinterest (js/public/accueil.js) : une pastille par événement, puis les photos en mosaïque,
 * chargées au fil du défilement. La première page arrive avec la page (fil-accueil), la suite par GET /fil.
 * Toucher une photo l'ouvre en grand (visionneuse + « Explorer davantage »).
 */
$infos = static fn (array $ev): string => $ev['etablissement'] . ' · ' . $v->date($ev['date_evenement']) . ' · ' . $v->pluriel($ev['nb_traitees'], 'photo');
?>
<script type="module" src="<?= $v->asset('js/public/accueil.js') ?>"></script>
<div class="accueil" data-fil="<?= $v->url('/fil') ?>" data-photos="<?= $v->url('/photos/') ?>" data-accueil="<?= $v->url('/') ?>">
    <a class="retrouver" href="<?= $v->url('/me-retrouver') ?>"><span><?= $v->icone('admin/recherche') ?></span>Me retrouver</a>
    <div class="accueil__tete">
        <div>
            <p class="surtitre surtitre--orange">ESMA Photos · <?= date('Y') ?></p>
            <h1>Événements</h1>
            <?php if ($evenements !== []): ?>
                <p class="chapo"><?= $v->pluriel(count($evenements), 'événement') ?> · <?= $v->pluriel($ecoles, 'école') ?>. <span>Touche une photo pour la voir en grand et télécharger l’original.</span></p>
            <?php endif ?>
        </div>
    </div>

    <?php if ($evenements !== []): ?>
        <nav class="pastilles" aria-label="Choisir un événement">
            <a class="pastille pastille--tout" href="<?= $v->url('/') ?>" data-evenement=""<?= $choisi === null && !$dossiers ? ' aria-current="true"' : '' ?>>Tout</a>
            <a class="pastille pastille--dossiers" href="<?= $v->url('/') ?>?vue=dossiers"<?= $dossiers ? ' aria-current="true"' : '' ?>><?= $v->icone('public/dossiers') ?><span>Affichage par événement</span></a>
            <?php foreach ($evenements as $ev): $apercu = $apercus[$ev['id']][0] ?? null ?>
                <a class="pastille" href="<?= $v->url('/') ?>?evenement=<?= $v->e(rawurlencode($ev['slug'])) ?>" data-evenement="<?= $v->e($ev['slug']) ?>"
                   data-titre="<?= $v->e($ev['titre']) ?>" data-infos="<?= $v->e($infos($ev)) ?>" data-dossier="<?= $v->url('/evenements/' . $v->e($ev['slug'])) ?>"<?= $choisi !== null && $choisi['id'] === $ev['id'] ? ' aria-current="true"' : '' ?>>
                    <?php if ($apercu): ?><img src="<?= $v->media($ev['id'], $apercu['uuid'], 'm') ?>" alt="" decoding="async" style="background:<?= $v->e($apercu['couleur_attente'] ?? '#eae2d6') ?>"><?php endif ?>
                    <span><?= $v->e($ev['titre']) ?></span>
                </a>
            <?php endforeach ?>
        </nav>

        <?php if ($dossiers): ?>
        <ul class="albums">
            <?php foreach ($evenements as $i => $ev): ?>
                <li><a href="<?= $v->url('/evenements/' . $v->e($ev['slug'])) ?>" aria-label="<?= $v->e($ev['titre']) ?>, <?= $v->e($ev['etablissement']) ?>, <?= $v->date($ev['date_evenement']) ?>, <?= $v->pluriel($ev['nb_traitees'], 'photo') ?>"><?= $v->partiel('partiels/album', ['ev' => $ev, 'photosAlbum' => $apercus[$ev['id']] ?? [], 'couleur' => $i % 6]) ?></a></li>
            <?php endforeach ?>
        </ul>
        <?php else: ?>
        <div class="dossier-choisi" data-dossier-choisi<?= $choisi === null ? ' hidden' : '' ?>>
            <p><strong data-dossier-titre><?= $v->e($choisi['titre'] ?? '') ?></strong><small data-dossier-infos><?= $choisi ? $v->e($infos($choisi)) : '' ?></small></p>
            <a class="bouton bouton--nuit" data-dossier-lien href="<?= $choisi ? $v->url('/evenements/' . $v->e($choisi['slug'])) : '#' ?>">Ouvrir le dossier <span aria-hidden="true">→</span></a>
        </div>

        <ul class="epingles" data-epingles aria-label="Photos" aria-busy="true"></ul>
        <span data-guetteur></span>
        <p class="epingles__fin" data-fin hidden></p>
        <noscript>
            <ul class="dossiers-simples">
                <?php foreach ($evenements as $ev): ?><li><a href="<?= $v->url('/evenements/' . $v->e($ev['slug'])) ?>"><?= $v->e($ev['titre']) ?></a></li><?php endforeach ?>
            </ul>
        </noscript>
        <script type="application/json" id="fil-accueil"><?= json_encode($fil, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?></script>
        <?= $v->partiel('partiels/visionneuse', ['titre' => 'Toutes les photos', 'retour' => 'Retour à l’accueil']) ?>
        <?php endif ?>
    <?php else: ?>
        <div class="message message--court"><?= $v->partiel('public/dossier-vide') ?><h2>Les premières photos arrivent bientôt</h2><p>Reviens après le prochain événement de ton école.</p></div>
    <?php endif ?>
</div>
