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
    <link rel="stylesheet" href="<?= $v->asset('css/fluidite.css') ?>">
    <link rel="expect" href="#contenu" blocking="render">
    <script type="module" blocking="render" src="<?= $v->asset('js/public/transitions.js') ?>"></script>
    <script type="module" src="<?= $v->asset('js/public/menus.js') ?>"></script>
    <script type="module" src="<?= $v->asset('js/public/fluidite.js') ?>"></script>
    <?php // Une page se prépare dès qu'on pointe son lien : la navigation paraît instantanée. Les événements sont même affichés d'avance. ?>
    <script type="speculationrules">
    {
        "prefetch": [{"where": {"and": [{"href_matches": "/*"}, {"not": {"selector_matches": "[download], .moi__equipe, [data-sans-avance]"}}]}, "eagerness": "moderate"}],
        "prerender": [{"where": {"selector_matches": ".albums a, .nouveautes a, .trouve__titre"}, "eagerness": "moderate"}]
    }
    </script>
    <?php if (isset($script)): ?><script type="module" src="<?= $v->asset("js/public/$script.js") ?>"></script><?php endif ?>
</head>
<?php
$rubrique ??= null;
// Adresse, nom, icône, et où le lien se montre : partout, seulement sur téléphone ou seulement sur ordinateur.
$onglets = [
    'evenements' => ['/', 'Événements', 'public/evenements', ''],
    'me-retrouver' => ['/me-retrouver', 'Me retrouver', 'admin/recherche', 'mobile'],
    'mes-photos' => ['/mes-photos', 'Mes photos', 'public/dossiers', ''],
    'nouveautes' => ['/nouveautes', 'Nouveautés', 'admin/notifications', 'mobile'],
    'vie-privee' => ['/vie-privee', 'Vie privée', 'public/vie-privee', 'ordinateur'],
];
?>
<body data-derniere="<?= (int) ($derniere ?? 0) ?>">
<a class="evitement" href="#contenu">Aller au contenu</a>
<header class="entete">
    <a class="logo" href="<?= $v->url('/') ?>" aria-label="ESMA Photos, accueil"><img src="<?= $v->asset('img/icone-esma.svg') ?>" width="30" height="30" alt=""> ESMA <span>Photos</span></a>
    <nav class="onglets" aria-label="Menu principal">
        <span class="onglets__pastille" aria-hidden="true"></span>
        <?php foreach ($onglets as $cle => [$chemin, $nom, $icone, $ou]): ?>
            <a class="onglet <?= $ou !== '' ? "onglet--$ou" : '' ?>" href="<?= $v->url($chemin) ?>"<?= $rubrique === $cle ? ' aria-current="page"' : '' ?>><?= $v->icone($icone) ?><span><?= $nom ?></span><?php if ($cle === 'nouveautes'): ?><i class="point" data-point hidden></i><?php endif ?></a>
        <?php endforeach ?>
    </nav>
    <div class="entete__droite">
        <a class="bouton entete__retrouver" href="<?= $v->url('/me-retrouver') ?>"<?= $rubrique === 'me-retrouver' ? ' aria-current="page"' : '' ?>><?= $v->icone('admin/recherche') ?>Me retrouver</a>
        <details class="menu moi">
            <summary aria-label="Mon espace"><?= $v->icone('public/moi') ?><i class="point" data-point hidden></i></summary>
            <div class="menu__liste">
                <a href="<?= $v->url('/mes-photos') ?>"><?= $v->icone('public/dossiers') ?>Mes photos</a>
                <a href="<?= $v->url('/nouveautes') ?>"><?= $v->icone('admin/notifications') ?>Nouveautés<i class="point" data-point hidden></i></a>
                <a href="<?= $v->url('/vie-privee') ?>"><?= $v->icone('public/vie-privee') ?>Vie privée</a>
                <a class="moi__equipe" href="<?= $v->url('/admin') ?>"><?= $v->icone('admin/reglages') ?>Espace de l’équipe</a>
            </div>
        </details>
    </div>
</header>
<main id="contenu"><?= $contenu ?></main>
</body>
</html>
