<?php
/**
 * La photo en grand (js/public/visionneuse.js), pour un événement ou le dossier « Résultats de recherche ». Attend $titre.
 * En haut la photo (on balaie pour changer), dessous ses actions, puis « Explorer davantage » (js/public/explorer.js).
 */
?>
<dialog class="visionneuse" aria-label="Photo en grand">
    <div class="visionneuse__haut">
        <button class="pilule" type="button" data-fermer aria-label="<?= $v->e($retour ?? 'Retour à l’événement') ?>"><?= $v->icone('public/chevron-bas') ?><span><?= $v->e($titre) ?></span></button>
        <p class="visionneuse__rang"><strong data-rang></strong><small><?= $v->e($titre) ?></small></p>
        <button class="rond visionneuse__croix" type="button" data-fermer aria-label="Fermer">✕</button>
    </div>
    <div class="visionneuse__scene" data-scene>
        <button class="rond rond--fleche" type="button" data-aller="-1" aria-label="Photo précédente"><?= $v->icone('public/chevron-bas') ?></button>
        <div class="pile" data-pile><span class="pile__carte pile__carte--suivante" data-suivante></span><span class="pile__carte pile__carte--ciel"></span></div>
        <button class="rond rond--fleche rond--droite" type="button" data-aller="1" aria-label="Photo suivante"><?= $v->icone('public/chevron-bas') ?></button>
    </div>
    <div class="visionneuse__actions">
        <button class="rond visionneuse__partager" type="button" data-partager aria-label="Partager cette photo"><?= $v->icone('public/partager') ?></button>
        <a class="bouton bouton--nuit visionneuse__telecharger" data-original download>↓ Télécharger <small data-original-poids></small></a>
        <a class="lien-retrait" data-retrait><span>Ce n’est pas toi ou tu veux la retirer ?</span> <b>Retirer cette photo</b></a>
    </div>
    <p class="visionneuse__aide">← → pour changer de photo · Échap pour fermer</p>
    <section class="explorer" data-explorer aria-labelledby="explorer-titre">
        <h2 id="explorer-titre">Explorer davantage</h2>
        <p class="explorer__sujet" data-explorer-sujet hidden></p>
        <div class="explorer__mosaique" data-explorer-mosaique></div>
        <span data-explorer-guetteur></span>
        <p class="explorer__fin" data-explorer-fin hidden></p>
    </section>
    <p class="annonce" role="status" data-mot hidden></p>
</dialog>
