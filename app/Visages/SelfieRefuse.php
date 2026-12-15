<?php
declare(strict_types=1);

namespace EsmaPhotos\Visages;

use RuntimeException;

/** Le selfie ne convient pas. `code` : aucun_visage, plusieurs_visages, images_differentes ou image_illisible. */
final class SelfieRefuse extends RuntimeException
{
    public const CODES = ['aucun_visage', 'plusieurs_visages', 'images_differentes', 'image_illisible'];

    public function __construct(public readonly string $raison)
    {
        parent::__construct($raison);
    }
}
