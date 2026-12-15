<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#f6f1ea">
    <?php // Les photos montrent des étudiants : elles restent hors des moteurs de recherche. ?>
    <meta name="robots" content="noindex">
    <title><?= $v->e($titre) ?> · ESMA Photos</title>
    <link rel="icon" href="<?= $v->asset('img/icone-esma.svg') ?>">
    <link rel="preload" href="<?= $v->url('/assets/fonts/inter-800.woff2') ?>" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="<?= $v->asset('css/base.css') ?>">
    <link rel="stylesheet" href="<?= $v->asset('css/public.css') ?>">
    <script type="module" src="<?= $v->asset('js/public/menus.js') ?>"></script>
    <?php if (isset($script)): ?><script type="module" src="<?= $v->asset("js/public/$script.js") ?>"></script><?php endif ?>
</head>
<?php
$rubrique ??= null;
$onglets = ['evenements' => ['/', 'Événements', 'evenements'], 'vie-privee' => ['/vie-privee', 'Vie privée', 'vie-privee']];
?>
<body>
<a class="evitement" href="#contenu">Aller au contenu</a>
<header class="entete">
    <a class="logo" href="<?= $v->url('/') ?>" aria-label="ESMA Photos, accueil"><img src="<?= $v->asset('img/icone-esma.svg') ?>" width="30" height="30" alt=""> ESMA <span>Photos</span></a>
    <nav class="onglets" aria-label="Menu principal">
        <?php foreach ($onglets as $cle => [$chemin, $nom, $icone]): ?>
            <a href="<?= $v->url($chemin) ?>"<?= $rubrique === $cle ? ' aria-current="page"' : '' ?>><?= $v->icone("public/$icone") ?><span><?= $nom ?></span></a>
        <?php endforeach ?>
    </nav>
</header>
<main id="contenu"><?= $contenu ?></main>
</body>
</html>
