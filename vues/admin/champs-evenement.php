<?php
/** Les champs d'un événement : page « Nouvel événement », page « Modifier » et la fenêtre. Attend $saisie, $erreurs, $etablissements, $focus. */
$erreur = static fn (string $champ): string => isset($erreurs[$champ]) ? '<em class="champ__erreur" id="erreur-' . $champ . '">' . $v->e($erreurs[$champ]) . '</em>' : '';
$invalide = static fn (string $champ): string => isset($erreurs[$champ]) ? ' aria-invalid="true" aria-describedby="erreur-' . $champ . '"' : '';
?>
<label class="champ"><span>Établissement *</span>
    <select name="etablissement_id" required<?= $invalide('etablissement_id') ?>>
        <option value="">Choisir…</option>
        <?php foreach ($etablissements as $et): ?><option value="<?= $et['id'] ?>"<?= (string) $et['id'] === $saisie['etablissement_id'] ? ' selected' : '' ?>><?= $v->e($et['nom']) ?></option><?php endforeach ?>
    </select><?= $erreur('etablissement_id') ?>
</label>
<label class="champ"><span>Titre *</span>
    <input name="titre" maxlength="160" required value="<?= $v->e($saisie['titre']) ?>" placeholder="Gala de fin d’année"<?= $focus ? ' autofocus' : '' ?><?= $invalide('titre') ?>><?= $erreur('titre') ?>
</label>
<div class="formulaire__ligne">
    <label class="champ"><span>Date *</span><input type="date" name="date" required value="<?= $v->e($saisie['date']) ?>"<?= $invalide('date') ?>><?= $erreur('date') ?></label>
    <label class="champ"><span>Heure (facultatif)</span><input type="time" name="heure" value="<?= $v->e($saisie['heure']) ?>"<?= $invalide('heure') ?>><?= $erreur('heure') ?></label>
</div>
<label class="champ"><span>Description courte (facultatif)</span>
    <textarea name="description" rows="3" maxlength="600" placeholder="Quelques mots sur l’événement…"<?= $invalide('description') ?>><?= $v->e($saisie['description']) ?></textarea><?= $erreur('description') ?>
</label>
