<?php

namespace App\Services;

final class TourSlugResolver
{
    /**
     * Canonical mapping for legacy / shorthand tour slugs.
     *
     * @var array<string, string>
     */
    private const CANONICAL_TOUR_MAP = [
        'morning-desert-safari' => 'morning-desert-safari-dubai',
        'overnight-desert-safari' => 'overnight-desert-safari-dubai',
        'evening-desert-safari' => 'evening-desert-safari-dubai',
        'copy-of-dubai-city-tour-1' => 'dubai-city-tour',
        'luxury-vip-desert-safari-dubai' => 'evening-desert-safari-dubai',
        'vip-desert-safari-dubai' => 'evening-desert-safari-dubai',
        'desert-safari-dubai' => 'evening-desert-safari-dubai',
        'dubai-desert-safari' => 'evening-desert-safari-dubai',
        'desert-safari' => 'evening-desert-safari-dubai',
        'safari-dubai' => 'evening-desert-safari-dubai',
        'desert-safaris-dubai' => 'tours',
        'dubai-desert-safaris' => 'tours',
        'packages' => 'tours',
        'tour' => 'tours',
        'dubai-marina-dhow-cruise' => 'dhow-cruise-catamaran-cruise-dinner-dubai',
        'ocean-empress-dhow-cruise' => 'dhow-cruise-catamaran-cruise-dinner-dubai',
        'dhow-cruise-marina' => 'dhow-cruise-catamaran-cruise-dinner-dubai',
        'dhow-cruise-dubai' => 'dhow-cruise-catamaran-cruise-dinner-dubai',
        'dhow-cruise' => 'dhow-cruise-catamaran-cruise-dinner-dubai',
        'abu-dhabi-city-tour' => 'abu-dhabi-city-tour-from-dubai',
        'abu-dhabi-tour' => 'abu-dhabi-city-tour-from-dubai',
        'city-tour-dubai' => 'dubai-city-tour',
        'dubai-city-tours' => 'dubai-city-tour',
        'quad-bike-tour-dubai' => 'desert-safari-quad-biking-dubai',
        'quad-biking-safari' => 'desert-safari-quad-biking-dubai',
        'quad-biking-dubai' => 'desert-safari-quad-biking-dubai',
        'quad-bike-dubai' => 'desert-safari-quad-biking-dubai',
        'quad-biking' => 'desert-safari-quad-biking-dubai',
        'buggy-tour-dubai' => 'dune-buggy-rental-dubai',
        'dune-buggy-dubai' => 'dune-buggy-rental-dubai',
        'dune-buggy-rental' => 'dune-buggy-rental-dubai',
        'dune-buggies-dubai' => 'dune-buggy-rental-dubai',
    ];

    public static function canonical(string $slug): string
    {
        if (str_starts_with($slug, 'copy-of-')) {
            return 'dubai-city-tour';
        }

        return self::CANONICAL_TOUR_MAP[$slug] ?? $slug;
    }
}
