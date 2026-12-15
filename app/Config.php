<?php
declare(strict_types=1);

namespace EsmaPhotos;

use RuntimeException;

final class Config
{
    /** @return array{base: array<string,string>, chemins: array<string,string>} */
    public static function charger(string $chemin): array
    {
        $config = is_file($chemin) ? parse_ini_file($chemin, true, INI_SCANNER_RAW) : false;
        if ($config === false || !isset($config['base'], $config['chemins'])) {
            throw new RuntimeException("Configuration absente ou incomplète : $chemin (copier config/esma-photos.exemple.ini).");
        }
        return $config;
    }
}
