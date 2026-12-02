@props([
    'src',
    'alt' => '',
    'width' => null,
    'height' => null,
    'class' => '',
    'loading' => 'lazy',
    'decoding' => 'async',
    'fetchpriority' => null,
    'sizes' => '(max-width: 768px) 100vw, 50vw',
])
@php
    $resolvedSrc = (string) $src;
    $pathOnly = ltrim((string) parse_url($resolvedSrc, PHP_URL_PATH), '/');
    $avifCandidate = $pathOnly !== '' ? preg_replace('/\.(jpe?g|png|webp)$/i', '.avif', $pathOnly) : null;
    $webpCandidate = $pathOnly !== '' ? preg_replace('/\.(jpe?g|png|avif)$/i', '.webp', $pathOnly) : null;
    $hasAvif = $avifCandidate && $avifCandidate !== $pathOnly && is_file(public_path($avifCandidate));
    $hasWebp = $webpCandidate && $webpCandidate !== $pathOnly && is_file(public_path($webpCandidate));
@endphp
<picture>
    @if($hasAvif)
        <source srcset="{{ asset($avifCandidate) }}" type="image/avif" sizes="{{ $sizes }}">
    @endif
    @if($hasWebp)
        <source srcset="{{ asset($webpCandidate) }}" type="image/webp" sizes="{{ $sizes }}">
    @endif
    <img
        src="{{ $resolvedSrc }}"
        alt="{{ $alt }}"
        @if($width) width="{{ $width }}" @endif
        @if($height) height="{{ $height }}" @endif
        loading="{{ $loading }}"
        decoding="{{ $decoding }}"
        @if($fetchpriority) fetchpriority="{{ $fetchpriority }}" @endif
        {{ $attributes->merge(['class' => $class]) }}
    >
</picture>
