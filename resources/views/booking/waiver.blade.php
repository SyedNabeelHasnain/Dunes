<!DOCTYPE html>
<html lang="{{ app()->getLocale() ?: 'en' }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="{{ $pageRobots ?? 'noindex, nofollow' }}">
    <title>Digital Safety Waiver #{{ $booking->reference }} - Dunes Discovery Tourism</title>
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
        #signaturePadCanvas {
            touch-action: none;
            cursor: crosshair;
        }
    </style>
</head>
<body class="p-4 sm:p-6 lg:p-8 pb-16">

    @php
        $waPhone = preg_replace('/[^0-9]/', '', (string) ($settings['site_whatsapp'] ?? '971502456056'));
        $sitePhone = $settings['site_phone'] ?? '+971 50 245 6056';
        $manageUrl = \Illuminate\Support\Facades\Route::has('booking.manage.show')
            ? route('booking.manage.show', ['reference' => $booking->reference, 'token' => $manageToken])
            : url('/manage-booking/' . rawurlencode($booking->reference) . '/' . $manageToken);
        $storeUrl = \Illuminate\Support\Facades\Route::has('booking.waiver.store')
            ? route('booking.waiver.store', ['reference' => $booking->reference, 'token' => $token])
            : url('/booking/' . rawurlencode($booking->reference) . '/waiver/' . $token);
        $voucherUrl = \Illuminate\Support\Facades\Route::has('booking.voucher')
            ? route('booking.voucher', ['reference' => $booking->reference])
            : url('/booking/' . rawurlencode($booking->reference) . '/voucher');
        $ticketPdfUrl = \Illuminate\Support\Facades\Route::has('booking.ticket.pdf')
            ? route('booking.ticket.pdf', ['reference' => $booking->reference])
            : url('/booking/' . rawurlencode($booking->reference) . '/ticket-pdf');
        $policyUrl = \Illuminate\Support\Facades\Route::has('safety.waiver')
            ? route('safety.waiver')
            : url('/safety-liability-waiver');
        $defaultParticipant = old('participant_name', $signedCount === 0 ? $booking->name : '');
        $defaultSignatureName = old('signature_name', $signedCount === 0 ? $booking->name : '');
        $defaultPhone = old('emergency_phone', $booking->phone);
        $isMinorChecked = (bool) old('is_minor', false);
    @endphp

    <!-- Top Nav -->
    <div class="max-w-3xl mx-auto flex justify-between items-center flex-wrap gap-3 mb-6">
        <a href="{{ $manageUrl }}" class="bg-white hover:bg-slate-50 border border-slate-200 text-slate-800 text-xs sm:text-sm font-bold rounded-full px-4 py-2 shadow-xs inline-flex items-center gap-1.5 transition">
            <i class="bi bi-arrow-left text-primary" aria-hidden="true"></i> Manage My Booking
        </a>
        <a href="https://wa.me/{{ $waPhone }}?text={{ urlencode('Hello Dunes Discovery! Question about the safety waiver for booking #' . $booking->reference) }}" target="_blank" rel="noopener noreferrer" class="bg-emerald-600 hover:bg-emerald-700 text-white text-xs sm:text-sm font-bold rounded-full px-4 py-2 shadow-xs inline-flex items-center gap-1.5 transition">
            <i class="bi bi-whatsapp" aria-hidden="true"></i> Concierge Help
        </a>
    </div>

    <div class="max-w-3xl mx-auto space-y-6">

        <!-- Header Card -->
        <div class="bg-white rounded-3xl shadow-xl border border-slate-200 overflow-hidden">
            <div class="bg-slate-900 text-white p-6 sm:p-7 relative">
                <div class="flex flex-col sm:flex-row justify-between sm:items-center gap-4">
                    <div>
                        <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-amber-400/15 text-amber-400 border border-amber-400/30 text-[10px] font-extrabold uppercase tracking-wider mb-2">
                            <i class="bi bi-shield-check" aria-hidden="true"></i> DTCM Off-Road Safety Compliance
                        </span>
                        <h1 class="text-xl sm:text-2xl font-black text-white tracking-tight mb-1">Digital Liability &amp; Safety e-Waiver</h1>
                        <p class="text-slate-300 text-xs sm:text-sm mb-0">
                            {{ $booking->tour_name }} &bull; {{ $booking->tour_date ? $booking->tour_date->format('l, F j, Y') : 'Scheduled Tour' }}
                        </p>
                    </div>
                    <div class="text-start sm:text-end shrink-0">
                        <span class="inline-block bg-white/10 border border-white/20 text-amber-400 font-mono text-sm font-extrabold px-3 py-1 rounded-xl">
                            #{{ $booking->reference }}
                        </span>
                        <div class="mt-2">
                            <span class="inline-block px-2.5 py-0.5 rounded-full text-[11px] font-bold {{ $signedCount >= $totalGuests ? 'bg-emerald-500/20 text-emerald-300 border border-emerald-500/30' : 'bg-amber-500/20 text-amber-300 border border-amber-500/30' }}">
                                {{ $signedCount }} / {{ $totalGuests }} Guest{{ $totalGuests > 1 ? 's' : '' }} Signed
                            </span>
                        </div>
                    </div>
                </div>
                <div class="absolute bottom-0 inset-x-0 h-1 bg-gradient-to-r from-primary via-amber-400 to-primary"></div>
            </div>

            <!-- Flash Confirmation & QR Boarding Pass Preview -->
            @if (session('success') || $signedCount > 0)
                <div class="p-6 bg-emerald-50/70 border-b border-emerald-200">
                    @if (session('success'))
                        <div class="flex items-start gap-2.5 text-emerald-950 text-xs sm:text-sm font-bold mb-4">
                            <i class="bi bi-check-circle-fill text-emerald-600 text-lg mt-0.5 shrink-0" aria-hidden="true"></i>
                            <span>{{ session('success') }}</span>
                        </div>
                    @endif

                    <div class="bg-white rounded-2xl p-4 sm:p-5 border border-emerald-200 flex flex-col sm:flex-row items-center justify-between gap-4 shadow-2xs">
                        <div class="flex items-center gap-4">
                            @if (! empty($boardingQrUrl))
                                <img src="{{ $boardingQrUrl }}" width="112" height="112" class="w-28 h-28 rounded-xl border border-slate-200 p-1.5 bg-white shrink-0" alt="Express Boarding QR Pass">
                            @endif
                            <div>
                                <span class="text-[10px] font-extrabold uppercase tracking-wider text-emerald-700 block mb-0.5">Express 4x4 QR Boarding Pass Ready</span>
                                <h2 class="text-sm sm:text-base font-black text-slate-900 mb-1">Show this QR to your Safari Captain</h2>
                                <p class="text-xs text-slate-600 mb-2">
                                    Waivers signed: <strong>{{ $signedCount }} / {{ $totalGuests }}</strong>
                                    @if ($booking->boarding_token)
                                        &bull; Code: <span class="font-mono font-bold text-slate-800">{{ substr($booking->boarding_token, 0, 10) }}</span>
                                    @endif
                                </p>
                                <div class="flex flex-wrap gap-2">
                                    <a href="{{ $ticketPdfUrl }}" class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-full bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold transition">
                                        <i class="bi bi-file-earmark-arrow-down" aria-hidden="true"></i> PDF Ticket
                                    </a>
                                    <a href="{{ $voucherUrl }}" class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-full bg-white hover:bg-slate-50 border border-slate-300 text-slate-800 text-xs font-bold transition">
                                        <i class="bi bi-qr-code" aria-hidden="true"></i> Full Voucher
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            @endif

            <!-- Existing Signed Participants -->
            @if ($booking->waivers->count() > 0)
                <div class="p-6 border-b border-slate-200 bg-slate-50/50">
                    <h2 class="text-xs font-extrabold uppercase tracking-wider text-slate-500 mb-3 flex items-center gap-1.5">
                        <i class="bi bi-patch-check-fill text-emerald-600" aria-hidden="true"></i>
                        Signed Participant Waivers ({{ $booking->waivers->count() }})
                    </h2>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        @foreach ($booking->waivers as $w)
                            <div class="p-4 rounded-2xl bg-white border border-slate-200 shadow-2xs space-y-2">
                                <div class="flex items-start justify-between gap-2">
                                    <div>
                                        <strong class="text-sm font-extrabold text-slate-900 block">{{ $w->participant_name }}</strong>
                                        @if ($w->is_minor)
                                            <span class="inline-block text-[10px] font-bold px-2 py-0.5 rounded-full bg-sky-50 text-sky-700 border border-sky-200 mt-0.5">
                                                Minor &bull; Guardian: {{ $w->guardian_name }}
                                            </span>
                                        @endif
                                    </div>
                                    <span class="px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200 text-[10px] font-bold shrink-0">Verified</span>
                                </div>

                                @if (! empty($w->signature_svg))
                                    <div class="h-14 rounded-xl bg-slate-50 border border-slate-100 p-1.5 overflow-hidden">
                                        {!! $w->signature_svg !!}
                                    </div>
                                @endif

                                <div class="text-[11px] text-slate-500 flex items-center justify-between gap-2 pt-1 border-t border-slate-100">
                                    <span>Signed by <strong class="text-slate-700">{{ $w->signature_name }}</strong></span>
                                    <span class="font-mono text-[10px]" title="SHA-256 Tamper-Evident Audit Hash">{{ substr($w->waiver_hash, 0, 12) }}</span>
                                </div>
                                <div class="text-[10px] text-slate-400">
                                    {{ $w->signed_at ? $w->signed_at->timezone('Asia/Dubai')->format('M j, Y g:i A') . ' GST' : '' }}
                                    &bull; Emergency: {{ $w->emergency_phone }}
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            <!-- Digital Signature Form -->
            <div class="p-6 sm:p-8">
                <div class="mb-5">
                    <h2 class="text-base sm:text-lg font-extrabold text-slate-900 mb-1">
                        {{ $signedCount > 0 ? 'Sign Waiver for Another Participant' : 'Complete Your Safety & Liability Waiver' }}
                    </h2>
                    <p class="text-xs text-slate-500 mb-0">
                        Each adult guest (or legal guardian for minors under 18) should complete this tamper-evident digital acknowledgement prior to off-road desert departure.
                    </p>
                </div>

                @if ($errors->any())
                    <div class="mb-5 p-4 rounded-2xl bg-rose-50 border border-rose-200 text-rose-800 text-xs flex items-start gap-2.5" role="alert">
                        <i class="bi bi-exclamation-triangle-fill text-rose-600 text-base mt-0.5 shrink-0" aria-hidden="true"></i>
                        <ul class="list-disc ps-4 mb-0 space-y-0.5">
                            @foreach ($errors->all() as $err)
                                <li>{{ $err }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <form method="POST" action="{{ $storeUrl }}" id="waiverForm" class="space-y-5">
                    @csrf

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="participant_name" class="block text-xs font-extrabold uppercase tracking-wider text-slate-600 mb-1.5">
                                Participant Full Name <span class="text-rose-500">*</span>
                            </label>
                            <input
                                type="text"
                                id="participant_name"
                                name="participant_name"
                                value="{{ $defaultParticipant }}"
                                required
                                maxlength="190"
                                placeholder="Full name as on ID / Passport"
                                class="w-full px-4 py-3 rounded-xl border border-slate-300 text-sm font-semibold text-slate-900 focus:border-primary focus:ring-2 focus:ring-primary/20 outline-none transition"
                            >
                        </div>

                        <div>
                            <label for="emergency_phone" class="block text-xs font-extrabold uppercase tracking-wider text-slate-600 mb-1.5">
                                Emergency Contact Phone <span class="text-rose-500">*</span>
                            </label>
                            <input
                                type="tel"
                                id="emergency_phone"
                                name="emergency_phone"
                                value="{{ $defaultPhone }}"
                                required
                                maxlength="50"
                                placeholder="+971 50 000 0000"
                                class="w-full px-4 py-3 rounded-xl border border-slate-300 text-sm font-semibold font-mono text-slate-900 focus:border-primary focus:ring-2 focus:ring-primary/20 outline-none transition"
                            >
                        </div>
                    </div>

                    <!-- Minor Toggle -->
                    <div class="p-4 rounded-2xl bg-slate-50 border border-slate-200 space-y-3">
                        <label class="flex items-center gap-3 cursor-pointer">
                            <input
                                type="checkbox"
                                id="is_minor"
                                name="is_minor"
                                value="1"
                                {{ $isMinorChecked ? 'checked' : '' }}
                                class="w-4 h-4 rounded border-slate-300 text-primary focus:ring-primary cursor-pointer"
                            >
                            <span class="text-xs sm:text-sm font-bold text-slate-800">
                                This participant is a minor (under 18 years old) — I am signing as Parent / Legal Guardian
                            </span>
                        </label>

                        <div id="guardianFieldWrap" class="{{ $isMinorChecked ? '' : 'hidden' }} pt-2 border-t border-slate-200">
                            <label for="guardian_name" class="block text-xs font-extrabold uppercase tracking-wider text-slate-600 mb-1.5">
                                Parent / Legal Guardian Full Name <span class="text-rose-500">*</span>
                            </label>
                            <input
                                type="text"
                                id="guardian_name"
                                name="guardian_name"
                                value="{{ old('guardian_name') }}"
                                {{ $isMinorChecked ? 'required' : '' }}
                                maxlength="190"
                                placeholder="Full legal name of parent or guardian"
                                class="w-full px-4 py-2.5 rounded-xl border border-slate-300 bg-white text-sm font-semibold text-slate-900 focus:border-primary focus:ring-2 focus:ring-primary/20 outline-none"
                            >
                        </div>
                    </div>

                    <!-- Safety Advisory Box -->
                    <div class="p-4 rounded-2xl bg-amber-50/80 border border-amber-200 text-xs text-amber-950 space-y-2 leading-relaxed">
                        <strong class="block uppercase tracking-wider text-[11px] flex items-center gap-1.5">
                            <i class="bi bi-exclamation-diamond-fill text-amber-600" aria-hidden="true"></i>
                            Off-Road Desert Safari &amp; Adventure Safety Terms
                        </strong>
                        <ul class="list-disc ps-4 space-y-1 mb-1">
                            <li>4x4 dune bashing, quad biking, dune buggy driving, camel riding, and sandboarding involve inherent outdoor &amp; off-road risks.</li>
                            <li>Seatbelts must remain fastened at all times inside 4x4 safari vehicles; helmets &amp; goggles must be worn for quad bikes and dune buggies.</li>
                            <li>Guests who are pregnant, have back/neck/spinal injuries, recent surgeries, or serious heart conditions must notify the Safari Captain to arrange a gentle direct camp transfer.</li>
                            <li>Participants agree to follow all safety instructions from DTCM-licensed Dunes Discovery Tourism staff and desert marshals.</li>
                        </ul>
                        <a href="{{ $policyUrl }}" target="_blank" rel="noopener noreferrer" class="font-bold text-primary hover:underline inline-flex items-center gap-1">
                            Read full Safety &amp; Liability Waiver Policy <i class="bi bi-box-arrow-up-right text-[10px]" aria-hidden="true"></i>
                        </a>
                    </div>

                    <!-- Mandatory Checkboxes -->
                    <div class="space-y-3">
                        <label class="flex items-start gap-3 p-3.5 rounded-2xl border border-slate-200 hover:border-primary/40 transition cursor-pointer">
                            <input
                                type="checkbox"
                                name="medical_fitness_confirmed"
                                value="1"
                                {{ old('medical_fitness_confirmed') ? 'checked' : '' }}
                                required
                                class="mt-0.5 w-4 h-4 rounded border-slate-300 text-primary focus:ring-primary shrink-0 cursor-pointer"
                            >
                            <span class="text-xs text-slate-700 leading-relaxed">
                                <strong class="text-slate-900">Medical &amp; Physical Fitness Confirmation:</strong> I confirm that the participant is physically fit for desert safari activities (no undisclosed pregnancy or severe back, neck, or cardiac condition), or I will request a gentle scenic transfer prior to dune bashing.
                            </span>
                        </label>

                        <label class="flex items-start gap-3 p-3.5 rounded-2xl border border-slate-200 hover:border-primary/40 transition cursor-pointer">
                            <input
                                type="checkbox"
                                name="liability_accepted"
                                value="1"
                                {{ old('liability_accepted') ? 'checked' : '' }}
                                required
                                class="mt-0.5 w-4 h-4 rounded border-slate-300 text-primary focus:ring-primary shrink-0 cursor-pointer"
                            >
                            <span class="text-xs text-slate-700 leading-relaxed">
                                <strong class="text-slate-900">Off-Road Liability Acceptance:</strong> I have read and accept the Dunes Discovery Tourism LLC off-road desert safari safety guidelines, assumption of risk, and release of liability in accordance with UAE law.
                            </span>
                        </label>
                    </div>

                    <!-- Interactive HTML5 Signature Pad -->
                    <div>
                        <div class="flex items-center justify-between gap-2 mb-1.5">
                            <label class="block text-xs font-extrabold uppercase tracking-wider text-slate-600">
                                Draw Your Signature (Touch or Mouse)
                            </label>
                            <div class="flex items-center gap-2">
                                <button type="button" id="undoSigBtn" class="text-[11px] font-bold text-slate-600 hover:text-slate-900 px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 transition cursor-pointer">
                                    <i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i> Undo
                                </button>
                                <button type="button" id="clearSigBtn" class="text-[11px] font-bold text-rose-600 hover:text-rose-800 px-2.5 py-1 rounded-lg bg-rose-50 hover:bg-rose-100 transition cursor-pointer">
                                    <i class="bi bi-eraser" aria-hidden="true"></i> Clear
                                </button>
                            </div>
                        </div>

                        <div class="relative rounded-2xl border-2 border-dashed border-slate-300 bg-slate-50/70 overflow-hidden">
                            <canvas id="signaturePadCanvas" class="w-full h-40 block"></canvas>
                            <div id="sigPlaceholder" class="pointer-events-none absolute inset-0 flex flex-col items-center justify-center text-slate-400 text-xs">
                                <i class="bi bi-vector-pen text-lg mb-1" aria-hidden="true"></i>
                                <span>Sign here with your finger, stylus, or mouse</span>
                            </div>
                        </div>
                        <input type="hidden" name="signature_svg" id="signatureSvgInput" value="">
                    </div>

                    <!-- Typed Legal Name Signature -->
                    <div>
                        <label for="signature_name" class="block text-xs font-extrabold uppercase tracking-wider text-slate-600 mb-1.5">
                            Typed Legal Signature Name <span class="text-rose-500">*</span>
                        </label>
                        <input
                            type="text"
                            id="signature_name"
                            name="signature_name"
                            value="{{ $defaultSignatureName }}"
                            required
                            maxlength="190"
                            placeholder="Type your full legal name to sign"
                            class="w-full px-4 py-3 rounded-xl border border-slate-300 text-sm font-bold text-slate-900 focus:border-primary focus:ring-2 focus:ring-primary/20 outline-none transition"
                        >
                        <p class="text-[11px] text-slate-500 mt-1 mb-0">
                            A cryptographic SHA-256 tamper-evident audit hash, timestamp, and IP record are stored upon submission.
                        </p>
                    </div>

                    <button type="submit" class="w-full py-3.5 px-6 rounded-full bg-primary hover:bg-primary-dark text-white font-extrabold text-sm shadow-md hover:shadow-lg transition-all flex items-center justify-center gap-2 cursor-pointer">
                        <i class="bi bi-shield-fill-check text-base" aria-hidden="true"></i>
                        <span>Sign Digital Safety Waiver &amp; Unlock QR Pass</span>
                    </button>
                </form>
            </div>
        </div>

        <div class="text-center text-[11px] text-slate-500">
            <strong class="text-slate-700">DUNES DISCOVERY TOURISM LLC</strong> &bull; 24/7 Operations Hotline: <a href="tel:{{ preg_replace('/[^0-9+]/', '', (string) $sitePhone) }}" class="font-bold text-slate-700">{{ $sitePhone }}</a>
        </div>
    </div>

    <script>
        (function () {
            // Minor toggle -> Guardian Name required
            const minorCb = document.getElementById('is_minor');
            const guardianWrap = document.getElementById('guardianFieldWrap');
            const guardianInput = document.getElementById('guardian_name');
            if (minorCb && guardianWrap && guardianInput) {
                minorCb.addEventListener('change', function () {
                    const checked = minorCb.checked;
                    guardianWrap.classList.toggle('hidden', !checked);
                    guardianInput.required = checked;
                });
            }

            // HTML5 Signature Pad exporting compact SVG
            const canvas = document.getElementById('signaturePadCanvas');
            const svgInput = document.getElementById('signatureSvgInput');
            const placeholder = document.getElementById('sigPlaceholder');
            const clearBtn = document.getElementById('clearSigBtn');
            const undoBtn = document.getElementById('undoSigBtn');
            const form = document.getElementById('waiverForm');

            if (!canvas || !svgInput) return;

            const ctx = canvas.getContext('2d');
            const VIEW_W = 500;
            const VIEW_H = 160;
            let strokes = [];
            let currentStroke = null;
            let isDrawing = false;

            function resizeCanvas() {
                const rect = canvas.getBoundingClientRect();
                const dpr = Math.max(1, window.devicePixelRatio || 1);
                canvas.width = Math.max(1, Math.round(rect.width * dpr));
                canvas.height = Math.max(1, Math.round(rect.height * dpr));
                ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
                redraw();
            }

            function getPoint(evt) {
                const rect = canvas.getBoundingClientRect();
                const x = Math.max(0, Math.min(rect.width, evt.clientX - rect.left));
                const y = Math.max(0, Math.min(rect.height, evt.clientY - rect.top));
                return {
                    x: Math.round((x / Math.max(1, rect.width)) * VIEW_W * 10) / 10,
                    y: Math.round((y / Math.max(1, rect.height)) * VIEW_H * 10) / 10
                };
            }

            function redraw() {
                const rect = canvas.getBoundingClientRect();
                ctx.clearRect(0, 0, rect.width, rect.height);
                ctx.strokeStyle = '#0f172a';
                ctx.lineWidth = 2.4;
                ctx.lineCap = 'round';
                ctx.lineJoin = 'round';

                const scaleX = rect.width / VIEW_W;
                const scaleY = rect.height / VIEW_H;

                strokes.forEach(function (pts) {
                    if (!pts.length) return;
                    ctx.beginPath();
                    ctx.moveTo(pts[0].x * scaleX, pts[0].y * scaleY);
                    for (let i = 1; i < pts.length; i++) {
                        ctx.lineTo(pts[i].x * scaleX, pts[i].y * scaleY);
                    }
                    if (pts.length === 1) {
                        ctx.lineTo(pts[0].x * scaleX + 0.5, pts[0].y * scaleY + 0.5);
                    }
                    ctx.stroke();
                });

                if (placeholder) {
                    placeholder.classList.toggle('hidden', strokes.length > 0);
                }
            }

            function buildSvg() {
                if (!strokes.length) {
                    svgInput.value = '';
                    return;
                }
                const paths = strokes
                    .filter(function (pts) { return pts.length > 0; })
                    .map(function (pts) {
                        const cmds = ['M' + pts[0].x + ' ' + pts[0].y];
                        for (let i = 1; i < pts.length; i++) {
                            cmds.push('L' + pts[i].x + ' ' + pts[i].y);
                        }
                        if (pts.length === 1) {
                            cmds.push('L' + (pts[0].x + 0.5) + ' ' + (pts[0].y + 0.5));
                        }
                        return '<path d="' + cmds.join(' ') + '" fill="none" stroke="#0f172a" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/>';
                    });
                svgInput.value = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' + VIEW_W + ' ' + VIEW_H + '">' + paths.join('') + '</svg>';
            }

            canvas.addEventListener('pointerdown', function (evt) {
                evt.preventDefault();
                canvas.setPointerCapture(evt.pointerId);
                isDrawing = true;
                currentStroke = [getPoint(evt)];
                strokes.push(currentStroke);
                redraw();
            });

            canvas.addEventListener('pointermove', function (evt) {
                if (!isDrawing || !currentStroke) return;
                evt.preventDefault();
                const pt = getPoint(evt);
                const prev = currentStroke[currentStroke.length - 1];
                if (!prev || Math.hypot(pt.x - prev.x, pt.y - prev.y) >= 1.5) {
                    currentStroke.push(pt);
                    redraw();
                }
            });

            function endStroke() {
                if (!isDrawing) return;
                isDrawing = false;
                currentStroke = null;
                buildSvg();
            }

            canvas.addEventListener('pointerup', endStroke);
            canvas.addEventListener('pointercancel', endStroke);

            if (clearBtn) {
                clearBtn.addEventListener('click', function () {
                    strokes = [];
                    currentStroke = null;
                    redraw();
                    buildSvg();
                });
            }

            if (undoBtn) {
                undoBtn.addEventListener('click', function () {
                    strokes.pop();
                    redraw();
                    buildSvg();
                });
            }

            if (form) {
                form.addEventListener('submit', function () {
                    buildSvg();
                });
            }

            window.addEventListener('resize', resizeCanvas);
            resizeCanvas();
        })();
    </script>
</body>
</html>
