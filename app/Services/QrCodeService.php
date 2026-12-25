<?php

namespace App\Services;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

class QrCodeService
{
    /**
     * Generate a pure-PHP SVG QR code string with explicit width/height attributes
     * compatible with both browser <img> data URIs and DomPDF's php-svg-lib.
     */
    public function generateSvg(string $payload, int $size = 140, int $margin = 1): string
    {
        $renderer = new ImageRenderer(
            new RendererStyle(max(32, $size), max(0, $margin)),
            new SvgImageBackEnd
        );

        return (new Writer($renderer))->writeString($payload);
    }

    /**
     * Generate a base64-encoded data:image/svg+xml URI for embedding in HTML/PDF <img> tags.
     */
    public function generateDataUri(string $payload, int $size = 140, int $margin = 1): string
    {
        return 'data:image/svg+xml;base64,'.base64_encode($this->generateSvg($payload, $size, $margin));
    }
}
