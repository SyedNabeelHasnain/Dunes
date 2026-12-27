<!DOCTYPE html>
<html lang="{{ app()->getLocale() ?: 'en' }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="{{ $pageRobots ?? 'noindex, nofollow' }}">
    <title>Manage My Booking - Dunes Discovery Tourism</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}">
    <link rel="stylesheet" href="{{ asset('assets/vendor/bootstrap-icons/1.11.3/font/bootstrap-icons.min.css') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css'])
    <style>
        body {
            font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background-color: #f8fafc;
            color: #1e293b;
            min-height: 100vh;
        }
    </style>
</head>
<body class="p-4 sm:p-6 lg:p-8 pb-12">

    @php
        $waPhone = preg_replace('/[^0-9]/', '', (string) ($settings['site_whatsapp'] ?? '971502456056'));
        $sitePhone = $settings['site_phone'] ?? '+971 50 245 6056';
        $siteEmail = $settings['site_email'] ?? 'info@dunesdiscoverytourism.com';
        $verifyAction = \Illuminate\Support\Facades\Route::has('booking.manage.verify')
            ? route('booking.manage.verify')
            : url('/manage-booking/lookup');
    @endphp

    <!-- Top Navigation Bar -->
    <div class="max-w-2xl mx-auto flex justify-between items-center flex-wrap gap-3 mb-6">
        <a href="{{ url('/') }}" class="bg-white hover:bg-slate-50 border border-slate-200 text-slate-800 text-xs sm:text-sm font-bold rounded-full px-4 py-2.5 shadow-xs inline-flex items-center gap-1.5 transition-colors min-h-[40px]">
            <i class="bi bi-arrow-left text-primary" aria-hidden="true"></i> Return to Site
        </a>
        <a href="https://wa.me/{{ $waPhone }}?text={{ urlencode('Hello Dunes Discovery! I need help locating my safari booking.') }}" target="_blank" rel="noopener noreferrer" class="bg-emerald-600 hover:bg-emerald-700 text-white text-xs sm:text-sm font-bold rounded-full px-4 py-2.5 shadow-xs inline-flex items-center gap-1.5 transition-colors min-h-[40px]">
            <i class="bi bi-whatsapp" aria-hidden="true"></i> 24/7 Concierge
        </a>
    </div>

    <!-- Main Lookup Card -->
    <div class="max-w-2xl mx-auto bg-white rounded-3xl shadow-xl border border-slate-200 overflow-hidden">
        <!-- Brand Header -->
        <div class="bg-slate-900 text-white p-6 sm:p-8 relative">
            <div class="flex items-start justify-between gap-4">
                <div>
                    <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-amber-400/15 text-amber-400 border border-amber-400/30 text-[10px] font-extrabold uppercase tracking-wider mb-3">
                        <i class="bi bi-shield-lock-fill" aria-hidden="true"></i> Guest Self-Service Portal
                    </span>
                    <h1 class="text-2xl sm:text-3xl font-black text-white tracking-tight mb-1.5">Manage My Booking</h1>
                    <p class="text-slate-300 text-xs sm:text-sm mb-0 max-w-lg leading-relaxed">
                        Track live 4x4 driver dispatch, download your boarding voucher &amp; UAE VAT tax invoice, sign your digital safety waiver, add upgrades, or reschedule online.
                    </p>
                </div>
                <div class="hidden sm:flex w-14 h-14 rounded-2xl bg-white/10 border border-white/15 items-center justify-center text-amber-400 shrink-0">
                    <i class="bi bi-compass text-2xl" aria-hidden="true"></i>
                </div>
            </div>
            <div class="absolute bottom-0 inset-x-0 h-1 bg-gradient-to-r from-primary via-amber-400 to-primary"></div>
        </div>

        <div class="p-6 sm:p-8 space-y-6">
            @if ($errors->any())
                <div class="p-4 rounded-2xl bg-rose-50 border border-rose-200 text-rose-800 text-xs sm:text-sm flex items-start gap-2.5" role="alert">
                    <i class="bi bi-exclamation-triangle-fill text-rose-600 text-base mt-0.5 shrink-0" aria-hidden="true"></i>
                    <div>
                        <strong class="block font-bold mb-0.5">Unable to verify reservation</strong>
                        <p class="mb-0">{{ $errors->first('lookup') ?: $errors->first() }}</p>
                    </div>
                </div>
            @endif

            <form method="POST" action="{{ $verifyAction }}" class="space-y-5">
                @csrf
                <div>
                    <label for="reference" class="block text-xs font-extrabold uppercase tracking-wider text-slate-600 mb-2">
                        Booking Reference Number <span class="text-rose-500">*</span>
                    </label>
                    <div class="relative">
                        <span class="absolute inset-y-0 start-0 ps-4 flex items-center text-slate-400 pointer-events-none">
                            <i class="bi bi-hash text-base" aria-hidden="true"></i>
                        </span>
                        <input
                            type="text"
                            id="reference"
                            name="reference"
                            value="{{ old('reference', $prefillReference ?? '') }}"
                            required
                            autocomplete="off"
                            placeholder="e.g. DT-2026-1042"
                            class="w-full ps-10 pe-4 py-3.5 rounded-2xl border border-slate-300 bg-slate-50/50 text-sm font-bold font-mono uppercase tracking-wider text-slate-900 placeholder:text-slate-400 placeholder:font-sans placeholder:normal-case placeholder:tracking-normal focus:bg-white focus:border-primary focus:ring-2 focus:ring-primary/20 outline-none transition"
                        >
                    </div>
                    <p class="text-[11px] text-slate-500 mt-1.5 mb-0">Found in your confirmation email, WhatsApp ticket, or PDF voucher.</p>
                </div>

                <div>
                    <label for="verifier" class="block text-xs font-extrabold uppercase tracking-wider text-slate-600 mb-2">
                        Email Address or Last 6+ Digits of Phone <span class="text-rose-500">*</span>
                    </label>
                    <div class="relative">
                        <span class="absolute inset-y-0 start-0 ps-4 flex items-center text-slate-400 pointer-events-none">
                            <i class="bi bi-person-check text-base" aria-hidden="true"></i>
                        </span>
                        <input
                            type="text"
                            id="verifier"
                            name="verifier"
                            value="{{ old('verifier') }}"
                            required
                            placeholder="name@example.com or 2456056"
                            class="w-full ps-10 pe-4 py-3.5 rounded-2xl border border-slate-300 bg-slate-50/50 text-sm font-semibold text-slate-900 placeholder:text-slate-400 focus:bg-white focus:border-primary focus:ring-2 focus:ring-primary/20 outline-none transition"
                        >
                    </div>
                    <p class="text-[11px] text-slate-500 mt-1.5 mb-0">Enter the email address used at checkout or at least the last 6 digits of your mobile number.</p>
                </div>

                <button type="submit" class="w-full py-3.5 px-6 rounded-full bg-primary hover:bg-primary-dark text-white font-extrabold text-sm shadow-md hover:shadow-lg transition-all flex items-center justify-center gap-2 cursor-pointer">
                    <span>Access My Booking Portal</span>
                    <i class="bi bi-arrow-right" aria-hidden="true"></i>
                </button>
            </form>

            <!-- Feature Highlights -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-4 border-t border-slate-100">
                <div class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200/80 flex items-start gap-3">
                    <span class="w-9 h-9 rounded-xl bg-orange-100 text-primary flex items-center justify-center shrink-0">
                        <i class="bi bi-geo-alt-fill" aria-hidden="true"></i>
                    </span>
                    <div>
                        <strong class="block text-xs font-bold text-slate-900">Live 4x4 Pickup Tracker</strong>
                        <span class="text-[11px] text-slate-500">See your assigned Captain, Land Cruiser plate &amp; live arrival progress.</span>
                    </div>
                </div>
                <div class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200/80 flex items-start gap-3">
                    <span class="w-9 h-9 rounded-xl bg-emerald-100 text-emerald-700 flex items-center justify-center shrink-0">
                        <i class="bi bi-file-earmark-check-fill" aria-hidden="true"></i>
                    </span>
                    <div>
                        <strong class="block text-xs font-bold text-slate-900">Vouchers, VAT Invoice &amp; Waiver</strong>
                        <span class="text-[11px] text-slate-500">Instant PDF downloads and 30-second mobile off-road safety waiver.</span>
                    </div>
                </div>
                <div class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200/80 flex items-start gap-3">
                    <span class="w-9 h-9 rounded-xl bg-amber-100 text-amber-700 flex items-center justify-center shrink-0">
                        <i class="bi bi-stars" aria-hidden="true"></i>
                    </span>
                    <div>
                        <strong class="block text-xs font-bold text-slate-900">Last-Minute Upgrades</strong>
                        <span class="text-[11px] text-slate-500">Update hotel room number or add VIP seating, quad bikes &amp; more.</span>
                    </div>
                </div>
                <div class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200/80 flex items-start gap-3">
                    <span class="w-9 h-9 rounded-xl bg-sky-100 text-sky-700 flex items-center justify-center shrink-0">
                        <i class="bi bi-calendar2-event" aria-hidden="true"></i>
                    </span>
                    <div>
                        <strong class="block text-xs font-bold text-slate-900">Flexible 24-Hour Changes</strong>
                        <span class="text-[11px] text-slate-500">Free online rescheduling or cancellation up to 24h before departure.</span>
                    </div>
                </div>
            </div>

            <!-- Footer -->
            <div class="pt-4 border-t border-slate-100 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-2 text-[11px] text-slate-500">
                <div><strong class="text-slate-800">DUNES DISCOVERY TOURISM LLC</strong> &bull; Dubai, UAE</div>
                <div>Hotline: <a href="tel:{{ preg_replace('/[^0-9+]/', '', (string) $sitePhone) }}" class="font-bold text-slate-800 hover:text-primary">{{ $sitePhone }}</a> &bull; {{ $siteEmail }}</div>
            </div>
        </div>
    </div>

</body>
</html>
