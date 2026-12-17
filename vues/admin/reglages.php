<header class="entete"><h1>Réglages</h1></header>
<?php if ($message !== null): ?><p class="alerte<?= $message['ok'] ? ' alerte--ok' : '' ?>" role="status"><?= $v->e($message['texte']) ?></p><?php endif ?>
<div class="reglages">
    <?= $v->partiel('admin/recherche-visage', ['rechercheVisage' => $rechercheVisage]) ?>

    <div class="reglages__pile">
    <section class="carte">
        <h2 class="grand">Comptes admin <small><?= $v->pluriel(count($admins), 'compte') ?></small></h2>
        <ul class="comptes">
            <?php foreach ($admins as $a): $moi = $a['id'] === $admin['id']; ?>
                <li<?= $moi ? ' class="moi"' : '' ?>>
                    <span class="avatar"><?= $v->e($v->initiales($a['nom'])) ?></span>
                    <span class="comptes__nom"><strong><?= $v->e($a['nom']) ?></strong><small><?= $v->e($a['email']) ?></small></span>
                    <?php if ($moi): ?><em>toi</em><?php else: ?>
                        <form method="post" action="<?= $v->url("/admin/reglages/admins/{$a['id']}/retirer") ?>"
                              data-confirmer="Retirer le compte de <?= $v->e($a['nom']) ?> ?"
                              data-confirmer-texte="<?= $v->e($a['email']) ?> ne pourra plus se connecter à l’admin. Les événements et les photos restent en place."
                              data-confirmer-bouton="Retirer le compte" data-confirmer-danger><?= $v->csrf() ?><button class="lien-rouge">Retirer</button></form>
                    <?php endif ?>
                </li>
            <?php endforeach ?>
        </ul>
        <button class="bouton bouton--nuit reglages__ajout" type="button" data-fenetre="fenetre-admin">+&ensp;Ajouter un admin</button>
    </section>

    <section class="carte">
        <h2 class="grand">Établissements <small><?= $v->pluriel(count($etablissements), 'établissement') ?></small></h2>
        <ul class="etablissements">
            <?php foreach ($etablissements as $et): $action = $v->url("/admin/reglages/etablissements/{$et['id']}"); ?>
                <li>
                    <span class="etablissements__nom"><strong><?= $v->e($et['nom']) ?></strong><small><?= $v->pluriel($et['nb_evenements'], 'événement') ?></small></span>
                    <span class="etablissements__actions">
                        <button class="lien-orange" type="button" data-fenetre="fenetre-renommer" data-action="<?= $action ?>" data-valeur="<?= $v->e($et['nom']) ?>" data-titre="Renommer « <?= $v->e($et['nom']) ?> »">Renommer</button>
                        <?php if ($et['nb_evenements'] === 0): ?>
                            <form method="post" action="<?= $action ?>"
                                  data-confirmer="Supprimer « <?= $v->e($et['nom']) ?> » ?"
                                  data-confirmer-texte="Il n’a aucun événement : rien d’autre n’est effacé."
                                  data-confirmer-bouton="Supprimer" data-confirmer-danger>
                                <?= $v->csrf() ?><input type="hidden" name="nom" value="<?= $v->e($et['nom']) ?>"><input type="hidden" name="supprimer" value="1">
                                <button class="lien-rouge">Supprimer</button>
                            </form>
                        <?php endif ?>
                    </span>
                </li>
            <?php endforeach ?>
        </ul>
        <button class="bouton bouton--nuit reglages__ajout" type="button" data-fenetre="fenetre-etablissement">+&ensp;Ajouter un établissement</button>
    </section>

    <section class="carte" id="mot-de-passe">
        <h2 class="grand">Mon mot de passe</h2>
        <p class="discret">Connecté en tant que <b><?= $v->e($admin['email']) ?></b>. Un mot de passe de 10 caractères au moins.</p>
        <button class="bouton reglages__ajout" type="button" data-fenetre="fenetre-mot-de-passe">Changer mon mot de passe</button>
    </section>
    </div>
</div>
<p class="note">Un seul rôle dans cette première version : chaque admin peut tout faire. Le compte qui se connecte ne peut pas se retirer lui-même.</p>

<?php // Les formulaires en fenêtre (js/admin/fenetres.js). ?>
<dialog class="fenetre" id="fenetre-admin" aria-labelledby="titre-admin">
    <form method="post" action="<?= $v->url('/admin/reglages/admins') ?>">
        <?= $v->csrf() ?>
        <h2 id="titre-admin">Ajouter un admin</h2>
        <p class="discret">Il pourra tout faire dans l’admin. Donne-lui son mot de passe de vive voix : il pourra le changer ensuite.</p>
        <label class="champ"><span>Nom</span><input name="nom" maxlength="120" required autocomplete="off"></label>
        <label class="champ"><span>Email</span><input type="email" name="email" required autocomplete="off"></label>
        <label class="champ"><span>Mot de passe (10 caractères au moins)</span><input type="password" name="mot_de_passe" minlength="10" required autocomplete="new-password"></label>
        <div class="fenetre__actions">
            <button class="bouton bouton--creme" type="button" data-fermer>Annuler</button>
            <button class="bouton bouton--nuit">Créer le compte</button>
        </div>
    </form>
</dialog>

<dialog class="fenetre" id="fenetre-etablissement" aria-labelledby="titre-etablissement">
    <form method="post" action="<?= $v->url('/admin/reglages/etablissements') ?>">
        <?= $v->csrf() ?>
        <h2 id="titre-etablissement">Nouvel établissement</h2>
        <label class="champ"><span>Nom</span><input name="nom" maxlength="120" required autocomplete="off" placeholder="ESMA Cocody"></label>
        <div class="fenetre__actions">
            <button class="bouton bouton--creme" type="button" data-fermer>Annuler</button>
            <button class="bouton bouton--nuit">Ajouter</button>
        </div>
    </form>
</dialog>

<dialog class="fenetre" id="fenetre-renommer" aria-labelledby="titre-renommer">
    <form method="post" action="">
        <?= $v->csrf() ?>
        <h2 id="titre-renommer" data-fenetre-titre>Renommer</h2>
        <label class="champ"><span>Nouveau nom</span><input name="nom" maxlength="120" required autocomplete="off" data-champ-valeur></label>
        <div class="fenetre__actions">
            <button class="bouton bouton--creme" type="button" data-fermer>Annuler</button>
            <button class="bouton bouton--nuit">Renommer</button>
        </div>
    </form>
</dialog>

<dialog class="fenetre" id="fenetre-mot-de-passe" aria-labelledby="titre-mot-de-passe">
    <form method="post" action="<?= $v->url('/admin/reglages/mot-de-passe') ?>">
        <?= $v->csrf() ?>
        <h2 id="titre-mot-de-passe">Changer mon mot de passe</h2>
        <input type="hidden" name="email" value="<?= $v->e($admin['email']) ?>" autocomplete="username">
        <label class="champ"><span>Mot de passe actuel</span><input type="password" name="ancien" required autocomplete="current-password"></label>
        <label class="champ"><span>Nouveau mot de passe (10 caractères au moins)</span><input type="password" name="nouveau" minlength="10" required autocomplete="new-password"></label>
        <div class="fenetre__actions">
            <button class="bouton bouton--creme" type="button" data-fermer>Annuler</button>
            <button class="bouton">Changer</button>
        </div>
    </form>
</dialog>
