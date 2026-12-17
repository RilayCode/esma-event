<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#f6f1ea">
    <?php // Les photos montrent des étudiants : elles restent hors des moteurs de recherche. ?>
    <meta name="robots" content="noindex">
    <meta name="esma-base" content="<?= $v->e($v->url('')) ?>">
    <?php if (!empty($clePush)): ?><meta name="esma-push" content="<?= $v->e($clePush) ?>"><?php endif ?>
    <?php // Installable sur l'écran d'accueil (installation.js) : nom, icônes, et le plein écran sur iPhone. ?>
    <link rel="manifest" href="<?= $v->url('/manifest.webmanifest') ?>">
    <link rel="apple-touch-icon" href="<?= $v->asset('img/app/app-apple-180.png') ?>">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="ESMA Photos">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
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
    <script type="module" src="<?= $v->asset('js/public/retours.js') ?>"></script>
    <script type="module" src="<?= $v->asset('js/public/notifications.js') ?>"></script>
    <script type="module" src="<?= $v->asset('js/public/galerie-telephone.js') ?>"></script>
    <script type="module" src="<?= $v->asset('js/public/installation.js') ?>"></script>
    <?php // Une page se prépare dès qu'on pointe son lien : la navigation paraît instantanée. Les événements sont même affichés d'avance. ?>
    <script type="speculationrules">
    {
        "prefetch": [{"where": {"and": [{"href_matches": "/*"}, {"not": {"selector_matches": "[download], [data-sans-avance]"}}]}, "eagerness": "moderate"}],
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
<?php
// Le fil des nouveautés, pour le badge et le message d'arrivée (notifications.js). Le calcul des non-lues se fait dans l'appareil.
$fil = array_map(fn (array $n): array => [
    'type' => $n['type'], 'ts' => $n['ts'], 'titre' => $n['titre'], 'nb' => $n['nb'],
    'lien' => $v->url('/evenements/' . $n['slug']),
    'miniature' => $n['uuid'] !== null ? $v->media($n['evenement_id'], $n['uuid'], 'm') : null,
    'couleur' => $n['couleur'],
], $notifications ?? []);
?>
<script type="application/json" id="fil-nouveautes"><?= json_encode($fil, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?></script>
<a class="evitement" href="#contenu">Aller au contenu</a>
<div class="ouverture" aria-hidden="true"><span class="ouverture__logo"><img src="<?= $v->asset('img/icone-esma.svg') ?>" width="56" height="56" alt=""></span><span class="ouverture__nom">ESMA <span>Photos</span></span><i class="ouverture__trait"></i></div>
<header class="entete">
    <a class="logo" href="<?= $v->url('/') ?>" aria-label="ESMA Photos, accueil"><img src="<?= $v->asset('img/logo-esma-court.svg') ?>" width="121" height="35" alt="ESMA"> <span>Photos</span></a>
    <nav class="onglets" aria-label="Menu principal">
        <i class="onglets__pastille" aria-hidden="true"></i>
        <?php foreach ($onglets as $cle => [$chemin, $nom, $icone, $ou]): ?>
            <a class="onglet <?= $ou !== '' ? "onglet--$ou" : '' ?>" href="<?= $v->url($chemin) ?>"<?= $rubrique === $cle ? ' aria-current="page"' : '' ?>><?= $v->icone($icone) ?><span><?= $nom ?></span><?php if ($cle === 'nouveautes'): ?><i class="point" data-point hidden aria-hidden="true"></i><?php endif ?></a>
        <?php endforeach ?>
    </nav>
    <div class="entete__droite">
        <a class="bouton entete__retrouver" href="<?= $v->url('/me-retrouver') ?>"<?= $rubrique === 'me-retrouver' ? ' aria-current="page"' : '' ?>><?= $v->icone('admin/recherche') ?>Me retrouver</a>
        <details class="menu moi">
            <summary aria-label="Mon espace"><?= $v->icone('public/moi') ?><i class="point" data-point hidden aria-hidden="true"></i></summary>
            <div class="menu__liste">
                <a href="<?= $v->url('/mes-photos') ?>"><?= $v->icone('public/dossiers') ?>Mes photos</a>
                <a href="<?= $v->url('/nouveautes') ?>"><?= $v->icone('admin/notifications') ?>Nouveautés<i class="point" data-point hidden aria-hidden="true"></i></a>
                <a href="<?= $v->url('/vie-privee') ?>"><?= $v->icone('public/vie-privee') ?>Vie privée</a>
                <button class="moi__sons" type="button" data-sons aria-pressed="true" hidden><span class="moi__onde" aria-hidden="true"><i></i><i></i><i></i></span>Sons et vibrations : <b data-sons-etat>activés</b></button>
            </div>
        </details>
    </div>
</header>
<main id="contenu"><?= $contenu ?></main>
</body>
</html>
