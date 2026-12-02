@extends('layouts.app')

@php
    $isErrorPage = true;
    $isGone = !empty($goneStatus);
    $statusCode = $isGone ? '410' : '404';
    $pageTitle = $isGone
        ? 'Content Permanently Removed (410) | Dunes Discovery'
        : 'Page Not Found (404) | Dunes Discovery Tourism';
    $pageDesc = $isGone
        ? 'This page has been permanently removed. Search our current Dubai desert safari tours or explore our active experiences.'
        : 'The page you are looking for does not exist or has been moved. Explore our Dubai desert safari tours or return home.';
    $pageRobots = 'noindex, follow';
@endphp

@section('content')
<div class="page-standalone-clearance min-h-[85vh] flex items-center justify-center px-4 py-12" style="background: linear-gradient(135deg, #FFF9F5 0%, #FFF0E6 100%);">
    <div class="max-w-lg w-full bg-white/95 backdrop-blur-xl rounded-3xl shadow-xl border border-slate-200 p-8 sm:p-10 text-center">
        <div class="mb-4 text-primary">
            <i class="bi {{ $isGone ? 'bi-sign-stop-fill' : 'bi-compass-fill' }} text-6xl inline-block" aria-hidden="true" style="filter: drop-shadow(0 10px 15px rgba(246, 144, 68, 0.25));"></i>
        </div>
        <h1 class="text-5xl sm:text-6xl font-black text-slate-900 tracking-tight mb-2">{{ $statusCode }}</h1>
        <h2 class="text-lg sm:text-xl font-bold text-slate-700 mb-3">{{ $isGone ? 'This Page Has Been Permanently Removed' : 'Lost in the Dunes?' }}</h2>
        <p class="text-slate-600 text-sm leading-relaxed mb-6">
            {{ $isGone
                ? 'This URL is no longer available and has been permanently retired (HTTP 410 Gone). Use the search bar below or explore our current Dubai desert safari packages.'
                : 'The page or tour experience you are searching for might have been relocated, renamed, or is temporarily unavailable.' }}
        </p>

        <form action="{{ localized_route('tours.search') }}" method="GET" role="search" aria-label="Search Dubai Desert Safaris" class="mb-6">
            <div class="flex items-center gap-2">
                <label for="errorRecoverySearch" class="sr-only">Search desert safaris and tours</label>
                <input id="errorRecoverySearch" type="search" name="q" placeholder="Search Evening Safari, Dune Buggy, Quad Bike..." class="flex-1 min-h-[44px] rounded-full border border-slate-300 px-4 text-sm text-slate-900 focus:border-primary focus:ring-2 focus:ring-primary/20">
                <button type="submit" class="btn-desert-animated px-5 min-h-[44px] rounded-full font-bold text-white text-sm shadow-sm cursor-pointer">
                    <i class="bi bi-search" aria-hidden="true"></i> <span class="sr-only sm:not-sr-only sm:ms-1">Search</span>
                </button>
            </div>
        </form>

        <div class="flex flex-col sm:flex-row justify-center gap-3 mb-5">
            <a href="{{ localized_route('home') }}" class="btn-desert-animated px-5 py-3 rounded-full font-bold text-white text-sm shadow-md inline-flex items-center justify-center gap-2 w-full sm:w-auto min-h-[44px]">
                <i class="bi bi-house-door-fill" aria-hidden="true"></i> {{ __('ui.nav.home') }}
            </a>
            <a href="{{ localized_route('tours.index') }}" class="border-2 border-primary text-primary hover:bg-primary hover:text-white px-5 py-3 rounded-full font-bold text-sm transition-colors inline-flex items-center justify-center gap-2 w-full sm:w-auto min-h-[44px]">
                <i class="bi bi-grid-fill" aria-hidden="true"></i> {{ __('ui.common.view_all_tours') }}
            </a>
        </div>

        <div class="flex flex-wrap justify-center gap-2 text-xs mb-4">
            <a href="{{ url('/evening-desert-safari-dubai') }}" class="px-3 py-1.5 min-h-[36px] inline-flex items-center rounded-full bg-slate-100 hover:bg-orange-50 text-slate-700 hover:text-primary font-semibold transition">Evening Desert Safari</a>
            <a href="{{ url('/morning-desert-safari-dubai') }}" class="px-3 py-1.5 min-h-[36px] inline-flex items-center rounded-full bg-slate-100 hover:bg-orange-50 text-slate-700 hover:text-primary font-semibold transition">Morning Safari</a>
            <a href="{{ url('/dune-buggy-rental-dubai') }}" class="px-3 py-1.5 min-h-[36px] inline-flex items-center rounded-full bg-slate-100 hover:bg-orange-50 text-slate-700 hover:text-primary font-semibold transition">Dune Buggy Rental</a>
            <a href="{{ localized_route('blog.index') }}" class="px-3 py-1.5 min-h-[36px] inline-flex items-center rounded-full bg-slate-100 hover:bg-orange-50 text-slate-700 hover:text-primary font-semibold transition">Travel Guides</a>
        </div>

        <div class="mt-4 pt-4 border-t border-slate-200 text-slate-500 text-xs">
            Need immediate assistance? <a href="https://wa.me/971502456056?text=Hi%20Dunes%20Team%2C%20I%20need%20help%20finding%20a%20tour" target="_blank" rel="noopener noreferrer" class="btn-whatsapp text-primary font-bold hover:underline inline-flex items-center gap-1 cursor-pointer" data-action="whatsapp" data-tour-name="{{ $statusCode }} Help Finding Tour"><i class="bi bi-whatsapp" aria-hidden="true"></i> {{ __('ui.common.whatsapp_chat') }}</a>
        </div>
    </div>
</div>
@endsection
