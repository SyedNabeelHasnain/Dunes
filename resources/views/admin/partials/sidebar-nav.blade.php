@php
    $isMobile = $isMobile ?? false;
    $navUser = auth()->user();
    $canAny = static fn (array $perms): bool => $navUser ? $navUser->hasAnyPermission($perms) : false;

    $isAnalyticsGroup = request()->routeIs('admin.analytics.*') || request()->routeIs('admin.reports.*') || request()->routeIs('admin.security.*') || request()->routeIs('admin.audit.*') || request()->routeIs('admin.qa-simulator.*') || request()->routeIs('admin.governance.*') || request()->routeIs('admin.health.*') || request()->routeIs('admin.ai-visibility.*') || request()->routeIs('admin.seo.crawl-analytics') || request()->routeIs('admin.settings.privacy*') || request()->routeIs('admin.cro.*') || request()->routeIs('admin.copilot.*') || request()->routeIs('admin.webhooks.*');
    $isBookingsGroup = request()->routeIs('admin.bookings.*') || request()->routeIs('admin.pricing.*') || request()->routeIs('admin.finance.*');
    $isOperationsGroup = request()->routeIs('admin.operations.*') || request()->routeIs('admin.drivers.*') || request()->routeIs('admin.vehicles.*');
    $isCatalogGroup = request()->routeIs('admin.tours.*') || request()->routeIs('admin.addons.*') || request()->routeIs('admin.tiers.*') || request()->routeIs('admin.tour-badges.*') || request()->routeIs('admin.inventory.*');
    $isCommunicationsGroup = request()->routeIs('admin.inquiries.*') || request()->routeIs('admin.whatsapp.*') || request()->routeIs('admin.whatsapp-cloud.*') || request()->routeIs('admin.reviews.*') || request()->routeIs('admin.video-reviews.*') || request()->routeIs('admin.crm.*');
    $isMarketingGroup = request()->routeIs('admin.coupons.*') || request()->routeIs('admin.subscribers.*') || request()->routeIs('admin.subscriber-groups.*') || request()->routeIs('admin.email-templates.*') || request()->routeIs('admin.campaigns.*') || request()->routeIs('admin.backlinks.*') || request()->routeIs('admin.customer-match.*') || request()->routeIs('admin.partners.*');
    $isContentGroup = request()->routeIs('admin.blogs.*') || request()->routeIs('admin.blog-categories.*') || request()->routeIs('admin.blog-automation.*') || request()->routeIs('admin.wiki.*') || request()->routeIs('admin.pages.*') || request()->routeIs('admin.menus.*') || request()->routeIs('admin.faqs.*') || request()->routeIs('admin.legal.*');
    $isSettingsGroup = request()->routeIs('admin.settings.*') && ! request()->routeIs('admin.settings.privacy*');
@endphp

