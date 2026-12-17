<div class="ciel-nuages" aria-hidden="true">
    <?php for ($i = 0; $i <= 6; $i++): ?><img class="nuage nuage--<?= $i ?>" src="<?= $v->asset("img/connexion/nuage-$i.svg") ?>" alt=""><?php endfor ?>
    <img class="nuage nuage--1b" src="<?= $v->asset('img/connexion/nuage-1.svg') ?>" alt="">
</div>
<main class="connexion">
    <section class="connexion__affiche" aria-hidden="true">
        <?php for ($i = 7; $i <= 9; $i++): ?><img class="nuage nuage--<?= $i ?>" src="<?= $v->asset("img/connexion/nuage-$i.svg") ?>" alt=""><?php endfor ?>
        <p class="connexion__accroche">Vos plus<br>beaux<br><span>souvenirs.</span></p>
        <img class="connexion__etudiants" src="<?= $v->asset('img/connexion/etudiants.png') ?>" alt="">
    </section>
    <section class="connexion__droite">
        <p class="marque"><img src="<?= $v->asset('img/logo-esma-court.svg') ?>" width="121" height="35" alt="ESMA"> <span>Photos</span></p>
        <form class="connexion__formulaire" method="post" action="<?= $v->url('/admin/connexion') ?>">
            <?= $v->csrf() ?>
            <h1>Bon retour !</h1>
            <p class="discret">Connecte-toi à l’espace admin pour publier les photos des événements.</p>
            <?php if ($erreur !== null): ?><p class="alerte" role="alert"><?= $v->e($erreur) ?></p><?php endif ?>
            <label class="champ"><span>Email</span>
                <input type="email" name="email" placeholder="prenom.nom@esma.ci" value="<?= $v->e($email) ?>" autocomplete="username" required <?= $email === '' ? 'autofocus' : '' ?>>
            </label>
            <label class="champ"><span>Mot de passe</span>
                <input type="password" name="mot_de_passe" autocomplete="current-password" required <?= $email !== '' ? 'autofocus' : '' ?>>
            </label>
            <div class="connexion__options">
                <label class="case"><input type="checkbox" name="souvenir" value="1"> Se souvenir de moi</label>
                <details class="oubli">
                    <summary>Mot de passe oublié ?</summary>
                    <p>Demande à un autre admin de te recréer un compte, ou à la personne qui gère le serveur de le changer.</p>
                </details>
            </div>
            <button class="bouton bouton--large">Se connecter <img src="<?= $v->asset('img/connexion/chevron.svg') ?>" width="16" height="16" alt=""></button>
        </form>
        <p class="connexion__pied">Accès réservé à l’équipe ESMA · <a href="<?= $v->url('/') ?>">Retour aux photos →</a></p>
    </section>
</main>
