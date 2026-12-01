<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class RedirectAndWellKnownController extends Controller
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

    public function trafficAdvice(): JsonResponse
    {
        return response()->json([[
            'user_agent' => 'prefetch-proxy',
            'google_prefetch_proxy_eap' => ['fraction' => 1.0],
        ]], 200, [
            'Content-Type' => 'application/trafficadvice+json',
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }

    public function assetLinks(): JsonResponse
    {
        return response()->json([], 200, [
            'Content-Type' => 'application/json',
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }

    public function securityTxt(): BinaryFileResponse
    {
        return response()->file(public_path('.well-known/security.txt'), [
            'Content-Type' => 'text/plain; charset=utf-8',
            'Cache-Control' => 'public, max-age=604800',
        ]);
    }

    public function legacyTourRedirect(Request $request, string $slug): RedirectResponse
    {
        return $this->buildLegacyTourRedirect($request, $slug, null);
    }

    public function localizedLegacyTourRedirect(Request $request, string $locale, string $slug): RedirectResponse
    {
        return $this->buildLegacyTourRedirect($request, $slug, $locale);
    }

    public function localizedAliasRedirect(Request $request, string $locale, string $target): RedirectResponse
    {
        $safeLocale = ltrim(str_replace('\\', '', $locale), '/');
        $safeTarget = ltrim(str_replace('\\', '', $target), '/');
        $queryString = $request->getQueryString();

        return redirect('/'.$safeLocale.'/'.$safeTarget.($queryString ? '?'.$queryString : ''), 301);
    }

    public function blogImageRedirect(string $path): RedirectResponse
    {
        return redirect('/images/'.ltrim($path, '/\\'), 301);
    }

    public function localizedBlogImageRedirect(string $locale, string $path): RedirectResponse
    {
        return redirect('/images/'.ltrim($path, '/\\'), 301);
    }

    public function stripDefaultLocale(Request $request, string $any = ''): RedirectResponse
    {
        $safePath = ltrim(str_replace('\\', '', $any), '/');
        $target = $safePath === '' ? '/' : '/'.$safePath;
        $queryString = $request->getQueryString();

        return redirect($target.($queryString ? '?'.$queryString : ''), 301);
    }

    public function adminLegalRedirect(): RedirectResponse
    {
        return redirect()->route('admin.legal.index');
    }

    public function guestRegisterRedirect(): RedirectResponse
    {
        return redirect()->route('login');
    }

    private function buildLegacyTourRedirect(Request $request, string $slug, ?string $locale): RedirectResponse
    {
        if (str_starts_with($slug, 'copy-of-')) {
            $slug = 'dubai-city-tour';
        } elseif (isset(self::CANONICAL_TOUR_MAP[$slug])) {
            $slug = self::CANONICAL_TOUR_MAP[$slug];
        }

        $safeSlug = ltrim(str_replace('\\', '', $slug), '/');
        $prefix = $locale ? '/'.ltrim(str_replace('\\', '', $locale), '/') : '';
        $path = $safeSlug === 'tours' ? $prefix.'/tours' : $prefix.'/'.$safeSlug;
        $queryString = $request->getQueryString();

        return redirect($path.($queryString ? '?'.$queryString : ''), 301);
    }
}
