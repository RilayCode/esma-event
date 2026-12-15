<?php
declare(strict_types=1);

namespace EsmaPhotos;

final class Uuid
{
    public static function v4(): string
    {
        $o = random_bytes(16);
        $o[6] = chr(ord($o[6]) & 0x0f | 0x40);
        $o[8] = chr(ord($o[8]) & 0x3f | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($o), 4));
    }
}
