<?php
declare(strict_types=1);

use EsmaPhotos\Application;
use EsmaPhotos\Config;
use EsmaPhotos\Controleurs\ConnexionControleur;
use EsmaPhotos\Db;
use EsmaPhotos\Http\Reponse;
use EsmaPhotos\Http\Requete;
use EsmaPhotos\Visages\MoteurVisagesHttp;

require __DIR__ . '/../vendor/autoload.php';

ini_set('display_errors', '0');
date_default_timezone_set('Africa/Abidjan');

// Le site répond aussi bien sur /esma/esma-photos que sur /esma/esma-photos/public ou à la racine d'un domaine.
$base = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/');
if (!str_starts_with((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), $base)) {
    $base = preg_replace('#/public$#', '', $base);
}
$requete = Requete::depuisGlobales($base);

try {
    $config = Config::charger(__DIR__ . '/../config/esma-photos.ini');

    // Les visiteurs de la galerie n'ont aucun cookie : la session ne sert qu'à l'admin, aux demandes de retrait et à « Me retrouver ».
    if (str_starts_with($requete->chemin, '/admin') || str_ends_with($requete->chemin, '/retrait') || str_starts_with($requete->chemin, '/me-retrouver')) {
        $sessions = $config['chemins']['stockage'] . '/sessions';
        is_dir($sessions) || mkdir($sessions, 0770, true);
        session_save_path($sessions);
        session_name('esma_photos');
        session_set_cookie_params([
            'path' => $base . '/',
            'httponly' => true,
            'samesite' => 'Lax',
            'secure' => ($_SERVER['HTTPS'] ?? 'off') !== 'off',
        ]);
        session_start([
            'use_strict_mode' => true,
            'gc_maxlifetime' => ConnexionControleur::DUREE_SOUVENIR,
            // Les appels du JavaScript lisent la session sans la bloquer : trois envois peuvent avancer ensemble.
            'read_and_close' => $requete->estApi(),
        ]);
    }

    $moteurVisages = new MoteurVisagesHttp($config['visage']['adresse'] ?? 'http://127.0.0.1:8765');
    $application = new Application(Db::connexion($config), $config['chemins'], $base, $moteurVisages, $config['push']['cle_publique'] ?? '');
    $reponse = $application->traiter($requete);
} catch (Throwable $e) {
    error_log('ESMA Photos : ' . $e);
    $message = 'Le site a rencontré un problème. Réessaie dans un instant.';
    $reponse = $requete->estApi()
        ? Reponse::json(['erreur' => $message], 500)
        : new Reponse(500, "<!DOCTYPE html><html lang=\"fr\"><meta charset=\"utf-8\"><title>Oups</title><body style=\"font:18px system-ui;margin:15vh auto;max-width:30em;padding:0 1em\"><h1>Oups.</h1><p>$message</p></body></html>");
}
$reponse->envoyer();
