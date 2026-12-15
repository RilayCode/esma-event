<header class="entete">
    <a class="retour" href="<?= $v->url("/admin/evenements/{$ev['id']}") ?>">← <?= $v->e($ev['titre']) ?></a>
    <h1>Envoyer les photos</h1>
</header>
<?= $v->donnees('reglages-envoi', [
    'api' => $v->url("/admin/api/evenements/{$ev['id']}/envois"),
    'suivi' => $v->url("/admin/evenements/{$ev['id']}"),
    'connexion' => $v->url('/admin/connexion'),
    'tailleMorceau' => $tailleMorceau,
    'tailleMax' => $tailleMax,
]) ?>
<div class="deux-colonnes deux-colonnes--envoi">
    <div class="pile">
        <section class="depot" data-depot>
            <div class="depot__cadre">
                <div class="depot__dossier"><?= $v->partiel('partiels/dossier', [
                    'titreDossier' => $ev['titre'],
                    'details' => 'Dépose les photos ici',
                    'photosDossier' => array_map(static fn (array $p): string => $v->media($ev['id'], $p['uuid'], 'm'), $apercus),
                ]) ?></div>
                <h2>Glisse un dossier ou des photos ici</h2>
                <p class="discret petit">Seuls les JPEG et PNG sont gardés · les doublons sont repérés</p>
                <p class="depot__choix">
                    <label class="bouton">Choisir un dossier <img src="<?= $v->asset('img/connexion/chevron.svg') ?>" width="16" height="16" alt=""><input class="invisible" type="file" webkitdirectory multiple data-dossier></label>
                    <label class="bouton bouton--creme">Choisir une ou plusieurs photos<input class="invisible" type="file" accept="image/jpeg,image/png" multiple data-photos></label>
                </p>
            </div>
        </section>
        <section class="envoi-global" data-global hidden>
            <p class="surtitre" data-etape>Envoi en cours</p>
            <p class="envoi-global__chiffre"><span data-faits>0</span> / <span data-total>0</span> photos</p>
            <p class="envoi-global__detail" data-detail aria-live="polite"></p>
            <span class="envoi-global__pourcent" data-pourcent>0 %</span>
            <div class="envoi-global__segments" data-segments role="progressbar" aria-label="Avancement de l’envoi" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0"></div>
            <div class="envoi-global__suite" data-suite hidden>
                <a class="bouton" href="<?= $v->url("/admin/evenements/{$ev['id']}") ?>">Voir le suivi <img src="<?= $v->asset('img/connexion/chevron.svg') ?>" width="16" height="16" alt=""></a>
                <button class="bouton bouton--creme" data-reessayer hidden>Réessayer les échecs</button>
            </div>
        </section>
        <p class="note">Si la connexion coupe, l’envoi reprend là où il s’est arrêté. Garde l’onglet ouvert pendant l’envoi. Si tu fermes la page, redonne le même dossier ou les mêmes photos : seul ce qui manque repart.</p>
    </div>
    <div class="pile">
        <section class="carte fichiers">
            <h2>Fichiers <small data-compte>aucun pour l’instant</small></h2>
            <ul data-fichiers></ul>
            <p class="vide" data-fichiers-vide>Tes photos s’afficheront ici pendant l’envoi.</p>
            <button class="lien-orange" data-voir-tout hidden></button>
        </section>
        <section class="ignores" data-ignores hidden>
            <h2></h2>
            <ul></ul>
        </section>
    </div>
</div>
