<?php

namespace App\Http\Controllers;

use App\Services\TourSlugResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class RedirectAndWellKnownController extends Controller
{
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
        $slug = TourSlugResolver::canonical($slug);
        $safeSlug = ltrim(str_replace('\\', '', $slug), '/');
        $prefix = $locale ? '/'.ltrim(str_replace('\\', '', $locale), '/') : '';
        $path = $safeSlug === 'tours' ? $prefix.'/tours' : $prefix.'/'.$safeSlug;
        $queryString = $request->getQueryString();

        return redirect($path.($queryString ? '?'.$queryString : ''), 301);
    }
}
