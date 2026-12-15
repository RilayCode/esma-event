<section class="selfie">
    <div class="selfie__cadre" aria-hidden="true">
        <span class="selfie__etat">Bientôt</span>
        <span class="selfie__ovale"><?= $v->icone('public/moi') ?></span>
    </div>
    <div class="selfie__texte">
        <p class="surtitre surtitre--orange">Recherche par visage</p>
        <h1>Me retrouver</h1>
        <p class="chapo">Un selfie, et toutes les photos où tu apparais s’afficheront ici. Cette recherche n’est <strong>pas encore ouverte</strong> : pour l’instant, retrouve-toi en parcourant les événements.</p>
        <a class="bouton bouton--haut" href="<?= $v->url('/') ?>">Parcourir les événements</a>
        <div class="selfie__carte">
            <h2>Aucun visage n’est analysé</h2>
            <p>Ta caméra n’est pas utilisée. Avant l’ouverture, la page Vie privée expliquera ce qui change et comment refuser.</p>
            <a href="<?= $v->url('/vie-privee') ?>">En savoir plus sur la vie privée →</a>
        </div>
    </div>
</section>
