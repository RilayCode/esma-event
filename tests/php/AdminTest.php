<?php
declare(strict_types=1);

namespace EsmaPhotos\Tests;

use EsmaPhotos\Application;
use EsmaPhotos\Csrf;
use EsmaPhotos\Depots\PhotoDepot;
use EsmaPhotos\Http\Reponse;
use EsmaPhotos\Http\Requete;

/** Passe par l'application entière : routes, connexion, CSRF et base réelle. */
final class AdminTest extends CasAvecBase
{
    private Application $app;
    private int $etab;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app = new Application($this->pdo, ['stockage' => $this->dossier . '/stockage', 'medias' => $this->dossier . '/medias'], '');
        $this->etab = $this->creerEtablissement();
        $this->pdo->exec("INSERT INTO admins (nom, email, mot_de_passe) VALUES ('Awa Koné', 'awa@esma.test', 'x')");
        $_SESSION = ['admin_id' => (int) $this->pdo->lastInsertId()];
    }

    private function obtenir(string $chemin, array $get = []): Reponse
    {
        return $this->app->traiter(new Requete('GET', $chemin, $get));
    }

    private function poster(string $chemin, array $post = [], ?array $json = null): Reponse
    {
        return $this->app->traiter(new Requete('POST', $chemin, [], $post, [], $json === null ? '' : json_encode($json), Csrf::jeton()));
    }

    private function corps(Reponse $reponse): string
    {
        self::assertIsString($reponse->corps);
        return $reponse->corps;
    }

    private function evenement(): int
    {
        $reponse = $this->poster('/admin/evenements/nouveau', [
            'etablissement_id' => (string) $this->etab, 'titre' => 'Gala de fin d’année', 'date' => '2026-12-12', 'heure' => '19:00', 'description' => '',
        ]);
        self::assertSame(303, $reponse->statut);
        return (int) $this->pdo->query('SELECT MAX(id) FROM evenements')->fetchColumn();
    }

    /** @return array{0:int, 1:list<string>} identifiant et chemins des trois fichiers */
    private function photo(int $ev, string $statut = 'traitee'): array
    {
        $uuid = 'uuid-' . bin2hex(random_bytes(4));
        $id = (new PhotoDepot($this->pdo))->creerEnAttente($ev, $uuid, sha1($uuid), 'a.jpg', 10, 'jpg');
        $this->pdo->exec("INSERT INTO taches (photo_id) VALUES ($id)");
        $this->pdo->exec("UPDATE photos SET statut = '$statut', largeur = 300, hauteur = 200 WHERE id = $id");
        $fichiers = ["{$this->dossier}/stockage/originaux/$ev/$uuid.jpg", "{$this->dossier}/medias/$ev/$uuid-m.webp", "{$this->dossier}/medias/$ev/$uuid-e.webp"];
        foreach ($fichiers as $fichier) {
            @mkdir(dirname($fichier), 0777, true);
            file_put_contents($fichier, 'x');
        }
        return [$id, $fichiers];
    }

    public function test_page_admin_sans_connexion_redirige(): void
    {
        $_SESSION = [];
        $reponse = $this->obtenir('/admin');
        self::assertSame([303, '/admin/connexion'], [$reponse->statut, $reponse->entetes['Location']]);
    }

    public function test_api_sans_connexion_refusee_401(): void
    {
        $_SESSION = [];
        self::assertSame(401, $this->obtenir('/admin/api/evenements/1/etat')->statut);
    }

    public function test_route_sans_csrf_refusee_419(): void
    {
        $ev = $this->evenement();
        $reponse = $this->app->traiter(new Requete('POST', "/admin/api/evenements/$ev/statut", [], ['statut' => 'publie']));
        self::assertSame(419, $reponse->statut);
    }

    public function test_creer_un_evenement_mene_a_l_envoi(): void
    {
        $reponse = $this->poster('/admin/evenements/nouveau', [
            'etablissement_id' => (string) $this->etab, 'titre' => 'Gala', 'date' => '2026-12-12', 'heure' => '', 'description' => 'Une belle soirée',
        ]);
        $ev = $this->pdo->query('SELECT * FROM evenements')->fetch();
        self::assertSame("/admin/evenements/{$ev['id']}/envoi", $reponse->entetes['Location']);
        self::assertSame(['Gala', '2026-12-12', null, 'Une belle soirée'], [$ev['titre'], $ev['date_evenement'], $ev['heure'], $ev['description']]);
    }

    public function test_formulaire_incomplet_reaffiche_les_erreurs_et_la_saisie(): void
    {
        $reponse = $this->poster('/admin/evenements/nouveau', ['etablissement_id' => (string) $this->etab, 'titre' => '<b>Gala</b>', 'date' => '2026-02-31']);
        self::assertSame(422, $reponse->statut);
        self::assertStringContainsString('&lt;b&gt;Gala&lt;/b&gt;', $reponse->corps);
        self::assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM evenements')->fetchColumn());
    }

    public function test_modifier_un_evenement(): void
    {
        $ev = $this->evenement();
        $this->poster("/admin/evenements/$ev/modifier", ['etablissement_id' => (string) $this->etab, 'titre' => 'Gala 2026', 'date' => '2026-12-13', 'heure' => '']);
        $ligne = $this->pdo->query('SELECT titre, date_evenement, heure FROM evenements')->fetch();
        self::assertSame(['titre' => 'Gala 2026', 'date_evenement' => '2026-12-13', 'heure' => null], $ligne);
    }

    public function test_toutes_les_pages_admin_s_affichent(): void
    {
        $ev = $this->evenement();
        $this->photo($ev);
        foreach (['/admin', '/admin/evenements/nouveau', "/admin/evenements/$ev", "/admin/evenements/$ev/envoi", "/admin/evenements/$ev/modifier"] as $page) {
            $reponse = $this->obtenir($page);
            self::assertSame(200, $reponse->statut, $page);
            self::assertStringContainsString('</html>', $reponse->corps, $page);
        }
        self::assertSame(404, $this->obtenir('/admin/evenements/999')->statut);
    }

    public function test_preparer_un_envoi_par_l_api(): void
    {
        $ev = $this->evenement();
        $reponse = $this->poster("/admin/api/evenements/$ev/envois/preparer", [], ['fichiers' => [['nom' => 'a.jpg', 'taille' => 100, 'sha1' => sha1('a')]]]);
        self::assertSame('a_envoyer', json_decode($reponse->corps, true)['fichiers'][0]['etat']);
    }

    public function test_etat_donne_compteurs_et_progression(): void
    {
        $ev = $this->evenement();
        $this->photo($ev);
        [$id] = $this->photo($ev, 'en_attente');
        $this->pdo->exec("UPDATE taches SET statut = 'en_cours', progression = 45 WHERE photo_id = $id");
        $etat = json_decode($this->obtenir("/admin/api/evenements/$ev/etat")->corps, true);
        self::assertSame(['en_attente' => 1, 'traitee' => 1, 'erreur' => 0, 'masquee' => 0], $etat['compteurs']);
        self::assertSame(['en_cours', 45], [$etat['photos'][1]['etape'], $etat['photos'][1]['progression']]);
        self::assertStringEndsWith('-m.webp', $etat['photos'][0]['miniature_url']);
        self::assertNull($etat['photos'][1]['miniature_url']);
    }

    public function test_supprimer_efface_les_trois_fichiers(): void
    {
        [$id, $fichiers] = $this->photo($this->evenement());
        self::assertSame(200, $this->poster("/admin/api/photos/$id/supprimer")->statut);
        foreach ($fichiers as $fichier) {
            self::assertFileDoesNotExist($fichier);
        }
        self::assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM photos')->fetchColumn());
    }

    public function test_masquer_retire_les_images_du_dossier_public_puis_afficher_les_remet(): void
    {
        [$id, $fichiers] = $this->photo($this->evenement());
        $this->poster("/admin/api/photos/$id/masquer");
        self::assertFileDoesNotExist($fichiers[1]);
        self::assertFileDoesNotExist($fichiers[2]);
        self::assertSame('masquee', (new PhotoDepot($this->pdo))->trouver($id)['statut']);
        self::assertSame(200, $this->obtenir("/admin/photos/$id/miniature")->statut);

        $this->poster("/admin/api/photos/$id/afficher");
        self::assertFileExists($fichiers[1]);
        self::assertFileExists($fichiers[2]);
        self::assertSame('traitee', (new PhotoDepot($this->pdo))->trouver($id)['statut']);
    }

    public function test_supprimer_une_photo_masquee_efface_tout(): void
    {
        [$id] = $this->photo($this->evenement());
        $this->poster("/admin/api/photos/$id/masquer");
        $this->poster("/admin/api/photos/$id/supprimer");
        $restants = array_filter(
            iterator_to_array(new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->dossier, \FilesystemIterator::SKIP_DOTS))),
            static fn ($f) => $f->isFile()
        );
        self::assertSame([], $restants);
    }

    public function test_masquer_une_photo_pas_encore_traitee_refuse(): void
    {
        [$id] = $this->photo($this->evenement(), 'en_attente');
        self::assertSame(422, $this->poster("/admin/api/photos/$id/masquer")->statut);
    }

    public function test_publier_sans_photo_traitee_refuse_422(): void
    {
        $ev = $this->evenement();
        $this->photo($ev, 'en_attente');
        $reponse = $this->poster("/admin/api/evenements/$ev/statut", ['statut' => 'publie']);
        self::assertSame(422, $reponse->statut);
        self::assertNotEmpty(json_decode($reponse->corps, true)['erreur']);
    }

    public function test_publier_puis_repasser_en_brouillon(): void
    {
        $ev = $this->evenement();
        $this->photo($ev);
        self::assertSame(200, $this->poster("/admin/api/evenements/$ev/statut", ['statut' => 'publie'])->statut);
        self::assertSame('publie', $this->pdo->query('SELECT statut FROM evenements')->fetchColumn());
        $this->poster("/admin/api/evenements/$ev/statut", ['statut' => 'brouillon']);
        self::assertSame('brouillon', $this->pdo->query('SELECT statut FROM evenements')->fetchColumn());
        self::assertSame(422, $this->poster("/admin/api/evenements/$ev/statut", ['statut' => 'autre'])->statut);
    }

    public function test_relancer_une_photo_en_erreur(): void
    {
        $ev = $this->evenement();
        [$id] = $this->photo($ev, 'erreur');
        [$autre] = $this->photo($ev, 'erreur');
        $this->poster("/admin/api/photos/$id/relancer");
        $photos = new PhotoDepot($this->pdo);
        self::assertSame(['en_attente', 'erreur'], [$photos->trouver($id)['statut'], $photos->trouver($autre)['statut']]);
        $this->poster("/admin/api/evenements/$ev/relancer");
        self::assertSame('en_attente', $photos->trouver($autre)['statut']);
    }

    public function test_couverture_refuse_une_photo_d_un_autre_evenement(): void
    {
        $a = $this->evenement();
        $b = $this->evenement();
        [$photoA] = $this->photo($a);
        [$photoB] = $this->photo($b);
        self::assertSame(200, $this->poster("/admin/api/evenements/$a/couverture", ['photo_id' => (string) $photoA])->statut);
        self::assertSame(422, $this->poster("/admin/api/evenements/$a/couverture", ['photo_id' => (string) $photoB])->statut);
        self::assertSame($photoA, $this->pdo->query("SELECT couverture_photo_id FROM evenements WHERE id = $a")->fetchColumn());
    }

    private function demande(int $photoId): int
    {
        $this->pdo->exec("INSERT INTO demandes_retrait (photo_id, motif, contact) VALUES ($photoId, 'Je préfère ne pas apparaître', 'awa@exemple.test')");
        return (int) $this->pdo->lastInsertId();
    }

    public function test_accepter_une_demande_masque_la_photo_et_clot_les_demandes_identiques(): void
    {
        [$id] = $this->photo($this->evenement());
        $demande = $this->demande($id);
        $this->demande($id);
        self::assertStringContainsString('Je préfère ne pas apparaître', $this->obtenir('/admin/demandes')->corps);
        self::assertSame(200, $this->poster("/admin/api/demandes/$demande", ['decision' => 'accepter'])->statut);
        self::assertSame('masquee', (new PhotoDepot($this->pdo))->trouver($id)['statut']);
        self::assertSame(2, (int) $this->pdo->query("SELECT COUNT(*) FROM demandes_retrait WHERE statut = 'acceptee'")->fetchColumn());
    }

    public function test_refuser_une_demande_garde_la_photo(): void
    {
        [$id] = $this->photo($this->evenement());
        $demande = $this->demande($id);
        $this->poster("/admin/api/demandes/$demande", ['decision' => 'refuser']);
        self::assertSame('traitee', (new PhotoDepot($this->pdo))->trouver($id)['statut']);
        self::assertSame('refusee', $this->pdo->query('SELECT statut FROM demandes_retrait')->fetchColumn());
    }

    public function test_ajouter_puis_retirer_un_admin_mais_jamais_soi_meme(): void
    {
        $this->poster('/admin/reglages/admins', ['nom' => 'Com', 'email' => 'com@esma.test', 'mot_de_passe' => 'court']);
        self::assertSame(1, (int) $this->pdo->query('SELECT COUNT(*) FROM admins')->fetchColumn());
        $this->poster('/admin/reglages/admins', ['nom' => 'Com', 'email' => 'com@esma.test', 'mot_de_passe' => 'assez-long-ici']);
        $autre = (int) $this->pdo->query("SELECT id FROM admins WHERE email = 'com@esma.test'")->fetchColumn();
        self::assertGreaterThan(0, $autre);
        $moi = $_SESSION['admin_id'];
        $this->poster("/admin/reglages/admins/$moi/retirer");
        $this->poster("/admin/reglages/admins/$autre/retirer");
        self::assertSame([$moi], $this->pdo->query('SELECT id FROM admins')->fetchAll(\PDO::FETCH_COLUMN));
    }

    public function test_changer_son_mot_de_passe_demande_l_ancien(): void
    {
        $moi = $_SESSION['admin_id'];
        $this->pdo->prepare('UPDATE admins SET mot_de_passe = ? WHERE id = ?')->execute([password_hash('ancien-passe', PASSWORD_BCRYPT, ['cost' => 4]), $moi]);
        $lire = fn (): string => $this->pdo->query("SELECT mot_de_passe FROM admins WHERE id = $moi")->fetchColumn();
        $this->poster('/admin/reglages/mot-de-passe', ['ancien' => 'faux', 'nouveau' => 'nouveau-passe']);
        self::assertTrue(password_verify('ancien-passe', $lire()));
        $this->poster('/admin/reglages/mot-de-passe', ['ancien' => 'ancien-passe', 'nouveau' => 'nouveau-passe']);
        self::assertTrue(password_verify('nouveau-passe', $lire()));
    }

    public function test_gerer_les_etablissements(): void
    {
        $this->evenement();
        $this->poster('/admin/reglages/etablissements', ['nom' => 'ESMA Bouaké']);
        $nouveau = (int) $this->pdo->query("SELECT id FROM etablissements WHERE slug = 'esma-bouake'")->fetchColumn();
        self::assertGreaterThan(0, $nouveau);
        $this->poster("/admin/reglages/etablissements/$nouveau", ['nom' => 'ESMA Korhogo']);
        self::assertSame('ESMA Korhogo', $this->pdo->query("SELECT nom FROM etablissements WHERE id = $nouveau")->fetchColumn());
        $this->poster("/admin/reglages/etablissements/$nouveau", ['supprimer' => '1']);
        $this->poster("/admin/reglages/etablissements/{$this->etab}", ['supprimer' => '1']);
        self::assertSame([$this->etab], $this->pdo->query('SELECT id FROM etablissements')->fetchAll(\PDO::FETCH_COLUMN));
        self::assertSame(200, $this->obtenir('/admin/reglages')->statut);
    }

    public function test_les_reglages_passent_par_des_fenetres_et_des_confirmations(): void
    {
        $this->evenement();
        $this->poster('/admin/reglages/etablissements', ['nom' => 'ESMA Bouaké']);
        $page = $this->corps($this->obtenir('/admin/reglages'));
        // Ajouter, renommer et changer son mot de passe se font dans une fenêtre, ouverte par un bouton.
        foreach (['fenetre-admin', 'fenetre-etablissement', 'fenetre-renommer', 'fenetre-mot-de-passe'] as $id) {
            self::assertStringContainsString("<dialog class=\"fenetre\" id=\"$id\"", $page);
            self::assertStringContainsString("data-fenetre=\"$id\"", $page);
        }
        // Supprimer un établissement vide demande confirmation, et le formulaire envoie bien ce que le serveur attend.
        self::assertMatchesRegularExpression('/data-confirmer="Supprimer «\x{00A0}ESMA Bouaké\x{00A0}» \?"[^>]*data-confirmer-danger>.*name="supprimer" value="1"/su', $page);
        self::assertStringNotContainsString('class="ligne-ajout"', $page);
        self::assertStringNotContainsString('<details class="ajout"', $page);
        // Plus aucune boîte de confirmation du navigateur dans l'admin.
        foreach (glob(dirname(__DIR__, 2) . '/public/assets/js/admin/*.js') as $script) {
            self::assertDoesNotMatchRegularExpression('/(?<![\w.])confirm\(/', (string) file_get_contents($script), basename($script));
        }
    }

    public function test_supprimer_un_evenement_efface_ses_photos_ses_fichiers_et_rien_d_autre(): void
    {
        $ev = $this->evenement();
        $autre = $this->evenement();
        [$visible, $fichiers] = $this->photo($ev);
        [$masquee] = $this->photo($ev);
        [$voisine, $fichiersVoisins] = $this->photo($autre);
        $this->poster("/admin/api/photos/$masquee/masquer");
        $this->poster("/admin/api/evenements/$ev/couverture", ['photo_id' => (string) $visible]);
        $this->pdo->exec("INSERT INTO demandes_retrait (photo_id) VALUES ($visible)");
        $sha1 = str_repeat('a', 40);
        $this->poster("/admin/api/evenements/$ev/envois/preparer", [], ['fichiers' => [['nom' => 'b.jpg', 'taille' => 10, 'sha1' => $sha1]]]);
        $temp = "{$this->dossier}/stockage/temp/$ev-$sha1";
        mkdir($temp, 0777, true);
        file_put_contents("$temp/0", 'x');

        $reponse = $this->poster("/admin/evenements/$ev/supprimer", ['confirmation' => ' Supprimer ']);

        self::assertSame([303, '/admin'], [$reponse->statut, $reponse->entetes['Location']]);
        self::assertMatchesRegularExpression('/2\s+photos/u', $_SESSION['message']['texte']);
        self::assertSame([$autre], $this->pdo->query('SELECT id FROM evenements')->fetchAll(\PDO::FETCH_COLUMN));
        self::assertSame([$voisine], $this->pdo->query('SELECT id FROM photos')->fetchAll(\PDO::FETCH_COLUMN));
        foreach (['demandes_retrait', 'envois'] as $table) {
            self::assertSame(0, (int) $this->pdo->query("SELECT COUNT(*) FROM $table")->fetchColumn(), $table);
        }
        foreach (["stockage/originaux/$ev", "stockage/masquees/$ev", "medias/$ev", "stockage/temp/$ev-$sha1"] as $dossier) {
            self::assertDirectoryDoesNotExist("{$this->dossier}/$dossier");
        }
        foreach ($fichiersVoisins as $fichier) {
            self::assertFileExists($fichier);
        }
        self::assertStringContainsString('supprimé', $this->corps($this->obtenir('/admin')));
        self::assertArrayNotHasKey('message', $_SESSION);
    }

    public function test_sans_le_mot_supprimer_rien_n_est_efface(): void
    {
        $ev = $this->evenement();
        [, $fichiers] = $this->photo($ev);
        foreach (['', 'Gala de fin d’année'] as $mot) {
            $reponse = $this->poster("/admin/evenements/$ev/supprimer", ['confirmation' => $mot]);
            self::assertSame([303, "/admin/evenements/$ev"], [$reponse->statut, $reponse->entetes['Location']]);
            self::assertFalse($_SESSION['message']['ok']);
        }
        self::assertSame(1, (int) $this->pdo->query('SELECT COUNT(*) FROM evenements')->fetchColumn());
        self::assertFileExists($fichiers[0]);
        self::assertStringContainsString('rien n’a été supprimé', $this->corps($this->obtenir("/admin/evenements/$ev")));
    }

    public function test_la_page_de_l_evenement_propose_de_le_supprimer(): void
    {
        $ev = $this->evenement();
        self::assertStringContainsString("/admin/evenements/$ev/supprimer", $this->corps($this->obtenir("/admin/evenements/$ev")));
        self::assertSame(404, $this->poster('/admin/evenements/999/supprimer', ['confirmation' => 'supprimer'])->statut);
    }

    public function test_l_envoi_propose_aussi_une_seule_photo(): void
    {
        $ev = $this->evenement();
        self::assertStringContainsString('Choisir une ou plusieurs photos', $this->corps($this->obtenir("/admin/evenements/$ev/envoi")));
    }

    public function test_creer_un_evenement_depuis_la_fenetre_repond_en_json(): void
    {
        $erreur = $this->poster('/admin/evenements/nouveau', ['fenetre' => '1', 'etablissement_id' => (string) $this->etab, 'titre' => '', 'date' => '2026-02-31']);
        self::assertSame(422, $erreur->statut);
        $json = json_decode($this->corps($erreur), true);
        self::assertArrayHasKey('titre', $json['erreurs']);
        self::assertArrayHasKey('date', $json['erreurs']);
        self::assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM evenements')->fetchColumn());

        $ok = $this->poster('/admin/evenements/nouveau', ['fenetre' => '1', 'etablissement_id' => (string) $this->etab, 'titre' => 'Gala', 'date' => '2026-12-12']);
        $id = (int) $this->pdo->query('SELECT MAX(id) FROM evenements')->fetchColumn();
        self::assertSame(200, $ok->statut);
        self::assertSame("/admin/evenements/$id/envoi", json_decode($this->corps($ok), true)['vers']);
    }

    public function test_modifier_un_evenement_depuis_la_fenetre(): void
    {
        $ev = $this->evenement();
        $ok = $this->poster("/admin/evenements/$ev/modifier", ['fenetre' => '1', 'etablissement_id' => (string) $this->etab, 'titre' => 'Gala 2026', 'date' => '2026-12-13']);
        self::assertSame("/admin/evenements/$ev", json_decode($this->corps($ok), true)['vers']);
        self::assertSame('Gala 2026', $this->pdo->query("SELECT titre FROM evenements WHERE id = $ev")->fetchColumn());
        self::assertTrue($_SESSION['message']['ok']);
    }

    public function test_le_formulaire_d_evenement_s_ouvre_en_fenetre(): void
    {
        $ev = $this->evenement();
        $accueil = $this->corps($this->obtenir('/admin'));
        self::assertStringContainsString('<dialog class="fenetre fenetre--large" id="fenetre-evenement"', $accueil);
        self::assertStringContainsString('data-fenetre="fenetre-evenement"', $accueil);
        $suivi = $this->corps($this->obtenir("/admin/evenements/$ev"));
        self::assertStringContainsString('id="fenetre-evenement"', $suivi);
        self::assertStringContainsString("action=\"/admin/evenements/$ev/modifier\"", $suivi);
        self::assertStringContainsString('value="Gala de fin d’année"', $suivi);
    }
}
