<section class="liste-page" data-photos="<?= $v->url('/photos/') ?>">
    <h1>Mes photos</h1>
    <p class="chapo">Ce que tu as téléchargé avec cet appareil. Cette liste reste ici : l’école ne la voit pas.</p>
    <div class="message message--court" data-vide hidden>
        <?= $v->partiel('public/dossier-vide') ?>
        <h2>Tu n’as encore rien téléchargé</h2>
        <p>Ouvre un événement et télécharge une photo : elle s’ajoute ici, et tu la retrouves en un geste.</p>
        <a class="bouton bouton--nuit" href="<?= $v->url('/') ?>">Voir les événements</a>
    </div>
    <div data-contenu hidden>
        <ul class="souvenirs" data-images></ul>
        <ul class="nouveautes archives" data-archives></ul>
        <button class="selection__annuler" type="button" data-effacer>Effacer cette liste</button>
    </div>
    <noscript><p class="chapo">Active JavaScript pour voir cette liste.</p></noscript>
</section>
