<?php
$liens = [
    ['evenements', '/admin', 'admin/evenements', 'Événements'],
    ['dossiers', '/admin#dossiers', 'admin/dossiers', 'Dossiers'],
    ['demandes', '/admin/demandes', 'admin/retraits', 'Demandes de retrait'],
    ['reglages', '/admin/reglages', 'admin/reglages', 'Réglages'],
];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <meta name="csrf" content="<?= $v->e(EsmaPhotos\Csrf::jeton()) ?>">
    <title><?= $v->e($titre) ?> · Admin ESMA Photos</title>
    <link rel="icon" href="<?= $v->asset('img/icone-esma.svg') ?>">
    <link rel="stylesheet" href="<?= $v->asset('css/base.css') ?>">
    <link rel="stylesheet" href="<?= $v->asset('css/admin.css') ?>">
    <?php if ($script !== null): ?><script type="module" src="<?= $v->asset("js/admin/$script.js") ?>"></script><?php endif ?>
</head>
<body class="admin">
<nav class="rail" aria-label="Menu admin">
    <a class="rail__logo" href="<?= $v->url('/admin') ?>" aria-label="Accueil admin"><img src="<?= $v->asset('img/icone-esma.svg') ?>" width="30" height="30" alt=""></a>
    <?php foreach ($liens as [$cle, $chemin, $icone, $nom]): ?>
        <a class="rail__lien" href="<?= $v->url($chemin) ?>" title="<?= $nom ?>" aria-label="<?= $nom ?>" <?= $rubrique === $cle ? 'aria-current="page"' : '' ?>>
            <?= $v->icone($icone) ?>
            <?php if ($cle === 'demandes' && $nbDemandes > 0): ?><i class="rail__point"></i><?php endif ?>
        </a>
    <?php endforeach ?>
    <form class="rail__sortie" method="post" action="<?= $v->url('/admin/deconnexion') ?>">
        <?= $v->csrf() ?>
        <button class="rail__lien" title="Se déconnecter" aria-label="Se déconnecter"><?= $v->icone('admin/deconnexion') ?></button>
    </form>
</nav>
<main class="panneau">
    <div class="outils">
        <form class="outils__recherche" action="<?= $v->url('/admin') ?>" role="search">
            <input type="search" name="q" placeholder="Chercher un événement" aria-label="Chercher un événement" value="<?= $v->e($recherche ?? '') ?>">
            <button class="rond" aria-label="Chercher"><?= $v->icone('admin/recherche') ?></button>
        </form>
        <a class="rond" href="<?= $v->url('/admin/demandes') ?>" aria-label="<?= $nbDemandes > 0 ? $v->pluriel($nbDemandes, 'demande') . ' à traiter' : 'Aucune demande à traiter' ?>">
            <?= $v->icone('admin/notifications') ?>
            <?php if ($nbDemandes > 0): ?><i class="rond__point"></i><?php endif ?>
        </a>
        <details class="compte">
            <summary><span class="avatar"><?= $v->e($v->initiales($admin['nom'])) ?></span> <span class="compte__nom"><?= $v->e($admin['nom']) ?></span> <?= $v->icone('admin/chevron-bas', 'icone--petite') ?></summary>
            <div class="menu">
                <a href="<?= $v->url('/') ?>">Voir le site des étudiants</a>
                <a href="<?= $v->url('/admin/reglages#mot-de-passe') ?>">Changer mon mot de passe</a>
                <form method="post" action="<?= $v->url('/admin/deconnexion') ?>"><?= $v->csrf() ?><button>Se déconnecter</button></form>
            </div>
        </details>
    </div>
    <?= $contenu ?>
</main>
<div class="annonce" role="status" aria-live="polite" hidden></div>
</body>
</html>
