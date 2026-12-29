@php
    if (!isset($popupActive)) {
        $welcomeState = app(\App\Services\FrontendLayoutDataService::class)->resolveWelcomeOfferState($settings ?? []);
        $popupActive = $welcomeState['popupActive'];
        $popupDiscount = $welcomeState['popupDiscount'];
        $popupTimerMins = $welcomeState['popupTimerMins'];
        $popupDelaySec = $welcomeState['popupDelaySec'];
        $popupScrollTrigger = $welcomeState['popupScrollTrigger'];
        $popupExitTrigger = $welcomeState['popupExitTrigger'];
        $popupHeadline = $welcomeState['popupHeadline'];
        $popupSubheadline = $welcomeState['popupSubheadline'];
    }
@endphp

@if($popupActive)
<!-- First-Time Visitor 25% Discount Voucher Modal (Tailwind v4 + Alpine.js, Lazy-mounted inner dialog) -->
<div id="welcomeOfferModal"
     x-data="{}"
     x-show="$store.modal.active === 'welcome-offer'"
     x-cloak
     style="display: none;"
     data-popup-active="1"
     data-delay-sec="{{ (int) $popupDelaySec }}"
     data-timer-mins="{{ (int) $popupTimerMins }}"
     data-enable-scroll="{{ $popupScrollTrigger ? '1' : '0' }}"
     data-enable-exit="{{ $popupExitTrigger ? '1' : '0' }}"
     class="fixed inset-0 z-50 overflow-y-auto"
     role="dialog"
     aria-modal="true"
     aria-labelledby="welcomeOfferModalTitle"
     @keydown.escape.window="if ($store.modal.active === 'welcome-offer') $store.modal.close()">

    <template x-if="$store.modal.active === 'welcome-offer'">
    <div class="contents">
        <!-- Backdrop -->
        <div class="fixed inset-0 bg-slate-950/80 backdrop-blur-sm transition-opacity z-0"
             @click="$store.modal.close()"></div>

        <!-- Modal Dialog Panel -->
        <div class="relative z-10 min-h-full flex items-center justify-center p-3 sm:p-4 text-center">
            <div class="relative z-10 w-full max-w-4xl transform overflow-hidden rounded-3xl bg-white text-start align-middle shadow-2xl transition-all border border-slate-200"
                 @click.stop>

                <!-- Luxury Orange & Gold Ambient Glow Bar -->
                <div class="h-1.5 w-full bg-gradient-to-r from-orange-500 via-amber-400 to-yellow-500"></div>

                <!-- Close Button -->
                <button type="button"
                        @click="$store.modal.close()"
                        class="w-11 h-11 rounded-full bg-slate-100 text-slate-500 hover:text-slate-800 hover:bg-slate-200 flex items-center justify-center transition-colors cursor-pointer absolute top-4 end-4 z-10"
                        id="closeWelcomeOfferBtn"
                        aria-label="{{ __('ui.common.close') }}">
                    <i class="bi bi-x-lg text-sm" aria-hidden="true"></i>
                </button>

                <div class="p-6 sm:p-8 max-h-[90vh] overflow-y-auto">
                    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 sm:gap-8 items-center">

                        <!-- Left Visual & Highlights Column -->
                        <div class="lg:col-span-5 text-center lg:text-start">
                            <div class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-orange-50 text-primary font-black text-[11px] uppercase tracking-wider mb-3">
                                <i class="bi bi-gift-fill text-amber-500" aria-hidden="true"></i>
                                <span>First-Time Guest Special</span>
                            </div>

                            <p id="welcomeOfferModalTitle" class="text-2xl sm:text-3xl font-black text-slate-900 leading-tight mb-2 tracking-tight">
                                {{ $popupHeadline }}
                            </p>

                            <p class="text-slate-500 text-xs sm:text-sm leading-relaxed mb-4">
                                {{ $popupSubheadline }}
                            </p>

                            <!-- Trust Pillars -->
                            <div class="space-y-2 mb-6 text-start">
                                <div class="flex items-center gap-2 text-xs font-bold text-slate-800">
                                    <i class="bi bi-shield-check text-emerald-500 text-base" aria-hidden="true"></i>
                                    <span>100% Free 24h Cancellation</span>
                                </div>
                                <div class="flex items-center gap-2 text-xs font-bold text-slate-800">
                                    <i class="bi bi-patch-check-fill text-primary text-base" aria-hidden="true"></i>
                                    <span>DTCM Licensed Desert Marshals</span>
                                </div>
                                <div class="flex items-center gap-2 text-xs font-bold text-slate-800">
                                    <i class="bi bi-stars text-amber-500 text-base" aria-hidden="true"></i>
                                    <span>5-Star Halal Gourmet Dining</span>
                                </div>
                                <div class="flex items-center gap-2 text-xs font-bold text-slate-800">
                                    <i class="bi bi-cash-coin text-sky-500 text-base" aria-hidden="true"></i>
                                    <span>Zero-Deposit Cash on Pickup</span>
                                </div>
                            </div>

                            <!-- Session Countdown Box -->
                            <div class="p-3.5 rounded-2xl text-center bg-orange-50/70 border border-orange-200/80">
                                <span class="text-[10px] uppercase font-black text-slate-500 tracking-wider block mb-0.5">Session Offer Expires In</span>
                                <div class="text-2xl font-black text-primary font-mono tracking-widest" id="welcomeOfferCountdown">{{ sprintf('%02d', $popupTimerMins) }}:00</div>
                            </div>
                        </div>

                        <!-- Right Form / Success Column -->
                        <div class="lg:col-span-7">
                            <div class="p-5 sm:p-6 rounded-2xl bg-slate-50 border border-slate-200/80 shadow-xs">

                                <!-- STATE 1: Lead Capture Form -->
                                <div id="welcomeOfferFormState">
                                    <div class="text-center mb-5">
                                        <p class="font-extrabold text-slate-900 text-lg mb-1">Claim Your Voucher</p>
                                        <p class="text-slate-500 text-xs">Enter your details to receive your exclusive {{ (int)$popupDiscount }}% promo voucher instantly.</p>
                                    </div>

                                    <form id="welcomeOfferForm" class="space-y-3.5">
                                        @csrf
                                        <!-- Invisible anti-bot honeypot traps -->
                                        <div style="position:absolute;left:-9999px;top:-9999px;width:1px;height:1px;overflow:hidden;opacity:0;pointer-events:none;" aria-hidden="true">
                                            <input type="text" id="welcomeWebsiteUrl" name="website_url" value="" tabindex="-1" autocomplete="new-password" aria-hidden="true">
                                            <input type="text" id="welcomeCompanyFax" name="company_fax" value="" tabindex="-1" autocomplete="new-password" aria-hidden="true">
                                        </div>
                                        <div>
                                            <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1" for="welcomeName">{{ __('ui.booking.name') }} <span class="text-red-500">*</span></label>
                                            <div class="relative rounded-xl shadow-2xs overflow-hidden border border-slate-200 bg-white focus-within:border-primary focus-within:ring-2 focus-within:ring-primary/20 transition-all">
                                                <span class="absolute start-3.5 top-1/2 -translate-y-1/2 text-primary"><i class="bi bi-person-fill" aria-hidden="true"></i></span>
                                                <input type="text" maxlength="80" class="w-full ps-10 pe-3 py-2.5 bg-transparent text-base sm:text-sm font-semibold text-slate-800 border-0 focus:outline-none placeholder:text-slate-400" id="welcomeName" name="name" placeholder="{{ __('ui.booking.name_placeholder') }}" required autocomplete="name">
                                            </div>
                                        </div>

                                        <div>
                                            <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1" for="welcomeEmail">{{ __('ui.booking.email') }} <span class="text-red-500">*</span></label>
                                            <div class="relative rounded-xl shadow-2xs overflow-hidden border border-slate-200 bg-white focus-within:border-primary focus-within:ring-2 focus-within:ring-primary/20 transition-all">
                                                <span class="absolute start-3.5 top-1/2 -translate-y-1/2 text-primary"><i class="bi bi-envelope-fill" aria-hidden="true"></i></span>
                                                <input type="email" class="w-full ps-10 pe-3 py-2.5 bg-transparent text-base sm:text-sm font-semibold text-slate-800 border-0 focus:outline-none placeholder:text-slate-400" id="welcomeEmail" name="email" placeholder="{{ __('ui.booking.email_placeholder') }}" required autocomplete="email">
                                            </div>
                                        </div>

                                        <div>
                                            <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1" for="welcomePhone"><i class="bi bi-whatsapp text-emerald-500 me-1" aria-hidden="true"></i>{{ __('ui.booking.phone') }} <span class="text-red-500">*</span></label>
                                            <div class="welcome-phone-field rounded-xl shadow-2xs bg-white border border-slate-200 focus-within:border-primary focus-within:ring-2 focus-within:ring-primary/20 transition-all relative">
                                                <input type="tel" class="w-full py-2.5 px-3 bg-transparent text-base sm:text-sm font-semibold text-slate-800 border-0 focus:outline-none placeholder:text-slate-400" id="welcomePhone" name="phone" placeholder="{{ __('ui.booking.phone_placeholder') }}" required autocomplete="tel">
                                            </div>
                                            <small class="text-slate-500 block mt-1 text-[11px]"><i class="bi bi-shield-check text-emerald-500 me-1" aria-hidden="true"></i>Voucher sent via Email & WhatsApp.</small>
                                        </div>

                                        <div class="p-2.5 rounded-xl bg-red-50 text-red-700 text-xs border border-red-200 hidden" id="welcomeOfferError"></div>

                                        <button type="submit" class="w-full py-3.5 min-h-[44px] rounded-full bg-gradient-to-r from-orange-500 to-amber-500 hover:from-orange-600 hover:to-amber-600 text-white font-extrabold text-sm shadow-md transition-all cursor-pointer flex items-center justify-center gap-2" id="claimOfferSubmitBtn">
                                            <span>Claim My {{ (int)$popupDiscount }}% Discount</span>
                                            <i class="bi bi-arrow-right rtl:rotate-180" aria-hidden="true"></i>
                                        </button>

                                        <div class="text-center text-slate-500 text-[11px]">
                                            <i class="bi bi-lock-fill me-1" aria-hidden="true"></i> 100% Privacy. Single-use voucher valid for 24h.
                                        </div>
                                    </form>
                                </div>

                                <!-- STATE 2: Success & Instant 1-Click Booking -->
                                <div id="welcomeOfferSuccessState" class="hidden text-center py-2">
                                    <div class="w-14 h-14 rounded-full bg-emerald-500 text-white flex items-center justify-center mx-auto mb-3 shadow-lg shadow-emerald-500/20 text-2xl font-bold">
                                        <i class="bi bi-check-lg" aria-hidden="true"></i>
                                    </div>
                                    <p class="font-black text-slate-900 text-xl mb-1">{{ (int)$popupDiscount }}% Discount Unlocked!</p>
                                    <p class="text-slate-500 text-xs mb-4">Your personalized promo voucher is generated and ready to apply.</p>

                                    <!-- Golden Ticket Display -->
                                    <div class="p-4 rounded-2xl text-white mb-4 relative shadow-lg bg-gradient-to-br from-slate-900 to-slate-950 border-2 border-dashed border-orange-500">
                                        <span class="text-[10px] uppercase font-bold text-amber-400 tracking-widest block mb-1">Your Exclusive Promo Code</span>
                                        <div class="text-2xl sm:text-3xl font-black font-mono text-white my-2 tracking-widest" id="generatedVoucherCode">FIRST25-XXXXX</div>
                                        <button type="button" class="px-4 py-2 min-h-[44px] rounded-full bg-white hover:bg-slate-100 text-slate-900 text-xs font-bold transition-colors cursor-pointer inline-flex items-center justify-center gap-1.5" id="copyVoucherBtn">
                                            <i class="bi bi-clipboard" aria-hidden="true"></i> <span>Copy Code</span>
                                        </button>
                                    </div>

                                    <button type="button" class="w-full py-3.5 min-h-[44px] rounded-full bg-gradient-to-r from-orange-500 to-amber-500 hover:from-orange-600 hover:to-amber-600 text-white font-extrabold text-sm shadow-md transition-all cursor-pointer flex items-center justify-center gap-2 mb-2" id="applyVoucherAndBookBtn">
                                        <i class="bi bi-cart-check-fill" aria-hidden="true"></i>
                                        <span>Apply {{ (int)$popupDiscount }}% OFF & Book Safari Now</span>
                                    </button>

                                    <small class="text-slate-500 block mt-2 text-[11px]">
                                        A copy has also been sent to your email address.
                                    </small>
                                </div>

                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    </template>
</div>
<!-- Floating Persistent Voucher Reminder Pill (Appears when claimed) -->
<div id="welcomeFloatingPill"
     class="hidden fixed bottom-[calc(4.5rem+env(safe-area-inset-bottom))] start-4 sm:bottom-6 sm:start-6 z-40 mb-safe items-center gap-2 p-2 px-3.5 rounded-full bg-slate-950/95 text-white border border-orange-500/50 shadow-2xl backdrop-blur-md cursor-pointer hover:scale-105 transition-all">
    <span class="px-2 py-0.5 rounded-full bg-amber-400 text-slate-950 font-black text-xs">{{ (int)$popupDiscount }}% OFF</span>
    <span class="text-xs font-bold font-mono text-white" id="floatingPillCode">FIRST25-OFF</span>
    <span class="text-xs text-slate-300 font-mono hidden sm:inline" id="floatingPillTimer">{{ sprintf('%02d', $popupTimerMins) }}:00</span>
    <button type="button" class="px-3.5 py-2 min-h-[44px] rounded-full bg-primary hover:bg-primary-dark text-white font-bold text-xs transition-colors ms-1 cursor-pointer flex items-center justify-center">
        Apply
    </button>
</div>
@endif
