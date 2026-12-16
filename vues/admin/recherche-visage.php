<?php
/** Carte « Recherche par visage » des Réglages. Attend $rechercheVisage (VisageDepot::etat() + 'service'). */
$r = $rechercheVisage;
$service = $r['service'] ?? null;
?>
<section class="carte carte--ciel recherche-visage" id="recherche-visage">
    <link rel="stylesheet" href="<?= $v->asset('css/visage-admin.css') ?>">
    <p class="surtitre">Tout le site</p>
    <h2 class="grand">Recherche par visage</h2>
    <?php if (!$r['installee']): ?>
        <p><span class="etiquette">À installer</span></p>
        <p>Lance <code>php outils/installer.php</code> pour créer les tables, puis reviens ici.</p>
    <?php else: ?>
        <p><span class="etiquette<?= $r['active'] ? ' etiquette--ouverte' : '' ?>"><?= $r['active'] ? 'Ouverte' : 'Fermée' ?></span></p>
        <p><?= $r['active']
            ? 'Les étudiants voient « Me retrouver » et cherchent leurs photos avec un selfie. Le selfie n’est jamais enregistré.'
            : 'Le bouton « Me retrouver » n’apparaît pas et aucun visage n’est analysé. La galerie reste accessible.' ?></p>
        <dl class="recherche-visage__chiffres">
            <div><dt>Photos analysées</dt><dd><?= $v->nombre($r['analysees']) ?></dd></div>
            <div><dt>En attente</dt><dd><?= $v->nombre($r['en_attente']) ?></dd></div>
            <div><dt>Visages</dt><dd><?= $v->nombre($r['visages']) ?></dd></div>
            <div><dt>Retraits demandés</dt><dd><?= $v->nombre($r['retraits']) ?></dd></div>
        </dl>
        <p class="recherche-visage__service">
            <?php if ($service !== null): ?>
                <span class="point point--vert"></span><span>Service de recherche en marche · modèle <?= $v->e($service['modele']) ?></span>
            <?php else: ?>
                <span class="point"></span><span>Service de recherche arrêté : lance <code>python moteur/rechercher.py</code> sur le serveur.</span>
            <?php endif ?>
        </p>
        <?php if ($r['echouees'] > 0): ?><p class="petit discret"><?= $v->pluriel($r['echouees'], 'photo') ?> n’ont pas pu être analysées (fichier abîmé ou absent).</p><?php endif ?>
        <form method="post" action="<?= $v->url('/admin/reglages/recherche-visage') ?>"<?= $r['active']
            ? ' data-confirmer="Fermer la recherche par visage ?" data-confirmer-texte="Le bouton « Me retrouver » disparaît du site. Les visages déjà analysés restent en place : tu pourras rouvrir quand tu veux." data-confirmer-bouton="Fermer la recherche" data-confirmer-danger'
            : ' data-confirmer="Ouvrir la recherche par visage ?" data-confirmer-texte="Les étudiants verront « Me retrouver » et pourront chercher leurs photos avec un selfie, jamais enregistré." data-confirmer-bouton="Ouvrir la recherche"' ?>>
            <?= $v->csrf() ?>
            <input type="hidden" name="active" value="<?= $r['active'] ? '0' : '1' ?>">
            <button class="bouton <?= $r['active'] ? 'bouton--creme' : 'bouton--nuit' ?>"><?= $r['active'] ? 'Fermer la recherche' : 'Ouvrir la recherche' ?></button>
        </form>
    <?php endif ?>
</section>
