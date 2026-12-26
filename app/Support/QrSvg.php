<?php

declare(strict_types=1);

namespace App\Support;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/** Código QR como SVG en línea (sin extensiones de PHP). */
class QrSvg
{
    public static function svg(string $texto, int $tamano = 240): string
    {
        $writer = new Writer(new ImageRenderer(new RendererStyle($tamano, 2), new SvgImageBackEnd));

        return trim((string) preg_replace('/^<\?xml[^>]*\?>\s*/', '', $writer->writeString($texto)));
    }
}
