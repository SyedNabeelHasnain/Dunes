@extends('layouts.admin')

@section('page_title', 'SEO & Metadata Management')

@section('content')
<div class="rounded-2xl border border-slate-200 bg-white shadow-xs overflow-hidden mb-8">
    <div class="px-6 py-4 border-b border-slate-100 bg-white">
        <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
            <div class="flex items-center gap-4">
                <div class="w-12 h-12 rounded-full border border-slate-200 bg-slate-50 text-primary flex items-center justify-center text-xl shrink-0">
                    <i class="bi bi-search"></i>
                </div>
                <div>
                    <h5 class="text-base font-extrabold text-slate-900 leading-tight">SEO & Metadata Management</h5>
                    <div class="text-xs text-slate-500 mt-0.5">Configure global default metadata and custom per-page SEO titles, descriptions, keywords, and OpenGraph social share cards.</div>
                </div>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('admin.settings.seo-templates.index') }}" class="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-slate-50 hover:bg-slate-100 px-3 py-1.5 text-xs font-bold text-slate-700 transition">
                    <i class="bi bi-diagram-3"></i> SEO Templates
                </a>
                <a href="{{ route('admin.settings.robots.index') }}" class="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-slate-50 hover:bg-slate-100 px-3 py-1.5 text-xs font-bold text-slate-700 transition">
                    <i class="bi bi-robot"></i> robots.txt &amp; AI Bots
                </a>
                <a href="{{ route('admin.settings.keywords.index') }}" class="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-slate-50 hover:bg-slate-100 px-3 py-1.5 text-xs font-bold text-slate-700 transition">
                    <i class="bi bi-tags"></i> Keyword Matrix
                </a>
                <a href="{{ route('admin.governance.index') }}" class="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-slate-50 hover:bg-slate-100 px-3 py-1.5 text-xs font-bold text-slate-700 transition">
                    <i class="bi bi-shield-check"></i> Governance Hub
                </a>
            </div>
        </div>
    </div>
    
    <div class="p-6">
        <form action="{{ route('admin.settings.update') }}" method="POST" enctype="multipart/form-data">
            @csrf
            <input type="hidden" name="seo_form_submitted" value="1">

            <!-- Alpine Nav Tabs -->
            <div x-data="{ activeTab: 'default' }">
                <div class="flex items-center gap-1.5 p-1.5 bg-slate-100/80 rounded-2xl border border-slate-200/80 mb-6 overflow-x-auto">
                    <button type="button" @click="activeTab = 'default'" :class="activeTab === 'default' ? 'bg-primary text-white shadow-xs' : 'text-slate-600 hover:text-slate-900 hover:bg-white/60'" class="px-3.5 py-2 rounded-xl text-xs font-bold transition shrink-0" id="default-tab">
                        Global Defaults
                    </button>
                    <button type="button" @click="activeTab = 'home'" :class="activeTab === 'home' ? 'bg-primary text-white shadow-xs' : 'text-slate-600 hover:text-slate-900 hover:bg-white/60'" class="px-3.5 py-2 rounded-xl text-xs font-bold transition shrink-0" id="home-tab">
                        Homepage
                    </button>
                    <button type="button" @click="activeTab = 'tours'" :class="activeTab === 'tours' ? 'bg-primary text-white shadow-xs' : 'text-slate-600 hover:text-slate-900 hover:bg-white/60'" class="px-3.5 py-2 rounded-xl text-xs font-bold transition shrink-0" id="tours-tab">
                        Tours Catalog
                    </button>
                    <button type="button" @click="activeTab = 'blog'" :class="activeTab === 'blog' ? 'bg-primary text-white shadow-xs' : 'text-slate-600 hover:text-slate-900 hover:bg-white/60'" class="px-3.5 py-2 rounded-xl text-xs font-bold transition shrink-0" id="blog-tab">
                        Blog Catalog
                    </button>
                    <button type="button" @click="activeTab = 'about'" :class="activeTab === 'about' ? 'bg-primary text-white shadow-xs' : 'text-slate-600 hover:text-slate-900 hover:bg-white/60'" class="px-3.5 py-2 rounded-xl text-xs font-bold transition shrink-0" id="about-tab">
                        About Us
                    </button>
                    <button type="button" @click="activeTab = 'contact'" :class="activeTab === 'contact' ? 'bg-primary text-white shadow-xs' : 'text-slate-600 hover:text-slate-900 hover:bg-white/60'" class="px-3.5 py-2 rounded-xl text-xs font-bold transition shrink-0" id="contact-tab">
                        Contact Us
                    </button>
                    <button type="button" @click="activeTab = 'faq'" :class="activeTab === 'faq' ? 'bg-primary text-white shadow-xs' : 'text-slate-600 hover:text-slate-900 hover:bg-white/60'" class="px-3.5 py-2 rounded-xl text-xs font-bold transition shrink-0" id="faq-tab">
                        FAQ Page
                    </button>
                    <button type="button" @click="activeTab = 'rate-card'" :class="activeTab === 'rate-card' ? 'bg-primary text-white shadow-xs' : 'text-slate-600 hover:text-slate-900 hover:bg-white/60'" class="px-3.5 py-2 rounded-xl text-xs font-bold transition shrink-0" id="rate-card-tab">
                        Rate Card
                    </button>
                    <button type="button" @click="activeTab = 'sunset'" :class="activeTab === 'sunset' ? 'bg-primary text-white shadow-xs' : 'text-slate-600 hover:text-slate-900 hover:bg-white/60'" class="px-3.5 py-2 rounded-xl text-xs font-bold transition shrink-0" id="sunset-tab">
                        Sunset Guide
                    </button>
                    <button type="button" @click="activeTab = 'press'" :class="activeTab === 'press' ? 'bg-primary text-white shadow-xs' : 'text-slate-600 hover:text-slate-900 hover:bg-white/60'" class="px-3.5 py-2 rounded-xl text-xs font-bold transition shrink-0" id="press-tab">
                        Press Kit
                    </button>
                    <button type="button" @click="activeTab = 'indexnow'" :class="activeTab === 'indexnow' ? 'bg-primary text-white shadow-xs' : 'text-slate-600 hover:text-slate-900 hover:bg-white/60'" class="px-3.5 py-2 rounded-xl text-xs font-bold transition shrink-0" id="indexnow-tab">
                        IndexNow Protocol
                    </button>
                    <button type="button" @click="activeTab = 'verifications'" :class="activeTab === 'verifications' ? 'bg-primary text-white shadow-xs' : 'text-slate-600 hover:text-slate-900 hover:bg-white/60'" class="px-3.5 py-2 rounded-xl text-xs font-bold transition shrink-0" id="verifications-tab">
                        Search Engine Verifications
                    </button>
                </div>

                <div id="seoTabsContent">
                    <!-- 1. Global Defaults -->
                    <div x-show="activeTab === 'default'" id="tab-default">
                        <div class="p-5 bg-slate-50/70 rounded-2xl border border-slate-200/80">
                            <div class="flex items-center justify-between mb-3 flex-wrap gap-2">
                                <h6 class="text-xs font-black uppercase tracking-wider text-primary flex items-center gap-2">
                                    <i class="bi bi-globe"></i> Global Fallback SEO Settings
                                </h6>
                                <span class="rounded-full border border-primary/20 bg-amber-500/10 px-3 py-1 text-[11px] font-bold text-primary">Sitewide Fallback</span>
                            </div>
                            <p class="text-xs text-slate-500 mb-4">Applied across all general pages whenever specific page meta is not provided.</p>

                            <div class="mb-4">
                                <div class="flex justify-between items-center mb-1.5">
                                    <label for="seo_default_title" class="block text-xs font-bold text-slate-700">Default Meta Title</label>
                                    <span class="text-[11px] text-slate-400 char-count" data-target="seo_default_title">0 / 60</span>
                                </div>
                                <input type="text" name="seo_default_title" id="seo_default_title" class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-xs text-slate-800 placeholder-slate-400 outline-hidden transition focus:border-primary focus:ring-1 focus:ring-primary seo-input" value="{{ $settings['seo_default_title'] ?? '' }}" placeholder="Dunes Discovery Tourism | Premium Dubai Desert Safari Tours">
                            </div>

                            <div class="mb-4">
                                <div class="flex justify-between items-center mb-1.5">
                                    <label for="seo_default_description" class="block text-xs font-bold text-slate-700">Default Meta Description</label>
                                    <span class="text-[11px] text-slate-400 char-count" data-target="seo_default_description">0 / 160</span>
                                </div>
                                <textarea name="seo_default_description" id="seo_default_description" rows="3" class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-xs text-slate-800 placeholder-slate-400 outline-hidden transition focus:border-primary focus:ring-1 focus:ring-primary seo-input" placeholder="Experience Dubai's premier desert safari adventures...">{{ $settings['seo_default_description'] ?? '' }}</textarea>
                            </div>

                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <div>
                                    <label for="seo_default_keywords" class="block text-xs font-bold text-slate-700 mb-1.5">Default Meta Keywords</label>
                                    <input type="text" name="seo_default_keywords" id="seo_default_keywords" class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-xs text-slate-800 placeholder-slate-400 outline-hidden transition focus:border-primary focus:ring-1 focus:ring-primary" value="{{ $settings['seo_default_keywords'] ?? '' }}" placeholder="desert safari dubai, dunes discovery, evening safari">
                                </div>
                                <div class="p-3 bg-white rounded-xl border border-slate-200">
                                    <label class="block text-xs font-bold text-slate-700 mb-1">Default OpenGraph & Sitewide Social Share Image</label>
                                    <div class="flex items-center gap-3 mb-2.5">
                                        <div class="w-16 h-12 rounded-lg overflow-hidden border border-slate-200 bg-slate-100 shrink-0">
                                            @php
                                                $defOgPreview = !empty($settings['seo_default_og_image']) 
                                                    ? (str_starts_with($settings['seo_default_og_image'], 'http') ? $settings['seo_default_og_image'] : asset(ltrim($settings['seo_default_og_image'], '/'))) 
                                                    : asset('images/desert-safari-poster.avif');
                                            @endphp
                                            <img src="{{ $defOgPreview }}" alt="Default OG Preview" class="w-full h-full object-cover">
                                        </div>
                                        <div class="text-[11px] text-slate-500 overflow-hidden">
                                            <span class="truncate block text-slate-400 font-mono text-[10px]">{{ $settings['seo_default_og_image'] ?? '/images/desert-safari-poster.avif' }}</span>
                                            <span class="text-[10px] text-sky-600 font-semibold">1200x630px Recommended</span>
                                        </div>
                                    </div>
                                    <div class="mb-2">
                                        <input type="file" name="seo_default_og_image_file" id="seo_default_og_image_file" accept="image/jpeg,image/png,image/webp,image/avif" class="w-full text-xs text-slate-600 file:mr-2 file:py-1 file:px-2.5 file:rounded-lg file:border-0 file:text-xs file:font-bold file:bg-primary/10 file:text-primary hover:file:bg-primary/20 cursor-pointer">
                                    </div>
                                    <input type="text" name="seo_default_og_image" id="seo_default_og_image" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-xs text-slate-800 placeholder-slate-400 outline-hidden transition focus:border-primary focus:ring-1 focus:ring-primary" value="{{ $settings['seo_default_og_image'] ?? '' }}" placeholder="/images/desert-safari-poster.avif">
                                </div>
                            </div>

                            <div class="mt-4 p-4 bg-white rounded-xl border border-slate-200 flex items-start gap-3">
                                <input type="checkbox" name="seo_index_tracking_params" id="seo_index_tracking_params" value="1" {{ ($settings['seo_index_tracking_params'] ?? '0') === '1' ? 'checked' : '' }} class="mt-0.5 rounded border-slate-300 text-primary focus:ring-primary">
                                <div>
                                    <label for="seo_index_tracking_params" class="block text-xs font-bold text-slate-800 cursor-pointer">Allow Tracking Parameter URLs (<code>utm_*</code>, <code>gclid</code>, <code>fbclid</code>) to Remain Indexable</label>
                                    <p class="text-[11px] text-slate-500 mt-0.5">Recommended <strong>OFF</strong> (default): prevents duplicate URL indexing in Google Search Console by applying <code>noindex, follow</code> when tracking parameters are present while keeping canonical URLs clean.</p>
                                </div>
                            </div>

                            <div class="mt-4 grid grid-cols-1 md:grid-cols-2 gap-4">
                                <div class="p-4 bg-white rounded-xl border border-slate-200 space-y-2">
                                    <label for="twitter_handle" class="block text-xs font-bold text-slate-700">Twitter / X Brand Handle</label>
                                    <input type="text" name="twitter_handle" id="twitter_handle" class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs text-slate-800" value="{{ $settings['twitter_handle'] ?? '@dunesdiscovery' }}" placeholder="@dunesdiscovery">
                                    <label for="site_description" class="block text-xs font-bold text-slate-700 pt-1">Organization Entity Description (JSON-LD)</label>
                                    <textarea name="site_description" id="site_description" rows="2" class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs text-slate-800" placeholder="Licensed Dubai Destination Management Company...">{{ $settings['site_description'] ?? '' }}</textarea>
                                </div>
                                <div class="p-4 bg-white rounded-xl border border-slate-200 space-y-2.5">
                                    <input type="hidden" name="schema_use_verified_review_count_present" value="1">
                                    <label class="flex items-start gap-2.5 cursor-pointer">
                                        <input type="checkbox" name="schema_use_verified_review_count" id="schema_use_verified_review_count" value="1" {{ ($settings['schema_use_verified_review_count'] ?? '0') === '1' ? 'checked' : '' }} class="mt-0.5 rounded border-slate-300 text-primary focus:ring-primary">
                                        <div>
                                            <span class="block text-xs font-bold text-slate-800">Use Strictly Live DB-Approved Reviews in Schema &amp; llms.txt</span>
                                            <span class="text-[11px] text-slate-500">When enabled, AggregateRating &amp; AI summaries compute rating/count strictly from approved first-party DB reviews instead of manual override numbers.</span>
                                        </div>
                                    </label>
                                    <div class="grid grid-cols-2 gap-3 pt-1">
                                        <div>
                                            <label for="schema_homepage_rating" class="block text-[11px] font-bold text-slate-600 mb-1">Fallback Rating</label>
                                            <input type="text" name="schema_homepage_rating" id="schema_homepage_rating" class="w-full rounded-xl border border-slate-200 px-3 py-1.5 text-xs" value="{{ $settings['schema_homepage_rating'] ?? '4.9' }}">
                                        </div>
                                        <div>
                                            <label for="schema_homepage_review_count" class="block text-[11px] font-bold text-slate-600 mb-1">Fallback Review Count</label>
                                            <input type="number" name="schema_homepage_review_count" id="schema_homepage_review_count" min="0" class="w-full rounded-xl border border-slate-200 px-3 py-1.5 text-xs" value="{{ $settings['schema_homepage_review_count'] ?? '2847' }}">
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- 2. Homepage SEO -->
                    <div x-show="activeTab === 'home'" id="tab-home" x-cloak>
                        <div class="p-5 bg-slate-50/70 rounded-2xl border border-slate-200/80">
                            <div class="flex items-center justify-between mb-3 flex-wrap gap-2">
                                <h6 class="text-xs font-black uppercase tracking-wider text-primary flex items-center gap-2">
                                    <i class="bi bi-house"></i> Homepage SEO Settings (/)
                                </h6>
                                <span class="rounded-full border border-emerald-200 bg-emerald-50 px-3 py-1 text-[11px] font-bold text-emerald-700">High Priority</span>
                            </div>

                            <div class="mb-4">
                                @include('admin.partials.pricing-tokens-helper')
                            </div>

                            <div class="mb-4">
                                <div class="flex justify-between items-center mb-1.5">
                                    <label for="seo_home_title" class="block text-xs font-bold text-slate-700">Homepage Meta Title</label>
                                    <span class="text-[11px] text-slate-400 char-count" data-target="seo_home_title">0 / 60</span>
                                </div>
                                <input type="text" name="seo_home_title" id="seo_home_title" class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-xs text-slate-800 placeholder-slate-400 outline-hidden transition focus:border-primary focus:ring-1 focus:ring-primary seo-input" value="{{ $settings['seo_home_title'] ?? '' }}" placeholder="Dunes Discovery Tourism | Dubai Desert Safari & Adventure Tours 2026">
                            </div>

                            <div class="mb-4">
                                <div class="flex justify-between items-center mb-1.5">
                                    <label for="seo_home_description" class="block text-xs font-bold text-slate-700">Homepage Meta Description</label>
                                    <span class="text-[11px] text-slate-400 char-count" data-target="seo_home_description">0 / 160</span>
                                </div>
                                <textarea name="seo_home_description" id="seo_home_description" rows="3" class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-xs text-slate-800 placeholder-slate-400 outline-hidden transition focus:border-primary focus:ring-1 focus:ring-primary seo-input">{{ $settings['seo_home_description'] ?? '' }}</textarea>
                            </div>

                            <div class="mb-4">
                                <label for="seo_home_keywords" class="block text-xs font-bold text-slate-700 mb-1.5">Homepage Meta Keywords</label>
                                <input type="text" name="seo_home_keywords" id="seo_home_keywords" class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-xs text-slate-800 placeholder-slate-400 outline-hidden transition focus:border-primary focus:ring-1 focus:ring-primary" value="{{ $settings['seo_home_keywords'] ?? '' }}">
                            </div>

                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <!-- Homepage Hero Video Poster -->
                                <div class="p-3 bg-white rounded-xl border border-slate-200 flex flex-col justify-between">
                                    <div>
                                        <label class="block text-xs font-bold text-slate-700 mb-1">Homepage Hero Video Poster Image</label>
                                        <p class="text-[10px] text-slate-500 mb-2">Poster displayed while the background video streams, on mobile, and in VideoObject rich snippet schemas.</p>
                                        <div class="flex items-center gap-3 mb-2.5">
                                            <div class="w-16 h-12 rounded-lg overflow-hidden border border-slate-200 bg-slate-100 shrink-0">
                                                @php
                                                    $homePosterPreview = !empty($settings['site_hero_poster']) 
                                                        ? (str_starts_with($settings['site_hero_poster'], 'http') ? $settings['site_hero_poster'] : asset(ltrim($settings['site_hero_poster'], '/'))) 
                                                        : asset('images/desert-safari-poster.avif');
                                                @endphp
                                                <img src="{{ $homePosterPreview }}" alt="Hero Poster Preview" class="w-full h-full object-cover">
                                            </div>
                                            <div class="text-[11px] text-slate-500 overflow-hidden">
                                                <span class="truncate block text-slate-400 font-mono text-[10px]">{{ $settings['site_hero_poster'] ?? '/images/desert-safari-poster.avif' }}</span>
                                                <span class="text-[10px] text-emerald-600 font-semibold">HD AVIF/WebP</span>
                                            </div>
                                        </div>
                                        <div class="mb-2">
                                            <input type="file" name="site_hero_poster_file" id="site_hero_poster_file_seo" accept="image/jpeg,image/png,image/webp,image/avif" class="w-full text-xs text-slate-600 file:mr-2 file:py-1 file:px-2.5 file:rounded-lg file:border-0 file:text-xs file:font-bold file:bg-primary/10 file:text-primary hover:file:bg-primary/20 cursor-pointer">
                                        </div>
                                        <input type="text" name="site_hero_poster" id="site_hero_poster_seo" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-xs text-slate-800 placeholder-slate-400 outline-hidden transition focus:border-primary focus:ring-1 focus:ring-primary" value="{{ $settings['site_hero_poster'] ?? '/images/desert-safari-poster.avif' }}" placeholder="/images/desert-safari-dubai-dune-discovery-tourism-HD.avif">
                                    </div>
                                </div>

                                <!-- Homepage OpenGraph Image -->
                                <div class="p-3 bg-white rounded-xl border border-slate-200 flex flex-col justify-between">
                                    <div>
                                        <label class="block text-xs font-bold text-slate-700 mb-1">Homepage OpenGraph Social Card</label>
                                        <p class="text-[10px] text-slate-500 mb-2">Dedicated social preview card specifically for the homepage URL.</p>
                                        <div class="flex items-center gap-3 mb-2.5">
                                            <div class="w-16 h-12 rounded-lg overflow-hidden border border-slate-200 bg-slate-100 shrink-0">
                                                @php
                                                    $homeOgPreview = !empty($settings['seo_home_og_image']) 
                                                        ? (str_starts_with($settings['seo_home_og_image'], 'http') ? $settings['seo_home_og_image'] : asset(ltrim($settings['seo_home_og_image'], '/'))) 
                                                        : asset('images/desert-safari-poster.avif');
                                                @endphp
                                                <img src="{{ $homeOgPreview }}" alt="Home OG Preview" class="w-full h-full object-cover">
                                            </div>
                                            <div class="text-[11px] text-slate-500 overflow-hidden">
                                                <span class="truncate block text-slate-400 font-mono text-[10px]">{{ $settings['seo_home_og_image'] ?? '/images/desert-safari-poster.avif' }}</span>
                                                <span class="text-[10px] text-sky-600 font-semibold">1200x630px Recommended</span>
                                            </div>
                                        </div>
                                        <div class="mb-2">
                                            <input type="file" name="seo_home_og_image_file" id="seo_home_og_image_file" accept="image/jpeg,image/png,image/webp,image/avif" class="w-full text-xs text-slate-600 file:mr-2 file:py-1 file:px-2.5 file:rounded-lg file:border-0 file:text-xs file:font-bold file:bg-primary/10 file:text-primary hover:file:bg-primary/20 cursor-pointer">
                                        </div>
                                        <input type="text" name="seo_home_og_image" id="seo_home_og_image" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-xs text-slate-800 placeholder-slate-400 outline-hidden transition focus:border-primary focus:ring-1 focus:ring-primary" value="{{ $settings['seo_home_og_image'] ?? '' }}" placeholder="/images/og-home.jpg">
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- 3. Tours Catalog SEO -->
                    <div x-show="activeTab === 'tours'" id="tab-tours" x-cloak>
                        <div class="p-5 bg-slate-50/70 rounded-2xl border border-slate-200/80">
                            <div class="flex items-center justify-between mb-3 flex-wrap gap-2">
                                <h6 class="text-xs font-black uppercase tracking-wider text-primary flex items-center gap-2">
                                    <i class="bi bi-compass"></i> Tours Catalog SEO (/tours)
                                </h6>
                                <span class="rounded-full border border-sky-200 bg-sky-50 px-3 py-1 text-[11px] font-bold text-sky-700">Commercial Catalog</span>
                            </div>

                            <div class="mb-4">
                                <div class="flex justify-between items-center mb-1.5">
                                    <label for="seo_tours_title" class="block text-xs font-bold text-slate-700">Tours Catalog Meta Title</label>
                                    <span class="text-[11px] text-slate-400 char-count" data-target="seo_tours_title">0 / 60</span>
                                </div>
                                <input type="text" name="seo_tours_title" id="seo_tours_title" class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-xs text-slate-800 placeholder-slate-400 outline-hidden transition focus:border-primary focus:ring-1 focus:ring-primary seo-input" value="{{ $settings['seo_tours_title'] ?? '' }}">
                            </div>

                            <div class="mb-4">
                                <div class="flex justify-between items-center mb-1.5">
                                    <label for="seo_tours_description" class="block text-xs font-bold text-slate-700">Tours Catalog Meta Description</label>
                                    <span class="text-[11px] text-slate-400 char-count" data-target="seo_tours_description">0 / 160</span>
                                </div>
                                <textarea name="seo_tours_description" id="seo_tours_description" rows="3" class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-xs text-slate-800 placeholder-slate-400 outline-hidden transition focus:border-primary focus:ring-1 focus:ring-primary seo-input">{{ $settings['seo_tours_description'] ?? '' }}</textarea>
                            </div>

                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <div>
                                    <label for="seo_tours_keywords" class="block text-xs font-bold text-slate-700 mb-1.5">Tours Catalog Keywords</label>
                                    <input type="text" name="seo_tours_keywords" id="seo_tours_keywords" class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-xs text-slate-800 placeholder-slate-400 outline-hidden transition focus:border-primary focus:ring-1 focus:ring-primary" value="{{ $settings['seo_tours_keywords'] ?? '' }}">
                                </div>
                                <div>
                                    <label for="seo_tours_og_image" class="block text-xs font-bold text-slate-700 mb-1.5">Tours Catalog OG Image</label>
                                    <input type="text" name="seo_tours_og_image" id="seo_tours_og_image" class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-xs text-slate-800 placeholder-slate-400 outline-hidden transition focus:border-primary focus:ring-1 focus:ring-primary" value="{{ $settings['seo_tours_og_image'] ?? '' }}" placeholder="/images/og-tours.jpg">
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- 4. Blog Catalog SEO -->
                    <div x-show="activeTab === 'blog'" id="tab-blog" x-cloak>
                        <div class="p-5 bg-slate-50/70 rounded-2xl border border-slate-200/80">
                            <div class="flex items-center justify-between mb-3 flex-wrap gap-2">
                                <h6 class="text-xs font-black uppercase tracking-wider text-primary flex items-center gap-2">
                                    <i class="bi bi-journal-text"></i> Blog Catalog SEO (/blog)
                                </h6>
                                <span class="rounded-full border border-slate-200 bg-slate-100 px-3 py-1 text-[11px] font-bold text-slate-600">E-E-A-T Content</span>
                            </div>

                            <div class="mb-4">
                                <div class="flex justify-between items-center mb-1.5">
                                    <label for="seo_blog_title" class="block text-xs font-bold text-slate-700">Blog Catalog Meta Title</label>
                                    <span class="text-[11px] text-slate-400 char-count" data-target="seo_blog_title">0 / 60</span>
                                </div>
                                <input type="text" name="seo_blog_title" id="seo_blog_title" class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-xs text-slate-800 placeholder-slate-400 outline-hidden transition focus:border-primary focus:ring-1 focus:ring-primary seo-input" value="{{ $settings['seo_blog_title'] ?? '' }}">
                            </div>

                            <div class="mb-4">
                                <div class="flex justify-between items-center mb-1.5">
                                    <label for="seo_blog_description" class="block text-xs font-bold text-slate-700">Blog Catalog Meta Description</label>
                                    <span class="text-[11px] text-slate-400 char-count" data-target="seo_blog_description">0 / 160</span>
                                </div>
                                <textarea name="seo_blog_description" id="seo_blog_description" rows="3" class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-xs text-slate-800 placeholder-slate-400 outline-hidden transition focus:border-primary focus:ring-1 focus:ring-primary seo-input">{{ $settings['seo_blog_description'] ?? '' }}</textarea>
                            </div>

                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <div>
                                    <label for="seo_blog_keywords" class="block text-xs font-bold text-slate-700 mb-1.5">Blog Catalog Keywords</label>
                                    <input type="text" name="seo_blog_keywords" id="seo_blog_keywords" class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-xs text-slate-800 placeholder-slate-400 outline-hidden transition focus:border-primary focus:ring-1 focus:ring-primary" value="{{ $settings['seo_blog_keywords'] ?? '' }}">
                                </div>
                                <div>
                                    <label for="seo_blog_og_image" class="block text-xs font-bold text-slate-700 mb-1.5">Blog Catalog OG Image</label>
                                    <input type="text" name="seo_blog_og_image" id="seo_blog_og_image" class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-xs text-slate-800 placeholder-slate-400 outline-hidden transition focus:border-primary focus:ring-1 focus:ring-primary" value="{{ $settings['seo_blog_og_image'] ?? '' }}" placeholder="/images/og-blog.jpg">
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- 5. About Us SEO -->
                    <div x-show="activeTab === 'about'" id="tab-about" x-cloak>
                        <div class="p-5 bg-slate-50/70 rounded-2xl border border-slate-200/80">
                            <h6 class="text-xs font-black uppercase tracking-wider text-primary mb-3 flex items-center gap-2">
                                <i class="bi bi-info-circle"></i> About Us SEO (/about)
                            </h6>

                            <div class="mb-4">
                                <div class="flex justify-between items-center mb-1.5">
                                    <label for="seo_about_title" class="block text-xs font-bold text-slate-700">About Us Meta Title</label>
                                    <span class="text-[11px] text-slate-400 char-count" data-target="seo_about_title">0 / 60</span>
                                </div>
                                <input type="text" name="seo_about_title" id="seo_about_title" class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-xs text-slate-800 placeholder-slate-400 outline-hidden transition focus:border-primary focus:ring-1 focus:ring-primary seo-input" value="{{ $settings['seo_about_title'] ?? '' }}">
                            </div>

                            <div class="mb-4">
                                <div class="flex justify-between items-center mb-1.5">
                                    <label for="seo_about_description" class="block text-xs font-bold text-slate-700">About Us Meta Description</label>
                                    <span class="text-[11px] text-slate-400 char-count" data-target="seo_about_description">0 / 160</span>
                                </div>
                                <textarea name="seo_about_description" id="seo_about_description" rows="3" class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-xs text-slate-800 placeholder-slate-400 outline-hidden transition focus:border-primary focus:ring-1 focus:ring-primary seo-input">{{ $settings['seo_about_description'] ?? '' }}</textarea>
                            </div>

                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <div>
                                    <label for="seo_about_keywords" class="block text-xs font-bold text-slate-700 mb-1.5">About Us Keywords</label>
                                    <input type="text" name="seo_about_keywords" id="seo_about_keywords" class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-xs text-slate-800 placeholder-slate-400 outline-hidden transition focus:border-primary focus:ring-1 focus:ring-primary" value="{{ $settings['seo_about_keywords'] ?? '' }}">
                                </div>
                                <div>
                                    <label for="seo_about_og_image" class="block text-xs font-bold text-slate-700 mb-1.5">About Us OG Image</label>
                                    <input type="text" name="seo_about_og_image" id="seo_about_og_image" class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-xs text-slate-800 placeholder-slate-400 outline-hidden transition focus:border-primary focus:ring-1 focus:ring-primary" value="{{ $settings['seo_about_og_image'] ?? '' }}" placeholder="/images/og-about.jpg">
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- 6. Contact Us SEO -->
                    <div x-show="activeTab === 'contact'" id="tab-contact" x-cloak>
                        <div class="p-5 bg-slate-50/70 rounded-2xl border border-slate-200/80">
                            <h6 class="text-xs font-black uppercase tracking-wider text-primary mb-3 flex items-center gap-2">
                                <i class="bi bi-chat-dots"></i> Contact Us SEO (/contact)
                            </h6>

                            <div class="mb-4">
                                <div class="flex justify-between items-center mb-1.5">
                                    <label for="seo_contact_title" class="block text-xs font-bold text-slate-700">Contact Us Meta Title</label>
                                    <span class="text-[11px] text-slate-400 char-count" data-target="seo_contact_title">0 / 60</span>
                                </div>
                                <input type="text" name="seo_contact_title" id="seo_contact_title" class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-xs text-slate-800 placeholder-slate-400 outline-hidden transition focus:border-primary focus:ring-1 focus:ring-primary seo-input" value="{{ $settings['seo_contact_title'] ?? '' }}">
                            </div>

                            <div class="mb-4">
                                <div class="flex justify-between items-center mb-1.5">
                                    <label for="seo_contact_description" class="block text-xs font-bold text-slate-700">Contact Us Meta Description</label>
                                    <span class="text-[11px] text-slate-400 char-count" data-target="seo_contact_description">0 / 160</span>
                                </div>
                                <textarea name="seo_contact_description" id="seo_contact_description" rows="3" class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-xs text-slate-800 placeholder-slate-400 outline-hidden transition focus:border-primary focus:ring-1 focus:ring-primary seo-input">{{ $settings['seo_contact_description'] ?? '' }}</textarea>
                            </div>

                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <div>
                                    <label for="seo_contact_keywords" class="block text-xs font-bold text-slate-700 mb-1.5">Contact Us Keywords</label>
                                    <input type="text" name="seo_contact_keywords" id="seo_contact_keywords" class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-xs text-slate-800 placeholder-slate-400 outline-hidden transition focus:border-primary focus:ring-1 focus:ring-primary" value="{{ $settings['seo_contact_keywords'] ?? '' }}">
                                </div>
                                <div>
                                    <label for="seo_contact_og_image" class="block text-xs font-bold text-slate-700 mb-1.5">Contact Us OG Image</label>
                                    <input type="text" name="seo_contact_og_image" id="seo_contact_og_image" class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-xs text-slate-800 placeholder-slate-400 outline-hidden transition focus:border-primary focus:ring-1 focus:ring-primary" value="{{ $settings['seo_contact_og_image'] ?? '' }}" placeholder="/images/og-contact.jpg">
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- 7. FAQ SEO -->
                    <div x-show="activeTab === 'faq'" id="tab-faq" x-cloak>
                        <div class="p-5 bg-slate-50/70 rounded-2xl border border-slate-200/80">
                            <h6 class="text-xs font-black uppercase tracking-wider text-primary mb-3 flex items-center gap-2">
                                <i class="bi bi-question-circle"></i> FAQ SEO (/faq)
                            </h6>

                            <div class="mb-4">
                                <div class="flex justify-between items-center mb-1.5">
                                    <label for="seo_faq_title" class="block text-xs font-bold text-slate-700">FAQ Page Meta Title</label>
                                    <span class="text-[11px] text-slate-400 char-count" data-target="seo_faq_title">0 / 60</span>
                                </div>
                                <input type="text" name="seo_faq_title" id="seo_faq_title" class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-xs text-slate-800 placeholder-slate-400 outline-hidden transition focus:border-primary focus:ring-1 focus:ring-primary seo-input" value="{{ $settings['seo_faq_title'] ?? '' }}">
                            </div>

                            <div class="mb-4">
                                <div class="flex justify-between items-center mb-1.5">
                                    <label for="seo_faq_description" class="block text-xs font-bold text-slate-700">FAQ Page Meta Description</label>
                                    <span class="text-[11px] text-slate-400 char-count" data-target="seo_faq_description">0 / 160</span>
                                </div>
                                <textarea name="seo_faq_description" id="seo_faq_description" rows="3" class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-xs text-slate-800 placeholder-slate-400 outline-hidden transition focus:border-primary focus:ring-1 focus:ring-primary seo-input">{{ $settings['seo_faq_description'] ?? '' }}</textarea>
                            </div>

                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <div>
                                    <label for="seo_faq_keywords" class="block text-xs font-bold text-slate-700 mb-1.5">FAQ Keywords</label>
                                    <input type="text" name="seo_faq_keywords" id="seo_faq_keywords" class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-xs text-slate-800 placeholder-slate-400 outline-hidden transition focus:border-primary focus:ring-1 focus:ring-primary" value="{{ $settings['seo_faq_keywords'] ?? '' }}">
                                </div>
                                <div>
                                    <label for="seo_faq_og_image" class="block text-xs font-bold text-slate-700 mb-1.5">FAQ OG Image</label>
                                    <input type="text" name="seo_faq_og_image" id="seo_faq_og_image" class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-xs text-slate-800 placeholder-slate-400 outline-hidden transition focus:border-primary focus:ring-1 focus:ring-primary" value="{{ $settings['seo_faq_og_image'] ?? '' }}" placeholder="/images/og-faq.jpg">
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- 8. Rate Card SEO -->
                    <div x-show="activeTab === 'rate-card'" id="tab-rate-card" x-cloak>
                        <div class="p-5 bg-slate-50/70 rounded-2xl border border-slate-200/80">
                            <h6 class="text-xs font-black uppercase tracking-wider text-primary mb-3 flex items-center gap-2">
                                <i class="bi bi-tag"></i> Rate Card & Pricing Guide SEO (/rate-card)
                            </h6>

                            <div class="mb-4">
                                <div class="flex justify-between items-center mb-1.5">
                                    <label for="seo_rate_card_title" class="block text-xs font-bold text-slate-700">Rate Card Meta Title</label>
                                    <span class="text-[11px] text-slate-400 char-count" data-target="seo_rate_card_title">0 / 60</span>
                                </div>
                                <input type="text" name="seo_rate_card_title" id="seo_rate_card_title" class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-xs text-slate-800 placeholder-slate-400 outline-hidden transition focus:border-primary focus:ring-1 focus:ring-primary seo-input" value="{{ $settings['seo_rate_card_title'] ?? '' }}">
                            </div>

                            <div class="mb-4">
                                <div class="flex justify-between items-center mb-1.5">
                                    <label for="seo_rate_card_description" class="block text-xs font-bold text-slate-700">Rate Card Meta Description</label>
                                    <span class="text-[11px] text-slate-400 char-count" data-target="seo_rate_card_description">0 / 160</span>
                                </div>
                                <textarea name="seo_rate_card_description" id="seo_rate_card_description" rows="3" class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-xs text-slate-800 placeholder-slate-400 outline-hidden transition focus:border-primary focus:ring-1 focus:ring-primary seo-input">{{ $settings['seo_rate_card_description'] ?? '' }}</textarea>
                            </div>

                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <div>
                                    <label for="seo_rate_card_keywords" class="block text-xs font-bold text-slate-700 mb-1.5">Rate Card Keywords</label>
                                    <input type="text" name="seo_rate_card_keywords" id="seo_rate_card_keywords" class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-xs text-slate-800 placeholder-slate-400 outline-hidden transition focus:border-primary focus:ring-1 focus:ring-primary" value="{{ $settings['seo_rate_card_keywords'] ?? '' }}">
                                </div>
                                <div>
                                    <label for="seo_rate_card_og_image" class="block text-xs font-bold text-slate-700 mb-1.5">Rate Card OG Image</label>
                                    <input type="text" name="seo_rate_card_og_image" id="seo_rate_card_og_image" class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-xs text-slate-800 placeholder-slate-400 outline-hidden transition focus:border-primary focus:ring-1 focus:ring-primary" value="{{ $settings['seo_rate_card_og_image'] ?? '' }}" placeholder="/images/og-rate-card.jpg">
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- 9. Sunset Guide SEO -->
                    <div x-show="activeTab === 'sunset'" id="tab-sunset" x-cloak>
                        <div class="p-5 bg-slate-50/70 rounded-2xl border border-slate-200/80">
                            <div class="flex items-center justify-between mb-3 flex-wrap gap-2">
                                <h6 class="text-xs font-black uppercase tracking-wider text-primary flex items-center gap-2">
                                    <i class="bi bi-sunset-fill"></i> Dubai Desert Sunset &amp; Golden Hour Guide (/dubai-desert-sunset-times)
                                </h6>
                                <span class="rounded-full border border-amber-200 bg-amber-50 px-3 py-1 text-[11px] font-bold text-amber-700">Link Magnet</span>
                            </div>
                            <p class="text-xs text-slate-500 mb-4">Dedicated landing page for astronomical sunset countdown, 12-month photography schedules, and golden hour timing charts.</p>

                            <div class="mb-4">
                                <div class="flex justify-between items-center mb-1.5">
                                    <label for="seo_sunset_title" class="block text-xs font-bold text-slate-700">Sunset Guide Meta Title</label>
                                    <span class="text-[11px] text-slate-400 char-count" data-target="seo_sunset_title">0 / 60</span>
                                </div>
                                <input type="text" name="seo_sunset_title" id="seo_sunset_title" class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-xs text-slate-800 placeholder-slate-400 outline-hidden transition focus:border-primary focus:ring-1 focus:ring-primary seo-input" value="{{ $settings['seo_sunset_title'] ?? '' }}" placeholder="Dubai Desert Sunset Times {{ date('Y') }} | Lahbab Red Dunes Golden Hour Guide">
                            </div>

                            <div class="mb-4">
                                <div class="flex justify-between items-center mb-1.5">
                                    <label for="seo_sunset_description" class="block text-xs font-bold text-slate-700">Sunset Guide Meta Description</label>
                                    <span class="text-[11px] text-slate-400 char-count" data-target="seo_sunset_description">0 / 160</span>
                                </div>
                                <textarea name="seo_sunset_description" id="seo_sunset_description" rows="3" class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-xs text-slate-800 placeholder-slate-400 outline-hidden transition focus:border-primary focus:ring-1 focus:ring-primary seo-input" placeholder="Complete astronomical guide to Dubai desert sunset times, golden hour photography windows, and evening safari departure schedules in Lahbab Red Dunes.">{{ $settings['seo_sunset_description'] ?? '' }}</textarea>
                            </div>

                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <div>
                                    <label for="seo_sunset_keywords" class="block text-xs font-bold text-slate-700 mb-1.5">Sunset Keywords</label>
                                    <input type="text" name="seo_sunset_keywords" id="seo_sunset_keywords" class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-xs text-slate-800 placeholder-slate-400 outline-hidden transition focus:border-primary focus:ring-1 focus:ring-primary" value="{{ $settings['seo_sunset_keywords'] ?? '' }}" placeholder="dubai desert sunset time, lahbab golden hour, evening safari sunset dubai">
                                </div>
                                <div>
                                    <label for="seo_sunset_og_image" class="block text-xs font-bold text-slate-700 mb-1.5">Sunset OG Image</label>
                                    <input type="text" name="seo_sunset_og_image" id="seo_sunset_og_image" class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-xs text-slate-800 placeholder-slate-400 outline-hidden transition focus:border-primary focus:ring-1 focus:ring-primary" value="{{ $settings['seo_sunset_og_image'] ?? '' }}" placeholder="/images/evening-desert-safari-dubai-dune-discovery-tourism.avif">
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- 10. Press Kit SEO -->
                    <div x-show="activeTab === 'press'" id="tab-press" x-cloak>
                        <div class="p-5 bg-slate-50/70 rounded-2xl border border-slate-200/80">
                            <div class="flex items-center justify-between mb-3 flex-wrap gap-2">
                                <h6 class="text-xs font-black uppercase tracking-wider text-primary flex items-center gap-2">
                                    <i class="bi bi-newspaper"></i> Official Press Kit &amp; Media Resources (/press-kit)
                                </h6>
                                <span class="rounded-full border border-blue-200 bg-blue-50 px-3 py-1 text-[11px] font-bold text-blue-700">PR &amp; Authority</span>
                            </div>
                            <p class="text-xs text-slate-500 mb-4">Corporate fact sheet, brand identity downloads, and embeddable trust badges for travel publications and partners.</p>

                            <div class="mb-4">
                                <div class="flex justify-between items-center mb-1.5">
                                    <label for="seo_press_title" class="block text-xs font-bold text-slate-700">Press Kit Meta Title</label>
                                    <span class="text-[11px] text-slate-400 char-count" data-target="seo_press_title">0 / 60</span>
                                </div>
                                <input type="text" name="seo_press_title" id="seo_press_title" class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-xs text-slate-800 placeholder-slate-400 outline-hidden transition focus:border-primary focus:ring-1 focus:ring-primary seo-input" value="{{ $settings['seo_press_title'] ?? '' }}" placeholder="Official Press Kit &amp; Media Resources {{ date('Y') }} | Dunes Discovery Tourism Dubai">
                            </div>

                            <div class="mb-4">
                                <div class="flex justify-between items-center mb-1.5">
                                    <label for="seo_press_description" class="block text-xs font-bold text-slate-700">Press Kit Meta Description</label>
                                    <span class="text-[11px] text-slate-400 char-count" data-target="seo_press_description">0 / 160</span>
                                </div>
                                <textarea name="seo_press_description" id="seo_press_description" rows="3" class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-xs text-slate-800 placeholder-slate-400 outline-hidden transition focus:border-primary focus:ring-1 focus:ring-primary seo-input" placeholder="Official media kit, downloadable brand assets, DET licensing credentials, fact sheet, and embeddable badges for Dunes Discovery Tourism.">{{ $settings['seo_press_description'] ?? '' }}</textarea>
                            </div>

                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <div>
                                    <label for="seo_press_keywords" class="block text-xs font-bold text-slate-700 mb-1.5">Press Kit Keywords</label>
                                    <input type="text" name="seo_press_keywords" id="seo_press_keywords" class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-xs text-slate-800 placeholder-slate-400 outline-hidden transition focus:border-primary focus:ring-1 focus:ring-primary" value="{{ $settings['seo_press_keywords'] ?? '' }}" placeholder="dunes discovery press kit, dubai desert safari media kit, partner badges">
                                </div>
                                <div>
                                    <label for="seo_press_og_image" class="block text-xs font-bold text-slate-700 mb-1.5">Press Kit OG Image</label>
                                    <input type="text" name="seo_press_og_image" id="seo_press_og_image" class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-xs text-slate-800 placeholder-slate-400 outline-hidden transition focus:border-primary focus:ring-1 focus:ring-primary" value="{{ $settings['seo_press_og_image'] ?? '' }}" placeholder="/images/dubai-desert-safari-tour-dune-discovery-tourism.avif">
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- 11. IndexNow Protocol -->
                    <div x-show="activeTab === 'indexnow'" id="tab-indexnow" x-cloak>
                        <input type="hidden" name="indexnow_form_submitted" value="1">
                        <div class="p-5 bg-slate-50/70 rounded-2xl border border-slate-200/80">
                            <div class="flex items-center justify-between mb-3 flex-wrap gap-2">
                                <h6 class="text-xs font-black uppercase tracking-wider text-primary flex items-center gap-2">
                                    <i class="bi bi-broadcast"></i> IndexNow Protocol (Instant Search Engine Indexing)
                                </h6>
                                <div class="flex items-center gap-2">
                                    <span class="rounded-full border border-sky-200 bg-sky-50 px-2.5 py-0.5 text-[10px] font-bold text-sky-800">
                                        <i class="bi bi-lightning-charge-fill text-sky-600"></i> Streaming Mode (Bing Standard)
                                    </span>
                                    <span class="rounded-full border border-emerald-200 bg-emerald-50 px-3 py-1 text-[11px] font-bold text-emerald-700">Bing, Yandex, Seznam, Naver</span>
                                </div>
                            </div>
                            <p class="text-xs text-slate-500 mb-3">IndexNow allows website owners to instantly inform search engines about the latest content changes on their website, eliminating crawl delays.</p>
                            
                            <!-- Bing Streaming Mode Status Callout -->
                            <div class="p-3.5 mb-5 rounded-xl bg-sky-50/70 border border-sky-200/80 text-xs text-slate-700 flex items-start gap-3">
                                <div class="w-7 h-7 rounded-lg bg-sky-600 text-white flex items-center justify-center text-sm shrink-0 mt-0.5">
                                    <i class="bi bi-check-circle-fill"></i>
                                </div>
                                <div class="text-[11px] leading-relaxed">
                                    <span class="font-bold text-slate-900">Streaming Mode Compliant:</span> URLs are submitted individually in real time through model observers (<code class="text-sky-700 font-mono">TourObserver</code>, <code class="text-sky-700 font-mono">BlogPostObserver</code>) as edits occur. Scheduled sweeps only stream delta updates from the last 24 hours, strictly avoiding batch dumps to keep indexing fast and responsive in Bing Webmaster Tools.
                                </div>
                            </div>

                            <div class="p-4 bg-white rounded-2xl border border-slate-200 mb-5 flex items-center justify-between gap-4 flex-wrap">
                                <div>
                                    <div class="text-xs font-bold text-slate-900">Enable IndexNow Protocol</div>
                                    <div class="text-[11px] text-slate-500 mt-0.5">Automatically dispatches URL changes when tours, blog posts, or pages are modified.</div>
                                </div>
                                <label class="relative inline-flex items-center cursor-pointer">
                                    <input type="checkbox" name="indexnow_enabled" value="1" class="sr-only peer" {{ ($settings['indexnow_enabled'] ?? '1') === '1' ? 'checked' : '' }}>
                                    <div class="w-11 h-6 bg-slate-200 peer-focus:outline-hidden rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:start-[2px] after:bg-white after:border-slate-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-primary"></div>
                                </label>
                            </div>

                            <div class="mb-4">
                                <label for="indexnow_key" class="block text-xs font-bold text-slate-700 mb-1.5">IndexNow API &amp; Verification Key (Hex / Alphanumeric)</label>
                                <input type="text" name="indexnow_key" id="indexnow_key" class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-xs font-mono text-slate-800 placeholder-slate-400 outline-hidden transition focus:border-primary focus:ring-1 focus:ring-primary" value="{{ $settings['indexnow_key'] ?? '9f2b87e2467d4ab8a9b31d871e4f9b88' }}">
                                @php
                                    $indexNowHost = app(\App\Services\IndexNowService::class)->getHost();
                                    $indexNowCurrentKey = $settings['indexnow_key'] ?? '9f2b87e2467d4ab8a9b31d871e4f9b88';
                                    $indexNowKeyUrl = 'https://' . $indexNowHost . '/' . $indexNowCurrentKey . '.txt';
                                @endphp
                                <div class="text-[11px] text-slate-500 mt-1.5 flex items-center gap-2 flex-wrap">
                                    <span>Verification File Location:</span>
                                    <a href="{{ $indexNowKeyUrl }}" target="_blank" rel="noopener noreferrer" class="text-primary hover:underline font-mono inline-flex items-center gap-1">
                                        {{ $indexNowKeyUrl }} <i class="bi bi-box-arrow-up-right text-[10px]"></i>
                                    </a>
                                    <span class="inline-flex items-center gap-1 rounded-md bg-emerald-50 px-2 py-0.5 text-[10px] font-semibold text-emerald-700 border border-emerald-200">
                                        <i class="bi bi-check-circle-fill text-[9px]"></i> Active File Route
                                    </span>
                                </div>
                            </div>

                            @if(!empty($settings['indexnow_last_submission']))
                            @php
                                $lastSub = json_decode($settings['indexnow_last_submission'], true);
                            @endphp
                            @if(is_array($lastSub))
                            <div class="p-4 rounded-xl bg-slate-100 border border-slate-200 text-xs text-slate-700 mb-4">
                                <div class="font-bold text-slate-900 mb-1 flex items-center justify-between gap-2 flex-wrap">
                                    <span class="flex items-center gap-1.5">
                                        <i class="bi bi-clock-history text-primary"></i> Last IndexNow Submission:
                                    </span>
                                    @if($lastSub['success'] ?? false)
                                        <span class="inline-flex items-center gap-1 rounded-full bg-emerald-100 px-2.5 py-0.5 text-[10px] font-bold text-emerald-800">
                                            <i class="bi bi-check-circle-fill"></i> Accepted (HTTP {{ $lastSub['status'] ?? 200 }})
                                        </span>
                                    @elseif($lastSub['is_verification_pending'] ?? false)
                                        <span class="inline-flex items-center gap-1 rounded-full bg-amber-100 px-2.5 py-0.5 text-[10px] font-bold text-amber-800">
                                            <i class="bi bi-hourglass-split"></i> Ownership Verification In Progress
                                        </span>
                                    @else
                                        <span class="inline-flex items-center gap-1 rounded-full bg-rose-100 px-2.5 py-0.5 text-[10px] font-bold text-rose-800">
                                            <i class="bi bi-exclamation-triangle-fill"></i> Status {{ $lastSub['status'] ?? 'Error' }}
                                        </span>
                                    @endif
                                </div>
                                <div class="text-[11px] text-slate-600">
                                    Status: <span class="font-bold {{ ($lastSub['success'] ?? false) ? 'text-emerald-600' : (($lastSub['is_verification_pending'] ?? false) ? 'text-amber-600' : 'text-rose-600') }}">{{ $lastSub['status'] ?? 'N/A' }}</span> &bull; 
                                    URLs Submitted: <span class="font-bold">{{ $lastSub['count'] ?? 0 }}</span> &bull; 
                                    Timestamp: <span class="font-mono">{{ !empty($lastSub['submitted_at']) ? \Carbon\Carbon::parse($lastSub['submitted_at'])->timezone('Asia/Dubai')->format('d M Y, h:i A') . ' (GST)' : 'N/A' }}</span>
                                </div>
                                <div class="text-[11px] text-slate-600 mt-1 leading-relaxed">{{ $lastSub['message'] ?? '' }}</div>
                            </div>
                            @endif
                            @endif

                            <div class="mt-4 pt-4 border-t border-slate-200/80 flex items-center justify-between flex-wrap gap-3">
                                <div>
                                    <div class="text-xs font-bold text-slate-800">Manual Search Engine Ping</div>
                                    <div class="text-[11px] text-slate-500">Dispatch immediate IndexNow notification for all active tours, blogs, and landing pages.</div>
                                </div>
                                <button type="submit" 
                                        formaction="{{ route('admin.settings.indexnow.ping') }}" 
                                        formmethod="POST"
                                        class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold transition-all shadow-xs inline-flex items-center gap-1.5 cursor-pointer">
                                    <i class="bi bi-send-fill text-xs"></i> Ping Search Engines Now
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- 12. Search Engine Verifications (Google, Bing, Yandex, Baidu) -->
                    <div x-show="activeTab === 'verifications'" id="tab-verifications" x-cloak>
                        <div class="p-5 bg-slate-50/70 rounded-2xl border border-slate-200/80 space-y-5">
                            <div class="flex items-center justify-between mb-1 flex-wrap gap-2">
                                <h6 class="text-xs font-black uppercase tracking-wider text-primary flex items-center gap-2">
                                    <i class="bi bi-shield-check"></i> Webmaster Search Engine Verifications
                                </h6>
                                <span class="rounded-full border border-primary/20 bg-amber-500/10 px-3 py-1 text-[11px] font-bold text-primary">Regional Search Engines</span>
                            </div>
                            <p class="text-xs text-slate-500 mb-4">Authorize and verify ownership across regional search engine webmaster platforms to monitor crawl indexing, rankings, and search appearance in Google, Bing, Yandex, and Baidu.</p>

                            <!-- Google Site Verification -->
                            <div class="p-4 bg-white rounded-xl border border-slate-200">
                                <div class="flex items-center gap-2 mb-1.5">
                                    <i class="bi bi-google text-rose-500 font-bold"></i>
                                    <label for="google_site_verification" class="text-xs font-bold text-slate-800">Google Search Console Verification Token</label>
                                </div>
                                <p class="text-[11px] text-slate-500 mb-2">Meta tag verification string provided by Google Search Console (e.g. <code>zhXtPc5kK0...</code>). Rendered as <code>&lt;meta name="google-site-verification"&gt;</code>.</p>
                                <input type="text" name="google_site_verification" id="google_site_verification" class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-xs text-slate-800 placeholder-slate-400 outline-hidden transition focus:border-primary focus:ring-1 focus:ring-primary font-mono" value="{{ $settings['google_site_verification'] ?? '' }}" placeholder="Enter Google verification token">
                            </div>

                            <!-- Bing Webmaster Verification -->
                            <div class="p-4 bg-white rounded-xl border border-slate-200">
                                <div class="flex items-center gap-2 mb-1.5">
                                    <i class="bi bi-microsoft text-sky-600 font-bold"></i>
                                    <label for="bing_site_verification" class="text-xs font-bold text-slate-800">Bing Webmaster Tools Verification Token (msvalidate.01)</label>
                                </div>
                                <p class="text-[11px] text-slate-500 mb-2">32-character authentication code from Bing Webmaster Tools. Rendered as <code>&lt;meta name="msvalidate.01"&gt;</code> for Bing, Yahoo, and DuckDuckGo indexing.</p>
                                <input type="text" name="bing_site_verification" id="bing_site_verification" class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-xs text-slate-800 placeholder-slate-400 outline-hidden transition focus:border-primary focus:ring-1 focus:ring-primary font-mono" value="{{ $settings['bing_site_verification'] ?? '' }}" placeholder="Enter Bing msvalidate.01 token">
                            </div>

                            <!-- Microsoft Clarity / Bing Behavior Analytics -->
                            <div class="p-4 bg-gradient-to-br from-sky-50/50 via-white to-slate-50 rounded-xl border border-sky-200/80">
                                <div class="flex items-center justify-between mb-2 flex-wrap gap-2">
                                    <div class="flex items-center gap-2">
                                        <i class="bi bi-graph-up text-sky-600 font-bold"></i>
                                        <label for="clarity_id" class="text-xs font-bold text-slate-800">Microsoft Clarity Project ID (Bing Webmaster Tools)</label>
                                    </div>
                                    <div class="flex items-center gap-2">
                                        <label class="relative inline-flex items-center cursor-pointer">
                                            <input type="hidden" name="clarity_active" value="0">
                                            <input type="checkbox" name="clarity_active" id="clarity_active" value="1" {{ ($settings['clarity_active'] ?? '1') !== '0' ? 'checked' : '' }} class="sr-only peer">
                                            <div class="w-9 h-5 bg-slate-200 peer-focus:outline-hidden rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-slate-300 after:border after:rounded-full after:h-4 after:w-4 after:transition-all peer-checked:bg-primary"></div>
                                        </label>
                                        <span class="text-[11px] font-bold text-slate-700">Active</span>
                                    </div>
                                </div>
                                <p class="text-[11px] text-slate-500 mb-2">Plug-and-play tracking code for Microsoft Clarity user behavior, session heatmaps, and Bing Webmaster analytics. The script in <code>&lt;head&gt;</code> automatically adopts this ID.</p>
                                <input type="text" name="clarity_id" id="clarity_id" class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-xs text-slate-800 placeholder-slate-400 outline-hidden transition focus:border-primary focus:ring-1 focus:ring-primary font-mono" value="{{ $settings['clarity_id'] ?? (config('services.clarity.id') ?: 'z79y89wha9') }}" placeholder="e.g. z79y89wha9">
                            </div>

                            <!-- Yandex Webmaster Verification -->
                            <div class="p-4 bg-white rounded-xl border border-slate-200">
                                <div class="flex items-center gap-2 mb-1.5">
                                    <i class="bi bi-globe-europe-africa text-red-600 font-bold"></i>
                                    <label for="yandex_site_verification" class="text-xs font-bold text-slate-800">Yandex Webmaster Verification Token (yandex-verification)</label>
                                </div>
                                <p class="text-[11px] text-slate-500 mb-2">Meta tag code from Yandex Webmaster (<a href="https://webmaster.yandex.ru" target="_blank" rel="noopener" class="text-primary hover:underline">webmaster.yandex.ru</a>). Vital for ranking in Russia & CIS, Dubai's top inbound tourism market. Rendered as <code>&lt;meta name="yandex-verification"&gt;</code>.</p>
                                <input type="text" name="yandex_site_verification" id="yandex_site_verification" class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-xs text-slate-800 placeholder-slate-400 outline-hidden transition focus:border-primary focus:ring-1 focus:ring-primary font-mono" value="{{ $settings['yandex_site_verification'] ?? '' }}" placeholder="Enter Yandex verification token">
                            </div>

                            <!-- Baidu Webmaster Verification -->
                            <div class="p-4 bg-white rounded-xl border border-slate-200">
                                <div class="flex items-center gap-2 mb-1.5">
                                    <i class="bi bi-shield-lock text-blue-700 font-bold"></i>
                                    <label for="baidu_site_verification" class="text-xs font-bold text-slate-800">Baidu Search Verification Token (baidu-site-verification)</label>
                                </div>
                                <p class="text-[11px] text-slate-500 mb-2">Baidu Webmaster token for Chinese inbound tourists. Rendered as <code>&lt;meta name="baidu-site-verification"&gt;</code>.</p>
                                <input type="text" name="baidu_site_verification" id="baidu_site_verification" class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-xs text-slate-800 placeholder-slate-400 outline-hidden transition focus:border-primary focus:ring-1 focus:ring-primary font-mono" value="{{ $settings['baidu_site_verification'] ?? '' }}" placeholder="Enter Baidu verification token">
                            </div>

                            <!-- Optional Live Search Console & Bing Webmaster API Credentials -->
                            <div class="p-4 bg-white rounded-xl border border-slate-200 space-y-3">
                                <div class="flex items-center justify-between flex-wrap gap-2">
                                    <div class="flex items-center gap-2">
                                        <i class="bi bi-plug-fill text-primary"></i>
                                        <span class="text-xs font-bold text-slate-900">Google Search Console &amp; Bing Webmaster API (Optional)</span>
                                    </div>
                                    <a href="{{ route('admin.ai-visibility.index') }}" class="text-[11px] font-bold text-primary hover:underline">Open Crawler &amp; API Diagnostics &rarr;</a>
                                </div>
                                <p class="text-[11px] text-slate-500">Provide verified OAuth / API credentials to enable live Search Analytics &amp; crawl diagnostics. Leave blank if not yet provisioned — the platform never fabricates external search rankings or click metrics.</p>
                                <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                                    <div>
                                        <label for="gsc_property_url" class="block text-[11px] font-bold text-slate-700 mb-1">Verified Property URL</label>
                                        <input type="text" name="gsc_property_url" id="gsc_property_url" value="{{ $settings['gsc_property_url'] ?? url('/') }}" placeholder="https://dunesdiscoverytourism.com/" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs font-mono">
                                    </div>
                                    <div>
                                        <label for="gsc_oauth_access_token" class="block text-[11px] font-bold text-slate-700 mb-1">Google Search Console OAuth Token</label>
                                        <input type="password" name="gsc_oauth_access_token" id="gsc_oauth_access_token" value="" autocomplete="new-password" placeholder="{{ !empty($settings['gsc_oauth_access_token']) ? '•••••••• (Configured — leave blank to keep)' : 'Optional Bearer token' }}" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs font-mono">
                                    </div>
                                    <div>
                                        <label for="bing_webmaster_api_key" class="block text-[11px] font-bold text-slate-700 mb-1">Bing Webmaster API Key</label>
                                        <input type="password" name="bing_webmaster_api_key" id="bing_webmaster_api_key" value="" autocomplete="new-password" placeholder="{{ !empty($settings['bing_webmaster_api_key']) ? '•••••••• (Configured — leave blank to keep)' : 'Optional Bing API key' }}" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs font-mono">
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="flex items-center justify-end gap-3 mt-6 pt-5 border-t border-slate-100">
                <a href="{{ route('admin.dashboard') }}" class="inline-flex items-center justify-center rounded-xl border border-slate-200 bg-white px-5 py-2.5 text-xs font-bold text-slate-700 hover:bg-slate-50 transition">Cancel</a>
                <button type="submit" class="inline-flex items-center justify-center gap-2 rounded-xl bg-primary px-6 py-2.5 text-xs font-bold text-white shadow-xs hover:bg-[#e07b32] transition">
                    <i class="bi bi-check2-circle"></i> Save SEO Settings
                </button>
            </div>
        </form>
    </div>
</div>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function() {
    function updateCount(input) {
        const targetId = input.id;
        const countSpan = document.querySelector(`.char-count[data-target="${targetId}"]`);
        if (countSpan) {
            const max = targetId.includes('title') ? 60 : 160;
            const len = input.value.length;
            countSpan.textContent = `${len} / ${max}`;
            if (len > max) {
                countSpan.classList.add('text-rose-600', 'font-bold');
                countSpan.classList.remove('text-slate-400');
            } else {
                countSpan.classList.remove('text-rose-600', 'font-bold');
                countSpan.classList.add('text-slate-400');
            }
        }
    }

    document.querySelectorAll('.seo-input').forEach(function(input) {
        updateCount(input);
        input.addEventListener('input', function() {
            updateCount(this);
        });
    });
});
</script>
@endpush
@endsection
