<?php
/**
 * « Me retrouver » et « Ne plus apparaître dans la recherche » : la même caméra, deux usages.
 * Attend $mode ('recherche' ou 'retrait'), $active, et $evenement (ou null) pour chercher dans un seul événement.
 */
$retrait = $mode === 'retrait';
$api = $v->url($retrait ? '/me-retrouver/api/ne-plus-apparaitre' : '/me-retrouver/api/recherche');
?>
<link rel="stylesheet" href="<?= $v->asset('css/visage.css') ?>">
<div class="visage<?= $retrait ? ' visage--retrait' : '' ?>" data-visage data-mode="<?= $mode ?>" data-api="<?= $api ?>" data-csrf="<?= $v->e(\EsmaPhotos\Csrf::jeton()) ?>" data-detecteur="<?= $v->url('/assets/vendor/mediapipe') ?>" data-zip="<?= $v->url('/me-retrouver/zip') ?>" data-photos="<?= $v->url('/photos/') ?>"<?= $evenement ? ' data-evenement="' . $v->e($evenement['slug']) . '"' : '' ?>>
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
        <?php // Le scanner : vidéo, maillage du visage en direct, cadre de visée, consignes, bulle, déclencheur (js/public/scan.js et selfie.js). ?>
        <div class="scan" data-camera data-etat="attente">
            <video class="scan__video" data-video playsinline muted aria-hidden="true"></video>
            <img class="scan__fige" data-fige alt="">
            <canvas class="scan__maillage" data-maillage aria-hidden="true"></canvas>
            <span class="scan__ombre" aria-hidden="true"></span>
            <span class="scan__visee" data-visee aria-hidden="true"><i></i><i></i><i></i><i></i><span class="scan__ligne"></span></span>

            <button type="button" class="scan__invitation" data-invitation>
                <span class="scan__icone" aria-hidden="true"><i></i><i></i><i></i><i></i></span>
                <b>Active la caméra</b>
                <small>Le cadrage se fait sur ton appareil. Ton selfie n’est jamais enregistré.</small>
            </button>

            <button type="button" class="scan__fermer" data-fermer-camera aria-label="Fermer la caméra">✕</button>
            <ul class="scan__consignes" data-consignes aria-label="Consignes">
                <li class="consigne" data-consigne="position"><span class="consigne__coche" aria-hidden="true"></span>Position de la tête</li>
                <li class="consigne" data-consigne="regard"><span class="consigne__coche" aria-hidden="true"></span>Regarde devant</li>
            </ul>
            <p class="scan__bulle" data-conseil aria-live="polite">Place ton visage dans le cadre</p>

            <ol class="scan__etapes" data-etapes aria-live="polite">
                <li data-etape="verrou">Visage verrouillé</li>
                <li data-etape="envoi">Envoi chiffré</li>
                <li data-etape="analyse">Analyse des traits du visage</li>
                <li data-etape="comparaison">Comparaison avec les photos publiées</li>
            </ol>

            <button class="scan__declencheur" type="button" data-declencher aria-label="<?= $retrait ? 'Prendre le selfie et ne plus apparaître' : 'Prendre le selfie' ?>">
                <?php // Un tiers de l'anneau se remplit à chaque image de la rafale. ?>
                <svg viewBox="0 0 100 100" aria-hidden="true">
                    <circle class="scan__anneau" cx="50" cy="50" r="46"></circle>
                    <?php // Prise automatique : il se remplit pendant que le visage reste bien cadré, puis la photo part. ?>
                    <circle class="scan__maintien" cx="50" cy="50" r="46" pathLength="1"></circle>
                    <?php for ($i = 0; $i < 3; $i++): ?>
                        <circle class="scan__tiers" cx="50" cy="50" r="46" pathLength="3" data-tiers></circle>
                    <?php endfor ?>
                </svg>
                <span class="scan__rond"></span>
            </button>
            <span class="scan__flash"></span>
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
                    <p class="surtitre surtitre--orange">Résultats de recherche</p>
                    <h2 class="resultats__titre" data-titre></h2>
                    <p class="resultats__sous-titre"><span data-sous-titre></span> · <button type="button" class="lien-orange resultats__refaire" data-refaire>Refaire un selfie</button></p>
                </div>
                <img class="resultats__selfie" data-selfie alt="Ton selfie">
            </div>

            <?php // Toutes les photos trouvées, dans un seul dossier : on le feuillette, on choisit, on télécharge, sans quitter la page. ?>
            <div class="dossier-trouve">
                <span class="album album--3 dossier-trouve__album" aria-hidden="true">
                    <span class="album__scene">
                        <img class="album__fond" src="<?= $v->asset('img/public/dossier-3.svg') ?>" alt="">
                        <span data-couverture></span>
                        <span class="album__verre" style="--masque:url(<?= $v->asset('img/public/dossier-masque.svg') ?>)"></span>
                        <img class="album__face" src="<?= $v->asset('img/public/dossier-face.svg') ?>" alt="">
                        <strong class="album__titre">Résultats de recherche</strong>
                        <small class="album__details" data-details-dossier></small>
                        <span class="album__sigle">ESMA</span>
                    </span>
                </span>
                <div class="dossier-trouve__texte">
                    <h3>Résultats de recherche</h3>
                    <p data-resume-dossier></p>
                </div>
                <div class="dossier-trouve__actions">
                    <button class="bouton bouton--contour" type="button" data-selectionner>Sélectionner</button>
                    <form method="post" action="<?= $v->url('/me-retrouver/zip') ?>" data-tout><input type="hidden" name="photos">
                        <button class="bouton bouton--nuit"><span data-tout-texte>Tout télécharger</span> <small class="dossier-trouve__poids" data-tout-poids></small></button>
                    </form>
                </div>
            </div>

            <form class="selection selection--resultats" method="post" action="<?= $v->url('/me-retrouver/zip') ?>" hidden data-selection>
                <input type="hidden" name="photos">
                <p aria-live="polite"><strong><span data-nombre></span><span class="selection__suite" data-suite></span></strong> <small data-poids></small></p>
                <button class="selection__annuler" type="button" data-annuler>Annuler</button>
                <button class="bouton">↓ Télécharger<span class="selection__zip"> (.zip)</span></button>
            </form>

            <div class="resultats__groupes" data-groupes></div>
            <section class="resultats__possibles" data-possibles hidden>
                <h3>Peut-être toi aussi</h3>
                <p>La ressemblance est moins nette sur ces photos : regarde si c’est bien toi.</p>
                <ul class="resultats__grille" data-grille-possibles></ul>
            </section>
            <p class="resultats__pied"><a class="lien-discret" href="<?= $v->url('/me-retrouver/ne-plus-apparaitre') ?>">Ne plus apparaître dans la recherche</a></p>
            <?= $v->partiel('partiels/visionneuse', ['titre' => 'Résultats de recherche', 'retour' => 'Retour aux résultats']) ?>
        </div>
    </template>

    <template data-modele="groupe">
        <section class="groupe">
            <h3 class="groupe__titre"><a data-lien><strong data-titre></strong></a><small data-details></small></h3>
            <ul class="resultats__grille" data-photos></ul>
        </section>
    </template>

    <template data-modele="photo">
        <li class="trouvee"><a data-lien><img data-image alt="" loading="lazy" decoding="async"></a><button class="coche" type="button" role="checkbox" aria-checked="false"></button></li>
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
