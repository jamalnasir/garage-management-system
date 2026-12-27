<?php

namespace App\Support;

use Picqer\Barcode\Renderers\SvgRenderer;
use Picqer\Barcode\Types\TypeCode128;
use Throwable;

class Barcode
{
    /**
     * A Code 128 barcode as inline SVG, or null when the text has
     * characters a barcode cannot carry.
     */
    public static function svg(string $code, float $width = 220, float $height = 44): ?string
    {
        try {
            $svg = (new SvgRenderer)
                ->setSvgType(SvgRenderer::TYPE_SVG_INLINE)
                ->render((new TypeCode128)->getBarcode($code), $width, $height);
        } catch (Throwable) {
            return null;
        }

        return $svg;
    }
}