<div x-data="{
    openGroups: {
        analytics: {{ $isAnalyticsGroup ? 'true' : 'false' }},
        bookings: {{ $isBookingsGroup ? 'true' : 'false' }},
        operations: {{ $isOperationsGroup ? 'true' : 'false' }},
        catalog: {{ $isCatalogGroup ? 'true' : 'false' }},
        communications: {{ $isCommunicationsGroup ? 'true' : 'false' }},
        marketing: {{ $isMarketingGroup ? 'true' : 'false' }},
        content: {{ $isContentGroup ? 'true' : 'false' }},
        settings: {{ $isSettingsGroup ? 'true' : 'false' }},
    },
    toggle(group) {
        @if(!$isMobile)
            if ($store.admin.sidebarCollapsed) {
                $store.admin.sidebarCollapsed = false;
                document.documentElement.classList.remove('sidebar-collapsed');
                localStorage.setItem('sidebarState', 'expanded');
                this.openGroups[group] = true;
                return;
            }
        @endif
        this.openGroups[group] = !this.openGroups[group];
    }
}" class="space-y-1">

    <!-- 1. STANDALONE DASHBOARD -->
    <a href="{{ route('admin.dashboard') }}" 
       class="flex items-center gap-3 px-3 py-2.5 rounded-xl font-medium transition {{ request()->routeIs('admin.dashboard') ? 'bg-primary text-white font-semibold shadow-sm' : 'text-slate-400 hover:bg-slate-900 hover:text-white' }}"
       @if(!$isMobile) :class="$store.admin.sidebarCollapsed ? 'justify-center px-0' : ''" :title="$store.admin.sidebarCollapsed ? 'Dashboard' : ''" @endif>
        <i class="bi bi-grid-1x2-fill text-base shrink-0 {{ request()->routeIs('admin.dashboard') ? 'text-white' : 'text-slate-400' }}"></i>
        <span @if(!$isMobile) x-show="!$store.admin.sidebarCollapsed" @endif class="whitespace-nowrap">Dashboard</span>
    </a>

    <!-- ANALYTICS & VISITOR INTELLIGENCE GROUP (Collapsible Tree) -->
    <div class="pt-1">
        <button type="button" 
                @click="toggle('analytics')" 
                class="w-full flex items-center justify-between px-3 py-2.5 rounded-xl font-medium transition text-left cursor-pointer {{ $isAnalyticsGroup ? 'bg-slate-900/90 text-white font-semibold' : 'text-slate-400 hover:bg-slate-900/70 hover:text-white' }}"
                @if(!$isMobile) :class="$store.admin.sidebarCollapsed ? 'justify-center px-0' : ''" :title="$store.admin.sidebarCollapsed ? 'Analytics & Telemetry' : ''" @endif>
            <div class="flex items-center gap-3 min-w-0">
                <i class="bi bi-graph-up-arrow text-base text-cyan-400 shrink-0"></i>
                <span @if(!$isMobile) x-show="!$store.admin.sidebarCollapsed" @endif class="whitespace-nowrap text-sm">Analytics &amp; Telemetry</span>
            </div>
            <div @if(!$isMobile) x-show="!$store.admin.sidebarCollapsed" @endif class="flex items-center gap-1.5 shrink-0">
                <span class="w-1.5 h-1.5 rounded-full bg-emerald-400 animate-pulse"></span>
                <i class="bi bi-chevron-right text-[11px] text-slate-500 transition-transform duration-200" :class="openGroups.analytics ? 'rotate-90 text-cyan-400' : ''"></i>
            </div>
        </button>

        <div x-show="openGroups.analytics @if(!$isMobile) && !$store.admin.sidebarCollapsed @endif" 
             x-collapse 
             class="ps-3.5 ms-4 border-s-2 border-slate-800/80 space-y-1 mt-1">
            
            <!-- Executive AI Operations Copilot & Morning Briefing -->
            @if($canAny(['bookings.view', 'bookings.manage', 'crm.view', 'crm.manage', 'analytics.view', 'system_health.view']))
            <a href="{{ route('admin.copilot.index') }}"
               class="relative flex items-center justify-between px-3 py-2 rounded-lg text-xs font-medium transition {{ request()->routeIs('admin.copilot.*') ? 'bg-primary/20 text-primary-light font-semibold ring-1 ring-primary/40' : 'text-slate-400 hover:text-white hover:bg-slate-900/60' }}">
                <div class="flex items-center gap-2">
                    <span class="w-1.5 h-1.5 rounded-full {{ request()->routeIs('admin.copilot.*') ? 'bg-violet-400' : 'bg-slate-600' }}"></span>
                    <span>Executive AI Copilot</span>
                </div>
                <span class="px-1.5 py-0.2 rounded text-[10px] font-bold bg-violet-500/20 text-violet-300 border border-violet-500/30">AI</span>
            </a>
            @endif

            <!-- Website Optimization & Audit Engine -->
            @if($canAny(['audit.view', 'audit.run']))
            <a href="{{ route('admin.audit.index') }}" 
               class="relative flex items-center justify-between px-3 py-2 rounded-lg text-xs font-medium transition {{ request()->routeIs('admin.audit.*') ? 'bg-primary/20 text-primary-light font-semibold ring-1 ring-primary/40' : 'text-slate-400 hover:text-white hover:bg-slate-900/60' }}">
                <div class="flex items-center gap-2">
                    <span class="w-1.5 h-1.5 rounded-full {{ request()->routeIs('admin.audit.*') ? 'bg-emerald-400' : 'bg-slate-600' }}"></span>
                    <span>Optimization &amp; Audit</span>
                </div>
                <span class="px-1.5 py-0.2 rounded text-[10px] font-bold bg-emerald-500/20 text-emerald-300 border border-emerald-500/30">AI+SEO</span>
            </a>
            @endif

            <!-- Governance, Approvals & Audit Trail -->
            @if($canAny(['governance.audit_logs', 'governance.approve', 'governance.rbac']))
            <a href="{{ route('admin.governance.index') }}" 
               class="relative flex items-center justify-between px-3 py-2 rounded-lg text-xs font-medium transition {{ request()->routeIs('admin.governance.*') ? 'bg-primary/20 text-primary-light font-semibold ring-1 ring-primary/40' : 'text-slate-400 hover:text-white hover:bg-slate-900/60' }}">
                <div class="flex items-center gap-2">
                    <span class="w-1.5 h-1.5 rounded-full {{ request()->routeIs('admin.governance.*') ? 'bg-amber-400' : 'bg-slate-600' }}"></span>
                    <span>Governance &amp; RBAC</span>
                </div>
            </a>
            @endif

            @if($canAny(['system_health.view', 'performance.manage']))
            <a href="{{ route('admin.health.index') }}" 
               class="relative flex items-center justify-between px-3 py-2 rounded-lg text-xs font-medium transition {{ request()->routeIs('admin.health.*') ? 'bg-primary/20 text-primary-light font-semibold ring-1 ring-primary/40' : 'text-slate-400 hover:text-white hover:bg-slate-900/60' }}">
                <div class="flex items-center gap-2">
                    <span class="w-1.5 h-1.5 rounded-full {{ request()->routeIs('admin.health.*') ? 'bg-cyan-400' : 'bg-slate-600' }}"></span>
                    <span>CWV &amp; System Health</span>
                </div>
            </a>
            @endif

            @if($canAny(['audit.run', 'system_health.view']))
            <a href="{{ route('admin.qa-simulator.index') }}" 
               class="relative flex items-center justify-between px-3 py-2 rounded-lg text-xs font-medium transition {{ request()->routeIs('admin.qa-simulator.*') ? 'bg-primary/20 text-primary-light font-semibold ring-1 ring-primary/40' : 'text-slate-400 hover:text-white hover:bg-slate-900/60' }}">
                <div class="flex items-center gap-2">
                    <span class="w-1.5 h-1.5 rounded-full {{ request()->routeIs('admin.qa-simulator.*') ? 'bg-cyan-400' : 'bg-slate-600' }}"></span>
                    <span>Journey Simulator &amp; QA</span>
                </div>
                <span class="px-1.5 py-0.2 rounded text-[10px] font-bold bg-cyan-500/20 text-cyan-300 border border-cyan-500/30">E2E</span>
            </a>
            @endif

            @if($canAny(['ai_visibility.manage', 'seo.view', 'seo.manage']))
            <a href="{{ route('admin.ai-visibility.index') }}" 
               class="relative flex items-center justify-between px-3 py-2 rounded-lg text-xs font-medium transition {{ request()->routeIs('admin.ai-visibility.*') || request()->routeIs('admin.seo.crawl-analytics') ? 'bg-primary/20 text-primary-light font-semibold ring-1 ring-primary/40' : 'text-slate-400 hover:text-white hover:bg-slate-900/60' }}">
                <div class="flex items-center gap-2">
                    <span class="w-1.5 h-1.5 rounded-full {{ request()->routeIs('admin.ai-visibility.*') || request()->routeIs('admin.seo.crawl-analytics') ? 'bg-violet-400' : 'bg-slate-600' }}"></span>
                    <span>AI Visibility &amp; Crawlers</span>
                </div>
            </a>
            @endif

            @if(\Illuminate\Support\Facades\Route::has('admin.cro.index') && $canAny(['cro.manage', 'analytics.view']))
            <a href="{{ route('admin.cro.index') }}" 
               class="relative flex items-center justify-between px-3 py-2 rounded-lg text-xs font-medium transition {{ request()->routeIs('admin.cro.*') ? 'bg-primary/20 text-primary-light font-semibold ring-1 ring-primary/40' : 'text-slate-400 hover:text-white hover:bg-slate-900/60' }}">
                <div class="flex items-center gap-2">
                    <span class="w-1.5 h-1.5 rounded-full {{ request()->routeIs('admin.cro.*') ? 'bg-amber-400' : 'bg-slate-600' }}"></span>
                    <span>CRO &amp; A/B Experiments</span>
                </div>
                <span class="px-1.5 py-0.2 rounded text-[10px] font-bold bg-amber-500/20 text-amber-300 border border-amber-500/30">CRO</span>
            </a>
            @endif

            @if($canAny(['privacy.manage']))
            <a href="{{ route('admin.settings.privacy.index') }}" 
               class="relative flex items-center justify-between px-3 py-2 rounded-lg text-xs font-medium transition {{ request()->routeIs('admin.settings.privacy*') ? 'bg-primary/20 text-primary-light font-semibold ring-1 ring-primary/40' : 'text-slate-400 hover:text-white hover:bg-slate-900/60' }}">
                <div class="flex items-center gap-2">
                    <span class="w-1.5 h-1.5 rounded-full {{ request()->routeIs('admin.settings.privacy*') ? 'bg-emerald-400' : 'bg-slate-600' }}"></span>
                    <span>Privacy &amp; Consent v2</span>
                </div>
            </a>
            @endif

            <!-- Real-Time Analytics -->
            @if($canAny(['analytics.view', 'analytics.manage']))
            <a href="{{ route('admin.analytics.index') }}" 
               class="relative flex items-center justify-between px-3 py-2 rounded-lg text-xs font-medium transition {{ request()->routeIs('admin.analytics.index') ? 'bg-primary/20 text-primary-light font-semibold ring-1 ring-primary/40' : 'text-slate-400 hover:text-white hover:bg-slate-900/60' }}">
                <div class="flex items-center gap-2">
                    <span class="w-1.5 h-1.5 rounded-full {{ request()->routeIs('admin.analytics.index') ? 'bg-primary' : 'bg-slate-600' }}"></span>
                    <span>Analytics Dashboard</span>
                </div>
            </a>

            <!-- Live Visitors Stream -->
            <a href="{{ route('admin.analytics.live-visitors') }}" 
               class="relative flex items-center justify-between px-3 py-2 rounded-lg text-xs font-medium transition {{ request()->routeIs('admin.analytics.live-visitors') ? 'bg-primary/20 text-primary-light font-semibold ring-1 ring-primary/40' : 'text-slate-400 hover:text-white hover:bg-slate-900/60' }}">
                <div class="flex items-center gap-2">
                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-400 animate-pulse"></span>
                    <span>Live Visitors Stream</span>
                </div>
            </a>

            <!-- Session Recordings & Replay -->
            <a href="{{ route('admin.analytics.recordings.index') }}" 
               class="relative flex items-center justify-between px-3 py-2 rounded-lg text-xs font-medium transition {{ request()->routeIs('admin.analytics.recordings.*') ? 'bg-primary/20 text-primary-light font-semibold ring-1 ring-primary/40' : 'text-slate-400 hover:text-white hover:bg-slate-900/60' }}">
                <div class="flex items-center gap-2">
                    <span class="w-1.5 h-1.5 rounded-full {{ request()->routeIs('admin.analytics.recordings.*') ? 'bg-amber-400' : 'bg-slate-600' }}"></span>
                    <span>Session Replays</span>
                </div>
                <span class="px-1.5 py-0.2 rounded text-[10px] font-bold bg-amber-500/20 text-amber-300 border border-amber-500/30">rrweb</span>
            </a>

            <!-- Heatmaps & Scroll Maps -->
            <a href="{{ route('admin.analytics.heatmaps.index') }}" 
               class="relative flex items-center justify-between px-3 py-2 rounded-lg text-xs font-medium transition {{ request()->routeIs('admin.analytics.heatmaps.*') ? 'bg-primary/20 text-primary-light font-semibold ring-1 ring-primary/40' : 'text-slate-400 hover:text-white hover:bg-slate-900/60' }}">
                <div class="flex items-center gap-2">
                    <span class="w-1.5 h-1.5 rounded-full {{ request()->routeIs('admin.analytics.heatmaps.*') ? 'bg-orange-400' : 'bg-slate-600' }}"></span>
                    <span>Heatmaps &amp; Scroll</span>
                </div>
            </a>

            <!-- Enterprise Reports & BI Hub -->
            <a href="{{ route('admin.reports.index') }}" 
               class="relative flex items-center justify-between px-3 py-2 rounded-lg text-xs font-medium transition {{ request()->routeIs('admin.reports*') ? 'bg-primary/20 text-primary-light font-semibold ring-1 ring-primary/40' : 'text-slate-400 hover:text-white hover:bg-slate-900/60' }}">
                <div class="flex items-center gap-2">
                    <span class="w-1.5 h-1.5 rounded-full {{ request()->routeIs('admin.reports*') ? 'bg-emerald-400' : 'bg-slate-600' }}"></span>
                    <span>Enterprise BI Reports</span>
                </div>
            </a>
            @endif

            <!-- IP Firewall, Headers & Filters -->
            @if($canAny(['security.manage']))
            <a href="{{ route('admin.security.ip-rules') }}" 
               class="relative flex items-center justify-between px-3 py-2 rounded-lg text-xs font-medium transition {{ request()->routeIs('admin.security.ip-rules') ? 'bg-primary/20 text-primary-light font-semibold ring-1 ring-primary/40' : 'text-slate-400 hover:text-white hover:bg-slate-900/60' }}">
                <div class="flex items-center gap-2">
                    <span class="w-1.5 h-1.5 rounded-full {{ request()->routeIs('admin.security.ip-rules') ? 'bg-rose-400' : 'bg-slate-600' }}"></span>
                    <span>Security, Firewall &amp; Headers</span>
                </div>
                @php
                    $pendingAppealsCount = (int) ($sidebarCounts['pending_appeals'] ?? 0);
                @endphp
                @if($pendingAppealsCount > 0)
                    <span class="px-1.5 py-0.2 rounded-full text-[10px] font-bold bg-amber-500 text-white animate-pulse">
                        {{ $pendingAppealsCount }}
                    </span>
                @endif
            </a>
            @endif

            <!-- API Keys & Outbound HMAC Webhooks -->
            @if($canAny(['security.manage']))
            <a href="{{ route('admin.webhooks.index') }}"
               class="relative flex items-center justify-between px-3 py-2 rounded-lg text-xs font-medium transition {{ request()->routeIs('admin.webhooks.*') ? 'bg-primary/20 text-primary-light font-semibold ring-1 ring-primary/40' : 'text-slate-400 hover:text-white hover:bg-slate-900/60' }}">
                <div class="flex items-center gap-2">
                    <span class="w-1.5 h-1.5 rounded-full {{ request()->routeIs('admin.webhooks.*') ? 'bg-cyan-400' : 'bg-slate-600' }}"></span>
                    <span>API Keys &amp; Webhooks</span>
                </div>
                <span class="px-1.5 py-0.2 rounded text-[10px] font-bold bg-cyan-500/20 text-cyan-300 border border-cyan-500/30">OCTO</span>
            </a>
            @endif

            <!-- Staff 2FA / MFA -->
            <a href="{{ route('admin.security.mfa.show') }}" 
               class="relative flex items-center justify-between px-3 py-2 rounded-lg text-xs font-medium transition {{ request()->routeIs('admin.security.mfa.*') ? 'bg-primary/20 text-primary-light font-semibold ring-1 ring-primary/40' : 'text-slate-400 hover:text-white hover:bg-slate-900/60' }}">
                <div class="flex items-center gap-2">
                    <span class="w-1.5 h-1.5 rounded-full {{ request()->routeIs('admin.security.mfa.*') ? 'bg-emerald-400' : 'bg-slate-600' }}"></span>
                    <span>My 2FA Security (MFA)</span>
                </div>
                @if(auth()->user()?->hasTwoFactorEnabled())
                    <span class="px-1.5 py-0.2 rounded text-[10px] font-bold bg-emerald-500/20 text-emerald-300 border border-emerald-500/30">ON</span>
                @endif
            </a>
        </div>
    </div>

    <!-- 2. BOOKINGS & SALES GROUP (Collapsible Tree) -->
    @if($canAny(['bookings.view', 'bookings.manage', 'commerce.manage']))
    <div class="pt-2">
        <button type="button" 
                @click="toggle('bookings')" 
                class="w-full flex items-center justify-between px-3 py-2.5 rounded-xl font-medium transition text-left cursor-pointer {{ $isBookingsGroup ? 'bg-slate-900/90 text-white font-semibold' : 'text-slate-400 hover:bg-slate-900/70 hover:text-white' }}"
                @if(!$isMobile) :class="$store.admin.sidebarCollapsed ? 'justify-center px-0' : ''" :title="$store.admin.sidebarCollapsed ? 'Bookings & Sales' : ''" @endif>
            <div class="flex items-center gap-3 min-w-0">
                <i class="bi bi-calendar2-check-fill text-base text-amber-400 shrink-0"></i>
                <span @if(!$isMobile) x-show="!$store.admin.sidebarCollapsed" @endif class="whitespace-nowrap text-sm">Bookings & Sales</span>
            </div>
            <div @if(!$isMobile) x-show="!$store.admin.sidebarCollapsed" @endif class="flex items-center gap-1.5 shrink-0">
                @if(($sidebarCounts['draft_bookings'] ?? 0) > 0)
                    <span class="px-1.5 py-0.5 rounded text-[10px] font-bold bg-amber-500/20 text-amber-400 border border-amber-500/30" title="Incomplete checkout drafts">
                        {{ $sidebarCounts['draft_bookings'] }}
                    </span>
                @endif
                @if(($sidebarCounts['pending_bookings'] ?? 0) > 0)
                    <span class="px-1.5 py-0.5 rounded text-[10px] font-bold bg-rose-500/20 text-rose-400 border border-rose-500/30" title="Pending bookings">
                        {{ $sidebarCounts['pending_bookings'] }}
                    </span>
                @endif
                <i class="bi bi-chevron-right text-[11px] text-slate-500 transition-transform duration-200" :class="openGroups.bookings ? 'rotate-90 text-amber-400' : ''"></i>
            </div>
        </button>

        <!-- Bookings Sub-Tree with connecting tree guideline -->
        <div x-show="openGroups.bookings @if(!$isMobile) && !$store.admin.sidebarCollapsed @endif" 
             x-collapse 
             class="ps-3.5 ms-4 border-s-2 border-slate-800/80 space-y-1 mt-1">
            
            <!-- All Bookings -->
            <a href="{{ route('admin.bookings.index') }}" 
               class="relative flex items-center justify-between px-3 py-2 rounded-lg text-xs font-medium transition {{ request()->routeIs('admin.bookings.index') || request()->routeIs('admin.bookings.show') ? 'bg-primary/20 text-primary-light font-semibold ring-1 ring-primary/40' : 'text-slate-400 hover:text-white hover:bg-slate-900/60' }}">
                <div class="flex items-center gap-2">
                    <span class="w-1.5 h-1.5 rounded-full {{ request()->routeIs('admin.bookings.index') ? 'bg-primary' : 'bg-slate-600' }}"></span>
                    <span>All Reservations</span>
                </div>
                @if(($sidebarCounts['pending_bookings'] ?? 0) > 0)
                    <span class="px-1.5 py-0.2 rounded text-[10px] font-bold bg-rose-500/20 text-rose-400 border border-rose-500/30">
                        {{ $sidebarCounts['pending_bookings'] }}
                    </span>
                @endif
            </a>

            <!-- Manual New Booking -->
            <a href="{{ route('admin.bookings.create') }}" 
               class="relative flex items-center justify-between px-3 py-2 rounded-lg text-xs font-medium transition {{ request()->routeIs('admin.bookings.create') ? 'bg-primary/20 text-primary-light font-semibold ring-1 ring-primary/40' : 'text-slate-400 hover:text-white hover:bg-slate-900/60' }}">
                <div class="flex items-center gap-2">
                    <span class="w-1.5 h-1.5 rounded-full {{ request()->routeIs('admin.bookings.create') ? 'bg-primary' : 'bg-slate-600' }}"></span>
                    <span>Manual Booking</span>
                </div>
                <i class="bi bi-plus text-slate-400 text-sm"></i>
            </a>

            <!-- Incomplete Drafts Hub -->
            <a href="{{ route('admin.bookings.drafts') }}" 
               class="relative flex items-center justify-between px-3 py-2 rounded-lg text-xs font-medium transition {{ request()->routeIs('admin.bookings.drafts*') ? 'bg-amber-500/20 text-amber-300 font-semibold ring-1 ring-amber-500/40' : 'text-amber-400/90 hover:text-amber-300 hover:bg-amber-500/10' }}">
                <div class="flex items-center gap-2">
                    <span class="w-1.5 h-1.5 rounded-full bg-amber-400 animate-pulse"></span>
                    <span>Incomplete Drafts Hub</span>
                </div>
                @if(($sidebarCounts['draft_bookings'] ?? 0) > 0)
                    <span class="px-1.5 py-0.2 rounded text-[10px] font-extrabold bg-amber-500/30 text-amber-300 border border-amber-500/40">
                        {{ $sidebarCounts['draft_bookings'] }}
                    </span>
                @endif
            </a>

            <!-- Pricing Matrix -->
            <a href="{{ route('admin.pricing.index') }}" 
               class="relative flex items-center gap-2 px-3 py-2 rounded-lg text-xs font-medium transition {{ request()->routeIs('admin.pricing*') ? 'bg-primary/20 text-primary-light font-semibold ring-1 ring-primary/40' : 'text-slate-400 hover:text-white hover:bg-slate-900/60' }}">
                <span class="w-1.5 h-1.5 rounded-full {{ request()->routeIs('admin.pricing*') ? 'bg-primary' : 'bg-slate-600' }}"></span>
                <span>Pricing Matrix</span>
            </a>

            <!-- Finance, UAE 5% VAT & P&L Ledger -->
            <a href="{{ route('admin.finance.index') }}"
               class="relative flex items-center justify-between px-3 py-2 rounded-lg text-xs font-medium transition {{ request()->routeIs('admin.finance.*') ? 'bg-primary/20 text-primary-light font-semibold ring-1 ring-primary/40' : 'text-slate-400 hover:text-white hover:bg-slate-900/60' }}">
                <div class="flex items-center gap-2">
                    <span class="w-1.5 h-1.5 rounded-full {{ request()->routeIs('admin.finance.*') ? 'bg-emerald-400' : 'bg-slate-600' }}"></span>
                    <span>Finance, VAT &amp; P&amp;L</span>
                </div>
                <span class="px-1.5 py-0.2 rounded text-[10px] font-bold bg-emerald-500/20 text-emerald-300 border border-emerald-500/30">VAT</span>
            </a>
        </div>
    </div>
    @endif

    <!-- 3. DAILY OPERATIONS & FLEET (Collapsible Tree) -->
    @if($canAny(['bookings.view', 'bookings.manage']))
    <div class="pt-2">
        <button type="button" 
                @click="toggle('operations')" 
                class="w-full flex items-center justify-between px-3 py-2.5 rounded-xl font-medium transition text-left cursor-pointer {{ $isOperationsGroup ? 'bg-slate-900/90 text-white font-semibold' : 'text-slate-400 hover:bg-slate-900/70 hover:text-white' }}"
                @if(!$isMobile) :class="$store.admin.sidebarCollapsed ? 'justify-center px-0' : ''" :title="$store.admin.sidebarCollapsed ? 'Operations & Fleet' : ''" @endif>
            <div class="flex items-center gap-3 min-w-0">
                <i class="bi bi-truck-flatbed text-base text-sky-400 shrink-0"></i>
                <span @if(!$isMobile) x-show="!$store.admin.sidebarCollapsed" @endif class="whitespace-nowrap text-sm">Operations & Fleet</span>
            </div>
            <i @if(!$isMobile) x-show="!$store.admin.sidebarCollapsed" @endif class="bi bi-chevron-right text-[11px] text-slate-500 transition-transform duration-200" :class="openGroups.operations ? 'rotate-90 text-sky-400' : ''"></i>
        </button>

        <div x-show="openGroups.operations @if(!$isMobile) && !$store.admin.sidebarCollapsed @endif" 
             x-collapse 
             class="ps-3.5 ms-4 border-s-2 border-slate-800/80 space-y-1 mt-1">
            
            <a href="{{ route('admin.operations.index') }}" 
               class="relative flex items-center gap-2 px-3 py-2 rounded-lg text-xs font-medium transition {{ request()->routeIs('admin.operations.index') ? 'bg-primary/20 text-primary-light font-semibold ring-1 ring-primary/40' : 'text-slate-400 hover:text-white hover:bg-slate-900/60' }}">
                <span class="w-1.5 h-1.5 rounded-full {{ request()->routeIs('admin.operations.index') ? 'bg-primary' : 'bg-slate-600' }}"></span>
                <span>Operations Dispatch Hub</span>
            </a>

            <a href="{{ route('admin.drivers.index') }}" 
               class="relative flex items-center gap-2 px-3 py-2 rounded-lg text-xs font-medium transition {{ request()->routeIs('admin.drivers*') ? 'bg-primary/20 text-primary-light font-semibold ring-1 ring-primary/40' : 'text-slate-400 hover:text-white hover:bg-slate-900/60' }}">
                <span class="w-1.5 h-1.5 rounded-full {{ request()->routeIs('admin.drivers*') ? 'bg-primary' : 'bg-slate-600' }}"></span>
                <span>Safari Drivers Roster</span>
            </a>

            <a href="{{ route('admin.vehicles.index') }}" 
               class="relative flex items-center gap-2 px-3 py-2 rounded-lg text-xs font-medium transition {{ request()->routeIs('admin.vehicles*') ? 'bg-primary/20 text-primary-light font-semibold ring-1 ring-primary/40' : 'text-slate-400 hover:text-white hover:bg-slate-900/60' }}">
                <span class="w-1.5 h-1.5 rounded-full {{ request()->routeIs('admin.vehicles*') ? 'bg-primary' : 'bg-slate-600' }}"></span>
                <span>Vehicle Fleet</span>
            </a>

            <a href="{{ route('admin.operations.reports') }}" 
               class="relative flex items-center gap-2 px-3 py-2 rounded-lg text-xs font-medium transition {{ request()->routeIs('admin.operations.reports*') ? 'bg-primary/20 text-primary-light font-semibold ring-1 ring-primary/40' : 'text-slate-400 hover:text-white hover:bg-slate-900/60' }}">
                <span class="w-1.5 h-1.5 rounded-full {{ request()->routeIs('admin.operations.reports*') ? 'bg-primary' : 'bg-slate-600' }}"></span>
                <span>Driver Settlement Reports</span>
            </a>
        </div>
    </div>
    @endif

    <!-- 4. TOUR CATALOG & INVENTORY (Collapsible Tree) -->
    @if($canAny(['content.edit', 'content.publish', 'commerce.manage']))
    <div class="pt-2">
        <button type="button" 
                @click="toggle('catalog')" 
                class="w-full flex items-center justify-between px-3 py-2.5 rounded-xl font-medium transition text-left cursor-pointer {{ $isCatalogGroup ? 'bg-slate-900/90 text-white font-semibold' : 'text-slate-400 hover:bg-slate-900/70 hover:text-white' }}"
                @if(!$isMobile) :class="$store.admin.sidebarCollapsed ? 'justify-center px-0' : ''" :title="$store.admin.sidebarCollapsed ? 'Tour Inventory' : ''" @endif>
            <div class="flex items-center gap-3 min-w-0">
                <i class="bi bi-compass-fill text-base text-emerald-400 shrink-0"></i>
                <span @if(!$isMobile) x-show="!$store.admin.sidebarCollapsed" @endif class="whitespace-nowrap text-sm">Tour Inventory</span>
            </div>
            <i @if(!$isMobile) x-show="!$store.admin.sidebarCollapsed" @endif class="bi bi-chevron-right text-[11px] text-slate-500 transition-transform duration-200" :class="openGroups.catalog ? 'rotate-90 text-emerald-400' : ''"></i>
        </button>

        <div x-show="openGroups.catalog @if(!$isMobile) && !$store.admin.sidebarCollapsed @endif" 
             x-collapse 
             class="ps-3.5 ms-4 border-s-2 border-slate-800/80 space-y-1 mt-1">
            
            <a href="{{ route('admin.tours.index') }}" 
               class="relative flex items-center gap-2 px-3 py-2 rounded-lg text-xs font-medium transition {{ request()->routeIs('admin.tours.index') || request()->routeIs('admin.tours.edit') ? 'bg-primary/20 text-primary-light font-semibold ring-1 ring-primary/40' : 'text-slate-400 hover:text-white hover:bg-slate-900/60' }}">
                <span class="w-1.5 h-1.5 rounded-full {{ request()->routeIs('admin.tours.index') ? 'bg-primary' : 'bg-slate-600' }}"></span>
                <span>All Safari Tours</span>
            </a>

            <a href="{{ route('admin.tours.create') }}" 
               class="relative flex items-center justify-between px-3 py-2 rounded-lg text-xs font-medium transition {{ request()->routeIs('admin.tours.create') ? 'bg-primary/20 text-primary-light font-semibold ring-1 ring-primary/40' : 'text-slate-400 hover:text-white hover:bg-slate-900/60' }}">
                <div class="flex items-center gap-2">
                    <span class="w-1.5 h-1.5 rounded-full {{ request()->routeIs('admin.tours.create') ? 'bg-primary' : 'bg-slate-600' }}"></span>
                    <span>Add New Tour</span>
                </div>
                <i class="bi bi-plus text-slate-400 text-sm"></i>
            </a>

            <a href="{{ route('admin.addons.index') }}" 
               class="relative flex items-center gap-2 px-3 py-2 rounded-lg text-xs font-medium transition {{ request()->routeIs('admin.addons*') ? 'bg-primary/20 text-primary-light font-semibold ring-1 ring-primary/40' : 'text-slate-400 hover:text-white hover:bg-slate-900/60' }}">
                <span class="w-1.5 h-1.5 rounded-full {{ request()->routeIs('admin.addons*') ? 'bg-primary' : 'bg-slate-600' }}"></span>
                <span>Tour Add-ons</span>
            </a>

            <a href="{{ route('admin.tiers.index') }}" 
               class="relative flex items-center gap-2 px-3 py-2 rounded-lg text-xs font-medium transition {{ request()->routeIs('admin.tiers*') ? 'bg-primary/20 text-primary-light font-semibold ring-1 ring-primary/40' : 'text-slate-400 hover:text-white hover:bg-slate-900/60' }}">
                <span class="w-1.5 h-1.5 rounded-full {{ request()->routeIs('admin.tiers*') ? 'bg-primary' : 'bg-slate-600' }}"></span>
                <span>Pricing Tiers</span>
            </a>

            <a href="{{ route('admin.tour-badges.index') }}" 
               class="relative flex items-center gap-2 px-3 py-2 rounded-lg text-xs font-medium transition {{ request()->routeIs('admin.tour-badges.*') ? 'bg-primary/20 text-primary-light font-semibold ring-1 ring-primary/40' : 'text-slate-400 hover:text-white hover:bg-slate-900/60' }}">
                <span class="w-1.5 h-1.5 rounded-full {{ request()->routeIs('admin.tour-badges.*') ? 'bg-emerald-400' : 'bg-slate-600' }}"></span>
                <span>Glance Trust Badges</span>
            </a>

            <a href="{{ route('admin.inventory.index') }}"
               class="relative flex items-center justify-between px-3 py-2 rounded-lg text-xs font-medium transition {{ request()->routeIs('admin.inventory.*') ? 'bg-primary/20 text-primary-light font-semibold ring-1 ring-primary/40' : 'text-slate-400 hover:text-white hover:bg-slate-900/60' }}">
                <div class="flex items-center gap-2">
                    <span class="w-1.5 h-1.5 rounded-full {{ request()->routeIs('admin.inventory.*') ? 'bg-amber-400' : 'bg-slate-600' }}"></span>
                    <span>Availability &amp; Yield</span>
                </div>
                <span class="px-1.5 py-0.2 rounded text-[10px] font-bold bg-amber-500/20 text-amber-300 border border-amber-500/30">Live</span>
            </a>
        </div>
    </div>
    @endif

    <!-- 5. CUSTOMER COMMUNICATIONS & LEADS (Collapsible Tree) -->
    @if($canAny(['crm.view', 'crm.manage', 'content.edit']))
    <div class="pt-2">
        <button type="button" 
                @click="toggle('communications')" 
                class="w-full flex items-center justify-between px-3 py-2.5 rounded-xl font-medium transition text-left cursor-pointer {{ $isCommunicationsGroup ? 'bg-slate-900/90 text-white font-semibold' : 'text-slate-400 hover:bg-slate-900/70 hover:text-white' }}"
                @if(!$isMobile) :class="$store.admin.sidebarCollapsed ? 'justify-center px-0' : ''" :title="$store.admin.sidebarCollapsed ? 'Communications & Leads' : ''" @endif>
            <div class="flex items-center gap-3 min-w-0">
                <i class="bi bi-chat-left-dots-fill text-base text-teal-400 shrink-0"></i>
                <span @if(!$isMobile) x-show="!$store.admin.sidebarCollapsed" @endif class="whitespace-nowrap text-sm">Leads & Messages</span>
            </div>
            <div @if(!$isMobile) x-show="!$store.admin.sidebarCollapsed" @endif class="flex items-center gap-1.5 shrink-0">
                @php
                    $unreadCommCount = ($sidebarCounts['new_inquiries'] ?? 0) + ($sidebarCounts['unread_whatsapp'] ?? 0) + ($sidebarCounts['unread_whatsapp_cloud'] ?? 0);
                @endphp
                @if($unreadCommCount > 0)
                    <span class="px-1.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-500 text-white animate-pulse">
                        {{ $unreadCommCount }}
                    </span>
                @endif
                <i class="bi bi-chevron-right text-[11px] text-slate-500 transition-transform duration-200" :class="openGroups.communications ? 'rotate-90 text-teal-400' : ''"></i>
            </div>
        </button>

        <div x-show="openGroups.communications @if(!$isMobile) && !$store.admin.sidebarCollapsed @endif" 
             x-collapse 
             class="ps-3.5 ms-4 border-s-2 border-slate-800/80 space-y-1 mt-1">
            
            <!-- Customer 360° Unified CRM & SLA Pipeline -->
            @if($canAny(['crm.view', 'crm.manage', 'bookings.view', 'bookings.manage']))
            <a href="{{ route('admin.crm.customers.index') }}"
               class="relative flex items-center justify-between px-3 py-2 rounded-lg text-xs font-medium transition {{ request()->routeIs('admin.crm.*') ? 'bg-primary/20 text-primary-light font-semibold ring-1 ring-primary/40' : 'text-slate-400 hover:text-white hover:bg-slate-900/60' }}">
                <div class="flex items-center gap-2">
                    <span class="w-1.5 h-1.5 rounded-full {{ request()->routeIs('admin.crm.*') ? 'bg-teal-400' : 'bg-slate-600' }}"></span>
                    <span>Customer 360° &amp; SLAs</span>
                </div>
                <span class="px-1.5 py-0.2 rounded text-[10px] font-bold bg-teal-500/20 text-teal-300 border border-teal-500/30">CRM</span>
            </a>
            @endif

            <!-- Contact Inquiries -->
            <a href="{{ route('admin.inquiries.index') }}" 
               class="relative flex items-center justify-between px-3 py-2 rounded-lg text-xs font-medium transition {{ request()->routeIs('admin.inquiries*') ? 'bg-primary/20 text-primary-light font-semibold ring-1 ring-primary/40' : 'text-slate-400 hover:text-white hover:bg-slate-900/60' }}">
                <div class="flex items-center gap-2">
                    <span class="w-1.5 h-1.5 rounded-full {{ request()->routeIs('admin.inquiries*') ? 'bg-primary' : 'bg-slate-600' }}"></span>
                    <span>Contact Inquiries</span>
                </div>
                @if(($sidebarCounts['new_inquiries'] ?? 0) > 0)
                    <span class="px-1.5 py-0.2 rounded text-[10px] font-bold bg-amber-500/20 text-amber-400 border border-amber-500/30">
                        {{ $sidebarCounts['new_inquiries'] }}
                    </span>
                @endif
            </a>

            <!-- WhatsApp Leads -->
            <a href="{{ route('admin.whatsapp.leads') }}" 
               class="relative flex items-center justify-between px-3 py-2 rounded-lg text-xs font-medium transition {{ request()->routeIs('admin.whatsapp.leads') ? 'bg-emerald-500/20 text-emerald-300 font-semibold ring-1 ring-emerald-500/40' : 'text-slate-400 hover:text-white hover:bg-slate-900/60' }}">
                <div class="flex items-center gap-2">
                    <span class="w-1.5 h-1.5 rounded-full {{ request()->routeIs('admin.whatsapp.leads') ? 'bg-emerald-400' : 'bg-slate-600' }}"></span>
                    <span>WhatsApp Leads</span>
                </div>
                @if(($sidebarCounts['unread_whatsapp'] ?? 0) > 0)
                    <span class="px-1.5 py-0.2 rounded text-[10px] font-bold bg-emerald-500/30 text-emerald-300 border border-emerald-500/40 animate-pulse">
                        {{ $sidebarCounts['unread_whatsapp'] }}
                    </span>
                @endif
            </a>

            <!-- Meta WhatsApp Business Cloud API & Two-Way Inbox -->
            @if(\Illuminate\Support\Facades\Route::has('admin.whatsapp-cloud.index') && $canAny(['crm.view', 'crm.manage', 'bookings.view', 'bookings.manage', 'security.manage']))
            <a href="{{ route('admin.whatsapp-cloud.index') }}" 
               class="relative flex items-center justify-between px-3 py-2 rounded-lg text-xs font-medium transition {{ request()->routeIs('admin.whatsapp-cloud.*') ? 'bg-emerald-500/20 text-emerald-300 font-semibold ring-1 ring-emerald-500/40' : 'text-slate-400 hover:text-white hover:bg-slate-900/60' }}">
                <div class="flex items-center gap-2">
                    <span class="w-1.5 h-1.5 rounded-full {{ request()->routeIs('admin.whatsapp-cloud.*') ? 'bg-emerald-400' : 'bg-slate-600' }}"></span>
                    <span>WhatsApp Cloud API</span>
                </div>
                @if(($sidebarCounts['unread_whatsapp_cloud'] ?? 0) > 0)
                    <span class="px-1.5 py-0.2 rounded text-[10px] font-bold bg-emerald-500 text-white animate-pulse">
                        {{ $sidebarCounts['unread_whatsapp_cloud'] }}
                    </span>
                @else
                    <span class="px-1.5 py-0.2 rounded text-[10px] font-bold bg-emerald-500/20 text-emerald-300 border border-emerald-500/30">API</span>
                @endif
            </a>
            @endif

            <!-- Customer Reviews -->
            <a href="{{ route('admin.reviews.index') }}" 
               class="relative flex items-center justify-between px-3 py-2 rounded-lg text-xs font-medium transition {{ request()->routeIs('admin.reviews*') ? 'bg-primary/20 text-primary-light font-semibold ring-1 ring-primary/40' : 'text-slate-400 hover:text-white hover:bg-slate-900/60' }}">
                <div class="flex items-center gap-2">
                    <span class="w-1.5 h-1.5 rounded-full {{ request()->routeIs('admin.reviews*') ? 'bg-primary' : 'bg-slate-600' }}"></span>
                    <span>Customer Reviews</span>
                </div>
                @if(($sidebarCounts['pending_reviews'] ?? 0) > 0)
                    <span class="px-1.5 py-0.2 rounded text-[10px] font-bold bg-amber-500/20 text-amber-400 border border-amber-500/30">
                        {{ $sidebarCounts['pending_reviews'] }}
                    </span>
                @endif
            </a>

            <!-- Customer Video Reviews & Video SEO -->
            <a href="{{ route('admin.video-reviews.index') }}" 
               class="relative flex items-center justify-between px-3 py-2 rounded-lg text-xs font-medium transition {{ request()->routeIs('admin.video-reviews*') ? 'bg-primary/20 text-primary-light font-semibold ring-1 ring-primary/40' : 'text-slate-400 hover:text-white hover:bg-slate-900/60' }}">
                <div class="flex items-center gap-2">
                    <span class="w-1.5 h-1.5 rounded-full {{ request()->routeIs('admin.video-reviews*') ? 'bg-primary' : 'bg-slate-600' }}"></span>
                    <span>Video Reviews & SEO</span>
                </div>
                <span class="px-1.5 py-0.2 rounded text-[10px] font-bold bg-primary/20 text-primary-light border border-primary/30">
                    <i class="bi bi-camera-video-fill text-[9px] mr-0.5"></i> Video
                </span>
            </a>
        </div>
    </div>
    @endif

    <!-- 6. MARKETING & PROMOTIONS (Collapsible Tree) -->
    @if($canAny(['commerce.manage', 'crm.view', 'crm.manage', 'bookings.view', 'bookings.manage', 'seo.manage']))
    <div class="pt-2">
        <button type="button" 
                @click="toggle('marketing')" 
                class="w-full flex items-center justify-between px-3 py-2.5 rounded-xl font-medium transition text-left cursor-pointer {{ $isMarketingGroup ? 'bg-slate-900/90 text-white font-semibold' : 'text-slate-400 hover:bg-slate-900/70 hover:text-white' }}"
                @if(!$isMobile) :class="$store.admin.sidebarCollapsed ? 'justify-center px-0' : ''" :title="$store.admin.sidebarCollapsed ? 'Marketing & Promos' : ''" @endif>
            <div class="flex items-center gap-3 min-w-0">
                <i class="bi bi-megaphone-fill text-base text-amber-400 shrink-0"></i>
                <span @if(!$isMobile) x-show="!$store.admin.sidebarCollapsed" @endif class="whitespace-nowrap text-sm">Marketing & Promos</span>
            </div>
            <i @if(!$isMobile) x-show="!$store.admin.sidebarCollapsed" @endif class="bi bi-chevron-right text-[11px] text-slate-500 transition-transform duration-200" :class="openGroups.marketing ? 'rotate-90 text-amber-400' : ''"></i>
        </button>

        <div x-show="openGroups.marketing @if(!$isMobile) && !$store.admin.sidebarCollapsed @endif" 
             x-collapse 
             class="ps-3.5 ms-4 border-s-2 border-slate-800/80 space-y-1 mt-1">
            
            <a href="{{ route('admin.coupons.index') }}" 
               class="relative flex items-center gap-2 px-3 py-2 rounded-lg text-xs font-medium transition {{ request()->routeIs('admin.coupons.index') || request()->routeIs('admin.coupons.create') || request()->routeIs('admin.coupons.edit') ? 'bg-primary/20 text-primary-light font-semibold ring-1 ring-primary/40' : 'text-slate-400 hover:text-white hover:bg-slate-900/60' }}">
                <span class="w-1.5 h-1.5 rounded-full {{ request()->routeIs('admin.coupons.index') ? 'bg-primary' : 'bg-slate-600' }}"></span>
                <span>Coupons & Promos</span>
            </a>

            <a href="{{ route('admin.coupons.popup-settings') }}" 
               class="relative flex items-center gap-2 px-3 py-2 rounded-lg text-xs font-medium transition {{ request()->routeIs('admin.coupons.popup-settings*') ? 'bg-primary/20 text-primary-light font-semibold ring-1 ring-primary/40' : 'text-slate-400 hover:text-white hover:bg-slate-900/60' }}">
                <span class="w-1.5 h-1.5 rounded-full {{ request()->routeIs('admin.coupons.popup-settings*') ? 'bg-primary' : 'bg-slate-600' }}"></span>
                <span>Popups & Social Proof</span>
            </a>

            <a href="{{ route('admin.subscribers.index') }}" 
               class="relative flex items-center gap-2 px-3 py-2 rounded-lg text-xs font-medium transition {{ request()->routeIs('admin.subscribers*') ? 'bg-primary/20 text-primary-light font-semibold ring-1 ring-primary/40' : 'text-slate-400 hover:text-white hover:bg-slate-900/60' }}">
                <span class="w-1.5 h-1.5 rounded-full {{ request()->routeIs('admin.subscribers*') ? 'bg-primary' : 'bg-slate-600' }}"></span>
                <span>Subscribers List</span>
            </a>

            <a href="{{ route('admin.subscriber-groups.index') }}" 
               class="relative flex items-center gap-2 px-3 py-2 rounded-lg text-xs font-medium transition {{ request()->routeIs('admin.subscriber-groups*') ? 'bg-primary/20 text-primary-light font-semibold ring-1 ring-primary/40' : 'text-slate-400 hover:text-white hover:bg-slate-900/60' }}">
                <span class="w-1.5 h-1.5 rounded-full {{ request()->routeIs('admin.subscriber-groups*') ? 'bg-primary' : 'bg-slate-600' }}"></span>
                <span>Subscriber Groups</span>
            </a>

            <a href="{{ route('admin.email-templates.index') }}" 
               class="relative flex items-center gap-2 px-3 py-2 rounded-lg text-xs font-medium transition {{ request()->routeIs('admin.email-templates*') ? 'bg-primary/20 text-primary-light font-semibold ring-1 ring-primary/40' : 'text-slate-400 hover:text-white hover:bg-slate-900/60' }}">
                <span class="w-1.5 h-1.5 rounded-full {{ request()->routeIs('admin.email-templates*') ? 'bg-primary' : 'bg-slate-600' }}"></span>
                <span>Email Templates</span>
            </a>

            <a href="{{ route('admin.campaigns.index') }}" 
               class="relative flex items-center gap-2 px-3 py-2 rounded-lg text-xs font-medium transition {{ request()->routeIs('admin.campaigns*') ? 'bg-primary/20 text-primary-light font-semibold ring-1 ring-primary/40' : 'text-slate-400 hover:text-white hover:bg-slate-900/60' }}">
                <span class="w-1.5 h-1.5 rounded-full {{ request()->routeIs('admin.campaigns*') ? 'bg-primary' : 'bg-slate-600' }}"></span>
                <span>Campaigns & Blasts</span>
            </a>

            @if($canAny(['bookings.view', 'bookings.manage', 'crm.view', 'crm.manage']))
            <a href="{{ route('admin.customer-match.index') }}"
               class="relative flex items-center justify-between px-3 py-2 rounded-lg text-xs font-medium transition {{ request()->routeIs('admin.customer-match.*') ? 'bg-primary/20 text-primary-light font-semibold ring-1 ring-primary/40' : 'text-slate-400 hover:text-white hover:bg-slate-900/60' }}">
                <div class="flex items-center gap-2">
                    <span class="w-1.5 h-1.5 rounded-full {{ request()->routeIs('admin.customer-match.*') ? 'bg-blue-400' : 'bg-slate-600' }}"></span>
                    <span>Google Customer Match</span>
                </div>
                <span class="px-1.5 py-0.2 rounded text-[10px] font-bold bg-blue-500/20 text-blue-300 border border-blue-500/30">
                    Ads
                </span>
            </a>
            @endif

            @if($canAny(['commerce.manage', 'bookings.view', 'bookings.manage', 'crm.view', 'crm.manage']))
            <a href="{{ route('admin.partners.index') }}"
               class="relative flex items-center justify-between px-3 py-2 rounded-lg text-xs font-medium transition {{ request()->routeIs('admin.partners.*') ? 'bg-primary/20 text-primary-light font-semibold ring-1 ring-primary/40' : 'text-slate-400 hover:text-white hover:bg-slate-900/60' }}">
                <div class="flex items-center gap-2">
                    <span class="w-1.5 h-1.5 rounded-full {{ request()->routeIs('admin.partners.*') ? 'bg-amber-400' : 'bg-slate-600' }}"></span>
                    <span>B2B Partners &amp; Concierges</span>
                </div>
                <span class="px-1.5 py-0.2 rounded text-[10px] font-bold bg-amber-500/20 text-amber-300 border border-amber-500/30">B2B</span>
            </a>
            @endif

            <a href="{{ route('admin.backlinks.index') }}" 
               class="relative flex items-center justify-between px-3 py-2 rounded-lg text-xs font-medium transition {{ request()->routeIs('admin.backlinks.index') ? 'bg-primary/20 text-primary-light font-semibold ring-1 ring-primary/40' : 'text-slate-400 hover:text-white hover:bg-slate-900/60' }}">
                <div class="flex items-center gap-2">
                    <span class="w-1.5 h-1.5 rounded-full {{ request()->routeIs('admin.backlinks.index') ? 'bg-primary' : 'bg-slate-600' }}"></span>
                    <span>Backlinks & Off-Page</span>
                </div>
                <span class="px-1.5 py-0.2 rounded text-[10px] font-bold bg-emerald-500/20 text-emerald-300 border border-emerald-500/30">
                    SEO
                </span>
            </a>

            <a href="{{ route('admin.backlinks.syndication') }}" 
               class="relative flex items-center justify-between px-3 py-2 rounded-lg text-xs font-medium transition {{ request()->routeIs('admin.backlinks.syndication') ? 'bg-primary/20 text-primary-light font-semibold ring-1 ring-primary/40' : 'text-slate-400 hover:text-white hover:bg-slate-900/60' }}">
                <div class="flex items-center gap-2">
                    <span class="w-1.5 h-1.5 rounded-full {{ request()->routeIs('admin.backlinks.syndication') ? 'bg-primary' : 'bg-slate-600' }}"></span>
                    <span>API Syndication & Embeds</span>
                </div>
                <span class="px-1.5 py-0.2 rounded text-[10px] font-bold bg-amber-500/20 text-amber-300 border border-amber-500/30">
                    <i class="bi bi-broadcast text-[9px] mr-0.5"></i> Hub
                </span>
            </a>
        </div>
    </div>
    @endif

    <!-- 7. STANDALONE MEDIA MANAGEMENT -->
    @if($canAny(['media.manage', 'content.edit']))
    <a href="{{ route('admin.media.index') }}" 
       class="flex items-center gap-3 px-3 py-2.5 rounded-xl font-medium transition {{ request()->routeIs('admin.media.*') ? 'bg-primary text-white font-semibold shadow-sm' : 'text-slate-400 hover:bg-slate-900 hover:text-white' }}"
       @if(!$isMobile) :class="$store.admin.sidebarCollapsed ? 'justify-center px-0' : ''" :title="$store.admin.sidebarCollapsed ? 'Media Management' : ''" @endif>
        <i class="bi bi-images text-base shrink-0 {{ request()->routeIs('admin.media.*') ? 'text-white' : 'text-rose-400' }}"></i>
        <span @if(!$isMobile) x-show="!$store.admin.sidebarCollapsed" @endif class="whitespace-nowrap text-sm">Media Management</span>
    </a>
    @endif

    <!-- 8. CONTENT & KNOWLEDGE PORTAL (Collapsible Tree) -->
    @if($canAny(['content.edit', 'content.publish', 'seo.item_edit']))
    <div class="pt-1">
        <button type="button" 
                @click="toggle('content')" 
                class="w-full flex items-center justify-between px-3 py-2.5 rounded-xl font-medium transition text-left cursor-pointer {{ $isContentGroup ? 'bg-slate-900/90 text-white font-semibold' : 'text-slate-400 hover:bg-slate-900/70 hover:text-white' }}"
                @if(!$isMobile) :class="$store.admin.sidebarCollapsed ? 'justify-center px-0' : ''" :title="$store.admin.sidebarCollapsed ? 'Content & Knowledge' : ''" @endif>
            <div class="flex items-center gap-3 min-w-0">
                <i class="bi bi-journal-richtext text-base text-rose-400 shrink-0"></i>
                <span @if(!$isMobile) x-show="!$store.admin.sidebarCollapsed" @endif class="whitespace-nowrap text-sm">Content & Knowledge</span>
            </div>
            <i @if(!$isMobile) x-show="!$store.admin.sidebarCollapsed" @endif class="bi bi-chevron-right text-[11px] text-slate-500 transition-transform duration-200" :class="openGroups.content ? 'rotate-90 text-rose-400' : ''"></i>
        </button>

        <div x-show="openGroups.content @if(!$isMobile) && !$store.admin.sidebarCollapsed @endif" 
             x-collapse 
             class="ps-3.5 ms-4 border-s-2 border-slate-800/80 space-y-1 mt-1">
            
            <a href="{{ route('admin.blogs.index') }}" 
               class="relative flex items-center gap-2 px-3 py-2 rounded-lg text-xs font-medium transition {{ request()->routeIs('admin.blogs*') ? 'bg-primary/20 text-primary-light font-semibold ring-1 ring-primary/40' : 'text-slate-400 hover:text-white hover:bg-slate-900/60' }}">
                <span class="w-1.5 h-1.5 rounded-full {{ request()->routeIs('admin.blogs*') ? 'bg-primary' : 'bg-slate-600' }}"></span>
                <span>Blog Articles</span>
            </a>

            <a href="{{ route('admin.blog-automation.index') }}" 
               class="relative flex items-center justify-between gap-2 px-3 py-2 rounded-lg text-xs font-medium transition {{ request()->routeIs('admin.blog-automation*') ? 'bg-primary/20 text-primary-light font-semibold ring-1 ring-primary/40' : 'text-slate-400 hover:text-white hover:bg-slate-900/60' }}">
                <span class="flex items-center gap-2">
                    <span class="w-1.5 h-1.5 rounded-full {{ request()->routeIs('admin.blog-automation*') ? 'bg-primary' : 'bg-emerald-500' }}"></span>
                    <span>Auto Blog Studio</span>
                </span>
                <span class="px-1.5 py-0.5 rounded text-[9px] font-black uppercase bg-emerald-500/20 text-emerald-300 border border-emerald-500/30">AI</span>
            </a>

            <a href="{{ route('admin.blog-categories.index') }}" 
               class="relative flex items-center gap-2 px-3 py-2 rounded-lg text-xs font-medium transition {{ request()->routeIs('admin.blog-categories*') ? 'bg-primary/20 text-primary-light font-semibold ring-1 ring-primary/40' : 'text-slate-400 hover:text-white hover:bg-slate-900/60' }}">
                <span class="w-1.5 h-1.5 rounded-full {{ request()->routeIs('admin.blog-categories*') ? 'bg-primary' : 'bg-slate-600' }}"></span>
                <span>Blog Categories</span>
            </a>

            <a href="{{ route('admin.wiki.index') }}" 
               class="relative flex items-center gap-2 px-3 py-2 rounded-lg text-xs font-medium transition {{ request()->routeIs('admin.wiki.index') || request()->routeIs('admin.wiki.articles.*') ? 'bg-primary/20 text-primary-light font-semibold ring-1 ring-primary/40' : 'text-slate-400 hover:text-white hover:bg-slate-900/60' }}">
                <span class="w-1.5 h-1.5 rounded-full {{ request()->routeIs('admin.wiki.index') || request()->routeIs('admin.wiki.articles.*') ? 'bg-primary' : 'bg-slate-600' }}"></span>
                <span>Wiki Articles</span>
            </a>

            <a href="{{ route('admin.wiki.pillars') }}" 
               class="relative flex items-center gap-2 px-3 py-2 rounded-lg text-xs font-medium transition {{ request()->routeIs('admin.wiki.pillars*') ? 'bg-primary/20 text-primary-light font-semibold ring-1 ring-primary/40' : 'text-slate-400 hover:text-white hover:bg-slate-900/60' }}">
                <span class="w-1.5 h-1.5 rounded-full {{ request()->routeIs('admin.wiki.pillars*') ? 'bg-primary' : 'bg-slate-600' }}"></span>
                <span>Wiki Pillars</span>
            </a>

            <a href="{{ route('admin.wiki.glossary') }}" 
               class="relative flex items-center gap-2 px-3 py-2 rounded-lg text-xs font-medium transition {{ request()->routeIs('admin.wiki.glossary*') ? 'bg-primary/20 text-primary-light font-semibold ring-1 ring-primary/40' : 'text-slate-400 hover:text-white hover:bg-slate-900/60' }}">
                <span class="w-1.5 h-1.5 rounded-full {{ request()->routeIs('admin.wiki.glossary*') ? 'bg-primary' : 'bg-slate-600' }}"></span>
                <span>Wiki Glossary</span>
            </a>

            <a href="{{ route('admin.pages.index') }}" 
               class="relative flex items-center gap-2 px-3 py-2 rounded-lg text-xs font-medium transition {{ request()->routeIs('admin.pages*') ? 'bg-primary/20 text-primary-light font-semibold ring-1 ring-primary/40' : 'text-slate-400 hover:text-white hover:bg-slate-900/60' }}">
                <span class="w-1.5 h-1.5 rounded-full {{ request()->routeIs('admin.pages*') ? 'bg-primary' : 'bg-slate-600' }}"></span>
                <span>Pages & Content</span>
            </a>

            <a href="{{ route('admin.menus.index') }}" 
               class="relative flex items-center gap-2 px-3 py-2 rounded-lg text-xs font-medium transition {{ request()->routeIs('admin.menus*') ? 'bg-primary/20 text-primary-light font-semibold ring-1 ring-primary/40' : 'text-slate-400 hover:text-white hover:bg-slate-900/60' }}">
                <span class="w-1.5 h-1.5 rounded-full {{ request()->routeIs('admin.menus*') ? 'bg-primary' : 'bg-slate-600' }}"></span>
                <span>Navigation Menus</span>
            </a>

            <a href="{{ route('admin.faqs.index') }}" 
               class="relative flex items-center gap-2 px-3 py-2 rounded-lg text-xs font-medium transition {{ request()->routeIs('admin.faqs*') ? 'bg-primary/20 text-primary-light font-semibold ring-1 ring-primary/40' : 'text-slate-400 hover:text-white hover:bg-slate-900/60' }}">
                <span class="w-1.5 h-1.5 rounded-full {{ request()->routeIs('admin.faqs*') ? 'bg-primary' : 'bg-slate-600' }}"></span>
                <span>FAQs Knowledgebase</span>
            </a>

            <a href="{{ route('admin.legal.index') }}" 
               class="relative flex items-center gap-2 px-3 py-2 rounded-lg text-xs font-medium transition {{ request()->routeIs('admin.legal*') ? 'bg-primary/20 text-primary-light font-semibold ring-1 ring-primary/40' : 'text-slate-400 hover:text-white hover:bg-slate-900/60' }}">
                <span class="w-1.5 h-1.5 rounded-full {{ request()->routeIs('admin.legal*') ? 'bg-primary' : 'bg-slate-600' }}"></span>
                <span>Legal Policies</span>
            </a>
        </div>
    </div>
    @endif

    <!-- 9. PORTAL SETTINGS & INTEGRATIONS (Collapsible Tree) -->
    @if($canAny(['settings.manage', 'seo.manage', 'seo.templates', 'redirects.manage', 'robots.request_approval', 'robots.publish', 'keywords.manage']))
    <div class="pt-2">
        <button type="button" 
                @click="toggle('settings')" 
                class="w-full flex items-center justify-between px-3 py-2.5 rounded-xl font-medium transition text-left cursor-pointer {{ $isSettingsGroup ? 'bg-slate-900/90 text-white font-semibold' : 'text-slate-400 hover:bg-slate-900/70 hover:text-white' }}"
                @if(!$isMobile) :class="$store.admin.sidebarCollapsed ? 'justify-center px-0' : ''" :title="$store.admin.sidebarCollapsed ? 'Portal Settings' : ''" @endif>
            <div class="flex items-center gap-3 min-w-0">
                <i class="bi bi-gear-wide-connected text-base text-cyan-400 shrink-0"></i>
                <span @if(!$isMobile) x-show="!$store.admin.sidebarCollapsed" @endif class="whitespace-nowrap text-sm">Portal Settings</span>
            </div>
            <i @if(!$isMobile) x-show="!$store.admin.sidebarCollapsed" @endif class="bi bi-chevron-right text-[11px] text-slate-500 transition-transform duration-200" :class="openGroups.settings ? 'rotate-90 text-cyan-400' : ''"></i>
        </button>

        <div x-show="openGroups.settings @if(!$isMobile) && !$store.admin.sidebarCollapsed @endif" 
             x-collapse 
             class="ps-3.5 ms-4 border-s-2 border-slate-800/80 space-y-1 mt-1">
            
            <a href="{{ route('admin.settings.general') }}" 
               class="relative flex items-center gap-2 px-3 py-2 rounded-lg text-xs font-medium transition {{ request()->routeIs('admin.settings.general*') ? 'bg-primary/20 text-primary-light font-semibold ring-1 ring-primary/40' : 'text-slate-400 hover:text-white hover:bg-slate-900/60' }}">
                <span class="w-1.5 h-1.5 rounded-full {{ request()->routeIs('admin.settings.general*') ? 'bg-primary' : 'bg-slate-600' }}"></span>
                <span>General Identity</span>
            </a>

            <a href="{{ route('admin.settings.seo') }}" 
               class="relative flex items-center gap-2 px-3 py-2 rounded-lg text-xs font-medium transition {{ request()->routeIs('admin.settings.seo*') ? 'bg-primary/20 text-primary-light font-semibold ring-1 ring-primary/40' : 'text-slate-400 hover:text-white hover:bg-slate-900/60' }}">
                <span class="w-1.5 h-1.5 rounded-full {{ request()->routeIs('admin.settings.seo*') ? 'bg-primary' : 'bg-slate-600' }}"></span>
                <span>SEO & Metadata</span>
            </a>

            <a href="{{ route('admin.settings.redirects.index') }}" 
               class="relative flex items-center gap-2 px-3 py-2 rounded-lg text-xs font-medium transition {{ request()->routeIs('admin.settings.redirects*') ? 'bg-primary/20 text-primary-light font-semibold ring-1 ring-primary/40' : 'text-slate-400 hover:text-white hover:bg-slate-900/60' }}">
                <span class="w-1.5 h-1.5 rounded-full {{ request()->routeIs('admin.settings.redirects*') ? 'bg-primary' : 'bg-slate-600' }}"></span>
                <span>Dynamic Redirects</span>
            </a>

            <a href="{{ route('admin.settings.seo-templates.index') }}" 
               class="relative flex items-center gap-2 px-3 py-2 rounded-lg text-xs font-medium transition {{ request()->routeIs('admin.settings.seo-templates*') ? 'bg-primary/20 text-primary-light font-semibold ring-1 ring-primary/40' : 'text-slate-400 hover:text-white hover:bg-slate-900/60' }}">
                <span class="w-1.5 h-1.5 rounded-full {{ request()->routeIs('admin.settings.seo-templates*') ? 'bg-primary' : 'bg-slate-600' }}"></span>
                <span>SEO Inheritance Templates</span>
            </a>

            <a href="{{ route('admin.settings.robots.index') }}" 
               class="relative flex items-center gap-2 px-3 py-2 rounded-lg text-xs font-medium transition {{ request()->routeIs('admin.settings.robots*') ? 'bg-primary/20 text-primary-light font-semibold ring-1 ring-primary/40' : 'text-slate-400 hover:text-white hover:bg-slate-900/60' }}">
                <span class="w-1.5 h-1.5 rounded-full {{ request()->routeIs('admin.settings.robots*') ? 'bg-primary' : 'bg-slate-600' }}"></span>
                <span>robots.txt &amp; AI Bots</span>
            </a>

            <a href="{{ route('admin.settings.keywords.index') }}" 
               class="relative flex items-center gap-2 px-3 py-2 rounded-lg text-xs font-medium transition {{ request()->routeIs('admin.settings.keywords*') ? 'bg-primary/20 text-primary-light font-semibold ring-1 ring-primary/40' : 'text-slate-400 hover:text-white hover:bg-slate-900/60' }}">
                <span class="w-1.5 h-1.5 rounded-full {{ request()->routeIs('admin.settings.keywords*') ? 'bg-primary' : 'bg-slate-600' }}"></span>
                <span>Keyword Matrix &amp; Links</span>
            </a>

            <a href="{{ route('admin.settings.mail') }}" 
               class="relative flex items-center gap-2 px-3 py-2 rounded-lg text-xs font-medium transition {{ request()->routeIs('admin.settings.mail*') ? 'bg-primary/20 text-primary-light font-semibold ring-1 ring-primary/40' : 'text-slate-400 hover:text-white hover:bg-slate-900/60' }}">
                <span class="w-1.5 h-1.5 rounded-full {{ request()->routeIs('admin.settings.mail*') ? 'bg-primary' : 'bg-slate-600' }}"></span>
                <span>SMTP Mailer</span>
            </a>

            <a href="{{ route('admin.settings.google') }}" 
               class="relative flex items-center gap-2 px-3 py-2 rounded-lg text-xs font-medium transition {{ request()->routeIs('admin.settings.google*') ? 'bg-primary/20 text-primary-light font-semibold ring-1 ring-primary/40' : 'text-slate-400 hover:text-white hover:bg-slate-900/60' }}">
                <span class="w-1.5 h-1.5 rounded-full {{ request()->routeIs('admin.settings.google*') ? 'bg-primary' : 'bg-slate-600' }}"></span>
                <span>Google Integrations</span>
            </a>

            <a href="{{ route('admin.settings.gttd') }}" 
               class="relative flex items-center gap-2 px-3 py-2 rounded-lg text-xs font-medium transition {{ request()->routeIs('admin.settings.gttd*') ? 'bg-primary/20 text-primary-light font-semibold ring-1 ring-primary/40' : 'text-slate-400 hover:text-white hover:bg-slate-900/60' }}">
                <span class="w-1.5 h-1.5 rounded-full {{ request()->routeIs('admin.settings.gttd*') ? 'bg-primary' : 'bg-slate-600' }}"></span>
                <span>Google Things To Do</span>
            </a>

            <a href="{{ route('admin.settings.meta') }}" 
               class="relative flex items-center gap-2 px-3 py-2 rounded-lg text-xs font-medium transition {{ request()->routeIs('admin.settings.meta*') ? 'bg-primary/20 text-primary-light font-semibold ring-1 ring-primary/40' : 'text-slate-400 hover:text-white hover:bg-slate-900/60' }}">
                <span class="w-1.5 h-1.5 rounded-full {{ request()->routeIs('admin.settings.meta*') ? 'bg-primary' : 'bg-slate-600' }}"></span>
                <span>Meta / Facebook</span>
            </a>

            <a href="{{ route('admin.whatsapp.settings') }}" 
               class="relative flex items-center gap-2 px-3 py-2 rounded-lg text-xs font-medium transition {{ request()->routeIs('admin.whatsapp.settings*') ? 'bg-primary/20 text-primary-light font-semibold ring-1 ring-primary/40' : 'text-slate-400 hover:text-white hover:bg-slate-900/60' }}">
                <span class="w-1.5 h-1.5 rounded-full {{ request()->routeIs('admin.whatsapp.settings*') ? 'bg-primary' : 'bg-slate-600' }}"></span>
                <span>WhatsApp Setup</span>
            </a>

            <a href="{{ route('admin.settings.currency') }}" 
               class="relative flex items-center gap-2 px-3 py-2 rounded-lg text-xs font-medium transition {{ request()->routeIs('admin.settings.currency*') ? 'bg-primary/20 text-primary-light font-semibold ring-1 ring-primary/40' : 'text-slate-400 hover:text-white hover:bg-slate-900/60' }}">
                <span class="w-1.5 h-1.5 rounded-full {{ request()->routeIs('admin.settings.currency*') ? 'bg-primary' : 'bg-slate-600' }}"></span>
                <span>Currency & Rates</span>
            </a>

            <a href="{{ route('admin.settings.languages') }}" 
               class="relative flex items-center gap-2 px-3 py-2 rounded-lg text-xs font-medium transition {{ request()->routeIs('admin.settings.languages*') ? 'bg-primary/20 text-primary-light font-semibold ring-1 ring-primary/40' : 'text-slate-400 hover:text-white hover:bg-slate-900/60' }}">
                <span class="w-1.5 h-1.5 rounded-full {{ request()->routeIs('admin.settings.languages*') ? 'bg-primary' : 'bg-slate-600' }}"></span>
                <span>Languages & Locales</span>
            </a>

            <a href="{{ route('admin.settings.translations') }}" 
               class="relative flex items-center gap-2 px-3 py-2 rounded-lg text-xs font-medium transition {{ request()->routeIs('admin.settings.translations*') ? 'bg-primary/20 text-primary-light font-semibold ring-1 ring-primary/40' : 'text-slate-400 hover:text-white hover:bg-slate-900/60' }}">
                <span class="w-1.5 h-1.5 rounded-full {{ request()->routeIs('admin.settings.translations*') ? 'bg-primary' : 'bg-slate-600' }}"></span>
                <span>Translation APIs</span>
            </a>

            <a href="{{ route('admin.settings.notifications') }}" 
               class="relative flex items-center gap-2 px-3 py-2 rounded-lg text-xs font-medium transition {{ request()->routeIs('admin.settings.notifications*') ? 'bg-primary/20 text-primary-light font-semibold ring-1 ring-primary/40' : 'text-slate-400 hover:text-white hover:bg-slate-900/60' }}">
                <span class="w-1.5 h-1.5 rounded-full {{ request()->routeIs('admin.settings.notifications*') ? 'bg-primary' : 'bg-slate-600' }}"></span>
                <span>Notifications & Alerts</span>
            </a>
        </div>
    </div>
    @endif

    <!-- 9. EXTERNAL QUICK LINKS -->
    <div class="pt-3">
        <div @if(!$isMobile) x-show="!$store.admin.sidebarCollapsed" @endif class="pb-1 px-3 text-[10px] font-bold uppercase tracking-wider text-slate-500 whitespace-nowrap">External</div>
        <a href="{{ url('/rate-card') }}" target="_blank" 
           class="flex items-center gap-3 px-3 py-2 rounded-xl text-xs font-medium text-slate-400 hover:bg-slate-900 hover:text-white transition"
           @if(!$isMobile) :class="$store.admin.sidebarCollapsed ? 'justify-center px-0' : ''" :title="$store.admin.sidebarCollapsed ? 'Live Rate Card' : ''" @endif>
            <i class="bi bi-file-earmark-pdf-fill text-amber-400 text-sm shrink-0"></i>
            <span @if(!$isMobile) x-show="!$store.admin.sidebarCollapsed" @endif class="whitespace-nowrap">Live Rate Card</span>
        </a>
        <a href="{{ url('/') }}" target="_blank" 
           class="flex items-center gap-3 px-3 py-2 rounded-xl text-xs font-medium text-slate-400 hover:bg-slate-900 hover:text-white transition"
           @if(!$isMobile) :class="$store.admin.sidebarCollapsed ? 'justify-center px-0' : ''" :title="$store.admin.sidebarCollapsed ? 'Visit Live Website' : ''" @endif>
            <i class="bi bi-box-arrow-up-right text-cyan-400 text-sm shrink-0"></i>
            <span @if(!$isMobile) x-show="!$store.admin.sidebarCollapsed" @endif class="whitespace-nowrap">View Website</span>
        </a>
    </div>
</div>
