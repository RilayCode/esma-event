<?php
$retour = $ev === null ? '/admin' : "/admin/evenements/{$ev['id']}";
$erreur = static fn (string $champ): string => isset($erreurs[$champ]) ? '<em class="champ__erreur" id="erreur-' . $champ . '">' . $v->e($erreurs[$champ]) . '</em>' : '';
$invalide = static fn (string $champ): string => isset($erreurs[$champ]) ? ' aria-invalid="true" aria-describedby="erreur-' . $champ . '"' : '';
$photosDossier = array_map(static fn (array $p): string => $v->media($ev['id'], $p['uuid'], 'm'), $apercus);
?>
<header class="entete">
    <a class="retour" href="<?= $v->url($retour) ?>">← <?= $ev === null ? 'Événements' : $v->e($ev['titre']) ?></a>
    <h1><?= $v->e($titre) ?></h1>
</header>
<div class="deux-colonnes deux-colonnes--formulaire">
    <form class="carte formulaire" method="post" data-nb-photos="<?= $ev['nb_photos'] ?? 0 ?>">
        <?= $v->csrf() ?>
        <h2>Les infos de l’événement</h2>
        <p class="discret petit">Établissement, titre et date suffisent. Le reste peut attendre.</p>
        <label class="champ"><span>Établissement *</span>
            <select name="etablissement_id" required<?= $invalide('etablissement_id') ?>>
                <option value="">Choisir…</option>
                <?php foreach ($etablissements as $et): ?><option value="<?= $et['id'] ?>"<?= (string) $et['id'] === $saisie['etablissement_id'] ? ' selected' : '' ?>><?= $v->e($et['nom']) ?></option><?php endforeach ?>
            </select><?= $erreur('etablissement_id') ?>
        </label>
        <label class="champ"><span>Titre *</span>
            <input name="titre" maxlength="160" required value="<?= $v->e($saisie['titre']) ?>" placeholder="Gala de fin d’année"<?= $ev === null ? ' autofocus' : '' ?><?= $invalide('titre') ?>><?= $erreur('titre') ?>
        </label>
        <div class="formulaire__ligne">
            <label class="champ"><span>Date *</span><input type="date" name="date" required value="<?= $v->e($saisie['date']) ?>"<?= $invalide('date') ?>><?= $erreur('date') ?></label>
            <label class="champ"><span>Heure (facultatif)</span><input type="time" name="heure" value="<?= $v->e($saisie['heure']) ?>"<?= $invalide('heure') ?>><?= $erreur('heure') ?></label>
        </div>
        <label class="champ"><span>Description courte (facultatif)</span>
            <textarea name="description" rows="3" maxlength="600" placeholder="Quelques mots sur l’événement…"<?= $invalide('description') ?>><?= $v->e($saisie['description']) ?></textarea><?= $erreur('description') ?>
        </label>
        <div class="formulaire__actions">
            <button class="bouton"><?= $ev === null ? 'Créer et envoyer les photos' : 'Enregistrer' ?> <img src="<?= $v->asset('img/connexion/chevron.svg') ?>" width="16" height="16" alt=""></button>
            <a class="lien-discret" href="<?= $v->url($retour) ?>">Annuler</a>
        </div>
    </form>
    <aside class="carte carte--ciel apercu">
        <p class="surtitre">Aperçu du dossier</p>
        <?= $v->partiel('partiels/dossier', ['titreDossier' => $saisie['titre'] ?: 'Ton événement', 'details' => '', 'photosDossier' => $photosDossier, 'statutDossier' => $ev['statut'] ?? 'brouillon']) ?>
        <p class="discret petit">C’est ce que verront les étudiants une fois l’événement publié.</p>
        <p class="apercu__note"><?= $ev === null
            ? 'L’événement reste en brouillon. Après « Créer », tu arrives directement sur l’envoi des photos.'
            : 'L’adresse de la page ne change pas : les liens déjà partagés restent valables.' ?></p>
    </aside>
</div>
