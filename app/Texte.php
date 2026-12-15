<?php
declare(strict_types=1);

namespace EsmaPhotos;

final class Texte
{
    /** « Journée Portes Ouvertes » → « journee-portes-ouvertes ». */
    public static function slug(string $texte): string
    {
        $sansAccent = strtr(mb_strtolower($texte), [
            'à' => 'a', 'â' => 'a', 'ä' => 'a', 'á' => 'a', 'ã' => 'a', 'ç' => 'c', 'é' => 'e', 'è' => 'e', 'ê' => 'e',
            'ë' => 'e', 'î' => 'i', 'ï' => 'i', 'í' => 'i', 'ñ' => 'n', 'ô' => 'o', 'ö' => 'o', 'ó' => 'o', 'ù' => 'u',
            'û' => 'u', 'ü' => 'u', 'ú' => 'u', 'ÿ' => 'y', 'œ' => 'oe', 'æ' => 'ae',
        ]);
        $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', $sansAccent), '-');
        return $slug !== '' ? $slug : 'evenement';
    }
}
