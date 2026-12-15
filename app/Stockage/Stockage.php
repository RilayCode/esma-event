<?php
declare(strict_types=1);

namespace EsmaPhotos\Stockage;

/** Accès aux originaux. Disque local aujourd'hui, stockage en ligne plus tard. */
interface Stockage
{
    /** Déplace le fichier source vers la clé donnée (ex. « originaux/12/uuid.jpg »). */
    public function ecrireDepuisFichier(string $cle, string $cheminSource): void;

    /** @return resource */
    public function ouvrirLecture(string $cle);

    public function existe(string $cle): bool;

    public function supprimer(string $cle): void;

    /** Efface un dossier et tout ce qu'il contient. Sans effet s'il n'existe pas. */
    public function supprimerDossier(string $cle): void;

    public function taille(string $cle): int;
}
