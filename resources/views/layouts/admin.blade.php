<!DOCTYPE html>
<html lang="en" class="h-full">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('page_title', 'Dashboard') | Admin CMS | Dunes Discovery Tourism</title>
    
    <!-- Vector Icons Suite & Quill WYSIWYG CSS -->
    <link rel="stylesheet" href="{{ asset('assets/vendor/bootstrap-icons/1.11.3/font/bootstrap-icons.min.css') }}">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/quill@2.0.3/dist/quill.snow.css">

    <!-- Prevent Alpine.js modal/drawer flashing during page hydration -->
    <style>[x-cloak] { display: none !important; }</style>

    <!-- Admin Tailwind CSS v4 & Alpine.js Enterprise Portal Engine via Vite -->
    @vite(['resources/css/admin.css', 'resources/js/admin.js'])

    @stack('styles')
</head>
<body class="bg-slate-50 font-sans text-slate-800 antialiased min-h-screen flex flex-col" x-data>

    <!-- Global Processing Loader Overlay -->
    <div id="appLoader" class="fixed inset-0 z-50 bg-white/80 backdrop-blur-xs hidden flex-col items-center justify-center" style="display: none;">
        <div class="w-12 h-12 border-4 border-slate-200 border-t-primary rounded-full animate-spin mb-3"></div>
        <div class="font-bold text-primary text-sm tracking-wide">Processing...</div>
    </div>

    <!-- Mobile Sidebar Drawer Backdrop -->
    <div x-show="$store.admin.mobileSidebarOpen" 
         x-transition:enter="transition-opacity ease-out duration-300"
         x-transition:enter-start="opacity-0"
         x-transition:enter-end="opacity-100"
         x-transition:leave="transition-opacity ease-in duration-200"
         x-transition:leave-start="opacity-100"
         x-transition:leave-end="opacity-0"
         @click="$store.admin.closeMobileSidebar()" 
         class="fixed inset-0 z-40 bg-slate-900/60 backdrop-blur-xs lg:hidden"
         style="display: none;"></div>

    <!-- Mobile Slide-over Sidebar Drawer -->
    <aside x-show="$store.admin.mobileSidebarOpen"
           x-transition:enter="transition-transform ease-out duration-300"
           x-transition:enter-start="-translate-x-full"
           x-transition:enter-end="translate-x-0"
           x-transition:leave="transition-transform ease-in duration-200"
           x-transition:leave-start="translate-x-0"
           x-transition:leave-end="-translate-x-full"
           class="fixed top-0 bottom-0 left-0 z-50 w-72 bg-slate-950 text-slate-200 shadow-2xl flex flex-col lg:hidden"
           style="display: none;">
        <!-- Brand Header -->
        <div class="h-16 px-4 flex items-center justify-between border-b border-slate-800/80 shrink-0">
            <h4 class="text-white font-extrabold tracking-tight text-lg mb-0">DUNES<span class="text-primary">CMS</span></h4>
            <button type="button" @click="$store.admin.closeMobileSidebar()" class="text-slate-400 hover:text-white p-1 rounded-lg">
                <i class="bi bi-x-lg text-lg" aria-hidden="true"></i>
            </button>
        </div>
        <!-- Scrollable Navigation Links -->
        <div class="flex-1 overflow-y-auto p-3 space-y-1 sidebar-scroll text-sm">
            @include('admin.partials.sidebar-nav', ['isMobile' => true])
        </div>
        <!-- Mobile Sidebar Footer -->
        <div class="p-3 border-t border-slate-800 bg-slate-900/60 shrink-0 space-y-2">
            <button type="button" class="w-full flex items-center justify-center gap-2 py-2 px-3 border border-slate-700/80 hover:bg-slate-800 text-slate-300 rounded-full text-xs font-semibold transition clear-cache-trigger">
                <i class="bi bi-arrow-repeat text-amber-400" aria-hidden="true"></i> <span>Purge Caches</span>
            </button>
            <a href="#" class="w-full flex items-center justify-center gap-2 py-2 px-3 bg-rose-600 hover:bg-rose-700 text-white rounded-full text-xs font-bold shadow-sm transition" onclick="event.preventDefault(); document.getElementById('logout-form').submit();">
                <i class="bi bi-power" aria-hidden="true"></i> <span>Sign Out</span>
            </a>
        </div>
    </aside>

    <!-- Desktop Collapsible Sidebar -->
    <aside :class="$store.admin.sidebarCollapsed ? 'w-20' : 'w-64'"
           class="hidden lg:flex fixed top-0 bottom-0 left-0 z-30 bg-slate-950 text-slate-200 shadow-xl transition-all duration-300 ease-in-out flex-col">
        <!-- Brand Header -->
        <div class="h-16 px-4 flex items-center justify-between border-b border-slate-800/80 shrink-0">
            <div x-show="!$store.admin.sidebarCollapsed" class="transition-opacity duration-200">
                <h4 class="text-white font-extrabold tracking-tight text-lg mb-0 whitespace-nowrap">DUNES<span class="text-primary">CMS</span></h4>
            </div>
            <button type="button" @click="$store.admin.toggleSidebar()" class="text-slate-400 hover:text-white p-2 rounded-xl hover:bg-slate-900 transition mx-auto" :title="$store.admin.sidebarCollapsed ? 'Expand Sidebar' : 'Collapse Sidebar'">
                <i class="bi bi-list text-xl" aria-hidden="true"></i>
            </button>
        </div>
        <!-- Scrollable Navigation -->
        <div class="flex-1 overflow-y-auto py-3 px-2 space-y-1 sidebar-scroll text-sm">
            @include('admin.partials.sidebar-nav', ['isMobile' => false])
        </div>
        <!-- Desktop Sidebar Footer -->
        <div class="p-3 border-t border-slate-800 bg-slate-900/60 shrink-0 space-y-2">
            <button type="button" class="w-full flex items-center justify-center gap-2 py-2 px-3 border border-slate-700/80 hover:bg-slate-800 text-slate-300 rounded-full text-xs font-semibold transition clear-cache-trigger" :title="$store.admin.sidebarCollapsed ? 'Purge Cache' : ''">
                <i class="bi bi-arrow-repeat text-amber-400" aria-hidden="true"></i> <span x-show="!$store.admin.sidebarCollapsed">Purge Caches</span>
            </button>
            <a href="#" class="w-full flex items-center justify-center gap-2 py-2 px-3 bg-rose-600 hover:bg-rose-700 text-white rounded-full text-xs font-bold shadow-sm transition" :title="$store.admin.sidebarCollapsed ? 'Sign Out' : ''" onclick="event.preventDefault(); document.getElementById('logout-form').submit();">
                <i class="bi bi-power" aria-hidden="true"></i> <span x-show="!$store.admin.sidebarCollapsed">Sign Out</span>
            </a>
        </div>
    </aside>

    <!-- Pinned Logout Form -->
    <form id="logout-form" action="{{ route('logout') }}" method="POST" style="display: none;">
        @csrf
    </form>

    <!-- Main Content Area Wrapper -->
    <div :class="$store.admin.sidebarCollapsed ? 'lg:pl-20' : 'lg:pl-64'" class="min-h-screen min-w-0 transition-all duration-300 ease-in-out flex flex-col flex-1">
        <!-- Top Navbar -->
        <header class="sticky top-0 z-20 bg-white/90 backdrop-blur-md border-b border-slate-200 px-4 md:px-6 py-3 shrink-0 flex items-center justify-between gap-3">
            <div class="flex items-center gap-3">
                <button type="button" @click="$store.admin.toggleMobileSidebar()" class="lg:hidden p-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 transition" title="Toggle Navigation Menu">
                    <i class="bi bi-list text-xl" aria-hidden="true"></i>
                </button>
                <button type="button" @click="$store.admin.openCommandPalette()" class="sm:hidden p-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 transition" title="Search Spotlight (Ctrl K)">
                    <i class="bi bi-search text-primary text-base" aria-hidden="true"></i>
                </button>
                <h1 class="text-lg md:text-xl font-extrabold text-slate-900 capitalize tracking-tight mb-0">@yield('page_title', 'Dashboard')</h1>
            </div>

            <!-- Top Actions Toolbar -->
            <div class="flex items-center gap-2 sm:gap-3">
                <!-- Quick New Booking Button -->
                <a href="{{ route('admin.bookings.create') }}" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full bg-primary hover:bg-primary-dark text-white text-xs font-bold shadow-2xs transition" title="Create Manual Booking">
                    <i class="bi bi-calendar-plus-fill" aria-hidden="true"></i>
                    <span class="hidden sm:inline">New Booking</span>
                </a>

                <!-- Jump to Command Palette Button -->
                <button type="button" @click="$store.admin.openCommandPalette()" class="hidden sm:inline-flex items-center gap-2 px-3.5 py-1.5 rounded-full bg-slate-100 hover:bg-slate-200 border border-slate-200/80 text-xs font-semibold text-slate-600 shadow-2xs transition">
                    <i class="bi bi-search text-primary" aria-hidden="true"></i>
                    <span>Jump to...</span>
                    <kbd class="px-1.5 py-0.5 rounded bg-white border border-slate-200 text-[10px] text-slate-500 font-mono shadow-2xs">Ctrl K</kbd>
                </button>

                <!-- Purge Cache Button -->
                <button type="button" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full bg-slate-100 hover:bg-slate-200 border border-slate-200/80 text-xs font-semibold text-slate-600 shadow-2xs transition clear-cache-trigger" title="Purge application views, routes, and config caches">
                    <i class="bi bi-arrow-repeat text-amber-500" aria-hidden="true"></i>
                    <span class="hidden md:inline">Purge Cache</span>
                </button>

                <!-- Active Online Visitors Widget Popover -->
                <div class="relative" x-data="{ open: false }">
                    <button type="button" @click="open = !open" class="inline-flex items-center gap-2 px-3 py-1.5 rounded-full bg-white hover:bg-slate-50 border border-slate-200 shadow-xs text-xs font-bold text-primary transition" title="Active human visitors in last 5 minutes">
                        <span class="relative flex h-2 w-2">
                            <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-emerald-400 opacity-75"></span>
                            <span class="relative inline-flex rounded-full h-2 w-2 bg-emerald-500"></span>
                        </span>
                        <span id="activeVisitorsCount" x-text="$store.admin.activeVisitorsCount">0 Online</span>
                    </button>
                    <!-- Visitors Popover Dropdown (Interactive Clickable Telemetry List) -->
                    <div x-show="open" @click.outside="open = false" x-transition class="absolute right-0 mt-2 w-80 sm:w-96 bg-white rounded-2xl shadow-2xl border border-slate-200 p-3.5 z-30 text-xs" style="display: none;">
                        <div class="font-bold text-slate-800 pb-2.5 border-b border-slate-100 flex items-center justify-between">
                            <div class="flex items-center gap-1.5">
                                <span class="h-2 w-2 rounded-full bg-emerald-500 animate-pulse"></span>
                                <span class="font-black text-slate-900">Live Visitors</span>
                                <span class="text-[11px] text-slate-400 font-normal">(Last 5m)</span>
                            </div>
                            <span class="text-primary font-mono font-bold text-xs" x-text="$store.admin.activeVisitorsCount"></span>
                        </div>
                        <div class="max-h-72 overflow-y-auto divide-y divide-slate-100 pt-1.5 space-y-1" id="activeVisitorsList">
                            <template x-if="$store.admin.activeVisitorsList && $store.admin.activeVisitorsList.length > 0">
                                <div>
                                    <template x-for="(v, index) in $store.admin.activeVisitorsList" :key="index">
                                        <div @click="$dispatch('inspect-visitor', { sessionId: v.session_id, clientIp: v.client_ip }); open = false;"
                                             class="p-2.5 rounded-xl hover:bg-slate-50 border border-transparent hover:border-slate-200 transition cursor-pointer group space-y-1">
                                            <div class="flex items-center justify-between font-mono text-[11px]">
                                                <span class="font-bold text-slate-800 group-hover:text-primary flex items-center gap-1.5 truncate">
                                                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 shrink-0"></span>
                                                    <span class="truncate" x-text="v.client_ip"></span>
                                                </span>
                                                <span class="text-slate-400 text-[10px] shrink-0 font-sans" x-text="v.last_active_human || 'Active'"></span>
                                            </div>
                                            <div class="flex items-center justify-between text-xs">
                                                <span class="text-slate-700 font-semibold truncate" x-text="(v.city || 'Dubai') + ', ' + (v.country || 'UAE')"></span>
                                                <span class="text-[10px] text-slate-400 shrink-0" x-text="v.device_type + ' (' + v.browser_name + ')'"></span>
                                            </div>
                                            <div class="flex items-center justify-between gap-1 text-[11px] pt-0.5">
                                                <span class="font-mono text-slate-500 truncate max-w-[190px] bg-slate-100 px-1.5 py-0.5 rounded text-[10px]" x-text="v.request_uri || '/'"></span>
                                                <div class="flex items-center gap-1 shrink-0">
                                                    <template x-if="v.has_draft">
                                                        <span class="px-1.5 py-0.2 rounded-full bg-amber-100 text-amber-800 text-[9px] font-black uppercase" title="Incomplete checkout draft">
                                                            <i class="bi bi-cart" aria-hidden="true"></i> Draft
                                                        </span>
                                                    </template>
                                                    <template x-if="v.has_error">
                                                        <span class="px-1.5 py-0.2 rounded-full bg-rose-100 text-rose-800 text-[9px] font-black uppercase" title="404 or page error">
                                                            <i class="bi bi-exclamation-triangle" aria-hidden="true"></i> 404
                                                        </span>
                                                    </template>
                                                    <template x-if="v.has_whatsapp">
                                                        <span class="px-1.5 py-0.2 rounded-full bg-emerald-100 text-emerald-800 text-[9px] font-black uppercase" title="WhatsApp assistance requested">
                                                            <i class="bi bi-whatsapp" aria-hidden="true"></i> Chat
                                                        </span>
                                                    </template>
                                                    <i class="bi bi-chevron-right text-[10px] text-slate-400 group-hover:text-primary group-hover:translate-x-0.5 transition-transform" aria-hidden="true"></i>
                                                </div>
                                            </div>
                                        </div>
                                    </template>
                                </div>
                            </template>
                            <template x-if="!$store.admin.activeVisitorsList || $store.admin.activeVisitorsList.length === 0">
                                <div class="text-center text-slate-400 py-4 text-xs">No active human visitors detected</div>
                            </template>
                        </div>
                        <div class="pt-2.5 mt-2 border-t border-slate-100 flex items-center justify-between text-[11px]">
                            <span class="text-slate-400 text-[10px]">Click visitor to inspect live journey</span>
                            <a href="{{ route('admin.analytics.live-visitors') }}" class="text-primary hover:underline font-bold inline-flex items-center gap-1">
                                <span>Live Hub</span> <i class="bi bi-arrow-right text-[10px]" aria-hidden="true"></i>
                            </a>
                        </div>
                    </div>
                </div>

                <!-- Admin User Profile Dropdown -->
                <div class="relative" x-data="{ open: false }">
                    <button type="button" @click="open = !open" class="flex items-center gap-2 p-1 md:px-3 md:py-1.5 rounded-full bg-white hover:bg-slate-50 border border-slate-200 shadow-xs transition">
                        <div class="w-7 h-7 rounded-full bg-primary text-white flex items-center justify-center font-bold text-xs shadow-2xs">
                            {{ strtoupper(substr(Auth::user()->name ?? 'A', 0, 1)) }}
                        </div>
                        <span class="hidden md:inline text-xs font-bold text-slate-800">{{ Auth::user()->name ?? 'Admin' }}</span>
                        <i class="bi bi-chevron-down text-[10px] text-slate-400 hidden md:inline" aria-hidden="true"></i>
                    </button>
                    <!-- User Dropdown Menu -->
                    <div x-show="open" @click.outside="open = false" x-transition class="absolute right-0 mt-2 w-56 bg-white rounded-2xl shadow-2xl border border-slate-200 p-2 z-30 text-xs" style="display: none;">
                        <div class="px-3 py-2 border-b border-slate-100 mb-1">
                            <div class="font-bold text-slate-900 text-sm">{{ Auth::user()->name ?? 'Administrator' }}</div>
                            <div class="text-slate-400 truncate">{{ Auth::user()->email ?? 'admin@dunesdiscoverytourism.com' }}</div>
                        </div>
                        <a href="{{ route('admin.profile') }}" class="flex items-center gap-2 px-3 py-2 rounded-xl text-slate-700 hover:bg-slate-50 font-medium transition">
                            <i class="bi bi-person-gear text-slate-400" aria-hidden="true"></i> My Profile & Security
                        </a>
                        <a href="{{ url('/') }}" target="_blank" class="flex items-center gap-2 px-3 py-2 rounded-xl text-slate-700 hover:bg-slate-50 font-medium transition">
                            <i class="bi bi-box-arrow-up-right text-cyan-500" aria-hidden="true"></i> View Live Website
                        </a>
                        <button type="button" class="w-full text-start flex items-center gap-2 px-3 py-2 rounded-xl text-slate-700 hover:bg-slate-50 font-medium transition clear-cache-trigger">
                            <i class="bi bi-arrow-repeat text-amber-500" aria-hidden="true"></i> Purge All Caches
                        </button>
                        <div class="border-t border-slate-100 my-1"></div>
                        <a href="#" class="flex items-center gap-2 px-3 py-2 rounded-xl text-rose-600 hover:bg-rose-50 font-bold transition" onclick="event.preventDefault(); document.getElementById('logout-form').submit();">
                            <i class="bi bi-power" aria-hidden="true"></i> Sign Out
                        </a>
                    </div>
                </div>
            </div>
        </header>

        <!-- Dynamic Admin Breadcrumbs & Context Bar -->
        @include('admin.partials.breadcrumbs')

        <!-- Page Yielded Content -->
        <main class="flex-1 min-w-0 p-4 md:p-6 lg:p-8">
            @yield('content')
        </main>
    </div>

    <!-- Spotlight Command Palette Modal (Ctrl + K / Cmd + K) -->
    <div x-show="$store.admin.commandPaletteOpen"
         x-transition:enter="transition-opacity ease-out duration-200"
         x-transition:enter-start="opacity-0"
         x-transition:enter-end="opacity-100"
         x-transition:leave="transition-opacity ease-in duration-150"
         x-transition:leave-start="opacity-100"
         x-transition:leave-end="opacity-0"
         class="fixed inset-0 z-50 flex items-start justify-center p-3 sm:p-4 pt-12 md:pt-20 bg-slate-950/70 backdrop-blur-xs"
         style="display: none;">
        <div @click.outside="$store.admin.closeCommandPalette()"
             x-transition:enter="transition-all ease-out duration-200"
             x-transition:enter-start="opacity-0 scale-95"
             x-transition:enter-end="opacity-100 scale-100"
             x-transition:leave="transition-all ease-in duration-150"
             x-transition:leave-start="opacity-100 scale-100"
             x-transition:leave-end="opacity-0 scale-95"
             class="w-full max-w-3xl bg-white rounded-2xl shadow-2xl border border-slate-200 overflow-hidden flex flex-col max-h-[85vh]">
            
            <!-- Header Search Input -->
            <div class="p-3.5 bg-slate-50 border-b border-slate-200 flex items-center gap-3">
                <div class="relative flex items-center justify-center ms-1">
                    <i id="cmdSearchIcon" class="bi bi-search text-primary text-lg" aria-hidden="true"></i>
                    <div id="cmdSpinner" class="hidden animate-spin rounded-full h-4 w-4 border-2 border-primary border-t-transparent"></div>
                </div>
                <input type="text" id="cmdInput" placeholder="Search actions, tours, bookings, guests, pages, settings... (Esc to close)" autocomplete="off" class="w-full bg-transparent border-0 outline-none text-slate-800 text-sm sm:text-base font-semibold placeholder:text-slate-400 placeholder:font-normal focus:ring-0">
                <button type="button" @click="$store.admin.closeCommandPalette()" class="p-1 text-slate-400 hover:text-slate-600 rounded-lg">
                    <i class="bi bi-x-lg" aria-hidden="true"></i>
                </button>
            </div>

            <!-- Quick Filter Tabs -->
            <div class="px-3.5 py-2 bg-slate-50/50 border-b border-slate-200/80 flex items-center gap-1.5 overflow-x-auto text-xs no-scrollbar shrink-0" id="cmdCategoryPills">
                <button type="button" class="cmd-pill px-2.5 py-1 rounded-lg font-bold text-xs bg-primary text-white shadow-2xs transition shrink-0" data-category="all">All</button>
                <button type="button" class="cmd-pill px-2.5 py-1 rounded-lg font-medium text-xs text-slate-600 hover:bg-slate-200/60 transition shrink-0" data-category="actions"><i class="bi bi-lightning-charge-fill text-amber-500 me-1" aria-hidden="true"></i>Quick Actions</button>
                <button type="button" class="cmd-pill px-2.5 py-1 rounded-lg font-medium text-xs text-slate-600 hover:bg-slate-200/60 transition shrink-0" data-category="navigation"><i class="bi bi-compass-fill text-primary me-1" aria-hidden="true"></i>CMS Sections</button>
                <button type="button" class="cmd-pill px-2.5 py-1 rounded-lg font-medium text-xs text-slate-600 hover:bg-slate-200/60 transition shrink-0" data-category="bookings"><i class="bi bi-calendar2-check-fill text-emerald-500 me-1" aria-hidden="true"></i>Bookings</button>
                <button type="button" class="cmd-pill px-2.5 py-1 rounded-lg font-medium text-xs text-slate-600 hover:bg-slate-200/60 transition shrink-0" data-category="tours"><i class="bi bi-sun-fill text-orange-500 me-1" aria-hidden="true"></i>Tours</button>
                <button type="button" class="cmd-pill px-2.5 py-1 rounded-lg font-medium text-xs text-slate-600 hover:bg-slate-200/60 transition shrink-0" data-category="inquiries"><i class="bi bi-chat-dots-fill text-cyan-500 me-1" aria-hidden="true"></i>Leads & Inquiries</button>
                <button type="button" class="cmd-pill px-2.5 py-1 rounded-lg font-medium text-xs text-slate-600 hover:bg-slate-200/60 transition shrink-0" data-category="marketing"><i class="bi bi-ticket-perforated-fill text-rose-500 me-1" aria-hidden="true"></i>Marketing & Promos</button>
                <button type="button" class="cmd-pill px-2.5 py-1 rounded-lg font-medium text-xs text-slate-600 hover:bg-slate-200/60 transition shrink-0" data-category="content"><i class="bi bi-journal-richtext text-emerald-600 me-1" aria-hidden="true"></i>Content & Blogs</button>
                <button type="button" class="cmd-pill px-2.5 py-1 rounded-lg font-medium text-xs text-slate-600 hover:bg-slate-200/60 transition shrink-0" data-category="settings"><i class="bi bi-sliders text-amber-500 me-1" aria-hidden="true"></i>Settings & SEO</button>
                <button type="button" class="cmd-pill px-2.5 py-1 rounded-lg font-medium text-xs text-slate-600 hover:bg-slate-200/60 transition shrink-0" data-category="preview"><i class="bi bi-box-arrow-up-right text-sky-500 me-1" aria-hidden="true"></i>Live Website</button>
            </div>

            <!-- Search Results Scrollable Body -->
            <div class="p-4 overflow-y-auto space-y-5 flex-1" id="cmdResultsBody">
                
                <!-- Dynamic Real-Time Database Search Results Container -->
                <div id="dynamicSpotlightResults" class="space-y-4"></div>

                <!-- Empty State Card -->
                <div id="cmdEmptyState" class="hidden text-center py-10 px-4">
                    <div class="w-12 h-12 rounded-full bg-slate-100 text-slate-400 flex items-center justify-center mx-auto mb-3 text-xl">
                        <i class="bi bi-search" aria-hidden="true"></i>
                    </div>
                    <div class="font-bold text-slate-800 text-sm mb-1" id="cmdEmptyTitle">No results found</div>
                    <div class="text-xs text-slate-500 max-w-sm mx-auto" id="cmdEmptySubtitle">Try searching by booking reference (#DT-), customer name, email, tour name, coupon code, or page title.</div>
                </div>

                <!-- Static Categorized Catalog -->
                <div id="staticSpotlightSections" class="space-y-5">
                    
                    <!-- Quick Actions Section -->
                    <div class="cmd-section" data-section="actions">
                        <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400 mb-2 px-1 flex items-center justify-between">
                            <span class="flex items-center gap-1.5"><i class="bi bi-lightning-charge-fill text-amber-500" aria-hidden="true"></i> Quick Actions & Creators</span>
                            <span class="text-[10px] text-slate-400 font-mono">15 actions</span>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-2">
                            <div class="cmd-entry rounded-xl border border-slate-200 hover:border-primary hover:bg-slate-50 transition group cursor-pointer" data-category="actions" data-keywords="create booking manual reservation new order walk-in phone whatsapp add reservation">
                                <a href="{{ route('admin.bookings.create') }}" class="flex items-center gap-3 p-2.5">
                                    <i class="bi bi-calendar-plus-fill text-primary text-xl shrink-0" aria-hidden="true"></i>
                                    <div>
                                        <strong class="block text-xs font-bold text-slate-900 group-hover:text-primary">Create Manual Booking</strong>
                                        <span class="text-[11px] text-slate-500">Walk-in, phone, or WhatsApp reservation</span>
                                    </div>
                                </a>
                            </div>
                            <div class="cmd-entry rounded-xl border border-slate-200 hover:border-primary hover:bg-slate-50 transition group cursor-pointer" data-category="actions" data-keywords="add tour create new tour safari package inventory">
                                <a href="{{ route('admin.tours.create') }}" class="flex items-center gap-3 p-2.5">
                                    <i class="bi bi-plus-circle-fill text-primary text-xl shrink-0" aria-hidden="true"></i>
                                    <div>
                                        <strong class="block text-xs font-bold text-slate-900 group-hover:text-primary">Add New Tour</strong>
                                        <span class="text-[11px] text-slate-500">Create a new safari, buggy, or excursion</span>
                                    </div>
                                </a>
                            </div>
                            <div class="cmd-entry rounded-xl border border-slate-200 hover:border-primary hover:bg-slate-50 transition group cursor-pointer" data-category="actions" data-keywords="add addon create add-on upgrade quad buggy vip seating">
                                <a href="{{ route('admin.addons.index') }}" class="flex items-center gap-3 p-2.5">
                                    <i class="bi bi-puzzle-fill text-amber-500 text-xl shrink-0" aria-hidden="true"></i>
                                    <div>
                                        <strong class="block text-xs font-bold text-slate-900 group-hover:text-primary">Manage Tour Add-ons</strong>
                                        <span class="text-[11px] text-slate-500">Quad bikes, dune buggies, VIP upgrades</span>
                                    </div>
                                </a>
                            </div>
                            <div class="cmd-entry rounded-xl border border-slate-200 hover:border-primary hover:bg-slate-50 transition group cursor-pointer" data-category="actions" data-keywords="pricing tiers standard premium luxury vip rate card">
                                <a href="{{ route('admin.tiers.index') }}" class="flex items-center gap-3 p-2.5">
                                    <i class="bi bi-layers-fill text-sky-500 text-xl shrink-0" aria-hidden="true"></i>
                                    <div>
                                        <strong class="block text-xs font-bold text-slate-900 group-hover:text-primary">Tour Pricing Tiers</strong>
                                        <span class="text-[11px] text-slate-500">Standard, Premium, Luxury, VIP tiers</span>
                                    </div>
                                </a>
                            </div>
                            <div class="cmd-entry rounded-xl border border-slate-200 hover:border-primary hover:bg-slate-50 transition group cursor-pointer" data-category="actions" data-keywords="pricing matrix season holiday weekend rate card bulk pricing">
                                <a href="{{ route('admin.pricing.index') }}" class="flex items-center gap-3 p-2.5">
                                    <i class="bi bi-cash-stack text-emerald-600 text-xl shrink-0" aria-hidden="true"></i>
                                    <div>
                                        <strong class="block text-xs font-bold text-slate-900 group-hover:text-primary">Pricing Matrix Grid</strong>
                                        <span class="text-[11px] text-slate-500">Bulk price management across inventory</span>
                                    </div>
                                </a>
                            </div>
                            <div class="cmd-entry rounded-xl border border-slate-200 hover:border-primary hover:bg-slate-50 transition group cursor-pointer" data-category="actions" data-keywords="upload media images videos library photos gallery banner dropzone">
                                <a href="{{ route('admin.media.index') }}" class="flex items-center gap-3 p-2.5">
                                    <i class="bi bi-images text-rose-500 text-xl shrink-0" aria-hidden="true"></i>
                                    <div>
                                        <strong class="block text-xs font-bold text-slate-900 group-hover:text-primary">Media Library &amp; Uploads</strong>
                                        <span class="text-[11px] text-slate-500">Manage all images, videos, banners &amp; reels</span>
                                    </div>
                                </a>
                            </div>
                            <div class="cmd-entry rounded-xl border border-slate-200 hover:border-primary hover:bg-slate-50 transition group cursor-pointer" data-category="actions" data-keywords="write blog new article post desert travel guide publish">
                                <a href="{{ route('admin.blogs.create') }}" class="flex items-center gap-3 p-2.5">
                                    <i class="bi bi-journal-plus text-emerald-500 text-xl shrink-0" aria-hidden="true"></i>
                                    <div>
                                        <strong class="block text-xs font-bold text-slate-900 group-hover:text-primary">Write Blog Post</strong>
                                        <span class="text-[11px] text-slate-500">Publish desert guides and travel insights</span>
                                    </div>
                                </a>
                            </div>
                            <div class="cmd-entry rounded-xl border border-slate-200 hover:border-primary hover:bg-slate-50 transition group cursor-pointer" data-category="actions" data-keywords="coupon promo discount voucher code create gift campaign">
                                <a href="{{ route('admin.coupons.create') }}" class="flex items-center gap-3 p-2.5">
                                    <i class="bi bi-ticket-perforated-fill text-rose-500 text-xl shrink-0" aria-hidden="true"></i>
                                    <div>
                                        <strong class="block text-xs font-bold text-slate-900 group-hover:text-primary">Create Promo Code</strong>
                                        <span class="text-[11px] text-slate-500">Discounts and voucher campaigns</span>
                                    </div>
                                </a>
                            </div>
                            <div class="cmd-entry rounded-xl border border-slate-200 hover:border-primary hover:bg-slate-50 transition group cursor-pointer" data-category="actions" data-keywords="popup welcome offer banner exit intent sticky bar promo discount modal social proof toast dunessocialprooftoast concierge quiz">
                                <a href="{{ route('admin.coupons.popup-settings') }}" class="flex items-center gap-3 p-2.5">
                                    <i class="bi bi-gift-fill text-amber-500 text-xl shrink-0" aria-hidden="true"></i>
                                    <div>
                                        <strong class="block text-xs font-bold text-slate-900 group-hover:text-primary">Popups, Banners & Social Proof Toast</strong>
                                        <span class="text-[11px] text-slate-500">Welcome offer, top bar, Concierge &amp; <code>dunesSocialProofToast</code></span>
                                    </div>
                                </a>
                            </div>
                            <div class="cmd-entry rounded-xl border border-slate-200 hover:border-primary hover:bg-slate-50 transition group cursor-pointer" data-category="actions" data-keywords="email template create notification layout design newsletter">
                                <a href="{{ route('admin.email-templates.create') }}" class="flex items-center gap-3 p-2.5">
                                    <i class="bi bi-envelope-plus text-rose-500 text-xl shrink-0" aria-hidden="true"></i>
                                    <div>
                                        <strong class="block text-xs font-bold text-slate-900 group-hover:text-primary">Create Email Template</strong>
                                        <span class="text-[11px] text-slate-500">Design automated marketing emails</span>
                                    </div>
                                </a>
                            </div>
                            <div class="cmd-entry rounded-xl border border-slate-200 hover:border-primary hover:bg-slate-50 transition group cursor-pointer" data-category="actions" data-keywords="campaign broadcast create send email marketing newsletter blast">
                                <a href="{{ route('admin.campaigns.create') }}" class="flex items-center gap-3 p-2.5">
                                    <i class="bi bi-megaphone-fill text-amber-500 text-xl shrink-0" aria-hidden="true"></i>
                                    <div>
                                        <strong class="block text-xs font-bold text-slate-900 group-hover:text-primary">Create Email Campaign</strong>
                                        <span class="text-[11px] text-slate-500">Broadcast newsletters to subscribers</span>
                                    </div>
                                </a>
                            </div>
                            <div class="cmd-entry rounded-xl border border-slate-200 hover:border-primary hover:bg-slate-50 transition group cursor-pointer" data-category="actions" data-keywords="enterprise reporting bi business intelligence power bi crystal reports executive audit attribution channels profit revenue">
                                <a href="{{ route('admin.reports.index') }}" class="flex items-center gap-3 p-2.5">
                                    <i class="bi bi-bar-chart-line-fill text-emerald-500 text-xl shrink-0" aria-hidden="true"></i>
                                    <div>
                                        <strong class="block text-xs font-bold text-slate-900 group-hover:text-primary">Enterprise BI & Reports Hub</strong>
                                        <span class="text-[11px] text-slate-500">Multi-channel attribution, funnels & exports</span>
                                    </div>
                                </a>
                            </div>
                            <div class="cmd-entry rounded-xl border border-slate-200 hover:border-primary hover:bg-slate-50 transition group cursor-pointer" data-category="actions" data-keywords="export bookings csv download excel sheet customers report">
                                <a href="{{ route('admin.bookings.export') }}" class="flex items-center gap-3 p-2.5">
                                    <i class="bi bi-file-earmark-spreadsheet-fill text-emerald-600 text-xl shrink-0" aria-hidden="true"></i>
                                    <div>
                                        <strong class="block text-xs font-bold text-slate-900 group-hover:text-primary">Export Bookings (CSV)</strong>
                                        <span class="text-[11px] text-slate-500">Customer spreadsheet & revenues</span>
                                    </div>
                                </a>
                            </div>
                            <div class="cmd-entry rounded-xl border border-slate-200 hover:border-primary hover:bg-slate-50 transition group cursor-pointer" data-category="actions" data-keywords="export inquiries csv messages leads excel spreadsheet">
                                <a href="{{ route('admin.inquiries.export') }}" class="flex items-center gap-3 p-2.5">
                                    <i class="bi bi-envelope-arrow-down-fill text-cyan-600 text-xl shrink-0" aria-hidden="true"></i>
                                    <div>
                                        <strong class="block text-xs font-bold text-slate-900 group-hover:text-primary">Export Inquiries (CSV)</strong>
                                        <span class="text-[11px] text-slate-500">Download customer contact messages</span>
                                    </div>
                                </a>
                            </div>
                            <div class="cmd-entry rounded-xl border border-slate-200 hover:border-primary hover:bg-slate-50 transition group cursor-pointer" data-category="actions" data-keywords="export whatsapp leads csv chat numbers phone excel spreadsheet">
                                <a href="{{ route('admin.whatsapp.export') }}" class="flex items-center gap-3 p-2.5">
                                    <i class="bi bi-file-earmark-arrow-down-fill text-emerald-500 text-xl shrink-0" aria-hidden="true"></i>
                                    <div>
                                        <strong class="block text-xs font-bold text-slate-900 group-hover:text-primary">Export WhatsApp Leads (CSV)</strong>
                                        <span class="text-[11px] text-slate-500">Export chat contacts & inquiries</span>
                                    </div>
                                </a>
                            </div>
                            <div class="cmd-entry rounded-xl border border-slate-200 hover:border-primary hover:bg-slate-50 transition group cursor-pointer" data-category="actions" data-keywords="operations dispatch manifest drivers pickup logistics daily departures">
                                <a href="{{ route('admin.operations.index') }}" class="flex items-center gap-3 p-2.5">
                                    <i class="bi bi-truck-flatbed text-amber-500 text-xl shrink-0" aria-hidden="true"></i>
                                    <div>
                                        <strong class="block text-xs font-bold text-slate-900 group-hover:text-primary">Daily Operations Manifest</strong>
                                        <span class="text-[11px] text-slate-500">Assign drivers & track live departures</span>
                                    </div>
                                </a>
                            </div>
                            <div class="cmd-entry rounded-xl border border-slate-200 hover:border-primary hover:bg-slate-50 transition group cursor-pointer" data-category="actions" data-keywords="safari drivers captains driver license phone fleet logistics">
                                <a href="{{ route('admin.drivers.index') }}" class="flex items-center gap-3 p-2.5">
                                    <i class="bi bi-person-badge text-sky-500 text-xl shrink-0" aria-hidden="true"></i>
                                    <div>
                                        <strong class="block text-xs font-bold text-slate-900 group-hover:text-primary">Safari Drivers & Captains</strong>
                                        <span class="text-[11px] text-slate-500">Manage safari captains, ratings, and licenses</span>
                                    </div>
                                </a>
                            </div>
                            <div class="cmd-entry rounded-xl border border-slate-200 hover:border-primary hover:bg-slate-50 transition group cursor-pointer" data-category="actions" data-keywords="vehicles fleet 4x4 land cruiser patrol cars plate mulkiya capacity">
                                <a href="{{ route('admin.vehicles.index') }}" class="flex items-center gap-3 p-2.5">
                                    <i class="bi bi-truck text-emerald-500 text-xl shrink-0" aria-hidden="true"></i>
                                    <div>
                                        <strong class="block text-xs font-bold text-slate-900 group-hover:text-primary">4x4 Vehicle Fleet</strong>
                                        <span class="text-[11px] text-slate-500">Manage Land Cruisers, Patrols, and capacities</span>
                                    </div>
                                </a>
                            </div>
                            <div class="cmd-entry rounded-xl border border-slate-200 hover:border-primary hover:bg-slate-50 transition group cursor-pointer" data-category="actions" data-keywords="driver reports cash reconciliation settlement passenger trips accounting">
                                <a href="{{ route('admin.operations.reports') }}" class="flex items-center gap-3 p-2.5">
                                    <i class="bi bi-cash-stack text-rose-500 text-xl shrink-0" aria-hidden="true"></i>
                                    <div>
                                        <strong class="block text-xs font-bold text-slate-900 group-hover:text-primary">Driver Performance & Cash Settlement</strong>
                                        <span class="text-[11px] text-slate-500">Reconcile cash collected and trip totals</span>
                                    </div>
                                </a>
                            </div>
                            <div class="cmd-entry rounded-xl border border-slate-200 hover:border-primary hover:bg-slate-50 transition group cursor-pointer" data-category="actions" data-keywords="clear cache purge system views routes config redis flush clean reload">
                                <a href="javascript:void(0);" class="flex items-center gap-3 p-2.5 clear-cache-trigger">
                                    <i class="bi bi-arrow-repeat text-amber-500 text-xl shrink-0" aria-hidden="true"></i>
                                    <div>
                                        <strong class="block text-xs font-bold text-slate-900 group-hover:text-primary">Purge System Cache</strong>
                                        <span class="text-[11px] text-slate-500">Flush views, routes, config, and cache</span>
                                    </div>
                                </a>
                            </div>
                        </div>
                    </div>

                    <!-- Core CMS Navigation Section -->
                    <div class="cmd-section" data-section="navigation">
                        <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400 mb-2 px-1 flex items-center justify-between">
                            <span class="flex items-center gap-1.5"><i class="bi bi-compass-fill text-primary" aria-hidden="true"></i> CMS Modules & Management</span>
                            <span class="text-[10px] text-slate-400 font-mono">16 modules</span>
                        </div>
                        <div class="space-y-1">
                            <a href="{{ route('admin.dashboard') }}" class="cmd-entry flex items-center justify-between p-2 rounded-xl hover:bg-slate-50 text-xs font-medium text-slate-700 transition" data-category="navigation" data-keywords="dashboard overview revenue kpi stats summary realtime">
                                <span class="flex items-center gap-2"><i class="bi bi-grid-1x2-fill text-primary" aria-hidden="true"></i> Dashboard Overview & KPIs</span>
                                <span class="text-[10px] text-slate-400 font-mono">/admin/dashboard</span>
                            </a>
                            <a href="{{ route('admin.audit.index') }}" class="cmd-entry flex items-center justify-between p-2 rounded-xl hover:bg-slate-50 text-xs font-medium text-slate-700 transition" data-category="navigation" data-keywords="audit seo optimization health score scanner technical accessibility security schema wcag performance vitals">
                                <span class="flex items-center gap-2"><i class="bi bi-shield-check text-emerald-500" aria-hidden="true"></i> Optimization &amp; Quality Audit Engine</span>
                                <span class="text-[10px] text-slate-400 font-mono">/admin/audit</span>
                            </a>
                            <a href="{{ route('admin.analytics.index') }}" class="cmd-entry flex items-center justify-between p-2 rounded-xl hover:bg-slate-50 text-xs font-medium text-slate-700 transition" data-category="navigation" data-keywords="analytics traffic visitors acquisition referrers sources campaigns utm">
                                <span class="flex items-center gap-2"><i class="bi bi-graph-up-arrow text-primary" aria-hidden="true"></i> Real-Time Analytics Dashboard</span>
                                <span class="text-[10px] text-slate-400 font-mono">/admin/analytics</span>
                            </a>
                            <a href="{{ route('admin.analytics.recordings.index') }}" class="cmd-entry flex items-center justify-between p-2 rounded-xl hover:bg-slate-50 text-xs font-medium text-slate-700 transition" data-category="navigation" data-keywords="recordings session replay rrweb screen playback video visitor watch telemetry">
                                <span class="flex items-center gap-2"><i class="bi bi-camera-reels-fill text-amber-500" aria-hidden="true"></i> Session Recordings &amp; Replay Hub</span>
                                <span class="text-[10px] text-slate-400 font-mono">/admin/analytics/recordings</span>
                            </a>
                            <a href="{{ route('admin.analytics.heatmaps.index') }}" class="cmd-entry flex items-center justify-between p-2 rounded-xl hover:bg-slate-50 text-xs font-medium text-slate-700 transition" data-category="navigation" data-keywords="heatmaps clicks scroll depth map visual hotspot friction page fold">
                                <span class="flex items-center gap-2"><i class="bi bi-fire text-orange-500" aria-hidden="true"></i> Heatmaps &amp; Scroll Depth Visualizer</span>
                                <span class="text-[10px] text-slate-400 font-mono">/admin/analytics/heatmaps</span>
                            </a>
                            <a href="{{ route('admin.reports.index') }}" class="cmd-entry flex items-center justify-between p-2 rounded-xl hover:bg-slate-50 text-xs font-medium text-slate-700 transition" data-category="navigation" data-keywords="reports reporting bi business intelligence attribution channels draft conversion finance reconciliation audit crystal power">
                                <span class="flex items-center gap-2"><i class="bi bi-bar-chart-line-fill text-emerald-500" aria-hidden="true"></i> Enterprise Reporting & BI Hub</span>
                                <span class="text-[10px] text-slate-400 font-mono">/admin/reports</span>
                            </a>
                            <a href="{{ route('admin.bookings.index') }}" class="cmd-entry flex items-center justify-between p-2 rounded-xl hover:bg-slate-50 text-xs font-medium text-slate-700 transition" data-category="navigation" data-keywords="bookings orders customers reservations payments guest tickets status">
                                <span class="flex items-center gap-2"><i class="bi bi-calendar2-check-fill text-primary" aria-hidden="true"></i> Bookings & Reservations</span>
                                <span class="text-[10px] text-slate-400 font-mono">/admin/bookings</span>
                            </a>
                            <a href="{{ route('admin.operations.index') }}" class="cmd-entry flex items-center justify-between p-2 rounded-xl hover:bg-slate-50 text-xs font-medium text-slate-700 transition" data-category="navigation" data-keywords="operations dispatch manifest drivers pickup logistics departures">
                                <span class="flex items-center gap-2"><i class="bi bi-truck-flatbed text-amber-500" aria-hidden="true"></i> Daily Operations Manifest & Drivers</span>
                                <span class="text-[10px] text-slate-400 font-mono">/admin/operations</span>
                            </a>
                            <a href="{{ route('admin.inquiries.index') }}" class="cmd-entry flex items-center justify-between p-2 rounded-xl hover:bg-slate-50 text-xs font-medium text-slate-700 transition" data-category="navigation" data-keywords="inquiries contact messages leads forms support questions">
                                <span class="flex items-center gap-2"><i class="bi bi-envelope-paper-fill text-amber-500" aria-hidden="true"></i> Customer Inquiries</span>
                                <span class="text-[10px] text-slate-400 font-mono">/admin/inquiries</span>
                            </a>
                            <a href="{{ route('admin.whatsapp.leads') }}" class="cmd-entry flex items-center justify-between p-2 rounded-xl hover:bg-slate-50 text-xs font-medium text-slate-700 transition" data-category="navigation" data-keywords="whatsapp leads chats conversations phone numbers inquiries">
                                <span class="flex items-center gap-2"><i class="bi bi-whatsapp text-emerald-500" aria-hidden="true"></i> WhatsApp Leads & Chats</span>
                                <span class="text-[10px] text-slate-400 font-mono">/admin/whatsapp-leads</span>
                            </a>
                            <a href="{{ route('admin.tours.index') }}" class="cmd-entry flex items-center justify-between p-2 rounded-xl hover:bg-slate-50 text-xs font-medium text-slate-700 transition" data-category="navigation" data-keywords="tours inventory catalog safari quad buggy glamping evening morning">
                                <span class="flex items-center gap-2"><i class="bi bi-compass-fill text-primary" aria-hidden="true"></i> Tours Inventory</span>
                                <span class="text-[10px] text-slate-400 font-mono">/admin/tours</span>
                            </a>
                            <a href="{{ route('admin.addons.index') }}" class="cmd-entry flex items-center justify-between p-2 rounded-xl hover:bg-slate-50 text-xs font-medium text-slate-700 transition" data-category="navigation" data-keywords="addons extras upgrades quad buggy vip seating">
                                <span class="flex items-center gap-2"><i class="bi bi-puzzle-fill text-amber-500" aria-hidden="true"></i> Tour Add-ons Management</span>
                                <span class="text-[10px] text-slate-400 font-mono">/admin/addons</span>
                            </a>
                            <a href="{{ route('admin.tiers.index') }}" class="cmd-entry flex items-center justify-between p-2 rounded-xl hover:bg-slate-50 text-xs font-medium text-slate-700 transition" data-category="navigation" data-keywords="tiers pricing standard vip premium luxury">
                                <span class="flex items-center gap-2"><i class="bi bi-layers-fill text-sky-500" aria-hidden="true"></i> Pricing Tiers</span>
                                <span class="text-[10px] text-slate-400 font-mono">/admin/tiers</span>
                            </a>
                            <a href="{{ route('admin.tour-badges.index') }}" class="cmd-entry flex items-center justify-between p-2 rounded-xl hover:bg-slate-50 text-xs font-medium text-slate-700 transition" data-category="navigation" data-keywords="badges trust glance dtcm operator whatsapp guarantee pills tours">
                                <span class="flex items-center gap-2"><i class="bi bi-patch-check-fill text-emerald-500" aria-hidden="true"></i> Glance Trust Badges</span>
                                <span class="text-[10px] text-slate-400 font-mono">/admin/tour-badges</span>
                            </a>
                            <a href="{{ route('admin.pricing.index') }}" class="cmd-entry flex items-center justify-between p-2 rounded-xl hover:bg-slate-50 text-xs font-medium text-slate-700 transition" data-category="navigation" data-keywords="pricing matrix bulk calendar rates seasonal">
                                <span class="flex items-center gap-2"><i class="bi bi-cash-stack text-emerald-600" aria-hidden="true"></i> Pricing Matrix</span>
                                <span class="text-[10px] text-slate-400 font-mono">/admin/pricing</span>
                            </a>
                            <a href="{{ route('admin.media.index') }}" class="cmd-entry flex items-center justify-between p-2 rounded-xl hover:bg-slate-50 text-xs font-medium text-slate-700 transition" data-category="navigation" data-keywords="media library photos images videos mp4 banners reels files gallery assets uploads">
                                <span class="flex items-center gap-2"><i class="bi bi-images text-rose-500" aria-hidden="true"></i> Media Library (Photos &amp; Videos)</span>
                                <span class="text-[10px] text-slate-400 font-mono">/admin/media</span>
                            </a>
                            <a href="{{ route('admin.blogs.index') }}" class="cmd-entry flex items-center justify-between p-2 rounded-xl hover:bg-slate-50 text-xs font-medium text-slate-700 transition" data-category="navigation" data-keywords="blogs articles posts guides desert travel tips publishing">
                                <span class="flex items-center gap-2"><i class="bi bi-journal-richtext text-emerald-500" aria-hidden="true"></i> Blog Articles & Posts</span>
                                <span class="text-[10px] text-slate-400 font-mono">/admin/blogs</span>
                            </a>
                            <a href="{{ route('admin.blog-automation.index') }}" class="cmd-entry flex items-center justify-between p-2 rounded-xl hover:bg-slate-50 text-xs font-medium text-slate-700 transition" data-category="navigation" data-keywords="auto blog automation ai google trends dubai keywords workflow studio">
                                <span class="flex items-center gap-2"><i class="bi bi-cpu-fill text-primary" aria-hidden="true"></i> Autonomous Blog Studio</span>
                                <span class="text-[10px] text-slate-400 font-mono">/admin/blog-automation</span>
                            </a>
                            <a href="{{ route('admin.blog-categories.index') }}" class="cmd-entry flex items-center justify-between p-2 rounded-xl hover:bg-slate-50 text-xs font-medium text-slate-700 transition" data-category="navigation" data-keywords="blog categories topics tags taxonomy">
                                <span class="flex items-center gap-2"><i class="bi bi-folder-fill text-amber-500" aria-hidden="true"></i> Blog Categories</span>
                                <span class="text-[10px] text-slate-400 font-mono">/admin/blog-categories</span>
                            </a>
                            <a href="{{ route('admin.reviews.index') }}" class="cmd-entry flex items-center justify-between p-2 rounded-xl hover:bg-slate-50 text-xs font-medium text-slate-700 transition" data-category="navigation" data-keywords="reviews ratings testimonials feedback google tripadvisor website">
                                <span class="flex items-center gap-2"><i class="bi bi-star-half text-amber-400" aria-hidden="true"></i> Customer Reviews & Moderation</span>
                                <span class="text-[10px] text-slate-400 font-mono">/admin/reviews</span>
                            </a>
                            <a href="{{ route('admin.faqs.index') }}" class="cmd-entry flex items-center justify-between p-2 rounded-xl hover:bg-slate-50 text-xs font-medium text-slate-700 transition" data-category="navigation" data-keywords="faqs questions answers help accordion tour faq">
                                <span class="flex items-center gap-2"><i class="bi bi-question-circle-fill text-sky-500" aria-hidden="true"></i> FAQs Management</span>
                                <span class="text-[10px] text-slate-400 font-mono">/admin/faqs</span>
                            </a>
                            <a href="{{ route('admin.legal.index') }}" class="cmd-entry flex items-center justify-between p-2 rounded-xl hover:bg-slate-50 text-xs font-medium text-slate-700 transition" data-category="navigation" data-keywords="legal policies terms condition privacy policy cancellation refund gdpr">
                                <span class="flex items-center gap-2"><i class="bi bi-shield-check text-indigo-500" aria-hidden="true"></i> Legal Policies & Terms</span>
                                <span class="text-[10px] text-slate-400 font-mono">/admin/legal-pages</span>
                            </a>
                            <a href="{{ route('admin.pages.index') }}" class="cmd-entry flex items-center justify-between p-2 rounded-xl hover:bg-slate-50 text-xs font-medium text-slate-700 transition" data-category="navigation" data-keywords="pages content home about contact sections cms builder">
                                <span class="flex items-center gap-2"><i class="bi bi-file-earmark-richtext-fill text-amber-500" aria-hidden="true"></i> Dynamic Pages & Content CMS</span>
                                <span class="text-[10px] text-slate-400 font-mono">/admin/pages</span>
                            </a>
                            <a href="{{ route('admin.menus.index') }}" class="cmd-entry flex items-center justify-between p-2 rounded-xl hover:bg-slate-50 text-xs font-medium text-slate-700 transition" data-category="navigation" data-keywords="menus navigation header footer links navbar hierarchy">
                                <span class="flex items-center gap-2"><i class="bi bi-menu-button-wide-fill text-sky-500" aria-hidden="true"></i> Navigation Menus Manager</span>
                                <span class="text-[10px] text-slate-400 font-mono">/admin/menus</span>
                            </a>
                        </div>
                    </div>

                    <!-- Marketing & Email Marketing Section -->
                    <div class="cmd-section" data-section="marketing">
                        <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400 mb-2 px-1 flex items-center justify-between">
                            <span class="flex items-center gap-1.5"><i class="bi bi-ticket-perforated-fill text-rose-500" aria-hidden="true"></i> Marketing & Audiences</span>
                            <span class="text-[10px] text-slate-400 font-mono">6 modules</span>
                        </div>
                        <div class="space-y-1">
                            <a href="{{ route('admin.coupons.index') }}" class="cmd-entry flex items-center justify-between p-2 rounded-xl hover:bg-slate-50 text-xs font-medium text-slate-700 transition" data-category="marketing" data-keywords="coupons promos discount vouchers codes campaigns">
                                <span class="flex items-center gap-2"><i class="bi bi-ticket-perforated-fill text-rose-500" aria-hidden="true"></i> Coupons & Promo Codes</span>
                                <span class="text-[10px] text-slate-400 font-mono">/admin/coupons</span>
                            </a>
                            <a href="{{ route('admin.coupons.popup-settings') }}" class="cmd-entry flex items-center justify-between p-2 rounded-xl hover:bg-slate-50 text-xs font-medium text-slate-700 transition" data-category="marketing" data-keywords="welcome offer popup sticky banner discount exit intent">
                                <span class="flex items-center gap-2"><i class="bi bi-gift-fill text-amber-500" aria-hidden="true"></i> Welcome Offer Popup & Topbar</span>
                                <span class="text-[10px] text-slate-400 font-mono">/admin/coupons/popup-settings</span>
                            </a>
                            <a href="{{ route('admin.subscribers.index') }}" class="cmd-entry flex items-center justify-between p-2 rounded-xl hover:bg-slate-50 text-xs font-medium text-slate-700 transition" data-category="marketing" data-keywords="subscribers newsletter email audience marketing club vip contacts">
                                <span class="flex items-center gap-2"><i class="bi bi-people-fill text-sky-500" aria-hidden="true"></i> Email Subscribers & Lists</span>
                                <span class="text-[10px] text-slate-400 font-mono">/admin/subscribers</span>
                            </a>
                            <a href="{{ route('admin.subscriber-groups.index') }}" class="cmd-entry flex items-center justify-between p-2 rounded-xl hover:bg-slate-50 text-xs font-medium text-slate-700 transition" data-category="marketing" data-keywords="subscriber groups segments tags audiences lists">
                                <span class="flex items-center gap-2"><i class="bi bi-diagram-3-fill text-cyan-500" aria-hidden="true"></i> Subscriber Groups & Segments</span>
                                <span class="text-[10px] text-slate-400 font-mono">/admin/subscriber-groups</span>
                            </a>
                            <a href="{{ route('admin.email-templates.index') }}" class="cmd-entry flex items-center justify-between p-2 rounded-xl hover:bg-slate-50 text-xs font-medium text-slate-700 transition" data-category="marketing" data-keywords="email templates html responsive layouts newsletters">
                                <span class="flex items-center gap-2"><i class="bi bi-envelope-paper-heart-fill text-rose-400" aria-hidden="true"></i> Email Templates</span>
                                <span class="text-[10px] text-slate-400 font-mono">/admin/email-templates</span>
                            </a>
                            <a href="{{ route('admin.campaigns.index') }}" class="cmd-entry flex items-center justify-between p-2 rounded-xl hover:bg-slate-50 text-xs font-medium text-slate-700 transition" data-category="marketing" data-keywords="campaigns email broadcast blast marketing stats open click rates">
                                <span class="flex items-center gap-2"><i class="bi bi-megaphone-fill text-amber-500" aria-hidden="true"></i> Campaigns & Broadcast Analytics</span>
                                <span class="text-[10px] text-slate-400 font-mono">/admin/campaigns</span>
                            </a>
                        </div>
                    </div>

                    <!-- Portal Settings & SEO Section -->
                    <div class="cmd-section" data-section="settings">
                        <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400 mb-2 px-1 flex items-center justify-between">
                            <span class="flex items-center gap-1.5"><i class="bi bi-sliders text-amber-500" aria-hidden="true"></i> Portal Settings, SEO & Integrations</span>
                            <span class="text-[10px] text-slate-400 font-mono">13 panels</span>
                        </div>
                        <div class="space-y-1">
                            <a href="{{ route('admin.settings.general') }}" class="cmd-entry flex items-center justify-between p-2 rounded-xl hover:bg-slate-50 text-xs font-medium text-slate-700 transition" data-category="settings" data-keywords="settings identity logo favicon brand phone email address contact copyright">
                                <span class="flex items-center gap-2"><i class="bi bi-sliders text-amber-500" aria-hidden="true"></i> General Identity & Contact</span>
                                <span class="text-[10px] text-slate-400 font-mono">/admin/settings/general</span>
                            </a>
                            <a href="{{ route('admin.settings.seo') }}" class="cmd-entry flex items-center justify-between p-2 rounded-xl hover:bg-slate-50 text-xs font-medium text-slate-700 transition" data-category="settings" data-keywords="seo metadata canonical robots meta title description sitemap search console google indexing indexnow">
                                <span class="flex items-center gap-2"><i class="bi bi-search text-sky-500" aria-hidden="true"></i> SEO & Search Engine Indexing</span>
                                <span class="text-[10px] text-slate-400 font-mono">/admin/settings/seo</span>
                            </a>
                            <a href="{{ route('admin.settings.redirects.index') }}" class="cmd-entry flex items-center justify-between p-2 rounded-xl hover:bg-slate-50 text-xs font-medium text-slate-700 transition" data-category="settings" data-keywords="redirects 301 302 307 308 url alias chain loop backlink pagerank preserve">
                                <span class="flex items-center gap-2"><i class="bi bi-signpost-split text-sky-500" aria-hidden="true"></i> Dynamic Redirects &amp; Loop Shield</span>
                                <span class="text-[10px] text-slate-400 font-mono">/admin/settings/redirects</span>
                            </a>
                            <a href="{{ route('admin.settings.marketing') }}" class="cmd-entry flex items-center justify-between p-2 rounded-xl hover:bg-slate-50 text-xs font-medium text-slate-700 transition" data-category="settings" data-keywords="marketing promos banner settings exit intent popups tracking">
                                <span class="flex items-center gap-2"><i class="bi bi-megaphone text-rose-500" aria-hidden="true"></i> Marketing & Promo Settings</span>
                                <span class="text-[10px] text-slate-400 font-mono">/admin/settings/marketing</span>
                            </a>
                            <a href="{{ route('admin.settings.mail') }}" class="cmd-entry flex items-center justify-between p-2 rounded-xl hover:bg-slate-50 text-xs font-medium text-slate-700 transition" data-category="settings" data-keywords="mail smtp mailer host port username password tls ssl encryption transactional">
                                <span class="flex items-center gap-2"><i class="bi bi-envelope-gear text-sky-500" aria-hidden="true"></i> SMTP & Mailer Setup</span>
                                <span class="text-[10px] text-slate-400 font-mono">/admin/settings/mail</span>
                            </a>
                            <a href="{{ route('admin.settings.notifications') }}" class="cmd-entry flex items-center justify-between p-2 rounded-xl hover:bg-slate-50 text-xs font-medium text-slate-700 transition" data-category="settings" data-keywords="notifications alerts email pdf voucher whatsapp contact inquiries review webhook routing recipients">
                                <span class="flex items-center gap-2"><i class="bi bi-bell-fill text-amber-500" aria-hidden="true"></i> Notifications & Alerts Hub</span>
                                <span class="text-[10px] text-slate-400 font-mono">/admin/settings/notifications</span>
                            </a>
                            <a href="{{ route('admin.settings.google') }}" class="cmd-entry flex items-center justify-between p-2 rounded-xl hover:bg-slate-50 text-xs font-medium text-slate-700 transition" data-category="settings" data-keywords="google tag manager gtm analytics ga4 search console place id business profile maps">
                                <span class="flex items-center gap-2"><i class="bi bi-google text-rose-500" aria-hidden="true"></i> Google Integrations & Local SEO</span>
                                <span class="text-[10px] text-slate-400 font-mono">/admin/settings/google</span>
                            </a>
                            <a href="{{ route('admin.settings.gttd') }}" class="cmd-entry flex items-center justify-between p-2 rounded-xl hover:bg-slate-50 text-xs font-medium text-slate-700 transition" data-category="settings" data-keywords="google things to do gttd feed products attractions xml partner operator">
                                <span class="flex items-center gap-2"><i class="bi bi-patch-check-fill text-emerald-500" aria-hidden="true"></i> Google Things To Do (GTTD)</span>
                                <span class="text-[10px] text-slate-400 font-mono">/admin/settings/gttd</span>
                            </a>
                            <a href="{{ route('admin.settings.meta') }}" class="cmd-entry flex items-center justify-between p-2 rounded-xl hover:bg-slate-50 text-xs font-medium text-slate-700 transition" data-category="settings" data-keywords="meta facebook pixel capi conversion api access token tracking ads">
                                <span class="flex items-center gap-2"><i class="bi bi-meta text-sky-500" aria-hidden="true"></i> Meta / Facebook Pixel & CAPI</span>
                                <span class="text-[10px] text-slate-400 font-mono">/admin/settings/meta</span>
                            </a>
                            <a href="{{ route('admin.whatsapp.settings') }}" class="cmd-entry flex items-center justify-between p-2 rounded-xl hover:bg-slate-50 text-xs font-medium text-slate-700 transition" data-category="settings" data-keywords="whatsapp business number api message template float widget setup">
                                <span class="flex items-center gap-2"><i class="bi bi-gear-wide-connected text-emerald-500" aria-hidden="true"></i> WhatsApp Business Setup</span>
                                <span class="text-[10px] text-slate-400 font-mono">/admin/whatsapp-settings</span>
                            </a>
                            <a href="{{ route('admin.settings.currency') }}" class="cmd-entry flex items-center justify-between p-2 rounded-xl hover:bg-slate-50 text-xs font-medium text-slate-700 transition" data-category="settings" data-keywords="currency exchange rates aed usd eur gbp sar inr base multi currency">
                                <span class="flex items-center gap-2"><i class="bi bi-currency-exchange text-cyan-500" aria-hidden="true"></i> Currency & Exchange Rates</span>
                                <span class="text-[10px] text-slate-400 font-mono">/admin/settings/currency</span>
                            </a>
                            <a href="{{ route('admin.settings.languages') }}" class="cmd-entry flex items-center justify-between p-2 rounded-xl hover:bg-slate-50 text-xs font-medium text-slate-700 transition" data-category="settings" data-keywords="languages locales english arabic russian spanish italian rtl translation active">
                                <span class="flex items-center gap-2"><i class="bi bi-translate text-emerald-500" aria-hidden="true"></i> Multi-Language & Locales</span>
                                <span class="text-[10px] text-slate-400 font-mono">/admin/settings/languages</span>
                            </a>
                            <a href="{{ route('admin.settings.translations') }}" class="cmd-entry flex items-center justify-between p-2 rounded-xl hover:bg-slate-50 text-xs font-medium text-slate-700 transition" data-category="settings" data-keywords="translation api deepl google cloud automated catalog in-form auto translate">
                                <span class="flex items-center gap-2"><i class="bi bi-robot text-amber-500" aria-hidden="true"></i> Automated Translation APIs</span>
                                <span class="text-[10px] text-slate-400 font-mono">/admin/settings/translations</span>
                            </a>
                            <a href="{{ route('admin.profile') }}" class="cmd-entry flex items-center justify-between p-2 rounded-xl hover:bg-slate-50 text-xs font-medium text-slate-700 transition" data-category="settings" data-keywords="profile security password name email admin credentials two factor">
                                <span class="flex items-center gap-2"><i class="bi bi-person-gear text-slate-500" aria-hidden="true"></i> Administrator Profile & Security</span>
                                <span class="text-[10px] text-slate-400 font-mono">/admin/profile</span>
                            </a>
                        </div>
                    </div>

                    <!-- Live Public Previews & Tools Section -->
                    <div class="cmd-section" data-section="preview">
                        <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400 mb-2 px-1 flex items-center justify-between">
                            <span class="flex items-center gap-1.5"><i class="bi bi-box-arrow-up-right text-sky-500" aria-hidden="true"></i> Public Website & Feeds</span>
                            <span class="text-[10px] text-slate-400 font-mono">14 tools</span>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                            <a href="{{ url('/') }}" target="_blank" class="cmd-entry flex items-center justify-between p-2.5 rounded-xl border border-slate-200 hover:border-primary hover:bg-slate-50 text-xs font-medium text-slate-700 transition" data-category="preview" data-keywords="live website frontend homepage client landing">
                                <span class="flex items-center gap-2"><i class="bi bi-house-door-fill text-primary" aria-hidden="true"></i> Live Website Homepage</span>
                                <i class="bi bi-box-arrow-up-right text-slate-400 text-xs" aria-hidden="true"></i>
                            </a>
                            <a href="{{ url('/rate-card') }}" target="_blank" class="cmd-entry flex items-center justify-between p-2.5 rounded-xl border border-slate-200 hover:border-primary hover:bg-slate-50 text-xs font-medium text-slate-700 transition" data-category="preview" data-keywords="rate card pricing sheet prices safari packages rates">
                                <span class="flex items-center gap-2"><i class="bi bi-file-earmark-pdf-fill text-amber-500" aria-hidden="true"></i> Official Rate Card (2026)</span>
                                <i class="bi bi-box-arrow-up-right text-slate-400 text-xs" aria-hidden="true"></i>
                            </a>
                            <a href="{{ url('/dubai-desert-sunset-times') }}" target="_blank" class="cmd-entry flex items-center justify-between p-2.5 rounded-xl border border-slate-200 hover:border-primary hover:bg-slate-50 text-xs font-medium text-slate-700 transition" data-category="preview" data-keywords="sunset times desert guide lahbab golden hour twilight schedule">
                                <span class="flex items-center gap-2"><i class="bi bi-sunset-fill text-orange-500" aria-hidden="true"></i> Desert Sunset Times Guide</span>
                                <i class="bi bi-box-arrow-up-right text-slate-400 text-xs" aria-hidden="true"></i>
                            </a>
                            <a href="{{ url('/build-your-own-safari') }}" target="_blank" class="cmd-entry flex items-center justify-between p-2.5 rounded-xl border border-slate-200 hover:border-primary hover:bg-slate-50 text-xs font-medium text-slate-700 transition" data-category="preview" data-keywords="custom safari builder build your own customizer package calculator">
                                <span class="flex items-center gap-2"><i class="bi bi-sliders2-vertical text-primary" aria-hidden="true"></i> Custom Safari Builder</span>
                                <i class="bi bi-box-arrow-up-right text-slate-400 text-xs" aria-hidden="true"></i>
                            </a>
                            <a href="{{ url('/dune-buggy-rental-dubai') }}" target="_blank" class="cmd-entry flex items-center justify-between p-2.5 rounded-xl border border-slate-200 hover:border-primary hover:bg-slate-50 text-xs font-medium text-slate-700 transition" data-category="preview" data-keywords="dune buggy rental can am polaris desert off road quad">
                                <span class="flex items-center gap-2"><i class="bi bi-ev-front-fill text-rose-500" aria-hidden="true"></i> Dune Buggy Rental Dubai</span>
                                <i class="bi bi-box-arrow-up-right text-slate-400 text-xs" aria-hidden="true"></i>
                            </a>
                            <a href="{{ url('/gallery') }}" target="_blank" class="cmd-entry flex items-center justify-between p-2.5 rounded-xl border border-slate-200 hover:border-primary hover:bg-slate-50 text-xs font-medium text-slate-700 transition" data-category="preview" data-keywords="gallery photos videos instagram reels media guests albums">
                                <span class="flex items-center gap-2"><i class="bi bi-images text-indigo-500" aria-hidden="true"></i> Media & Guest Gallery</span>
                                <i class="bi bi-box-arrow-up-right text-slate-400 text-xs" aria-hidden="true"></i>
                            </a>
                            <a href="{{ url('/contact') }}" target="_blank" class="cmd-entry flex items-center justify-between p-2.5 rounded-xl border border-slate-200 hover:border-primary hover:bg-slate-50 text-xs font-medium text-slate-700 transition" data-category="preview" data-keywords="contact us form location bur dubai phone map">
                                <span class="flex items-center gap-2"><i class="bi bi-geo-alt-fill text-emerald-500" aria-hidden="true"></i> Contact Us Page</span>
                                <i class="bi bi-box-arrow-up-right text-slate-400 text-xs" aria-hidden="true"></i>
                            </a>
                            <a href="{{ url('/about') }}" target="_blank" class="cmd-entry flex items-center justify-between p-2.5 rounded-xl border border-slate-200 hover:border-primary hover:bg-slate-50 text-xs font-medium text-slate-700 transition" data-category="preview" data-keywords="about company story license det tourism dunes discovery">
                                <span class="flex items-center gap-2"><i class="bi bi-building text-slate-600" aria-hidden="true"></i> About Us Page</span>
                                <i class="bi bi-box-arrow-up-right text-slate-400 text-xs" aria-hidden="true"></i>
                            </a>
                            <a href="{{ url('/faq') }}" target="_blank" class="cmd-entry flex items-center justify-between p-2.5 rounded-xl border border-slate-200 hover:border-primary hover:bg-slate-50 text-xs font-medium text-slate-700 transition" data-category="preview" data-keywords="faq questions answers help guides info">
                                <span class="flex items-center gap-2"><i class="bi bi-patch-question-fill text-sky-500" aria-hidden="true"></i> Customer FAQs Page</span>
                                <i class="bi bi-box-arrow-up-right text-slate-400 text-xs" aria-hidden="true"></i>
                            </a>
                            <a href="{{ url('/press-kit') }}" target="_blank" class="cmd-entry flex items-center justify-between p-2.5 rounded-xl border border-slate-200 hover:border-primary hover:bg-slate-50 text-xs font-medium text-slate-700 transition" data-category="preview" data-keywords="press kit media assets logos brand guidelines badges">
                                <span class="flex items-center gap-2"><i class="bi bi-award-fill text-amber-500" aria-hidden="true"></i> Press & Media Kit</span>
                                <i class="bi bi-box-arrow-up-right text-slate-400 text-xs" aria-hidden="true"></i>
                            </a>
                            <a href="{{ url('/sitemap.xml') }}" target="_blank" class="cmd-entry flex items-center justify-between p-2.5 rounded-xl border border-slate-200 hover:border-primary hover:bg-slate-50 text-xs font-medium text-slate-700 transition" data-category="preview" data-keywords="sitemap xml search engines indexing googlebot">
                                <span class="flex items-center gap-2"><i class="bi bi-diagram-2-fill text-rose-500" aria-hidden="true"></i> XML Sitemap Index</span>
                                <i class="bi bi-box-arrow-up-right text-slate-400 text-xs" aria-hidden="true"></i>
                            </a>
                            <a href="{{ url('/feeds/google-things-to-do/feed.xml') }}" target="_blank" class="cmd-entry flex items-center justify-between p-2.5 rounded-xl border border-slate-200 hover:border-primary hover:bg-slate-50 text-xs font-medium text-slate-700 transition" data-category="preview" data-keywords="google things to do feed products attractions xml live feed">
                                <span class="flex items-center gap-2"><i class="bi bi-patch-check text-emerald-500" aria-hidden="true"></i> Google Things To Do Feed</span>
                                <i class="bi bi-box-arrow-up-right text-slate-400 text-xs" aria-hidden="true"></i>
                            </a>
                            <a href="{{ url('/llms.txt') }}" target="_blank" class="cmd-entry flex items-center justify-between p-2.5 rounded-xl border border-slate-200 hover:border-primary hover:bg-slate-50 text-xs font-medium text-slate-700 transition" data-category="preview" data-keywords="llms txt ai knowledge base bot search agent">
                                <span class="flex items-center gap-2"><i class="bi bi-robot text-indigo-500" aria-hidden="true"></i> AI Agent Knowledge (llms.txt)</span>
                                <i class="bi bi-box-arrow-up-right text-slate-400 text-xs" aria-hidden="true"></i>
                            </a>
                        </div>
                    </div>

                </div>
            </div>

            <!-- Modal Footer -->
            <div class="p-3 bg-slate-50 border-t border-slate-200 text-xs text-slate-500 flex flex-wrap items-center justify-between gap-2">
                <div class="flex items-center gap-2 flex-wrap">
                    <span><kbd class="px-1.5 py-0.5 rounded bg-white border border-slate-200 text-[10px] font-mono shadow-2xs">↑</kbd> <kbd class="px-1.5 py-0.5 rounded bg-white border border-slate-200 text-[10px] font-mono shadow-2xs">↓</kbd> to navigate</span>
                    <span class="text-slate-300">•</span>
                    <span><kbd class="px-1.5 py-0.5 rounded bg-white border border-slate-200 text-[10px] font-mono shadow-2xs">↵</kbd> to select</span>
                    <span class="text-slate-300">•</span>
                    <span><kbd class="px-1.5 py-0.5 rounded bg-white border border-slate-200 text-[10px] font-mono shadow-2xs">Esc</kbd> to close</span>
                </div>
                <div class="flex items-center gap-2 ms-auto">
                    <span class="inline-flex items-center gap-1.5 text-[11px] font-semibold text-emerald-600 bg-emerald-50 border border-emerald-200/60 px-2 py-0.5 rounded-full">
                        <span class="h-1.5 w-1.5 rounded-full bg-emerald-500 animate-pulse"></span> Live DB Search
                    </span>
                    <span class="font-bold text-primary tracking-wide">DUNES SPOTLIGHT</span>
                </div>
            </div>
        </div>
    </div>

    <!-- Live Visitor Journey & Friction Inspector Modal -->
    @include('admin.partials.live-visitor-inspector-modal')

    <!-- Universal Media Hub & Attachment Picker Modal -->
    @include('admin.partials.media-picker-modal')

    <!-- Essential Scripts & Plugins -->
    <script src="https://code.jquery.com/jquery-3.7.1.min.js" crossorigin="anonymous"></script>
    <script src="https://cdn.datatables.net/1.13.7/js/jquery.dataTables.min.js" crossorigin="anonymous"></script>
    <script src="https://cdn.datatables.net/buttons/2.4.2/js/dataTables.buttons.min.js" crossorigin="anonymous"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jszip/3.10.1/jszip.min.js" crossorigin="anonymous"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.7/pdfmake.min.js" crossorigin="anonymous"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.7/vfs_fonts.js" crossorigin="anonymous"></script>
    <script src="https://cdn.datatables.net/buttons/2.4.2/js/buttons.html5.min.js" crossorigin="anonymous"></script>
    <script src="https://cdn.datatables.net/buttons/2.4.2/js/buttons.print.min.js" crossorigin="anonymous"></script>
    <script src="https://cdn.datatables.net/buttons/2.4.2/js/buttons.colVis.min.js" crossorigin="anonymous"></script>
    <script src="https://cdn.jsdelivr.net/npm/quill@2.0.3/dist/quill.js" crossorigin="anonymous"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js" crossorigin="anonymous"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11.14.5/dist/sweetalert2.all.min.js" crossorigin="anonymous"></script>

    <script>
    document.addEventListener('DOMContentLoaded', function() {
        // Initialize real-time online visitors poller
        window.initVisitorsPoller("{{ route('admin.active-visitors') }}");
        
        // Initialize cache purge AJAX handler
        window.initCachePurgeHandler("{{ route('admin.clear-cache') }}", "{{ csrf_token() }}");

        // Flash message toasts via SweetAlert2
        @if(session('success'))
            Swal.fire({
                icon: 'success',
                title: 'Success',
                text: @js(session('success')),
                timer: 3000,
                showConfirmButton: false,
                toast: true,
                position: 'top-end'
            });
        @endif

        @if(session('status'))
            Swal.fire({
                icon: 'success',
                title: 'Success',
                text: @js(session('status') === 'profile-updated' ? 'Profile details updated successfully!' : (session('status') === 'password-updated' ? 'Password changed successfully!' : session('status'))),
                timer: 3000,
                showConfirmButton: false,
                toast: true,
                position: 'top-end'
            });
        @endif

        @if(session('info'))
            Swal.fire({
                icon: 'info',
                title: 'Notice',
                text: @js(session('info')),
                confirmButtonColor: '#3B82F6'
            });
        @endif

        @if(session('warning'))
            Swal.fire({
                icon: 'warning',
                title: 'Warning',
                text: @js(session('warning')),
                confirmButtonColor: '#F59E0B'
            });
        @endif

        @if(session('error'))
            Swal.fire({
                icon: 'error',
                title: 'Error',
                text: @js(session('error')),
                confirmButtonColor: '#F69044'
            });
        @endif

        @if($errors->any())
            Swal.fire({
                icon: 'error',
                title: 'Validation Error',
                html: @js('<ul style="text-align:left; font-size:13px;">' . implode('', array_map(fn($e) => '<li>' . e($e) . '</li>', $errors->all())) . '</ul>'),
                confirmButtonColor: '#F69044'
            });
        @endif
    });
    </script>

    @stack('scripts')
</body>
</html>
