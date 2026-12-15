<?php
$lien = static fn (array $choix): string => $v->url('/') . (($q = http_build_query(array_filter($choix + ['ecole' => $ecole, 'annee' => $annee]))) !== '' ? "?$q" : '');
?>
<script type="module" src="<?= $v->asset('js/public/accueil.js') ?>"></script>
<div class="accueil">
    <a class="retrouver" href="<?= $v->url('/me-retrouver') ?>"><span><?= $v->icone('admin/recherche') ?></span>Me retrouver</a>
    <div class="accueil__tete">
        <div>
            <p class="surtitre surtitre--orange">ESMA Photos · <?= date('Y') ?></p>
            <h1>Événements</h1>
            <?php if ($nbTotal > 0): ?>
                <p class="chapo"><?= $v->pluriel($nbTotal, 'événement') ?> · <?= $v->pluriel(count($ecoles), 'école') ?>. <span>Ouvre un album, retrouve tes souvenirs et télécharge tes photos en pleine qualité.</span></p>
            <?php endif ?>
        </div>
        <?php if (count($ecoles) > 1 || count($annees) > 1): ?>
        <div class="filtres" role="group" aria-label="Filtrer les événements">
            <a class="filtre" href="<?= $v->e($lien(['ecole' => ''])) ?>"<?= $ecole === '' ? ' aria-current="true"' : '' ?>>Tous</a>
            <?php if (count($ecoles) > 1) foreach ($ecoles as $slug => $nom): ?>
                <a class="filtre" href="<?= $v->e($lien(['ecole' => $slug])) ?>"<?= $ecole === $slug ? ' aria-current="true"' : '' ?>><?= $v->e($nom) ?></a>
            <?php endforeach ?>
            <?php if (count($annees) > 1): ?>
            <details class="menu">
                <summary class="filtre<?= $annee !== '' ? ' filtre--actif' : '' ?>"><?= $annee !== '' ? $v->e($annee) : 'Année' ?> <?= $v->icone('public/chevron-bas') ?></summary>
                <div class="menu__liste">
                    <a href="<?= $v->e($lien(['annee' => ''])) ?>">Toutes les années</a>
                    <?php foreach ($annees as $a): ?><a href="<?= $v->e($lien(['annee' => $a])) ?>"><?= $v->e($a) ?></a><?php endforeach ?>
                </div>
            </details>
            <?php endif ?>
        </div>
        <?php endif ?>
    </div>

    <?php if ($evenements !== []): ?>
        <ul class="albums">
            <?php foreach ($evenements as $i => $ev): ?>
                <li><a href="<?= $v->url('/evenements/' . $v->e($ev['slug'])) ?>" aria-label="<?= $v->e($ev['titre']) ?>, <?= $v->e($ev['etablissement']) ?>, <?= $v->date($ev['date_evenement']) ?>, <?= $v->pluriel($ev['nb_traitees'], 'photo') ?>"><?= $v->partiel('partiels/album', ['ev' => $ev, 'photosAlbum' => $apercus[$ev['id']] ?? [], 'couleur' => $i % 6]) ?></a></li>
            <?php endforeach ?>
        </ul>
    <?php elseif ($nbTotal > 0): ?>
        <div class="message message--court"><?= $v->partiel('public/dossier-vide') ?><h2>Aucun événement pour ce choix</h2><a class="bouton bouton--nuit" href="<?= $v->url('/') ?>">Voir tous les événements</a></div>
    <?php else: ?>
        <div class="message message--court"><?= $v->partiel('public/dossier-vide') ?><h2>Les premières photos arrivent bientôt</h2><p>Reviens après le prochain événement de ton école.</p></div>
    <?php endif ?>

    <?php if ($nbCaches > 0): ?>
        <p class="accueil__pied"><a class="bouton bouton--contour" href="<?= $v->e($lien(['tout' => '1'])) ?>"><?= $nbCaches > 1 ? "Voir les $nbCaches autres événements" : 'Voir l’autre événement' ?></a></p>
    <?php endif ?>
</div>
