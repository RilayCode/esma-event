<?php
declare(strict_types=1);

namespace EsmaPhotos\Tests;

use EsmaPhotos\Application;
use EsmaPhotos\Csrf;
use EsmaPhotos\Depots\EvenementDepot;
use EsmaPhotos\Depots\PhotoDepot;
use EsmaPhotos\Http\Reponse;
use EsmaPhotos\Http\Requete;
use ZipArchive;

/** Ce que voit un étudiant, sans compte : l'application entière sur une base réelle. */
final class GalerieTest extends CasAvecBase
{
    private Application $app;
    private EvenementDepot $evenements;
    private int $plateau;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app = new Application($this->pdo, ['stockage' => $this->dossier . '/stockage', 'medias' => $this->dossier . '/medias'], '');
        $this->evenements = new EvenementDepot($this->pdo);
        $this->plateau = $this->creerEtablissement();
        $_SESSION = [];
    }

    private function obtenir(string $chemin, array $get = []): Reponse
    {
        return $this->app->traiter(new Requete('GET', $chemin, $get));
    }

    private function poster(string $chemin, array $post, ?string $jeton = null): Reponse
    {
        return $this->app->traiter(new Requete('POST', $chemin, [], $post, [], '', $jeton));
    }

    private function evenement(string $titre, string $date = '2026-12-12', string $statut = 'publie', ?int $etablissement = null): int
    {
        $id = $this->evenements->creer($etablissement ?? $this->plateau, $titre, $date, null);
        $this->evenements->changerStatut($id, $statut);
        return $id;
    }

    private function photo(int $ev, string $contenu = 'original', string $statut = 'traitee', ?string $prise = null): string
    {
        $uuid = sprintf('%08x-0000-4000-8000-%012x', random_int(0, 0xffffffff), random_int(0, 0xffffffffffff));
        $id = (new PhotoDepot($this->pdo))->creerEnAttente($ev, $uuid, sha1($uuid), 'DSC.jpg', strlen($contenu), 'jpg');
        $this->pdo->prepare('UPDATE photos SET statut = ?, largeur = 300, hauteur = 200, date_prise = ? WHERE id = ?')->execute([$statut, $prise, $id]);
        $fichier = "{$this->dossier}/stockage/originaux/$ev/$uuid.jpg";
        @mkdir(dirname($fichier), 0777, true);
        file_put_contents($fichier, $contenu);
        return $uuid;
    }

    /** La page sans le fil des nouveautés (données JSON du gabarit, présentes sur toutes les pages). */
    private static function visible(Reponse $reponse): string
    {
        return (string) preg_replace('#<script type="application/json" id="fil-nouveautes">.*?</script>#s', '', self::corps($reponse));
    }

    private static function corps(Reponse $reponse): string
    {
        if (is_string($reponse->corps)) {
            return $reponse->corps;
        }
        ob_start();
        ($reponse->corps)();
        return (string) ob_get_clean();
    }

    /** @return array<string,string> nom du fichier => contenu */
    private function ouvrirZip(Reponse $reponse): array
    {
        $chemin = $this->dossier . '/archive.zip';
        file_put_contents($chemin, self::corps($reponse));
        self::assertSame((string) filesize($chemin), $reponse->entetes['Content-Length']);
        $zip = new ZipArchive();
        self::assertTrue($zip->open($chemin, ZipArchive::CHECKCONS));
        $fichiers = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $fichiers[$zip->getNameIndex($i)] = $zip->getFromIndex($i);
        }
        $zip->close();
        return $fichiers;
    }

    public function test_accueil_montre_seulement_les_evenements_publies_avec_photos(): void
    {
        $this->photo($this->evenement('Gala visible'));
        $this->photo($this->evenement('Fête en brouillon', statut: 'brouillon'));
        $this->photo($this->evenement('Encore en traitement'), statut: 'en_attente');
        $html = self::corps($this->obtenir('/'));
        self::assertStringContainsString('Gala visible', $html);
        self::assertStringContainsString('/evenements/gala-visible', $html);
        self::assertStringNotContainsString('Fête en brouillon', $html);
        self::assertStringNotContainsString('Encore en traitement', $html);
    }

    public function test_accueil_sans_evenement_reste_lisible(): void
    {
        $reponse = $this->obtenir('/');
        self::assertSame(200, $reponse->statut);
        self::assertStringContainsString('Les premières photos arrivent bientôt', self::corps($reponse));
    }

    private function fil(array $get = []): array
    {
        $reponse = $this->obtenir('/fil', $get);
        self::assertSame(200, $reponse->statut);
        return json_decode(self::corps($reponse), true, flags: JSON_THROW_ON_ERROR);
    }

    public function test_accueil_mosaique_alterne_les_evenements_le_plus_recent_d_abord(): void
    {
        $ancien = $this->evenement('Gala 2025', '2025-06-01');
        $recent = $this->evenement('Gala 2026', '2026-06-01');
        $brouillon = $this->evenement('Brouillon', statut: 'brouillon');
        $a = [$this->photo($ancien), $this->photo($ancien), $this->photo($ancien)];
        $r = [$this->photo($recent), $this->photo($recent)];
        $this->photo($brouillon);
        $this->photo($recent, statut: 'masquee');

        $uuids = array_column($this->fil()['photos'], 'uuid');
        self::assertCount(5, $uuids);
        // Une de chaque, le plus récent d'abord, puis on recommence.
        self::assertContains($uuids[0], $r);
        self::assertContains($uuids[1], $a);
        self::assertContains($uuids[2], $r);
        self::assertContains($uuids[3], $a);
        self::assertContains($uuids[4], $a);
        self::assertSame($uuids, array_column($this->fil()['photos'], 'uuid'), 'même ordre d\'une visite à l\'autre dans la journée');

        $html = self::visible($this->obtenir('/'));
        self::assertStringContainsString('id="fil-accueil"', $html);
        self::assertStringContainsString('data-evenement="gala-2026"', $html);
        self::assertStringNotContainsString('Brouillon', $html);
    }

    public function test_accueil_une_pastille_garde_un_seul_evenement_et_mene_a_son_dossier(): void
    {
        $gala = $this->evenement('Gala');
        $soiree = $this->evenement('Soirée');
        $photos = [$this->photo($gala, prise: '2026-12-12 20:00:00'), $this->photo($gala, prise: '2026-12-12 19:00:00')];
        $this->photo($soiree);

        self::assertSame([$photos[1], $photos[0]], array_column($this->fil(['evenement' => 'gala'])['photos'], 'uuid'), 'dans l\'ordre de la prise de vue');
        $html = self::visible($this->obtenir('/', ['evenement' => 'gala']));
        self::assertMatchesRegularExpression('#data-evenement="gala"[^>]*aria-current="true"#', $html);
        self::assertStringContainsString('href="/evenements/gala">Ouvrir le dossier', $html);
        self::assertCount(3, $this->fil(['evenement' => 'inconnu'])['photos'], 'un événement inconnu : tout le site');
    }

    public function test_accueil_affichage_par_evenement_remet_les_dossiers(): void
    {
        $this->photo($this->evenement('Gala'));
        $mosaique = self::visible($this->obtenir('/'));
        self::assertStringContainsString('data-epingles', $mosaique);
        self::assertStringContainsString('href="/?vue=dossiers"', $mosaique);
        self::assertStringNotContainsString('class="albums"', $mosaique);

        $dossiers = self::visible($this->obtenir('/', ['vue' => 'dossiers']));
        self::assertStringContainsString('class="albums"', $dossiers);
        self::assertStringContainsString('href="/evenements/gala" aria-label="Gala', $dossiers);
        self::assertStringNotContainsString('data-epingles', $dossiers);
        self::assertMatchesRegularExpression('#pastille--dossiers"[^>]*aria-current="true"#', $dossiers);
    }

    public function test_accueil_mosaique_se_lit_page_apres_page(): void
    {
        $gala = $this->evenement('Gala');
        for ($i = 0; $i < 35; $i++) {
            $this->photo($gala);
        }
        $premiere = $this->fil();
        $seconde = $this->fil(['page' => '1']);
        self::assertCount(30, $premiere['photos']);
        self::assertTrue($premiere['suite']);
        self::assertCount(5, $seconde['photos']);
        self::assertFalse($seconde['suite']);
        self::assertCount(35, array_unique([...array_column($premiere['photos'], 'uuid'), ...array_column($seconde['photos'], 'uuid')]));
        self::assertStringContainsString('/evenements/gala#photo-', $premiere['photos'][0]['lien']);
    }

    public function test_page_evenement_liste_les_photos_visibles_dans_l_ordre_de_prise(): void
    {
        $ev = $this->evenement('Gala');
        $tard = $this->photo($ev, prise: '2026-12-12 22:00:00');
        $tot = $this->photo($ev, prise: '2026-12-12 19:00:00');
        $masquee = $this->photo($ev, statut: 'masquee');
        $attente = $this->photo($ev, statut: 'en_attente');
        $html = self::corps($this->obtenir('/evenements/gala'));
        self::assertLessThan(strpos($html, "data-uuid=\"$tard\""), strpos($html, "data-uuid=\"$tot\""));
        self::assertStringNotContainsString($masquee, $html);
        self::assertStringNotContainsString($attente, $html);
        self::assertStringContainsString("2\u{A0}photos", $html);
    }

    public function test_evenement_en_brouillon_ou_inconnu_repond_404(): void
    {
        $this->photo($this->evenement('Secret', statut: 'brouillon'));
        self::assertSame(404, $this->obtenir('/evenements/secret')->statut);
        self::assertSame(404, $this->obtenir('/evenements/nimporte')->statut);
    }

    public function test_titre_piege_est_echappe(): void
    {
        $this->photo($this->evenement('<script>alert(1)</script>'));
        self::assertStringNotContainsString('<script>alert', self::corps($this->obtenir('/')));
        self::assertStringNotContainsString('<script>alert', self::corps($this->obtenir('/evenements/script-alert-1-script')));
    }

    public function test_telecharger_un_original(): void
    {
        $uuid = $this->photo($this->evenement('Gala de fin d’année'), 'les octets exacts');
        $reponse = $this->obtenir("/photos/$uuid/original");
        self::assertSame('les octets exacts', self::corps($reponse));
        self::assertSame('image/jpeg', $reponse->entetes['Content-Type']);
        self::assertSame('17', $reponse->entetes['Content-Length']);
        self::assertSame('attachment; filename="ESMA-gala-de-fin-d-annee-001.jpg"', $reponse->entetes['Content-Disposition']);
    }

    public function test_original_masque_ou_non_publie_introuvable(): void
    {
        $masquee = $this->photo($this->evenement('Gala'), statut: 'masquee');
        $brouillon = $this->photo($this->evenement('Secret', statut: 'brouillon'));
        foreach ([$masquee, $brouillon, 'inconnu'] as $uuid) {
            self::assertSame(404, $this->obtenir("/photos/$uuid/original")->statut);
            self::assertSame(404, $this->obtenir("/photos/$uuid/retrait")->statut);
        }
    }

    public function test_zip_de_la_selection(): void
    {
        $ev = $this->evenement('Gala');
        $a = $this->photo($ev, 'AAAA');
        $this->photo($ev, 'BBBB');
        $c = $this->photo($ev, str_repeat('C', 300_000));
        $reponse = $this->poster('/evenements/gala/zip', ['photos' => "$a,$c"]);
        self::assertSame('attachment; filename="ESMA-gala.zip"', $reponse->entetes['Content-Disposition']);
        self::assertSame(['ESMA-gala-001.jpg' => 'AAAA', 'ESMA-gala-003.jpg' => str_repeat('C', 300_000)], $this->ouvrirZip($reponse));
    }

    public function test_zip_des_resultats_de_recherche_reunit_plusieurs_evenements(): void
    {
        $gala = $this->photo($this->evenement('Gala'), 'GALA');
        $tournoi = $this->photo($this->evenement('Tournoi'), 'TOUR');
        $masquee = $this->photo($this->evenement('Fête'), 'CACHE', 'masquee');
        $brouillon = $this->photo($this->evenement('Secret', statut: 'brouillon'), 'SECRET');
        $reponse = $this->poster('/me-retrouver/zip', ['photos' => "$tournoi,$gala,$masquee,$brouillon"]);
        self::assertSame('attachment; filename="ESMA-mes-photos-retrouvees.zip"', $reponse->entetes['Content-Disposition']);
        self::assertSame(['ESMA-tournoi-001.jpg' => 'TOUR', 'ESMA-gala-001.jpg' => 'GALA'], $this->ouvrirZip($reponse));
        self::assertSame(422, $this->poster('/me-retrouver/zip', ['photos' => "$masquee"])->statut);
        self::assertSame(422, $this->poster('/me-retrouver/zip', ['photos' => implode(',', range(1, 101))])->statut);
    }

    public function test_zip_ignore_les_photos_masquees_et_celles_d_un_autre_evenement(): void
    {
        $gala = $this->evenement('Gala');
        $visible = $this->photo($gala, 'OK');
        $masquee = $this->photo($gala, 'NON', 'masquee');
        $ailleurs = $this->photo($this->evenement('Secret', statut: 'brouillon'), 'NON');
        $fichiers = $this->ouvrirZip($this->poster('/evenements/gala/zip', ['photos' => "$visible,$masquee,$ailleurs"]));
        self::assertSame(['OK'], array_values($fichiers));
    }

    public function test_zip_saute_un_original_absent_du_disque(): void
    {
        $ev = $this->evenement('Gala');
        $a = $this->photo($ev, 'AAAA');
        $b = $this->photo($ev, 'BBBB');
        unlink("{$this->dossier}/stockage/originaux/$ev/$b.jpg");
        self::assertSame(['AAAA'], array_values($this->ouvrirZip($this->poster('/evenements/gala/zip', ['photos' => "$a,$b"]))));
    }

    public function test_zip_refuse_une_selection_vide_ou_trop_grande(): void
    {
        $this->photo($this->evenement('Gala'));
        self::assertSame(422, $this->poster('/evenements/gala/zip', ['photos' => ''])->statut);
        self::assertSame(422, $this->poster('/evenements/gala/zip', ['photos' => implode(',', range(1, 101))])->statut);
    }

    public function test_tout_telecharger_par_lots_de_cent(): void
    {
        $ev = $this->evenement('Gala');
        for ($i = 0; $i < 101; $i++) {
            $this->photo($ev, "photo $i");
        }
        $premier = $this->poster('/evenements/gala/zip', ['lot' => '1']);
        self::assertSame('attachment; filename="ESMA-gala-partie-1.zip"', $premier->entetes['Content-Disposition']);
        self::assertCount(100, $this->ouvrirZip($premier));
        self::assertCount(1, $this->ouvrirZip($this->poster('/evenements/gala/zip', ['lot' => '2'])));
        self::assertSame(422, $this->poster('/evenements/gala/zip', ['lot' => '3'])->statut);
    }

    public function test_demander_le_retrait_d_une_photo(): void
    {
        $uuid = $this->photo($this->evenement('Gala'));
        self::assertStringContainsString('Retirer une photo', self::corps($this->obtenir("/photos/$uuid/retrait")));
        $reponse = $this->poster("/photos/$uuid/retrait", ['motif' => 'Je préfère pas', 'contact' => 'a@b.ci'], Csrf::jeton());
        self::assertSame([303, "/photos/$uuid/retrait?envoyee=1"], [$reponse->statut, $reponse->entetes['Location']]);
        $demande = $this->pdo->query('SELECT motif, contact, statut FROM demandes_retrait')->fetchAll();
        self::assertSame([['motif' => 'Je préfère pas', 'contact' => 'a@b.ci', 'statut' => 'a_traiter']], $demande);
        self::assertStringContainsString('Demande envoyée', self::corps($this->obtenir("/photos/$uuid/retrait", ['envoyee' => '1'])));
    }

    public function test_retrait_sans_jeton_refuse_et_robot_ignore(): void
    {
        $uuid = $this->photo($this->evenement('Gala'));
        self::assertSame(419, $this->poster("/photos/$uuid/retrait", [])->statut);
        self::assertSame(303, $this->poster("/photos/$uuid/retrait", ['site' => 'http://spam'], Csrf::jeton())->statut);
        self::assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM demandes_retrait')->fetchColumn());
    }

    public function test_retrait_textes_trop_longs_raccourcis_et_demandes_limitees(): void
    {
        $uuid = $this->photo($this->evenement('Gala'));
        for ($i = 0; $i < 5; $i++) {
            $reponse = $this->poster("/photos/$uuid/retrait", ['motif' => str_repeat('é', 900), 'contact' => str_repeat('1', 300)], Csrf::jeton());
            self::assertSame(303, $reponse->statut);
        }
        $demandes = $this->pdo->query('SELECT motif, contact FROM demandes_retrait')->fetchAll();
        self::assertCount(3, $demandes);
        self::assertSame([600, 190], [mb_strlen($demandes[0]['motif']), strlen($demandes[0]['contact'])]);
    }

    public function test_page_vie_privee(): void
    {
        self::assertStringContainsString('Tes photos, ton choix', self::corps($this->obtenir('/vie-privee')));
    }

    public function test_menu_complet_sur_toutes_les_pages_sans_photo_en_bas(): void
    {
        foreach (['/', '/mes-photos', '/nouveautes', '/me-retrouver', '/vie-privee'] as $chemin) {
            $reponse = $this->obtenir($chemin);
            self::assertSame(200, $reponse->statut, $chemin);
            $page = self::corps($reponse);
            foreach (['/', '/me-retrouver', '/mes-photos', '/nouveautes', '/vie-privee'] as $lien) {
                self::assertStringContainsString("href=\"$lien\"", $page, "$chemin vers $lien");
            }
            self::assertStringNotContainsString('etudiants.webp', $page, $chemin);
        }
    }

    public function test_aucune_page_publique_ne_mene_a_l_admin(): void
    {
        $this->photo($this->evenement('Gala visible'));
        foreach (['/', '/evenements/gala-visible', '/mes-photos', '/nouveautes', '/me-retrouver', '/vie-privee', '/page-inconnue'] as $chemin) {
            $page = self::corps($this->obtenir($chemin));
            self::assertDoesNotMatchRegularExpression('#href="[^"]*/admin#', $page, $chemin);
            self::assertStringNotContainsString('Espace de l’équipe', $page, $chemin);
        }
    }

    public function test_gabarit_public_a_l_ouverture_le_bouton_des_sons_et_les_pages_preparees(): void
    {
        $reponse = $this->obtenir('/');
        $page = self::corps($reponse);
        self::assertStringContainsString('class="ouverture"', $page);
        self::assertStringContainsString('data-sons', $page);
        self::assertStringContainsString('type="speculationrules"', $page);
        // Sans ce mot-clé, la politique de sécurité bloquerait les règles écrites dans la page.
        self::assertStringContainsString("'inline-speculation-rules'", $reponse->entetes['Content-Security-Policy']);
    }

    public function test_me_retrouver_dit_clairement_que_la_recherche_n_est_pas_ouverte(): void
    {
        self::assertStringContainsString('pas encore ouverte', self::corps($this->obtenir('/me-retrouver')));
    }

    public function test_nouveautes_dernier_publie_d_abord_sans_les_brouillons(): void
    {
        $this->photo($ancien = $this->evenement('Gala ancien', '2026-12-30'));
        $this->photo($recent = $this->evenement('Tournoi récent', '2026-01-01'));
        $this->photo($this->evenement('Brouillon secret', '2026-12-12', 'brouillon'));
        $this->evenement('Publié sans photo');
        $this->pdo->exec("UPDATE evenements SET publie_le = '2026-03-01 10:00:00' WHERE id = $ancien");
        $this->pdo->exec("UPDATE evenements SET publie_le = '2026-04-01 10:00:00' WHERE id = $recent");
        $page = self::corps($this->obtenir('/nouveautes'));
        self::assertGreaterThan(strpos($page, 'Tournoi récent'), strpos($page, 'Gala ancien'));
        self::assertStringNotContainsString('Brouillon secret', $page);
        self::assertStringNotContainsString('Publié sans photo', $page);
        $quand = (int) $this->pdo->query("SELECT UNIX_TIMESTAMP('2026-04-01 10:00:00')")->fetchColumn();
        self::assertStringContainsString("data-derniere=\"$quand\"", self::corps($this->obtenir('/')));
    }

    public function test_le_fil_annonce_les_evenements_et_les_photos_ajoutees_apres_publication(): void
    {
        $gala = $this->evenement('Gala');
        $this->photo($gala);
        $this->pdo->exec("UPDATE evenements SET publie_le = '2026-03-01 10:00:00' WHERE id = $gala");
        // La fin du premier envoi, juste après la publication, ne compte pas comme un ajout.
        $this->pdo->exec("UPDATE photos SET cree_le = '2026-03-01 10:05:00' WHERE evenement_id = $gala");
        foreach (['2026-03-05 18:00:00', '2026-03-05 18:30:00'] as $quand) {
            $uuid = $this->photo($gala);
            $this->pdo->exec("UPDATE photos SET cree_le = '$quand' WHERE uuid = '$uuid'");
        }
        $masquee = $this->photo($gala, statut: 'masquee');
        $this->pdo->exec("UPDATE photos SET cree_le = '2026-03-06 09:00:00' WHERE uuid = '$masquee'");
        $this->photo($this->evenement('Brouillon', statut: 'brouillon'));

        $fil = $this->evenements->flux(20);
        self::assertSame([['photos', 2], ['evenement', 3]], array_map(static fn (array $n): array => [$n['type'], $n['nb']], $fil));
        self::assertSame((int) $this->pdo->query("SELECT UNIX_TIMESTAMP('2026-03-05 18:30:00')")->fetchColumn(), $fil[0]['ts']);

        $page = self::corps($this->obtenir('/nouveautes'));
        self::assertStringContainsString('2&nbsp;nouvelles photos', str_replace("\u{A0}", '&nbsp;', $page));
        self::assertStringContainsString('Nouvel événement', $page);
        // Toutes les pages publiques portent le fil, sans balise qui casserait le script.
        $accueil = self::corps($this->obtenir('/'));
        self::assertMatchesRegularExpression('#<script type="application/json" id="fil-nouveautes">\[\{"type":"photos"#', $accueil);
        self::assertStringNotContainsString('Brouillon', $accueil);
    }

    public function test_republier_garde_la_premiere_date_de_publication(): void
    {
        $ev = $this->evenement('Gala');
        $this->pdo->exec("UPDATE evenements SET publie_le = '2026-03-01 10:00:00' WHERE id = $ev");
        $this->evenements->changerStatut($ev, 'brouillon');
        $this->evenements->changerStatut($ev, 'publie');
        self::assertSame('2026-03-01 10:00:00', $this->pdo->query("SELECT publie_le FROM evenements WHERE id = $ev")->fetchColumn());
    }

    public function test_les_pages_vides_montrent_un_dossier_vide(): void
    {
        self::assertStringContainsString('album--vide', self::corps($this->obtenir('/')));
        self::assertStringContainsString('album--vide', self::corps($this->obtenir('/nouveautes')));
        self::assertStringContainsString('album--vide', self::corps($this->obtenir('/evenements/inconnu')));
    }

    public function test_la_securite_laisse_passer_le_prechargement_des_pages_mais_aucun_script_dans_la_page(): void
    {
        $reponse = $this->app->traiter(new Requete('GET', '/'));
        self::assertStringContainsString('<script type="speculationrules">', $reponse->corps);
        $regle = $reponse->entetes['Content-Security-Policy'];
        self::assertStringContainsString("script-src 'self' 'inline-speculation-rules';", $regle);
        self::assertStringNotContainsString("'unsafe-inline'", explode(';', strstr($regle, 'script-src'))[0]);
    }
}
