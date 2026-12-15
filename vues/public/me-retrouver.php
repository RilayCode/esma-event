<?php
/**
 * « Me retrouver » et « Ne plus apparaître dans la recherche » : la même caméra, deux usages.
 * Attend $mode ('recherche' ou 'retrait'), $active, et $evenement (ou null) pour chercher dans un seul événement.
 */
$retrait = $mode === 'retrait';
$api = $v->url($retrait ? '/me-retrouver/api/ne-plus-apparaitre' : '/me-retrouver/api/recherche');
?>
<link rel="stylesheet" href="<?= $v->asset('css/visage.css') ?>">
<div class="visage<?= $retrait ? ' visage--retrait' : '' ?>" data-visage data-mode="<?= $mode ?>" data-api="<?= $api ?>" data-csrf="<?= $v->e(\EsmaPhotos\Csrf::jeton()) ?>"<?= $evenement ? ' data-evenement="' . $v->e($evenement['slug']) . '"' : '' ?>>
    <?php if (!$active): ?>
        <?php // Fermée par l'école (Réglages) : l'attente d'origine, sans caméra. ?>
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
    <?php else: ?>
    <a class="retour visage__retour" href="<?= $v->url($retrait ? '/vie-privee' : '/') ?>"><?= $v->icone('public/chevron-bas') ?><span><?= $retrait ? 'Vie privée' : 'Tous les événements' ?></span></a>

    <section class="visage__selfie" data-etape-selfie>
        <div class="camera" data-camera data-etat="attente">
            <video class="camera__video" data-video playsinline muted aria-hidden="true"></video>
            <img class="camera__fige" data-fige alt="">
            <span class="camera__voile"></span>
            <button type="button" class="camera__invitation" data-invitation>
                <?= $v->icone('visage/recherche', 'camera__loupe') ?>
                <b>Active la caméra</b>
                <small>pour prendre ton selfie</small>
            </button>
            <span class="camera__ovale" aria-hidden="true">
                <img src="<?= $v->asset('img/visage/ovale.png') ?>" alt="" width="280" height="360">
                <?php // Un tiers de l'ovale se remplit à chaque image prise ; le tracé part du haut, dans le sens des aiguilles. ?>
                <svg viewBox="0 0 280 360" data-progression>
                    <?php for ($i = 0; $i < 3; $i++): ?>
                        <path class="camera__tiers" d="M140 3A137 177 0 1 1 140 357A137 177 0 1 1 140 3" pathLength="3" style="--i:<?= $i ?>" data-tiers></path>
                    <?php endfor ?>
                </svg>
                <span class="camera__balayage"></span>
            </span>
            <span class="pastille camera__direct"><i></i>Caméra active</span>
            <span class="pastille pastille--sombre camera__conseil" data-conseil aria-live="polite">Garde ton visage dans l’ovale</span>
            <span class="camera__flash"></span>
        </div>

        <div class="visage__texte">
            <p class="surtitre surtitre--orange visage__surtitre"><?= $retrait ? 'Vie privée' : 'Recherche par visage' ?></p>
            <h1><?= $retrait ? 'Ne plus apparaître' : 'Me retrouver' ?></h1>
            <p class="visage__chapo">
                <?php if ($retrait): ?>
                    Prends un selfie : on efface ton visage de toutes les photos, et les prochaines ne te feront plus ressortir.
                <?php else: ?>
                    Place-toi seul face à la caméra, dans un endroit bien éclairé. <span>On te montre toutes les photos où tu apparais.</span>
                <?php endif ?>
            </p>

            <?php if (!$retrait && $evenement): ?>
                <p class="visage__libelle">Chercher dans</p>
                <div class="visage__portee" role="radiogroup" aria-label="Chercher dans">
                    <button type="button" class="puce" role="radio" aria-checked="false" data-portee="">Tout l’espace</button>
                    <button type="button" class="puce" role="radio" aria-checked="true" data-portee="<?= $v->e($evenement['slug']) ?>"><?= $v->e($evenement['titre']) ?></button>
                </div>
            <?php endif ?>

            <?php if ($retrait): ?>
                <label class="visage__accord">
                    <input type="checkbox" data-accord>
                    <span>J’accepte que l’école garde une <b>empreinte</b> de mon visage (des nombres, pas la photo), seulement pour m’exclure des prochaines photos.</span>
                </label>
            <?php endif ?>

            <div class="visage__actions">
                <button class="bouton visage__declencheur" type="button" data-declencher><span class="visage__rond" aria-hidden="true"></span><span data-libelle>Prendre le selfie</span></button>
                <label class="visage__importer"><input type="file" accept="image/*" data-importer><span class="visage__importer-texte">Pas de caméra ? Importer une photo</span><span class="visage__importer-texte--large">Pas de webcam ? Importer une photo</span></label>
            </div>

            <p class="visage__cadenas"><span aria-hidden="true">🔒</span> Ton selfie n’est jamais enregistré.</p>
            <div class="visage__assurance">
                <img class="visage__nuage" src="<?= $v->asset('img/visage/nuage.svg') ?>" alt="" width="160" height="65">
                <p class="visage__assurance-titre"><span aria-hidden="true">🔒</span> Ton selfie n’est jamais enregistré.</p>
                <p>Il sert uniquement à cette recherche, puis il est effacé. Aucune autre entreprise ne le reçoit.</p>
                <a class="lien-orange" href="<?= $v->url('/vie-privee') ?>">En savoir plus sur la vie privée →</a>
            </div>
        </div>
    </section>

    <section class="visage__issue" data-issue hidden aria-live="polite"></section>

    <?php // Les morceaux que le JavaScript assemble : tous les textes restent ici. ?>
    <template data-modele="resultats">
        <div class="resultats">
            <div class="resultats__tete">
                <div>
                    <p class="surtitre surtitre--orange">Résultats</p>
                    <h2 class="resultats__titre" data-titre></h2>
                    <p class="resultats__sous-titre"><span data-sous-titre></span> · <button type="button" class="lien-orange resultats__refaire" data-refaire>Refaire un selfie</button></p>
                </div>
                <img class="resultats__selfie" data-selfie alt="Ton selfie">
            </div>
            <ul class="resultats__evenements" data-evenements></ul>
            <section class="resultats__possibles" data-possibles hidden>
                <h3>Peut-être toi aussi</h3>
                <p>La ressemblance est moins nette sur ces photos : regarde si c’est bien toi.</p>
                <ul class="resultats__grille" data-grille-possibles></ul>
            </section>
            <p class="resultats__pied"><a class="lien-discret" href="<?= $v->url('/me-retrouver/ne-plus-apparaitre') ?>">Ne plus apparaître dans la recherche</a></p>
        </div>
    </template>

    <template data-modele="evenement">
        <li class="trouve">
            <div class="trouve__tete">
                <a class="trouve__titre" data-lien><strong data-titre></strong><small data-details></small></a>
                <form method="post" data-zip><input type="hidden" name="photos"><button class="puce puce--creme" aria-label="Télécharger toutes ces photos">Tout ↓</button></form>
            </div>
            <ul class="trouve__photos" data-photos></ul>
        </li>
    </template>

    <template data-modele="photo">
        <li class="trouve__photo"><a data-lien><img data-image alt="" loading="lazy" decoding="async"></a></li>
    </template>

    <template data-modele="retire">
        <div class="cas cas--seul">
            <span class="cas__pastille cas__pastille--vert" aria-hidden="true">✓</span>
            <h2 class="cas__titre">C’est fait</h2>
            <p class="cas__texte" data-texte></p>
            <a class="bouton bouton--nuit cas__bouton" href="<?= $v->url('/') ?>">Voir les événements</a>
        </div>
    </template>

    <?php
    $cas = [
        'aucun_visage' => ['?', 'orange', 'On ne voit pas ton visage', 'Place-toi face à la caméra, sans lunettes de soleil, dans un endroit éclairé.', 'Réessayer'],
        'plusieurs_visages' => ['2', 'ciel', 'Plusieurs visages détectés', 'Prends le selfie seul : on ne peut chercher qu’une personne à la fois.', 'Réessayer'],
        'images_differentes' => ['?', 'orange', 'Tu as bougé', 'Reste immobile pendant la prise : on prend trois images à la suite.', 'Réessayer'],
        'image_illisible' => ['?', 'orange', 'Image illisible', 'Essaie avec la caméra, ou importe une autre photo (JPEG ou PNG).', 'Réessayer'],
        'aucune_photo' => ['0', 'creme', 'Aucune photo trouvée', 'Tu n’es peut-être pas encore dans les photos publiées. Parcours les événements.', 'Voir les événements'],
        'pause' => ['!', 'rouge', 'Pause de quelques minutes', '', null],
        'indisponible' => ['!', 'rouge', 'Recherche indisponible', 'Le service ne répond pas pour le moment. Réessaie dans quelques minutes.', 'Réessayer'],
        'refuse' => ['!', 'rouge', 'Ça n’a pas marché', '', 'Réessayer'],
    ];
    foreach ($cas as $code => [$signe, $teinte, $titre, $texte, $bouton]): ?>
        <template data-modele="cas-<?= $code ?>">
            <div class="cas">
                <span class="cas__pastille cas__pastille--<?= $teinte ?>" aria-hidden="true"><?= $signe ?></span>
                <h2 class="cas__titre"><?= $titre ?></h2>
                <p class="cas__texte" data-texte><?= $texte ?></p>
                <?php if ($bouton === 'Voir les événements'): ?>
                    <a class="puce puce--nuit cas__bouton" href="<?= $v->url('/') ?>"><?= $bouton ?></a>
                <?php elseif ($bouton !== null): ?>
                    <button type="button" class="puce puce--nuit cas__bouton" data-refaire><?= $bouton ?></button>
                <?php endif ?>
            </div>
        </template>
    <?php endforeach ?>
    <?php endif ?>
</div>
