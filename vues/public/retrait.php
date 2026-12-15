<?php $retour = $v->url('/evenements/' . $photo['slug']) ?>
<section class="retrait<?= $envoyee ? ' retrait--envoyee' : '' ?>">
    <div class="retrait__tete">
        <a class="retour" href="<?= $retour ?>#photo-<?= $v->e($photo['uuid']) ?>"><?= $v->icone('public/chevron-bas') ?><span>Retour à la photo</span></a>
        <?php if ($envoyee): ?><svg class="retrait__ok" viewBox="0 0 52 52" aria-hidden="true"><circle cx="26" cy="26" r="26"/><path d="m15 27 8 8 15-17"/></svg><?php endif ?>
        <h1><?= $envoyee ? 'Demande envoyée' : 'Retirer une photo' ?></h1>
        <p><?= $envoyee ? 'Merci. L’équipe de l’école va la regarder. Tant qu’elle n’a pas répondu, la photo reste visible.' : 'L’équipe de l’école reçoit ta demande et peut masquer la photo.' ?></p>
        <span class="retrait__photo"><img src="<?= $v->media($photo['evenement_id'], $photo['uuid'], 'm') ?>" alt="La photo concernée"></span>
    </div>
    <?php if ($envoyee): ?>
        <a class="bouton bouton--nuit bouton--haut" href="<?= $retour ?>">Revenir aux photos</a>
    <?php else: ?>
        <form method="post" action="<?= $v->url('/photos/' . $v->e($photo['uuid']) . '/retrait') ?>">
            <?= $v->csrf() ?>
            <label class="champ"><span>Pourquoi veux-tu la retirer ? (facultatif)</span>
                <textarea name="motif" rows="4" maxlength="600" placeholder="Écris ici…"></textarea>
            </label>
            <label class="champ"><span>Email ou téléphone pour te prévenir (facultatif)</span>
                <input name="contact" maxlength="190" autocomplete="email" placeholder="ex. prenom@email.com">
            </label>
            <label class="piege" aria-hidden="true">Laisse ce champ vide <input name="site" tabindex="-1" autocomplete="off"></label>
            <button class="bouton bouton--nuit bouton--haut">Envoyer la demande</button>
        </form>
        <script type="module" src="<?= $v->asset('js/public/retrait.js') ?>"></script>
    <?php endif ?>
    <?php if ($rechercheVisage ?? false): ?>
        <link rel="stylesheet" href="<?= $v->asset('css/visage-vie-privee.css') ?>">
        <aside class="refus-visage">
            <img class="refus-visage__nuage" src="<?= $v->asset('img/visage/nuage.svg') ?>" alt="" width="140" height="57">
            <h2>Tu ne veux plus du tout être retrouvé par la recherche par visage ?</h2>
            <p>On te demande un selfie pour savoir quels visages supprimer.</p>
            <a class="bouton bouton--refus" href="<?= $v->url('/me-retrouver/ne-plus-apparaitre') ?>">Ne plus apparaître dans la recherche</a>
        </aside>
    <?php endif ?>
</section>
