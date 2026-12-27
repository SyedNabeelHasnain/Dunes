<!DOCTYPE html>
<html lang="{{ app()->getLocale() ?: 'en' }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="{{ $pageRobots ?? 'noindex, nofollow' }}">
    <title>Manage Booking #{{ $booking->reference }} - Dunes Discovery Tourism</title>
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
<body class="p-4 sm:p-6 lg:p-8 pb-16">

    @php
        $waPhone = preg_replace('/[^0-9]/', '', (string) ($settings['site_whatsapp'] ?? '971502456056'));
        $sitePhone = $settings['site_phone'] ?? '+971 50 245 6056';
        $siteEmail = $settings['site_email'] ?? 'info@dunesdiscoverytourism.com';
        $waConciergeMsg = "Hello Dunes Discovery! Regarding my booking #{$booking->reference} ({$booking->tour_name}).";
        $waConciergeUrl = "https://wa.me/{$waPhone}?text=" . urlencode($waConciergeMsg);

        $lookupUrl = \Illuminate\Support\Facades\Route::has('booking.manage.lookup')
            ? route('booking.manage.lookup')
            : url('/manage-booking');
        $voucherPdfUrl = \Illuminate\Support\Facades\Route::has('booking.ticket.pdf')
            ? route('booking.ticket.pdf', ['reference' => $booking->reference])
            : url('/booking/' . rawurlencode($booking->reference) . '/ticket-pdf');
        $voucherWebUrl = \Illuminate\Support\Facades\Route::has('booking.voucher')
            ? route('booking.voucher', ['reference' => $booking->reference])
            : url('/booking/' . rawurlencode($booking->reference) . '/voucher');
        $invoicePdfUrl = \Illuminate\Support\Facades\Route::has('booking.manage.invoice')
            ? route('booking.manage.invoice', ['reference' => $booking->reference, 'token' => $token])
            : url('/manage-booking/' . rawurlencode($booking->reference) . '/' . $token . '/tax-invoice');
        $waiverUrl = \Illuminate\Support\Facades\Route::has('booking.waiver.show')
            ? route('booking.waiver.show', ['reference' => $booking->reference, 'token' => $waiverToken])
            : url('/booking/' . rawurlencode($booking->reference) . '/waiver/' . $waiverToken);
        $pickupAction = \Illuminate\Support\Facades\Route::has('booking.manage.update-pickup')
            ? route('booking.manage.update-pickup', ['reference' => $booking->reference, 'token' => $token])
            : url('/manage-booking/' . rawurlencode($booking->reference) . '/' . $token . '/pickup');
        $addonsAction = \Illuminate\Support\Facades\Route::has('booking.manage.add-addons')
            ? route('booking.manage.add-addons', ['reference' => $booking->reference, 'token' => $token])
            : url('/manage-booking/' . rawurlencode($booking->reference) . '/' . $token . '/addons');
        $rescheduleAction = \Illuminate\Support\Facades\Route::has('booking.manage.reschedule')
            ? route('booking.manage.reschedule', ['reference' => $booking->reference, 'token' => $token])
            : url('/manage-booking/' . rawurlencode($booking->reference) . '/' . $token . '/reschedule');
        $cancelAction = \Illuminate\Support\Facades\Route::has('booking.manage.cancel')
            ? route('booking.manage.cancel', ['reference' => $booking->reference, 'token' => $token])
            : url('/manage-booking/' . rawurlencode($booking->reference) . '/' . $token . '/cancel');

        $driverObj = $booking->driver;
        $vehicleObj = $booking->vehicle ?: $driverObj?->defaultVehicle;
        $driverName = $driverObj?->name ?: $booking->assigned_driver_name;
        $driverPhone = $driverObj?->phone;
        $plateNum = $vehicleObj?->short_plate ?: $booking->assigned_vehicle_plate;

        // Parse room number if already stored as "(Room: XYZ)"
        $rawPickup = (string) ($booking->pickup_location ?? '');
        $prefillRoom = '';
        $prefillHotel = $rawPickup;
        if (preg_match('/^(.*?)\s*\(Room:\s*([^)]+)\)\s*$/i', $rawPickup, $rm)) {
            $prefillHotel = trim($rm[1]);
            $prefillRoom = trim($rm[2]);
        }
    @endphp

    <!-- Top Navigation Bar -->
    <div class="max-w-5xl mx-auto flex justify-between items-center flex-wrap gap-3 mb-6">
        <div class="flex items-center gap-2">
            <a href="{{ url('/') }}" class="bg-white hover:bg-slate-50 border border-slate-200 text-slate-800 text-xs sm:text-sm font-bold rounded-full px-4 py-2 shadow-xs inline-flex items-center gap-1.5 transition-colors">
                <i class="bi bi-arrow-left text-primary" aria-hidden="true"></i> Home
            </a>
            <a href="{{ $lookupUrl }}" class="bg-white hover:bg-slate-50 border border-slate-200 text-slate-600 text-xs sm:text-sm font-semibold rounded-full px-4 py-2 shadow-xs inline-flex items-center gap-1.5 transition-colors">
                <i class="bi bi-search" aria-hidden="true"></i> Switch Booking
            </a>
        </div>
        <a href="{{ $waConciergeUrl }}" target="_blank" rel="noopener noreferrer" class="bg-emerald-600 hover:bg-emerald-700 text-white text-xs sm:text-sm font-bold rounded-full px-4 py-2 shadow-xs inline-flex items-center gap-1.5 transition-colors">
            <i class="bi bi-whatsapp" aria-hidden="true"></i> 24/7 WhatsApp Concierge
        </a>
    </div>

    <div class="max-w-5xl mx-auto space-y-6">

        <!-- Flash Banners -->
        @if (session('success'))
            <div class="p-4 rounded-2xl bg-emerald-50 border border-emerald-200 text-emerald-900 text-xs sm:text-sm font-semibold flex items-start gap-2.5 shadow-xs" role="status">
                <i class="bi bi-check-circle-fill text-emerald-600 text-lg mt-0.5 shrink-0" aria-hidden="true"></i>
                <span>{{ session('success') }}</span>
            </div>
        @endif

        @if (session('error'))
            <div class="p-4 rounded-2xl bg-rose-50 border border-rose-200 text-rose-900 text-xs sm:text-sm font-semibold flex items-start gap-2.5 shadow-xs" role="alert">
                <i class="bi bi-exclamation-octagon-fill text-rose-600 text-lg mt-0.5 shrink-0" aria-hidden="true"></i>
                <span>{{ session('error') }}</span>
            </div>
        @endif

        @if ($errors->any())
            <div class="p-4 rounded-2xl bg-rose-50 border border-rose-200 text-rose-900 text-xs sm:text-sm flex items-start gap-2.5 shadow-xs" role="alert">
                <i class="bi bi-exclamation-triangle-fill text-rose-600 text-lg mt-0.5 shrink-0" aria-hidden="true"></i>
                <ul class="list-disc ps-4 mb-0 space-y-0.5">
                    @foreach ($errors->all() as $err)
                        <li>{{ $err }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <!-- Hero Booking Overview Card -->
        <div class="bg-white rounded-3xl shadow-xl border border-slate-200 overflow-hidden">
            <div class="bg-slate-900 text-white p-6 sm:p-8 relative">
                <div class="flex flex-col sm:flex-row justify-between sm:items-center gap-4">
                    <div>
                        <span class="text-amber-400 text-[11px] uppercase font-extrabold tracking-widest block mb-1">Dunes Discovery Tourism &bull; Manage My Booking</span>
                        <h1 class="text-xl sm:text-2xl font-black text-white tracking-tight mb-1">{{ $booking->tour_name }}</h1>
                        <p class="text-slate-300 text-xs sm:text-sm mb-0">
                            {{ $booking->tour_date ? $booking->tour_date->format('l, F j, Y') : 'Open Date' }}
                            &bull; {{ $booking->adults }} Adult{{ $booking->adults > 1 ? 's' : '' }}@if($booking->children > 0), {{ $booking->children }} Child{{ $booking->children > 1 ? 'ren' : '' }}@endif
                            @if($booking->tier_name) &bull; {{ $booking->tier_name }} @endif
                        </p>
                    </div>
                    <div class="text-start sm:text-end shrink-0">
                        <span class="text-white/60 block text-[10px] font-bold uppercase tracking-wider mb-1">Booking Reference</span>
                        <span class="inline-block bg-white/10 border border-white/20 text-amber-400 font-mono text-base sm:text-lg font-extrabold px-3.5 py-1 rounded-xl tracking-wider">
                            #{{ $booking->reference }}
                        </span>
                        <div class="mt-2 flex sm:justify-end gap-1.5 flex-wrap">
                            <span class="inline-block px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider
                                {{ $booking->status === 'confirmed' ? 'bg-emerald-500/20 text-emerald-300 border border-emerald-500/30' :
                                  ($booking->status === 'cancelled' ? 'bg-rose-500/20 text-rose-300 border border-rose-500/30' :
                                  ($booking->status === 'completed' ? 'bg-sky-500/20 text-sky-300 border border-sky-500/30' : 'bg-amber-500/20 text-amber-300 border border-amber-500/30')) }}">
                                {{ $booking->status }}
                            </span>
                            <span class="inline-block px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider bg-white/95 text-slate-900">
                                {{ $booking->payment_status === 'paid' ? 'Paid in Full' : 'Payment: ' . ucfirst((string) $booking->payment_status) }}
                            </span>
                        </div>
                    </div>
                </div>
                <div class="absolute bottom-0 inset-x-0 h-1 bg-gradient-to-r from-primary via-amber-400 to-primary"></div>
            </div>

            @if ($booking->status === 'cancelled')
                <div class="bg-rose-50 border-b border-rose-200 px-6 py-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <div class="flex items-center gap-2.5 text-rose-900 text-xs sm:text-sm font-bold">
                        <i class="bi bi-x-circle-fill text-rose-600 text-lg" aria-hidden="true"></i>
                        <span>This reservation has been cancelled. Need to rebook for a new date?</span>
                    </div>
                    <a href="{{ url('/tours') }}" class="inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded-full bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold transition">
                        Explore Dubai Safaris
                    </a>
                </div>
            @endif

            <div class="p-6 sm:p-8 space-y-8">
                <!-- (a) Live 5-Stage Pickup & Dispatch Progress Stepper -->
                <div>
                    <div class="flex items-center justify-between flex-wrap gap-2 mb-4">
                        <div>
                            <h2 class="text-sm sm:text-base font-extrabold text-slate-900 flex items-center gap-2 mb-0.5">
                                <i class="bi bi-broadcast-pin text-primary" aria-hidden="true"></i>
                                Live Pickup &amp; Dispatch Status
                            </h2>
                            <p class="text-xs text-slate-500 mb-0">Real-time operational progress from our Dubai dispatch center.</p>
                        </div>
                        <span class="px-3 py-1 rounded-full bg-slate-100 text-slate-700 text-[11px] font-bold">
                            <i class="bi bi-clock text-primary me-1" aria-hidden="true"></i>
                            Pickup Window: {{ $booking->pickup_time ?: '2:30 PM - 3:30 PM' }}
                        </span>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-5 gap-3">
                        @foreach ($dispatchSteps as $index => $step)
                            @php
                                $isDone = $step['state'] === 'completed';
                                $isActive = $step['state'] === 'active';
                            @endphp
                            <div class="relative p-4 rounded-2xl border transition
                                {{ $isDone ? 'bg-emerald-50/70 border-emerald-200' :
                                  ($isActive ? 'bg-orange-50/80 border-primary/40 ring-2 ring-primary/15' : 'bg-slate-50 border-slate-200/80') }}">
                                <div class="flex items-center gap-2.5 mb-2">
                                    <span class="w-7 h-7 rounded-full flex items-center justify-center text-xs font-black shrink-0
                                        {{ $isDone ? 'bg-emerald-600 text-white' :
                                          ($isActive ? 'bg-primary text-white shadow-xs' : 'bg-slate-200 text-slate-500') }}">
                                        @if ($isDone)
                                            <i class="bi bi-check-lg" aria-hidden="true"></i>
                                        @else
                                            {{ $index + 1 }}
                                        @endif
                                    </span>
                                    <span class="text-xs font-extrabold leading-tight {{ $isDone ? 'text-emerald-950' : ($isActive ? 'text-slate-900' : 'text-slate-500') }}">
                                        {{ $step['label'] }}
                                    </span>
                                </div>
                                <p class="text-[11px] leading-snug mb-0 {{ $isDone ? 'text-emerald-800' : ($isActive ? 'text-slate-700 font-semibold' : 'text-slate-500') }}">
                                    {{ $step['detail'] }}
                                </p>
                            </div>
                        @endforeach
                    </div>

                    @if ($driverName || $plateNum)
                        <div class="mt-4 bg-gradient-to-r from-orange-50/80 via-white to-amber-50/70 rounded-2xl p-4 sm:p-5 border border-primary/20 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                            <div class="flex items-center gap-3.5">
                                <span class="w-12 h-12 rounded-2xl bg-slate-900 text-amber-400 flex items-center justify-center shrink-0">
                                    <i class="bi bi-person-badge-fill text-xl" aria-hidden="true"></i>
                                </span>
                                <div>
                                    <span class="text-[10px] font-extrabold uppercase tracking-wider text-primary block">Assigned Safari Captain</span>
                                    <strong class="text-sm sm:text-base font-black text-slate-900 block">Captain {{ $driverName ?: 'Assigned' }}</strong>
                                    <span class="text-xs text-slate-600">
                                        {{ $vehicleObj?->model_name ?: '4x4 Land Cruiser' }}
                                        @if ($plateNum)
                                            &bull; Plate: <strong class="font-mono text-slate-900">{{ $plateNum }}</strong>
                                        @endif
                                    </span>
                                </div>
                            </div>
                            @if ($driverPhone)
                                @php $cleanDriverPhone = preg_replace('/[^0-9]/', '', (string) $driverPhone); @endphp
                                <div class="flex items-center gap-2 shrink-0">
                                    <a href="tel:{{ $driverPhone }}" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-white border border-slate-200 hover:bg-slate-50 text-slate-800 text-xs font-bold transition">
                                        <i class="bi bi-telephone-fill text-primary" aria-hidden="true"></i> Call Captain
                                    </a>
                                    <a href="https://wa.me/{{ $cleanDriverPhone }}" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold transition">
                                        <i class="bi bi-whatsapp" aria-hidden="true"></i> WhatsApp
                                    </a>
                                </div>
                            @endif
                        </div>
                    @endif
                </div>

                <!-- (b) Quick Documents, Tax Invoice & Digital Safety Waiver -->
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4 pt-6 border-t border-slate-100">
                    <!-- Boarding Voucher PDF -->
                    <div class="p-4 rounded-2xl bg-slate-50 border border-slate-200 flex flex-col justify-between gap-3">
                        <div>
                            <div class="flex items-center justify-between mb-1.5">
                                <span class="w-9 h-9 rounded-xl bg-slate-900 text-amber-400 flex items-center justify-center text-sm">
                                    <i class="bi bi-ticket-perforated-fill" aria-hidden="true"></i>
                                </span>
                                <a href="{{ $voucherWebUrl }}" class="text-[11px] font-bold text-primary hover:underline">View Web Pass</a>
                            </div>
                            <h3 class="text-sm font-extrabold text-slate-900 mb-0.5">Boarding Voucher PDF</h3>
                            <p class="text-[11px] text-slate-500 mb-0">Official DTCM-licensed e-ticket &amp; QR boarding pass for your captain.</p>
                        </div>
                        <a href="{{ $voucherPdfUrl }}" class="w-full py-2.5 px-4 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-extrabold inline-flex items-center justify-center gap-1.5 transition">
                            <i class="bi bi-file-earmark-arrow-down-fill" aria-hidden="true"></i> Download Voucher PDF
                        </a>
                    </div>

                    <!-- UAE 5% VAT Tax Invoice PDF -->
                    <div class="p-4 rounded-2xl bg-slate-50 border border-slate-200 flex flex-col justify-between gap-3">
                        <div>
                            <div class="flex items-center justify-between mb-1.5">
                                <span class="w-9 h-9 rounded-xl bg-sky-100 text-sky-700 flex items-center justify-center text-sm">
                                    <i class="bi bi-receipt-cutoff" aria-hidden="true"></i>
                                </span>
                                <span class="text-[10px] font-bold uppercase tracking-wider px-2 py-0.5 rounded-full bg-sky-50 text-sky-700 border border-sky-200">UAE 5% VAT</span>
                            </div>
                            <h3 class="text-sm font-extrabold text-slate-900 mb-0.5">Official Tax Invoice</h3>
                            <p class="text-[11px] text-slate-500 mb-0">FTA-compliant A4 UAE 5% VAT invoice with sequential receipt number.</p>
                        </div>
                        <a href="{{ $invoicePdfUrl }}" class="w-full py-2.5 px-4 rounded-xl bg-white hover:bg-slate-100 border border-slate-300 text-slate-800 text-xs font-extrabold inline-flex items-center justify-center gap-1.5 transition">
                            <i class="bi bi-file-earmark-pdf-fill text-rose-600" aria-hidden="true"></i> Download VAT Invoice PDF
                        </a>
                    </div>

                    <!-- Digital Safety Waiver -->
                    <div class="p-4 rounded-2xl border flex flex-col justify-between gap-3 {{ $waiverCount >= $totalGuests ? 'bg-emerald-50/60 border-emerald-200' : 'bg-amber-50/70 border-amber-200' }}">
                        <div>
                            <div class="flex items-center justify-between mb-1.5">
                                <span class="w-9 h-9 rounded-xl {{ $waiverCount >= $totalGuests ? 'bg-emerald-600 text-white' : 'bg-amber-500 text-white' }} flex items-center justify-center text-sm">
                                    <i class="bi bi-pen-fill" aria-hidden="true"></i>
                                </span>
                                <span class="text-[10px] font-extrabold uppercase tracking-wider px-2.5 py-0.5 rounded-full {{ $waiverCount >= $totalGuests ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-900' }}">
                                    {{ $waiverCount }} / {{ $totalGuests }} Signed
                                </span>
                            </div>
                            <h3 class="text-sm font-extrabold text-slate-900 mb-0.5">Digital Safety Waiver</h3>
                            <p class="text-[11px] text-slate-600 mb-0">
                                @if ($waiverCount >= $totalGuests)
                                    All participants have signed. View certificates or add another guest.
                                @else
                                    Fast 30-second mobile off-road waiver for express 4x4 QR boarding.
                                @endif
                            </p>
                        </div>
                        <a href="{{ $waiverUrl }}" class="w-full py-2.5 px-4 rounded-xl {{ $waiverCount >= $totalGuests ? 'bg-emerald-600 hover:bg-emerald-700 text-white' : 'bg-primary hover:bg-primary-dark text-white' }} text-xs font-extrabold inline-flex items-center justify-center gap-1.5 transition">
                            <i class="bi bi-shield-check" aria-hidden="true"></i>
                            {{ $waiverCount >= $totalGuests ? 'View Signed Waivers' : 'Sign Safety Waiver Now' }}
                        </a>
                    </div>
                </div>

                <!-- Summary & Financials Strip -->
                <div class="grid grid-cols-1 md:grid-cols-12 gap-5 pt-6 border-t border-slate-100">
                    <div class="md:col-span-5 bg-slate-50 rounded-2xl p-5 border border-slate-200 space-y-2 text-xs">
                        <span class="text-[10px] font-extrabold uppercase tracking-wider text-slate-500 block mb-1">Reservation Summary</span>
                        <div class="flex justify-between gap-2"><span class="text-slate-500">Lead Guest:</span><strong class="text-slate-900 text-end">{{ $booking->name }}</strong></div>
                        <div class="flex justify-between gap-2"><span class="text-slate-500">Email:</span><strong class="text-slate-800 text-end break-all">{{ $booking->email }}</strong></div>
                        <div class="flex justify-between gap-2"><span class="text-slate-500">Phone:</span><strong class="text-slate-800 font-mono text-end">{{ $booking->phone }}</strong></div>
                        <div class="flex justify-between gap-2"><span class="text-slate-500">Pickup:</span><strong class="text-slate-900 text-end">{{ $booking->pickup_location ?: 'Pending Hotel Name' }}</strong></div>
                        @if ($booking->addons && $booking->addons->count() > 0)
                            <div class="pt-2 border-t border-slate-200">
                                <span class="text-slate-500 block mb-1">Included Upgrades:</span>
                                <div class="flex flex-wrap gap-1.5">
                                    @foreach ($booking->addons as $ba)
                                        <span class="px-2.5 py-0.5 rounded-full bg-emerald-50 text-emerald-800 border border-emerald-200 text-[11px] font-bold">
                                            {{ $ba->addon_name }} (&times;{{ $ba->quantity }})
                                        </span>
                                    @endforeach
                                </div>
                            </div>
                        @endif
                    </div>

                    <div class="md:col-span-4 bg-slate-50 rounded-2xl p-5 border border-slate-200 space-y-2 text-xs flex flex-col justify-between">
                        <div class="space-y-2">
                            <span class="text-[10px] font-extrabold uppercase tracking-wider text-slate-500 block mb-1">Payment Breakdown</span>
                            <div class="flex justify-between">
                                <span class="text-slate-500">Tour Package:</span>
                                <strong class="text-slate-800">AED {{ number_format((float) ($booking->subtotal ?? $booking->total), 2) }}</strong>
                            </div>
                            @if ((float) ($booking->addons_total ?? 0) > 0)
                                <div class="flex justify-between">
                                    <span class="text-slate-500">Upgrades &amp; Add-ons:</span>
                                    <strong class="text-slate-800">AED {{ number_format((float) $booking->addons_total, 2) }}</strong>
                                </div>
                            @endif
                            @if ((float) ($booking->discount_amount ?? 0) > 0)
                                <div class="flex justify-between text-emerald-700 font-semibold">
                                    <span>Discount{{ $booking->coupon_code ? ' ('.$booking->coupon_code.')' : '' }}:</span>
                                    <span>-AED {{ number_format((float) $booking->discount_amount, 2) }}</span>
                                </div>
                            @endif
                            <div class="flex justify-between pt-2 border-t border-slate-200 font-extrabold text-slate-900">
                                <span>Total (incl. 5% VAT):</span>
                                <span>AED {{ number_format((float) $booking->total, 2) }}</span>
                            </div>
                            <div class="flex justify-between text-emerald-700 font-semibold">
                                <span>Paid:</span>
                                <span>AED {{ number_format((float) ($booking->payment_amount ?: ($booking->payment_status === 'paid' ? $booking->total : 0)), 2) }}</span>
                            </div>
                        </div>
                        <div class="pt-2 border-t border-slate-200 flex justify-between items-center">
                            <span class="font-bold text-slate-700">Balance Due:</span>
                            <strong class="text-sm font-black {{ $booking->payment_status === 'paid' && (float) $booking->balance_due <= 0 ? 'text-emerald-600' : 'text-rose-600' }}">
                                AED {{ number_format((float) ($booking->payment_status === 'paid' ? 0 : $booking->balance_due), 2) }}
                            </strong>
                        </div>
                    </div>

                    <div class="md:col-span-3 bg-slate-50 border-2 border-dashed border-slate-300 rounded-2xl p-4 text-center flex flex-col items-center justify-center">
                        <span class="text-[10px] font-extrabold uppercase tracking-wider text-slate-500 block mb-2">Express QR Check-In</span>
                        @if (! empty($boardingQrUrl))
                            <img src="{{ $boardingQrUrl }}" width="120" height="120" class="w-28 h-28 rounded-xl bg-white p-1.5 shadow-xs" alt="Boarding QR Code">
                        @else
                            <div class="w-28 h-28 rounded-xl bg-white border border-slate-200 flex items-center justify-center text-[11px] font-mono text-slate-500">#{{ $booking->reference }}</div>
                        @endif
                        <span class="text-[10px] text-slate-500 mt-2">Show to your captain at pickup</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Two-Column Self-Service Actions Grid -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">

            <!-- (c) Update Hotel Pickup / Room Number & Special Dietary Notes -->
            <div class="bg-white rounded-3xl shadow-md border border-slate-200 p-6">
                <div class="flex items-center justify-between gap-2 mb-4">
                    <div>
                        <h2 class="text-base font-extrabold text-slate-900 flex items-center gap-2 mb-0.5">
                            <i class="bi bi-building-check text-primary" aria-hidden="true"></i>
                            Hotel Pickup &amp; Dietary Notes
                        </h2>
                        <p class="text-xs text-slate-500 mb-0">Add your exact hotel name, room number, or vegetarian/allergy preferences.</p>
                    </div>
                    @if ($isPickupLocked)
                        <span class="px-2.5 py-1 rounded-full bg-slate-100 text-slate-600 text-[10px] font-extrabold uppercase tracking-wider shrink-0">
                            <i class="bi bi-lock-fill me-1" aria-hidden="true"></i> Locked
                        </span>
                    @endif
                </div>

                @if ($isPickupLocked)
                    <div class="p-4 rounded-2xl bg-amber-50 border border-amber-200 text-amber-900 text-xs leading-relaxed space-y-2">
                        <p class="mb-0 font-semibold">
                            Pickup editing is locked because your safari driver is already dispatched en route or the reservation is completed/cancelled.
                        </p>
                        <a href="{{ $waConciergeUrl }}" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1.5 font-extrabold text-emerald-700 hover:underline">
                            <i class="bi bi-whatsapp" aria-hidden="true"></i> Contact 24/7 WhatsApp Dispatch for urgent updates
                        </a>
                    </div>
                @else
                    <form method="POST" action="{{ $pickupAction }}" class="space-y-4">
                        @csrf
                        <div>
                            <label for="pickup_location" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">
                                Hotel / Residence / Pickup Point <span class="text-rose-500">*</span>
                            </label>
                            <input
                                type="text"
                                id="pickup_location"
                                name="pickup_location"
                                value="{{ old('pickup_location', $prefillHotel) }}"
                                required
                                maxlength="220"
                                placeholder="e.g. JW Marriott Marquis Hotel, Business Bay"
                                class="w-full px-4 py-2.5 rounded-xl border border-slate-300 text-xs sm:text-sm font-semibold text-slate-900 focus:border-primary focus:ring-2 focus:ring-primary/20 outline-none transition"
                            >
                        </div>

                        <div>
                            <label for="room_number" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">
                                Hotel Room / Apartment Number (Optional)
                            </label>
                            <input
                                type="text"
                                id="room_number"
                                name="room_number"
                                value="{{ old('room_number', $prefillRoom) }}"
                                maxlength="50"
                                placeholder="e.g. Room 1408 or Lobby Reception"
                                class="w-full px-4 py-2.5 rounded-xl border border-slate-300 text-xs sm:text-sm font-semibold text-slate-900 focus:border-primary focus:ring-2 focus:ring-primary/20 outline-none transition"
                            >
                        </div>

                        <div>
                            <label for="dietary_notes" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">
                                Dietary Preferences / Special Requests
                            </label>
                            <textarea
                                id="dietary_notes"
                                name="dietary_notes"
                                rows="3"
                                maxlength="500"
                                placeholder="e.g. 2 vegetarian BBQ meals, child booster seat needed, gentle desert drive..."
                                class="w-full px-4 py-2.5 rounded-xl border border-slate-300 text-xs sm:text-sm font-medium text-slate-900 focus:border-primary focus:ring-2 focus:ring-primary/20 outline-none transition"
                            >{{ old('dietary_notes', $guestNotes) }}</textarea>
                        </div>

                        <button type="submit" class="w-full py-3 px-5 rounded-full bg-slate-900 hover:bg-slate-800 text-white text-xs sm:text-sm font-extrabold transition cursor-pointer flex items-center justify-center gap-2">
                            <i class="bi bi-check2-circle" aria-hidden="true"></i>
                            <span>Save Pickup &amp; Dietary Notes</span>
                        </button>
                    </form>
                @endif
            </div>

            <!-- (d) Last-Minute Tour Upgrades / Add-Ons -->
            <div class="bg-white rounded-3xl shadow-md border border-slate-200 p-6 flex flex-col justify-between">
                <div>
                    <h2 class="text-base font-extrabold text-slate-900 flex items-center gap-2 mb-0.5">
                        <i class="bi bi-stars text-amber-500" aria-hidden="true"></i>
                        Enhance Your Experience
                    </h2>
                    <p class="text-xs text-slate-500 mb-4">Add popular desert upgrades directly to your booking — payable with your pickup balance.</p>

                    @if ($availableAddons->isEmpty())
                        <div class="p-6 rounded-2xl bg-slate-50 border border-slate-200 text-center text-xs text-slate-500">
                            <i class="bi bi-check2-all text-2xl text-emerald-500 mb-1.5 block" aria-hidden="true"></i>
                            @if (in_array($booking->status, ['cancelled', 'completed'], true))
                                Experience upgrades are not available for {{ $booking->status }} bookings.
                            @else
                                All available online upgrades for this tour are already added or custom upgrades can be arranged via WhatsApp Concierge.
                            @endif
                        </div>
                    @else
                        <form method="POST" action="{{ $addonsAction }}" id="manageAddonsForm" class="space-y-3">
                            @csrf
                            <div class="space-y-2.5 max-h-72 overflow-y-auto pe-1">
                                @foreach ($availableAddons as $addon)
                                    <label class="flex items-start justify-between gap-3 p-3.5 rounded-2xl border border-slate-200 hover:border-primary/40 hover:bg-orange-50/30 transition cursor-pointer">
                                        <div class="flex items-start gap-3">
                                            <input
                                                type="checkbox"
                                                name="addon_ids[]"
                                                value="{{ $addon->id }}"
                                                data-line-total="{{ $addon->resolved_line_total }}"
                                                class="mt-1 rounded border-slate-300 text-primary focus:ring-primary js-addon-checkbox cursor-pointer"
                                            >
                                            <div>
                                                <strong class="text-xs sm:text-sm font-bold text-slate-900 block">{{ $addon->name }}</strong>
                                                @if (! empty($addon->description))
                                                    <span class="text-[11px] text-slate-500 line-clamp-2 block">{{ $addon->description }}</span>
                                                @endif
                                                <span class="text-[10px] font-semibold text-slate-400">
                                                    AED {{ number_format($addon->resolved_unit_price, 2) }} &times; {{ $addon->resolved_quantity }} {{ $addon->resolved_quantity > 1 ? 'guests' : 'unit' }}
                                                </span>
                                            </div>
                                        </div>
                                        <span class="text-xs font-black text-primary whitespace-nowrap">
                                            +AED {{ number_format($addon->resolved_line_total, 2) }}
                                        </span>
                                    </label>
                                @endforeach
                            </div>

                            <div class="pt-3 border-t border-slate-100 flex items-center justify-between text-xs">
                                <span class="font-bold text-slate-600">Selected Upgrades Total:</span>
                                <strong id="selectedAddonsTotal" class="text-sm font-black text-slate-900">AED 0.00</strong>
                            </div>

                            <button type="submit" class="w-full py-3 px-5 rounded-full bg-primary hover:bg-primary-dark text-white text-xs sm:text-sm font-extrabold shadow-xs transition cursor-pointer flex items-center justify-center gap-2">
                                <i class="bi bi-plus-circle-fill" aria-hidden="true"></i>
                                <span>Add Selected Upgrades to Booking</span>
                            </button>
                        </form>
                    @endif
                </div>
            </div>
        </div>

        <!-- (e) 24-Hour Policy-Enforced Reschedule & Cancellation -->
        @if (! in_array($booking->status, ['cancelled', 'completed'], true))
            <div class="bg-white rounded-3xl shadow-md border border-slate-200 p-6">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 mb-5">
                    <div>
                        <h2 class="text-base font-extrabold text-slate-900 flex items-center gap-2 mb-0.5">
                            <i class="bi bi-calendar2-week text-primary" aria-hidden="true"></i>
                            Reschedule or Cancel Reservation
                        </h2>
                        <p class="text-xs text-slate-500 mb-0">
                            Free online changes &amp; cancellation up to 24 hours before departure (Dubai GST).
                            @if ($cutoffDubai)
                                Deadline: <strong class="text-slate-700">{{ $cutoffDubai->format('M j, Y \a\t g:i A') }} GST</strong>.
                            @endif
                        </p>
                    </div>
                    <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-[11px] font-bold shrink-0 {{ $canModifyByPolicy ? 'bg-emerald-50 text-emerald-800 border border-emerald-200' : 'bg-amber-50 text-amber-900 border border-amber-200' }}">
                        <i class="bi {{ $canModifyByPolicy ? 'bi-check-circle-fill text-emerald-600' : 'bi-clock-history text-amber-600' }}" aria-hidden="true"></i>
                        {{ $canModifyByPolicy ? 'Eligible for Online Modification' : 'Within 24h Window — Concierge Assist' }}
                    </span>
                </div>

                @if ($canModifyByPolicy)
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <!-- Reschedule Form -->
                        <div class="p-5 rounded-2xl bg-slate-50 border border-slate-200">
                            <h3 class="text-sm font-extrabold text-slate-900 mb-1">Change Tour Date</h3>
                            <p class="text-xs text-slate-500 mb-4">Live seat availability is verified automatically for {{ $totalGuests }} guest(s).</p>
                            <form method="POST" action="{{ $rescheduleAction }}" class="space-y-3">
                                @csrf
                                <div>
                                    <label for="new_date" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Select New Date *</label>
                                    <input
                                        type="date"
                                        id="new_date"
                                        name="new_date"
                                        min="{{ $minRescheduleDate }}"
                                        value="{{ old('new_date', $minRescheduleDate) }}"
                                        required
                                        class="w-full px-4 py-2.5 rounded-xl border border-slate-300 bg-white text-xs sm:text-sm font-bold text-slate-900 focus:border-primary focus:ring-2 focus:ring-primary/20 outline-none"
                                    >
                                </div>
                                <button type="submit" class="w-full py-2.5 px-4 rounded-full bg-slate-900 hover:bg-slate-800 text-white text-xs font-extrabold transition cursor-pointer flex items-center justify-center gap-1.5">
                                    <i class="bi bi-calendar-check" aria-hidden="true"></i> Confirm Reschedule
                                </button>
                            </form>
                        </div>

                        <!-- Cancel Form -->
                        <div class="p-5 rounded-2xl bg-rose-50/50 border border-rose-200/80">
                            <h3 class="text-sm font-extrabold text-rose-950 mb-1">Cancel Booking</h3>
                            <p class="text-xs text-rose-800/80 mb-4">Free cancellation under our 24-hour policy. This action cannot be undone online.</p>
                            <form method="POST" action="{{ $cancelAction }}" class="space-y-3" onsubmit="return confirm('Are you sure you want to cancel booking #{{ $booking->reference }}?');">
                                @csrf
                                <div>
                                    <label for="cancellation_reason" class="block text-xs font-bold uppercase tracking-wider text-rose-900/80 mb-1.5">Reason (Optional)</label>
                                    <input
                                        type="text"
                                        id="cancellation_reason"
                                        name="cancellation_reason"
                                        maxlength="300"
                                        placeholder="e.g. Flight change, schedule adjustment"
                                        class="w-full px-4 py-2.5 rounded-xl border border-rose-200 bg-white text-xs sm:text-sm text-slate-900 focus:border-rose-500 outline-none"
                                    >
                                </div>
                                <button type="submit" class="w-full py-2.5 px-4 rounded-full bg-rose-600 hover:bg-rose-700 text-white text-xs font-extrabold transition cursor-pointer flex items-center justify-center gap-1.5">
                                    <i class="bi bi-x-circle" aria-hidden="true"></i> Cancel This Reservation
                                </button>
                            </form>
                        </div>
                    </div>
                @else
                    <div class="p-5 rounded-2xl bg-amber-50/80 border border-amber-200 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                        <div class="text-xs sm:text-sm text-amber-950 leading-relaxed">
                            <strong class="block mb-1">Your experience departs within 24 hours (Dubai time)</strong>
                            Self-service date changes and cancellations close 24 hours prior to departure so our fleet dispatch stays accurate. Please message our 24/7 Dubai Concierge on WhatsApp and our team will do our very best to help you.
                        </div>
                        <a href="{{ $waConciergeUrl }}" target="_blank" rel="noopener noreferrer" class="px-5 py-3 rounded-full bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-extrabold inline-flex items-center justify-center gap-2 shrink-0 transition shadow-xs">
                            <i class="bi bi-whatsapp text-base" aria-hidden="true"></i> Message 24/7 Concierge
                        </a>
                    </div>
                @endif
            </div>
        @endif

        <!-- Footer -->
        <div class="text-center text-[11px] text-slate-500 pt-2">
            <strong class="text-slate-700">DUNES DISCOVERY TOURISM LLC</strong> &bull; Dubai, United Arab Emirates &bull;
            24/7 Hotline: <a href="tel:{{ preg_replace('/[^0-9+]/', '', (string) $sitePhone) }}" class="font-bold text-slate-700 hover:text-primary">{{ $sitePhone }}</a> &bull; {{ $siteEmail }}
        </div>
    </div>

    <script>
        (function () {
            const checkboxes = document.querySelectorAll('.js-addon-checkbox');
            const totalEl = document.getElementById('selectedAddonsTotal');
            if (!checkboxes.length || !totalEl) return;

            function recalc() {
                let sum = 0;
                checkboxes.forEach(function (cb) {
                    if (cb.checked) {
                        sum += parseFloat(cb.getAttribute('data-line-total') || '0') || 0;
                    }
                });
                totalEl.textContent = 'AED ' + sum.toFixed(2);
            }

            checkboxes.forEach(function (cb) {
                cb.addEventListener('change', recalc);
            });
            recalc();
        })();
    </script>
</body>
</html>
