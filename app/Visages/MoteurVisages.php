<?php
declare(strict_types=1);

namespace EsmaPhotos\Visages;

/**
 * Le service Python de recherche par visage (moteur/rechercher.py).
 * Les images ne font que passer : ni PHP ni Python ne les écrivent sur le disque.
 */
interface MoteurVisages
{
    /**
     * @param list<string> $images une à trois images JPEG (octets bruts) d'un même selfie
     * @return array{sures: list<array{photo_id:int, score:float}>, possibles: list<array{photo_id:int, score:float}>, bloque: bool}
     * @throws SelfieRefuse si le selfie ne montre pas un seul visage net
     * @throws MoteurIndisponible si le service ne répond pas
     */
    public function rechercher(array $images): array;

    /**
     * Pour « Ne plus apparaître » : les visages à effacer et l'empreinte de blocage, pour chaque modèle.
     * @param list<string> $images
     * @return array{visages: list<int>, empreintes: array<string, string>} empreintes en octets bruts
     * @throws SelfieRefuse
     * @throws MoteurIndisponible
     */
    public function retirer(array $images): array;

    /**
     * « Explorer davantage » : les photos où l'on retrouve la personne d'un visage déjà analysé (seulement les sûres).
     * @return list<array{photo_id:int, score:float}>
     * @throws MoteurIndisponible
     */
    public function semblables(int $visageId): array;

    /** @return array{modele:string, visages:int}|null null si le service ne répond pas */
    public function etat(): ?array;
}
