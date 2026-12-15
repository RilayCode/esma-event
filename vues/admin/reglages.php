<header class="entete"><h1>Réglages</h1></header>
<?php if ($message !== null): ?><p class="alerte<?= $message['ok'] ? ' alerte--ok' : '' ?>" role="status"><?= $v->e($message['texte']) ?></p><?php endif ?>
<div class="reglages">
    <section class="carte carte--ciel">
        <p class="surtitre">Tout le site</p>
        <h2 class="grand">Recherche par visage</h2>
        <p><span class="etiquette">Bientôt disponible</span></p>
        <p>Les étudiants pourront retrouver leurs photos avec un selfie. En attendant, le bouton « Me retrouver » n’apparaît pas. La galerie reste accessible.</p>
    </section>

    <section class="carte">
        <h2 class="grand">Comptes admin <small><?= $v->pluriel(count($admins), 'compte') ?></small></h2>
        <ul class="comptes">
            <?php foreach ($admins as $a): $moi = $a['id'] === $admin['id']; ?>
                <li<?= $moi ? ' class="moi"' : '' ?>>
                    <span class="avatar"><?= $v->e($v->initiales($a['nom'])) ?></span>
                    <span><strong><?= $v->e($a['nom']) ?></strong><small><?= $v->e($a['email']) ?></small></span>
                    <?php if ($moi): ?><em>toi</em><?php else: ?>
                        <form method="post" action="<?= $v->url("/admin/reglages/admins/{$a['id']}/retirer") ?>" data-confirmer="Retirer le compte de <?= $v->e($a['nom']) ?> ?"><?= $v->csrf() ?><button class="lien-rouge">Retirer</button></form>
                    <?php endif ?>
                </li>
            <?php endforeach ?>
        </ul>
        <details class="ajout">
            <summary class="bouton bouton--nuit">+&ensp;Ajouter un admin</summary>
            <form method="post" action="<?= $v->url('/admin/reglages/admins') ?>">
                <?= $v->csrf() ?>
                <label class="champ"><span>Nom</span><input name="nom" maxlength="120" required autocomplete="off"></label>
                <label class="champ"><span>Email</span><input type="email" name="email" required autocomplete="off"></label>
                <label class="champ"><span>Mot de passe (10 caractères au moins)</span><input type="password" name="mot_de_passe" minlength="10" required autocomplete="new-password"></label>
                <button class="bouton">Créer le compte</button>
            </form>
        </details>
    </section>

    <section class="carte">
        <h2 class="grand">Établissements <small><?= count($etablissements) ?></small></h2>
        <ul class="etablissements">
            <?php foreach ($etablissements as $et): ?>
                <li>
                    <form method="post" action="<?= $v->url("/admin/reglages/etablissements/{$et['id']}") ?>">
                        <?= $v->csrf() ?>
                        <input name="nom" value="<?= $v->e($et['nom']) ?>" maxlength="120" required aria-label="Nom de l’établissement">
                        <small><?= $v->pluriel($et['nb_evenements'], 'événement') ?></small>
                        <button class="lien-orange">Renommer</button>
                        <?php if ($et['nb_evenements'] === 0): ?><button class="lien-rouge" name="supprimer" value="1" formnovalidate>Supprimer</button><?php endif ?>
                    </form>
                </li>
            <?php endforeach ?>
        </ul>
        <form class="ligne-ajout" method="post" action="<?= $v->url('/admin/reglages/etablissements') ?>">
            <?= $v->csrf() ?>
            <input name="nom" maxlength="120" required placeholder="Nouvel établissement" aria-label="Nouvel établissement">
            <button class="bouton bouton--nuit">Ajouter</button>
        </form>
    </section>

    <section class="carte" id="mot-de-passe">
        <h2 class="grand">Mon mot de passe</h2>
        <form method="post" action="<?= $v->url('/admin/reglages/mot-de-passe') ?>">
            <?= $v->csrf() ?>
            <input type="hidden" name="email" value="<?= $v->e($admin['email']) ?>" autocomplete="username">
            <label class="champ"><span>Mot de passe actuel</span><input type="password" name="ancien" required autocomplete="current-password"></label>
            <label class="champ"><span>Nouveau mot de passe (10 caractères au moins)</span><input type="password" name="nouveau" minlength="10" required autocomplete="new-password"></label>
            <button class="bouton">Changer</button>
        </form>
    </section>
</div>
<p class="note">Un seul rôle dans cette première version : chaque admin peut tout faire. Le compte qui se connecte ne peut pas se retirer lui-même.</p>
