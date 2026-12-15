<?php
/** La photo en grand (js/public/visionneuse.js), pour un événement ou le dossier « Résultats de recherche ». Attend $titre. */
?>
<dialog class="visionneuse" aria-label="Photo en grand">
    <div class="visionneuse__haut">
        <button class="pilule" type="button" data-fermer aria-label="<?= $v->e($retour ?? 'Retour à l’événement') ?>"><?= $v->icone('public/chevron-bas') ?><span><?= $v->e($titre) ?></span></button>
        <p class="visionneuse__rang"><strong data-rang></strong><small><?= $v->e($titre) ?></small></p>
        <a class="lien-retrait" data-retrait><span>Ce n’est pas toi ou tu veux la retirer ?</span> <b>Retirer cette photo</b></a>
        <a class="bouton bouton--nuit visionneuse__telecharger" data-original download>↓ Télécharger l’original <small data-original-poids></small></a>
        <button class="rond visionneuse__partager" type="button" data-partager aria-label="Partager cette photo"><?= $v->icone('public/partager') ?></button>
        <button class="rond visionneuse__croix" type="button" data-fermer aria-label="Fermer">✕</button>
    </div>
    <div class="visionneuse__scene" data-scene>
        <button class="rond rond--fleche" type="button" data-aller="-1" aria-label="Photo précédente"><?= $v->icone('public/chevron-bas') ?></button>
        <div class="pile" data-pile><span class="pile__carte pile__carte--suivante" data-suivante></span><span class="pile__carte pile__carte--ciel"></span></div>
        <button class="rond rond--fleche rond--droite" type="button" data-aller="1" aria-label="Photo suivante"><?= $v->icone('public/chevron-bas') ?></button>
    </div>
    <div class="bande" data-bande></div>
    <p class="visionneuse__aide">← → pour naviguer · Échap pour fermer</p>
    <p class="annonce" role="status" data-mot hidden></p>
</dialog>
