<?php $rechercheVisage ??= false ?>
<?php if ($rechercheVisage): ?><link rel="stylesheet" href="<?= $v->asset('css/visage-vie-privee.css') ?>"><?php endif ?>
<div class="vie-privee">
    <div class="vie-privee__texte">
        <p class="surtitre surtitre--orange">Vie privée</p>
        <h1>Tes photos, ton choix.</h1>
        <?php if ($rechercheVisage): ?>
            <p>Voici, en clair, ce que la plateforme fait de ton visage et comment garder la main sur tes photos.</p>
            <a class="bouton bouton--contour bouton--refus" href="<?= $v->url('/me-retrouver/ne-plus-apparaitre') ?>">Ne plus apparaître dans la recherche</a>
        <?php else: ?>
            <p>Voici, en clair, ce que la plateforme montre et comment garder la main sur tes photos.</p>
            <a class="bouton bouton--contour" href="<?= $v->url('/') ?>">Voir les événements</a>
        <?php endif ?>
    </div>
    <ol class="cartes">
        <?php if ($rechercheVisage): ?>
            <li class="carte carte--ciel"><b>01</b><h2>Ce qu’on fait de ton selfie</h2><p>Il sert uniquement à chercher tes photos. Il n’est jamais enregistré ni envoyé à une autre entreprise.</p></li>
            <li class="carte carte--orange"><b>02</b><h2>Comment marche la recherche</h2><p>Pour chaque photo publiée, on calcule une « empreinte » des visages. Ton selfie est comparé à ces empreintes.</p></li>
        <?php else: ?>
            <li class="carte carte--ciel"><b>01</b><h2>Qui voit les photos</h2><p>Le site est ouvert à tous : les photos publiées par l’école sont visibles par toute personne qui ouvre le site.</p></li>
            <li class="carte carte--orange"><b>02</b><h2>Ce qu’on garde sur toi</h2><p>Rien. Pas de compte, pas de publicité, pas de suivi. La liste « Mes photos » reste dans ton appareil. Un cookie technique sert seulement au formulaire de retrait. Si tu actives les notifications, on garde seulement l’adresse d’envoi que donne ton téléphone, sans ton nom ; tu peux les couper à tout moment dans les réglages du téléphone.</p></li>
        <?php endif ?>
        <li class="carte carte--creme"><b>03</b><h2>Retirer une photo</h2><p>Sur chaque photo, « Retirer cette photo » envoie une demande à l’équipe de l’école.</p></li>
        <?php if ($rechercheVisage): ?>
            <li class="carte carte--rouge"><b>04</b><h2>Ne plus apparaître</h2><p>Tu peux demander à ne plus jamais être retrouvé par la recherche par visage. <a class="lien-rouge" href="<?= $v->url('/me-retrouver/ne-plus-apparaitre') ?>">C’est ici →</a></p></li>
        <?php else: ?>
            <li class="carte carte--rouge"><b>04</b><h2>Recherche par visage</h2><p>Elle n’existe pas encore ici : aucun visage n’est analysé. Cette page sera mise à jour avant son arrivée.</p></li>
        <?php endif ?>
        <li class="carte carte--nuit"><b>05</b><div><h2>Contact</h2><p>Pour toute question, adresse-toi à l’administration de ton école.</p></div></li>
    </ol>
</div>
