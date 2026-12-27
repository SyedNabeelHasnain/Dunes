<!DOCTYPE html>
<html lang="{{ app()->getLocale() ?: 'en' }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="{{ $pageRobots ?? 'noindex, nofollow' }}">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Driver Run Sheet - {{ $driver->name }}</title>
    <link rel="icon" type="image/png" href="{{ asset('images/favicon.png') }}">
    <link rel="stylesheet" href="{{ asset('assets/vendor/bootstrap-icons/1.11.3/font/bootstrap-icons.min.css') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-slate-900 text-slate-100 min-h-screen font-sans antialiased pb-24">

    @php
        $checkInUrl = \Illuminate\Support\Facades\Route::has('driver.check-in')
            ? route('driver.check-in', ['token' => $token])
            : url('/driver/run-sheet/' . $token . '/check-in');
    @endphp

    <!-- Sticky Header -->
    <header class="sticky top-0 z-40 bg-slate-950/95 backdrop-blur-md border-b border-slate-800 px-4 py-3 shadow-lg">
        <div class="max-w-md mx-auto space-y-2">
            <div class="flex items-center justify-between gap-2">
                <div class="flex items-center gap-2.5 min-w-0">
                    <div class="w-9 h-9 rounded-full bg-orange-500/20 border border-orange-500/40 flex items-center justify-center text-primary font-bold shrink-0">
                        <i class="bi bi-person-badge-fill text-base" aria-hidden="true"></i>
                    </div>
                    <div class="min-w-0">
                        <h1 class="text-sm font-extrabold text-white leading-tight truncate">{{ $driver->name }}</h1>
                        <div class="text-[11px] text-slate-400 flex items-center gap-1.5 font-mono truncate">
                            <i class="bi bi-truck text-primary" aria-hidden="true"></i>
                            <span>{{ $driver->defaultVehicle?->short_plate ?: 'Assigned 4x4' }}</span>
                        </div>
                    </div>
                </div>

                <div class="flex items-center gap-1.5 shrink-0">
                    <!-- QR / Boarding Code Scanner Button -->
                    <button type="button" id="openQrScannerBtn" class="px-2.5 py-1.5 rounded-xl bg-primary hover:bg-primary-dark text-white text-xs font-extrabold flex items-center gap-1.5 shadow-xs transition cursor-pointer" title="Scan Guest QR Boarding Pass">
                        <i class="bi bi-qr-code-scan text-sm" aria-hidden="true"></i>
                        <span>Scan QR</span>
                    </button>

                    <!-- Date Switcher -->
                    <form method="GET" action="{{ route('driver.run-sheet', $token) }}">
                        <input type="date" name="date" value="{{ $selectedDate }}" class="px-2 py-1 rounded-xl bg-slate-800 border border-slate-700 text-[11px] font-bold text-white outline-none focus:border-primary" onchange="this.form.submit()">
                    </form>
                </div>
            </div>

            <!-- Live Network & Offline Sync Queue Indicator -->
            <div class="flex items-center justify-between text-[11px] bg-slate-900/90 border border-slate-800 rounded-xl px-3 py-1.5">
                <div id="networkStatusPill" class="inline-flex items-center gap-1.5 font-bold text-emerald-400">
                    <span id="networkStatusDot" class="w-2 h-2 rounded-full bg-emerald-400"></span>
                    <span id="networkStatusText">Online</span>
                </div>
                <button type="button" id="replayQueueBtn" class="hidden text-[10px] font-extrabold px-2 py-0.5 rounded-lg bg-amber-500/20 text-amber-300 border border-amber-500/30 hover:bg-amber-500/30 cursor-pointer">
                    <i class="bi bi-arrow-repeat" aria-hidden="true"></i> Sync Now
                </button>
            </div>
        </div>
    </header>

    <!-- Main Mobile Container -->
    <main class="max-w-md mx-auto px-4 pt-4 space-y-4">
        <!-- Date & Summary Pill -->
        <div class="p-3.5 rounded-2xl bg-slate-800/80 border border-slate-700/80 flex items-center justify-between shadow-sm">
            <div>
                <span class="text-[10px] uppercase font-bold text-slate-400 tracking-wider block">Manifest Date</span>
                <strong class="text-xs font-black text-white">{{ $targetDate->format('l, M j, Y') }}</strong>
            </div>
            <div class="text-right">
                <span class="text-[10px] uppercase font-bold text-slate-400 tracking-wider block">Today's Load</span>
                <strong class="text-xs font-black text-primary">{{ count($bookings) }} Stops &bull; {{ $totalGuests }} Guests</strong>
            </div>
        </div>

        @if($totalCashToCollect > 0)
        <!-- Cash Collection Alert Bar -->
        <div class="p-3 rounded-2xl bg-amber-500/10 border border-amber-500/20 flex items-center justify-between text-xs">
            <div class="flex items-center gap-2 text-amber-400 font-bold">
                <i class="bi bi-cash-stack text-base" aria-hidden="true"></i>
                <span>Cash to Collect Today:</span>
            </div>
            <strong class="text-amber-400 font-mono font-black text-sm">AED {{ number_format($totalCashToCollect, 2) }}</strong>
        </div>
        @endif

        <!-- Dynamic Live Toast Banner (JS Offline/QR Check-In feedback) -->
        <div id="driverToast" class="hidden p-3 rounded-xl text-xs font-bold flex items-start gap-2"></div>

        @if (session('success'))
        <div class="p-3 rounded-xl bg-emerald-500/10 border border-emerald-500/30 text-emerald-400 text-xs font-bold flex items-center gap-2">
            <i class="bi bi-check-circle-fill shrink-0" aria-hidden="true"></i>
            <span>{{ session('success') }}</span>
        </div>
        @endif

        @if (session('warning'))
        <div class="p-3 rounded-xl bg-amber-500/10 border border-amber-500/30 text-amber-300 text-xs font-bold flex items-start gap-2">
            <i class="bi bi-exclamation-triangle-fill shrink-0 mt-0.5" aria-hidden="true"></i>
            <span>{{ session('warning') }}</span>
        </div>
        @endif

        @if (session('error'))
        <div class="p-3 rounded-xl bg-rose-500/10 border border-rose-500/30 text-rose-300 text-xs font-bold flex items-start gap-2">
            <i class="bi bi-exclamation-octagon-fill shrink-0 mt-0.5" aria-hidden="true"></i>
            <span>{{ session('error') }}</span>
        </div>
        @endif

        <!-- Pickups List -->
        <div class="space-y-3">
            @forelse($bookings as $idx => $b)
            @php
                $cleanGuestPhone = preg_replace('/[^0-9]/', '', (string) $b->phone);
                $mapsUrl = "https://www.google.com/maps/search/?api=1&query=" . urlencode((string) $b->pickup_location);
                $isPaid = ($b->payment_status === 'paid');
                $status = $b->pickup_status ?: 'scheduled';
                $guestCount = max(1, (int) $b->adults + (int) $b->children);
                $waiversSigned = $b->waivers ? $b->waivers->count() : 0;
                $requiresWaiver = (bool) ($b->tour?->requires_waiver ?? false);
                $waiverToken = $b->generateSelfServiceToken('waiver');
                $waiverShareUrl = \Illuminate\Support\Facades\Route::has('booking.waiver.show')
                    ? route('booking.waiver.show', ['reference' => $b->reference, 'token' => $waiverToken])
                    : url('/booking/' . rawurlencode($b->reference) . '/waiver/' . $waiverToken);
                $waWaiverMsg = "Hi {$b->name}! This is your Dunes Discovery Safari Captain {$driver->name}. Please complete your 30-second digital safety waiver before pickup: {$waiverShareUrl}";
            @endphp
            <div class="p-4 rounded-2xl bg-slate-800 border {{ $status === 'completed' ? 'border-emerald-500/40 opacity-75' : ($status === 'picked_up' ? 'border-sky-500/50' : 'border-slate-700') }} shadow-md space-y-3 transition" data-booking-card="{{ $b->id }}">
                <!-- Top Row: Sequence #, Time, Status -->
                <div class="flex items-center justify-between gap-2">
                    <div class="flex items-center gap-2">
                        <span class="w-6 h-6 rounded-full bg-primary/20 text-primary font-black text-xs flex items-center justify-center">
                            {{ $idx + 1 }}
                        </span>
                        <span class="text-xs font-black text-white font-mono">#{{ $b->reference }}</span>
                    </div>

                    <div class="flex items-center gap-1.5 flex-wrap justify-end">
                        <span class="px-2 py-0.5 rounded-lg text-[11px] font-extrabold bg-orange-500/20 text-orange-400 border border-orange-500/30">
                            <i class="bi bi-clock" aria-hidden="true"></i> {{ $b->pickup_time ?: '3:00 PM' }}
                        </span>
                        <span class="px-2 py-0.5 rounded-md text-[10px] font-bold capitalize js-status-badge
                            {{ $status === 'completed' ? 'bg-emerald-500/20 text-emerald-400' :
                              ($status === 'picked_up' ? 'bg-sky-500/20 text-sky-400' :
                              ($status === 'en_route' ? 'bg-amber-500/20 text-amber-400' : 'bg-slate-700 text-slate-300')) }}">
                            {{ str_replace('_', ' ', $status) }}
                        </span>
                    </div>
                </div>

                <!-- Compliance & Boarding Status Badges -->
                <div class="flex items-center flex-wrap gap-1.5">
                    @if ($b->checked_in_at)
                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-emerald-500/20 text-emerald-300 border border-emerald-500/30">
                            <i class="bi bi-qr-code-scan" aria-hidden="true"></i>
                            Checked In {{ $b->checked_in_at->timezone('Asia/Dubai')->format('H:i') }}
                        </span>
                    @endif

                    @if ($waiversSigned >= $guestCount)
                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-emerald-500/15 text-emerald-300 border border-emerald-500/30">
                            <i class="bi bi-shield-check" aria-hidden="true"></i>
                            Waiver Signed {{ $waiversSigned }}/{{ $guestCount }}
                        </span>
                    @elseif ($waiversSigned > 0)
                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-amber-500/20 text-amber-300 border border-amber-500/30">
                            <i class="bi bi-shield-exclamation" aria-hidden="true"></i>
                            Signed {{ $waiversSigned }}/{{ $guestCount }}
                        </span>
                    @elseif ($requiresWaiver)
                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-rose-500/20 text-rose-300 border border-rose-500/30">
                            <i class="bi bi-exclamation-diamond-fill" aria-hidden="true"></i>
                            Waiver Required
                        </span>
                    @else
                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-700/80 text-slate-300 border border-slate-600/60">
                            <i class="bi bi-shield" aria-hidden="true"></i>
                            Waiver 0/{{ $guestCount }}
                        </span>
                    @endif

                    @if ($waiversSigned < $guestCount)
                        @if ($cleanGuestPhone)
                            <a href="https://wa.me/{{ $cleanGuestPhone }}?text={{ urlencode($waWaiverMsg) }}" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-sky-500/15 hover:bg-sky-500/25 text-sky-300 border border-sky-500/30 transition" title="Send Safety Waiver Link via WhatsApp">
                                <i class="bi bi-send-fill" aria-hidden="true"></i> Send Waiver Link
                            </a>
                        @else
                            <a href="{{ $waiverShareUrl }}" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-sky-500/15 hover:bg-sky-500/25 text-sky-300 border border-sky-500/30 transition">
                                <i class="bi bi-link-45deg" aria-hidden="true"></i> Waiver Link
                            </a>
                        @endif
                    @endif
                </div>

                <!-- Guest & Hotel Info -->
                <div>
                    <h3 class="text-sm font-black text-white">{{ $b->name }}</h3>
                    <div class="text-xs text-slate-300 font-semibold mt-0.5 flex items-start gap-1.5">
                        <i class="bi bi-geo-alt-fill text-primary mt-0.5 flex-shrink-0" aria-hidden="true"></i>
                        <span>{{ $b->pickup_location }}</span>
                    </div>
                </div>

                <!-- Tour & Passengers -->
                <div class="p-2.5 rounded-xl bg-slate-900/60 border border-slate-700/60 text-[11px] space-y-1">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-slate-400">Tour:</span>
                        <strong class="text-white text-end">{{ $b->tour_name }}</strong>
                    </div>
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-slate-400">Guests:</span>
                        <strong class="text-primary">{{ (int)$b->adults + (int)$b->children }} Persons ({{ $b->adults }} Adults, {{ $b->children }} Children)</strong>
                    </div>
                    @if($b->addons && $b->addons->count() > 0)
                    <div class="flex items-center justify-between gap-2 pt-1 border-t border-slate-800">
                        <span class="text-slate-400">Add-ons:</span>
                        <strong class="text-emerald-400 text-end">{{ $b->addons->pluck('addon_name')->implode(', ') }}</strong>
                    </div>
                    @endif
                </div>

                <!-- Payment Status -->
                <div class="flex items-center justify-between text-xs pt-1">
                    <span class="text-slate-400 font-medium">Payment:</span>
                    @if($isPaid)
                        <span class="inline-flex items-center gap-1 font-bold text-emerald-400">
                            <i class="bi bi-check-circle-fill" aria-hidden="true"></i> Paid Online
                        </span>
                    @else
                        <span class="inline-flex items-center gap-1 font-black text-rose-400 font-mono">
                            <i class="bi bi-cash" aria-hidden="true"></i> Collect Cash: AED {{ number_format((float) ($b->balance_due ?? 0), 2) }}
                        </span>
                    @endif
                </div>

                <!-- Action Buttons: Map, Call, WhatsApp -->
                <div class="grid grid-cols-3 gap-2 pt-1">
                    <a href="{{ $mapsUrl }}" target="_blank" rel="noopener noreferrer" class="py-2.5 px-3 rounded-xl bg-slate-700 hover:bg-slate-600 text-white font-bold text-xs flex items-center justify-center gap-1.5 transition">
                        <i class="bi bi-map-fill text-primary" aria-hidden="true"></i> Map
                    </a>
                    <a href="tel:{{ $b->phone }}" class="py-2.5 px-3 rounded-xl bg-slate-700 hover:bg-slate-600 text-white font-bold text-xs flex items-center justify-center gap-1.5 transition">
                        <i class="bi bi-telephone-fill text-sky-400" aria-hidden="true"></i> Call
                    </a>
                    <a href="https://wa.me/{{ $cleanGuestPhone }}" target="_blank" rel="noopener noreferrer" class="py-2.5 px-3 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs flex items-center justify-center gap-1.5 transition">
                        <i class="bi bi-whatsapp" aria-hidden="true"></i> Chat
                    </a>
                </div>

                <!-- Pickup Status Update & Quick Check-In Buttons -->
                <div class="pt-2 border-t border-slate-700/60 flex items-center gap-2">
                    <form method="POST" action="{{ route('driver.update-status', [$token, $b->id]) }}" class="flex-1 js-driver-action-form" data-action-label="Status update #{{ $b->reference }}">
                        @csrf
                        @if($status === 'scheduled')
                            <input type="hidden" name="status" value="en_route">
                            <button type="submit" class="w-full py-2 px-3 rounded-xl bg-amber-500/20 hover:bg-amber-500/30 text-amber-400 border border-amber-500/30 font-bold text-xs flex items-center justify-center gap-1.5 transition cursor-pointer">
                                <i class="bi bi-car-front" aria-hidden="true"></i> Mark En Route
                            </button>
                        @elseif($status === 'en_route')
                            <input type="hidden" name="status" value="arrived">
                            <button type="submit" class="w-full py-2 px-3 rounded-xl bg-sky-500/20 hover:bg-sky-500/30 text-sky-400 border border-sky-500/30 font-bold text-xs flex items-center justify-center gap-1.5 transition cursor-pointer">
                                <i class="bi bi-geo-alt-fill" aria-hidden="true"></i> Mark Arrived at Hotel
                            </button>
                        @elseif($status === 'arrived')
                            <input type="hidden" name="status" value="picked_up">
                            <button type="submit" class="w-full py-2 px-3 rounded-xl bg-primary hover:bg-primary-dark text-white font-bold text-xs flex items-center justify-center gap-1.5 transition shadow-xs cursor-pointer">
                                <i class="bi bi-check-circle-fill" aria-hidden="true"></i> Mark Guests Onboard
                            </button>
                        @elseif($status === 'picked_up')
                            <input type="hidden" name="status" value="completed">
                            <button type="submit" class="w-full py-2 px-3 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs flex items-center justify-center gap-1.5 transition shadow-xs cursor-pointer">
                                <i class="bi bi-flag-fill" aria-hidden="true"></i> Mark Completed
                            </button>
                        @else
                            <div class="text-center text-[11px] text-emerald-400 font-bold py-1 w-full flex items-center justify-center gap-1">
                                <i class="bi bi-check-all text-sm" aria-hidden="true"></i> Trip Completed
                            </div>
                        @endif
                    </form>

                    @if (!$b->checked_in_at && $status !== 'completed')
                        <form method="POST" action="{{ $checkInUrl }}" class="js-driver-action-form" data-action-label="Check-in #{{ $b->reference }}">
                            @csrf
                            <input type="hidden" name="reference" value="{{ $b->reference }}">
                            <input type="hidden" name="booking_id" value="{{ $b->id }}">
                            <button type="submit" class="py-2 px-3 rounded-xl bg-emerald-500/20 hover:bg-emerald-500/30 text-emerald-300 border border-emerald-500/30 font-bold text-xs flex items-center justify-center gap-1 transition cursor-pointer" title="Quick Check-In Guest">
                                <i class="bi bi-person-check-fill" aria-hidden="true"></i> Check In
                            </button>
                        </form>
                    @endif
                </div>
            </div>
            @empty
            <div class="p-12 text-center text-slate-500 bg-slate-800/60 rounded-2xl border border-slate-700/60">
                <i class="bi bi-calendar2-check text-4xl mb-2 text-slate-600 block" aria-hidden="true"></i>
                <p class="font-bold text-sm text-slate-300">No pickups scheduled for today</p>
                <p class="text-xs text-slate-500 mt-1">Enjoy your rest day or check tomorrow's schedule above.</p>
            </div>
            @endforelse
        </div>

        <!-- Help Hotline -->
        <div class="p-4 rounded-2xl bg-slate-950 border border-slate-800 text-center space-y-1">
            <span class="text-[10px] text-slate-400 uppercase font-bold tracking-wider">Dunes Operations Dispatch</span>
            <div class="text-xs font-bold text-slate-200">
                Emergency Hotline: <a href="tel:+971502456056" class="text-primary font-mono">+971 50 245 6056</a>
            </div>
        </div>
    </main>

    <!-- QR & Boarding Code Scanner Modal -->
    <div id="qrScannerModal" class="hidden fixed inset-0 z-50 bg-slate-950/85 backdrop-blur-xs flex items-center justify-center p-4">
        <div class="w-full max-w-md bg-slate-900 border border-slate-700 rounded-3xl overflow-hidden shadow-2xl">
            <div class="px-5 py-4 bg-slate-950 border-b border-slate-800 flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <i class="bi bi-qr-code-scan text-primary text-lg" aria-hidden="true"></i>
                    <h2 class="text-sm font-extrabold text-white mb-0">Guest Boarding Check-In</h2>
                </div>
                <button type="button" id="closeQrScannerBtn" class="text-slate-400 hover:text-white p-1.5 rounded-lg cursor-pointer" aria-label="Close scanner">
                    <i class="bi bi-x-lg" aria-hidden="true"></i>
                </button>
            </div>

            <div class="p-5 space-y-4">
                <!-- Camera Live Scanner (progressive enhancement via BarcodeDetector) -->
                <div id="cameraScannerWrap" class="hidden space-y-2">
                    <div class="relative rounded-2xl overflow-hidden bg-black border border-slate-700 aspect-video">
                        <video id="qrVideoFeed" class="w-full h-full object-cover" autoplay playsinline muted></video>
                        <div class="pointer-events-none absolute inset-0 flex items-center justify-center">
                            <div class="w-40 h-40 border-2 border-primary/80 rounded-2xl shadow-lg"></div>
                        </div>
                    </div>
                    <p id="cameraStatusMsg" class="text-[11px] text-slate-400 text-center mb-0">Point camera at guest's QR voucher...</p>
                </div>

                <div id="cameraFallbackNotice" class="p-3 rounded-xl bg-slate-800/80 border border-slate-700 text-[11px] text-slate-300 flex items-start gap-2">
                    <i class="bi bi-info-circle text-sky-400 mt-0.5 shrink-0" aria-hidden="true"></i>
                    <span id="cameraFallbackText">Enter or paste the booking reference / QR voucher link below to check in the guest immediately.</span>
                </div>

                <form method="POST" action="{{ $checkInUrl }}" id="manualCheckInForm" class="space-y-3 js-driver-action-form" data-action-label="QR Boarding Check-In">
                    @csrf
                    <div>
                        <label for="scanReferenceInput" class="block text-[11px] font-bold uppercase tracking-wider text-slate-400 mb-1">
                            Booking Reference or Scanned QR URL *
                        </label>
                        <input
                            type="text"
                            id="scanReferenceInput"
                            name="reference"
                            required
                            autocomplete="off"
                            placeholder="e.g. DT-2026-1042 or scanned URL"
                            class="w-full px-3.5 py-2.5 rounded-xl bg-slate-800 border border-slate-700 text-sm font-mono font-bold text-white placeholder:text-slate-500 focus:border-primary outline-none"
                        >
                    </div>
                    <div>
                        <label for="scanBoardingCodeInput" class="block text-[11px] font-bold uppercase tracking-wider text-slate-400 mb-1">
                            Boarding Code (Optional)
                        </label>
                        <input
                            type="text"
                            id="scanBoardingCodeInput"
                            name="boarding_code"
                            autocomplete="off"
                            placeholder="Optional 8+ char boarding code"
                            class="w-full px-3.5 py-2.5 rounded-xl bg-slate-800 border border-slate-700 text-xs font-mono text-white placeholder:text-slate-500 focus:border-primary outline-none"
                        >
                    </div>

                    <div id="checkInResultBox" class="hidden p-3 rounded-xl text-xs font-bold"></div>

                    <button type="submit" class="w-full py-3 px-4 rounded-xl bg-primary hover:bg-primary-dark text-white font-extrabold text-xs flex items-center justify-center gap-2 transition cursor-pointer">
                        <i class="bi bi-check2-circle text-sm" aria-hidden="true"></i>
                        <span>Confirm Guest Check-In</span>
                    </button>
                </form>
            </div>
        </div>
    </div>

    <script>
        (function () {
            const QUEUE_KEY = 'ddt_driver_offline_queue';
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
            const statusPill = document.getElementById('networkStatusPill');
            const statusDot = document.getElementById('networkStatusDot');
            const statusText = document.getElementById('networkStatusText');
            const replayBtn = document.getElementById('replayQueueBtn');
            const toastEl = document.getElementById('driverToast');

            // Register Driver Portal Service Worker (strictly scoped to /driver/)
            if ('serviceWorker' in navigator) {
                window.addEventListener('load', function () {
                    navigator.serviceWorker.register('/driver-sw.js', { scope: '/driver/' }).catch(function () {});
                });
            }

            function readQueue() {
                try {
                    const parsed = JSON.parse(localStorage.getItem(QUEUE_KEY) || '[]');
                    return Array.isArray(parsed) ? parsed : [];
                } catch (_) {
                    return [];
                }
            }

            function writeQueue(items) {
                try {
                    localStorage.setItem(QUEUE_KEY, JSON.stringify(items));
                } catch (_) {}
                renderNetworkStatus();
            }

            function showToast(message, tone) {
                if (!toastEl) return;
                const styles = {
                    success: 'bg-emerald-500/15 border border-emerald-500/40 text-emerald-300',
                    warning: 'bg-amber-500/15 border border-amber-500/40 text-amber-300',
                    error: 'bg-rose-500/15 border border-rose-500/40 text-rose-300'
                };
                toastEl.className = 'p-3 rounded-xl text-xs font-bold flex items-start gap-2 ' + (styles[tone] || styles.success);
                toastEl.textContent = message;
                toastEl.classList.remove('hidden');
            }

            function renderNetworkStatus() {
                const queue = readQueue();
                const online = navigator.onLine;
                if (!statusPill || !statusDot || !statusText) return;

                if (!online) {
                    statusPill.className = 'inline-flex items-center gap-1.5 font-bold text-amber-400';
                    statusDot.className = 'w-2 h-2 rounded-full bg-amber-400 animate-pulse';
                    statusText.textContent = queue.length > 0
                        ? 'Offline — Queued ' + queue.length + ' update' + (queue.length > 1 ? 's' : '')
                        : 'Offline — Cached Run Sheet Active';
                    if (replayBtn) replayBtn.classList.add('hidden');
                } else if (queue.length > 0) {
                    statusPill.className = 'inline-flex items-center gap-1.5 font-bold text-amber-300';
                    statusDot.className = 'w-2 h-2 rounded-full bg-amber-400';
                    statusText.textContent = 'Online — ' + queue.length + ' queued update' + (queue.length > 1 ? 's' : '') + ' pending';
                    if (replayBtn) replayBtn.classList.remove('hidden');
                } else {
                    statusPill.className = 'inline-flex items-center gap-1.5 font-bold text-emerald-400';
                    statusDot.className = 'w-2 h-2 rounded-full bg-emerald-400';
                    statusText.textContent = 'Online';
                    if (replayBtn) replayBtn.classList.add('hidden');
                }
            }

            let replaying = false;
            async function replayOfflineQueue() {
                if (replaying || !navigator.onLine) return;
                const queue = readQueue();
                if (!queue.length) {
                    renderNetworkStatus();
                    return;
                }

                replaying = true;
                const remaining = [];
                let syncedCount = 0;

                for (let i = 0; i < queue.length; i++) {
                    const item = queue[i];
                    try {
                        const res = await fetch(item.url, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-Requested-With': 'XMLHttpRequest',
                                'X-CSRF-TOKEN': item.csrf || csrfToken
                            },
                            body: JSON.stringify(item.payload || {})
                        });
                        if (res.ok || (res.status >= 400 && res.status < 500 && res.status !== 419)) {
                            syncedCount++;
                        } else {
                            remaining.push(item);
                        }
                    } catch (_) {
                        remaining.push(item);
                    }
                }

                writeQueue(remaining);
                replaying = false;

                if (syncedCount > 0) {
                    showToast('Synced ' + syncedCount + ' queued desert update(s). Refreshing manifest...', 'success');
                    setTimeout(function () { window.location.reload(); }, 900);
                }
            }

            window.addEventListener('online', function () {
                renderNetworkStatus();
                replayOfflineQueue();
            });
            window.addEventListener('offline', renderNetworkStatus);
            if (replayBtn) {
                replayBtn.addEventListener('click', replayOfflineQueue);
            }

            // Intercept status & check-in forms for seamless AJAX + Offline Queueing
            document.querySelectorAll('.js-driver-action-form').forEach(function (form) {
                form.addEventListener('submit', async function (evt) {
                    evt.preventDefault();
                    const fd = new FormData(form);
                    const payload = {};
                    fd.forEach(function (val, key) {
                        if (key !== '_token') payload[key] = val;
                    });
                    const label = form.getAttribute('data-action-label') || 'Update';
                    const isModalForm = form.id === 'manualCheckInForm';
                    const resultBox = document.getElementById('checkInResultBox');

                    const queueAndNotify = function () {
                        const q = readQueue();
                        q.push({
                            url: form.action,
                            payload: payload,
                            csrf: fd.get('_token') || csrfToken,
                            label: label,
                            timestamp: new Date().toISOString()
                        });
                        writeQueue(q);
                        const msg = 'No signal — "' + label + '" saved offline and will auto-sync when connection returns.';
                        showToast(msg, 'warning');
                        if (isModalForm && resultBox) {
                            resultBox.className = 'p-3 rounded-xl text-xs font-bold bg-amber-500/20 border border-amber-500/40 text-amber-300';
                            resultBox.textContent = msg;
                            resultBox.classList.remove('hidden');
                        }
                    };

                    if (!navigator.onLine) {
                        queueAndNotify();
                        return;
                    }

                    try {
                        const res = await fetch(form.action, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-Requested-With': 'XMLHttpRequest',
                                'X-CSRF-TOKEN': fd.get('_token') || csrfToken
                            },
                            body: JSON.stringify(payload)
                        });
                        const data = await res.json().catch(function () { return {}; });

                        if (!res.ok || data.success === false) {
                            const errMsg = data.message || 'Unable to complete action. Please check input and retry.';
                            showToast(errMsg, 'error');
                            if (isModalForm && resultBox) {
                                resultBox.className = 'p-3 rounded-xl text-xs font-bold bg-rose-500/20 border border-rose-500/40 text-rose-300';
                                resultBox.textContent = errMsg;
                                resultBox.classList.remove('hidden');
                            }
                            return;
                        }

                        let okMsg = data.message || (label + ' completed.');
                        if (Array.isArray(data.warnings) && data.warnings.length > 0) {
                            okMsg += ' — NOTE: ' + data.warnings.join(' | ');
                        }
                        showToast(okMsg, (Array.isArray(data.warnings) && data.warnings.length > 0) ? 'warning' : 'success');

                        if (isModalForm && resultBox) {
                            resultBox.className = 'p-3 rounded-xl text-xs font-bold ' + ((Array.isArray(data.warnings) && data.warnings.length > 0)
                                ? 'bg-amber-500/20 border border-amber-500/40 text-amber-200'
                                : 'bg-emerald-500/20 border border-emerald-500/40 text-emerald-300');
                            resultBox.textContent = okMsg;
                            resultBox.classList.remove('hidden');
                        }

                        setTimeout(function () {
                            window.location.reload();
                        }, (Array.isArray(data.warnings) && data.warnings.length > 0) ? 2200 : 750);
                    } catch (_) {
                        queueAndNotify();
                    }
                });
            });

            // QR Camera Scanner Modal (BarcodeDetector + graceful manual fallback)
            const modal = document.getElementById('qrScannerModal');
            const openBtn = document.getElementById('openQrScannerBtn');
            const closeBtn = document.getElementById('closeQrScannerBtn');
            const videoEl = document.getElementById('qrVideoFeed');
            const cameraWrap = document.getElementById('cameraScannerWrap');
            const cameraStatus = document.getElementById('cameraStatusMsg');
            const fallbackText = document.getElementById('cameraFallbackText');
            const refInput = document.getElementById('scanReferenceInput');
            const manualForm = document.getElementById('manualCheckInForm');

            let mediaStream = null;
            let scanTimer = null;

            function stopCamera() {
                if (scanTimer) {
                    clearInterval(scanTimer);
                    scanTimer = null;
                }
                if (mediaStream) {
                    mediaStream.getTracks().forEach(function (t) { t.stop(); });
                    mediaStream = null;
                }
                if (videoEl) videoEl.srcObject = null;
                if (cameraWrap) cameraWrap.classList.add('hidden');
            }

            async function startCameraIfSupported() {
                if (!('BarcodeDetector' in window) || !navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
                    if (fallbackText) {
                        fallbackText.textContent = 'Camera QR detection is unavailable on this browser — type or paste the booking reference or voucher link below.';
                    }
                    return;
                }

                try {
                    const detector = new window.BarcodeDetector({ formats: ['qr_code'] });
                    mediaStream = await navigator.mediaDevices.getUserMedia({
                        video: { facingMode: { ideal: 'environment' } },
                        audio: false
                    });
                    if (videoEl) {
                        videoEl.srcObject = mediaStream;
                        await videoEl.play().catch(function () {});
                    }
                    if (cameraWrap) cameraWrap.classList.remove('hidden');
                    if (cameraStatus) cameraStatus.textContent = 'Align guest QR code inside the frame...';

                    scanTimer = setInterval(async function () {
                        if (!videoEl || videoEl.readyState < 2) return;
                        try {
                            const codes = await detector.detect(videoEl);
                            if (codes && codes.length > 0 && codes[0].rawValue) {
                                const scanned = String(codes[0].rawValue).trim();
                                stopCamera();
                                if (refInput) refInput.value = scanned;
                                if (manualForm) manualForm.dispatchEvent(new Event('submit', { cancelable: true }));
                            }
                        } catch (_) {}
                    }, 450);
                } catch (_) {
                    stopCamera();
                    if (fallbackText) {
                        fallbackText.textContent = 'Camera access was blocked or unavailable — enter the booking reference manually below.';
                    }
                }
            }

            if (openBtn && modal) {
                openBtn.addEventListener('click', function () {
                    modal.classList.remove('hidden');
                    const rb = document.getElementById('checkInResultBox');
                    if (rb) rb.classList.add('hidden');
                    startCameraIfSupported();
                    if (refInput) setTimeout(function () { refInput.focus(); }, 150);
                });
            }

            if (closeBtn && modal) {
                closeBtn.addEventListener('click', function () {
                    stopCamera();
                    modal.classList.add('hidden');
                });
            }

            if (modal) {
                modal.addEventListener('click', function (evt) {
                    if (evt.target === modal) {
                        stopCamera();
                        modal.classList.add('hidden');
                    }
                });
            }

            renderNetworkStatus();
            if (navigator.onLine && readQueue().length > 0) {
                replayOfflineQueue();
            }
        })();
    </script>
</body>
</html>
