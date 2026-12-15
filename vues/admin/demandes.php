<?php $onglets = ['a_traiter' => 'À traiter', 'acceptee' => 'Acceptées', 'refusee' => 'Refusées']; ?>
<header class="entete"><h1>Demandes de retrait</h1></header>
<nav class="filtres filtres--onglets" aria-label="Demandes par statut">
    <?php foreach ($onglets as $cle => $nom): ?>
        <a class="puce" href="<?= $v->url("/admin/demandes?statut=$cle") ?>" <?= $onglet === $cle ? 'aria-current="page"' : '' ?>><?= $nom ?> <b data-compte="<?= $cle ?>"><?= $comptes[$cle] ?></b></a>
    <?php endforeach ?>
</nav>
<div class="demandes" data-api="<?= $v->url('/admin/api/demandes') ?>">
    <?php foreach ($demandes as $d): ?>
        <article class="demande" data-id="<?= $d['id'] ?>" data-photo="<?= $d['photo_id'] ?>">
            <img src="<?= $v->url("/admin/photos/{$d['photo_id']}/miniature") ?>" alt="Photo <?= $d['numero'] ?>" loading="lazy">
            <div class="demande__texte">
                <h2><?= $v->e($d['titre']) ?> · photo <?= $d['numero'] ?></h2>
                <p<?= $d['motif'] === null ? ' class="discret"' : '' ?>><?= $d['motif'] === null ? 'Aucun motif donné' : '« ' . $v->e($d['motif']) . ' »' ?></p>
                <span class="demande__contact<?= $d['contact'] !== null ? ' demande__contact--oui' : '' ?>"><?= $d['contact'] !== null ? 'Contact : ' . $v->e($d['contact']) : 'pas de contact' ?> · reçue <?= $v->ilYA($d['cree_le']) ?></span>
            </div>
            <?php if ($onglet === 'a_traiter'): ?>
                <div class="demande__actions">
                    <button class="bouton bouton--creme" data-decision="refuser">Refuser</button>
                    <button class="bouton" data-decision="accepter">Accepter et masquer <img src="<?= $v->asset('img/connexion/chevron.svg') ?>" width="16" height="16" alt=""></button>
                </div>
            <?php endif ?>
        </article>
    <?php endforeach ?>
    <p class="vide" data-vide <?= $demandes !== [] ? 'hidden' : '' ?>><?= $onglet === 'a_traiter' ? 'Rien à traiter. Tu es à jour.' : 'Aucune demande ici.' ?></p>
</div>
<p class="note">Accepter masque la photo pour le public. Refuser la garde en ligne. Si un contact est donné, tu peux prévenir la personne. Pour remettre une photo masquée, ouvre son événement.</p>
