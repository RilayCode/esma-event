<?php
$enCoursTotal = array_sum(array_column($enCours, 'nb_photos'));
$enCoursFaites = $enCoursTotal - array_sum(array_column($enCours, 'nb_en_attente'));
$pourcent = $enCoursTotal > 0 ? (int) floor(100 * $enCoursFaites / $enCoursTotal) : 100;
$hauteurs = [38, 68, 46, 66, 53, 62, 60, 57, 64, 51, 66, 43, 68, 43, 68, 49, 64, 55, 60, 62, 53, 66, 47, 68, 41, 68, 45, 66, 51, 64];
$nbBrouillons = count($evenements) - $chiffres['publies'];
$lienEnCours = count($enCours) === 1 ? "/admin/evenements/{$enCours[0]['id']}" : '/admin#dossiers';
?>
<header class="entete"><h1>Événements</h1></header>
<?php if ($message !== null): ?><p class="alerte<?= $message['ok'] ? ' alerte--ok' : '' ?>" role="status"><?= $v->e($message['texte']) ?></p><?php endif ?>

<div class="tableau">
    <section class="tableau__bloc">
        <h2>En cours</h2>
        <?php if ($enCours === []): ?>
            <div class="carte-encours carte-encours--calme">
                <p class="carte-encours__chiffre"><?= $v->nombre($chiffres['photos']) ?> <small><?= $chiffres['photos'] > 1 ? 'photos en place' : 'photo en place' ?></small></p>
                <p class="discret"><?= $evenements === [] ? 'Crée ton premier événement pour commencer.' : 'Tout est traité, rien n’attend.' ?></p>
            </div>
        <?php else: ?>
            <a class="carte-encours" href="<?= $v->url($lienEnCours) ?>" data-rafraichir>
                <p class="carte-encours__chiffre"><?= $v->nombre($enCoursFaites) ?><small> / <?= $v->nombre($enCoursTotal) ?> photos traitées</small></p>
                <div class="barres" aria-hidden="true">
                    <span class="barres__bulle" style="--x:<?= $pourcent ?>%"><?= $v->nombre($chiffres['en_attente']) ?> en attente · <?= $pourcent ?> %</span>
                    <?php foreach ($hauteurs as $i => $h): ?><i style="height:<?= $h ?>%"<?= $i < round(count($hauteurs) * $pourcent / 100) ? ' class="fait"' : '' ?>></i><?php endforeach ?>
                </div>
                <p class="carte-encours__legende"><span class="fait">Traitées</span><span>En attente</span><em><?= $v->e(count($enCours) === 1 ? $enCours[0]['titre'] : count($enCours) . ' événements') ?></em></p>
            </a>
        <?php endif ?>
    </section>
    <section class="tableau__bloc tableau__bloc--chiffres">
        <h2>Chiffres clés</h2>
        <div class="chiffres">
            <a class="chiffre chiffre--orange" href="#dossiers"><?= $v->icone('admin/dossiers-noir') ?><b><?= $v->nombre(count($evenements)) ?></b><span>Événement<?= count($evenements) > 1 ? 's' : '' ?></span><small><?= $chiffres['publies'] ?> publié<?= $chiffres['publies'] > 1 ? 's' : '' ?></small></a>
            <a class="chiffre chiffre--creme" href="#dossiers"><?= $v->icone('admin/photos-noir') ?><b><?= $v->nombre($chiffres['photos']) ?></b><span>Photo<?= $chiffres['photos'] > 1 ? 's' : '' ?></span><small<?= $chiffres['en_attente'] > 0 ? ' class="vif"' : '' ?>><?= $v->nombre($chiffres['en_attente']) ?> en attente</small></a>
            <a class="chiffre chiffre--vert" href="<?= $v->url('/admin/demandes') ?>"><?= $v->icone('admin/retraits-noir') ?><b><?= $v->nombre($nbDemandes) ?></b><span>Demande<?= $nbDemandes > 1 ? 's' : '' ?> de retrait</span><small<?= $nbDemandes > 0 ? ' class="vif"' : '' ?>>à traiter</small></a>
        </div>
    </section>
</div>

<section id="dossiers">
    <div class="barre-filtres">
        <h2>Dossiers d’événements</h2>
        <div class="filtres" role="group" aria-label="Filtrer par statut">
            <button class="puce" data-statut="" aria-pressed="true">Tous <b><?= count($evenements) ?></b></button>
            <button class="puce" data-statut="brouillon" aria-pressed="false">Brouillons <b><?= $nbBrouillons ?></b></button>
            <button class="puce" data-statut="publie" aria-pressed="false">Publiés <b><?= $chiffres['publies'] ?></b></button>
        </div>
        <select class="puce puce--liste" data-etablissement aria-label="Établissement">
            <option value="">Tous les établissements</option>
            <?php foreach ($etablissements as $et): ?><option value="<?= $et['id'] ?>"><?= $v->e($et['nom']) ?></option><?php endforeach ?>
        </select>
    </div>
    <div class="dossiers">
        <a class="carte-dossier carte-dossier--nouveau" href="<?= $v->url('/admin/evenements/nouveau') ?>" data-fenetre="fenetre-evenement">
            <?= $v->partiel('partiels/dossier', ['titreDossier' => 'Nouveau dossier', 'details' => 'Crée un événement et ajoute ses photos', 'photosDossier' => [], 'statutDossier' => null]) ?>
            <span class="carte-dossier__plus" aria-hidden="true">+</span>
        </a>
        <?php foreach ($evenements as $ev): ?>
            <a class="carte-dossier" href="<?= $v->url("/admin/evenements/{$ev['id']}") ?>" data-statut="<?= $ev['statut'] ?>" data-etablissement="<?= $ev['etablissement_id'] ?>" data-titre="<?= $v->e($ev['titre'] . ' ' . $ev['etablissement']) ?>">
                <?= $v->partiel('partiels/dossier', [
                    'titreDossier' => $ev['titre'],
                    'details' => $ev['etablissement'] . ' · ' . $v->date($ev['date_evenement']) . ' · ' . $v->pluriel($ev['nb_photos'], 'photo'),
                    'photosDossier' => array_map(static fn (array $p): string => $v->media($ev['id'], $p['uuid'], 'm'), $apercus[$ev['id']] ?? []),
                    'statutDossier' => $ev['statut'],
                ]) ?>
            </a>
        <?php endforeach ?>
    </div>
    <p class="vide" data-vide hidden>Aucun dossier ne correspond.</p>
</section>
<?= $v->partiel('admin/fenetre-evenement', ['ev' => null, 'saisie' => ['etablissement_id' => '', 'titre' => '', 'date' => '', 'heure' => '', 'description' => ''], 'etablissements' => $etablissements]) ?>
