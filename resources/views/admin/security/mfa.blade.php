@extends('layouts.admin')

@section('page_title', 'Two-Factor Authentication (TOTP MFA)')

@section('content')
<div class="max-w-3xl space-y-6">
    <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-xs">
        <div class="flex items-start justify-between gap-4">
            <div>
                <h2 class="text-lg font-extrabold text-slate-900">Staff Two-Factor Authentication (RFC 6238 TOTP)</h2>
                <p class="text-xs text-slate-500 mt-1">Protect your CMS account with Google Authenticator, Authy, 1Password, or Apple Passwords.</p>
            </div>
            <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold {{ $enabled ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' }}">
                <i class="bi {{ $enabled ? 'bi-shield-fill-check' : 'bi-shield-exclamation' }}"></i>
                {{ $enabled ? 'MFA Active' : 'Not Configured' }}
            </span>
        </div>

        @if (!empty($recoveryCodes))
            <div class="mt-5 rounded-xl border border-amber-300 bg-amber-50 p-4">
                <div class="text-xs font-extrabold text-amber-900 uppercase tracking-wider mb-2">Save These One-Time Recovery Codes Now (Shown Once)</div>
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 font-mono text-xs text-slate-900">
                    @foreach ($recoveryCodes as $code)
                        <div class="rounded-lg bg-white border border-amber-200 px-2.5 py-1.5 text-center font-bold">{{ $code }}</div>
                    @endforeach
                </div>
            </div>
        @endif

        @if (! $enabled)
            <div class="mt-6 space-y-4">
                <div class="rounded-xl bg-slate-50 border border-slate-200 p-4 space-y-2">
                    <div class="text-xs font-bold text-slate-800">1. Add this setup key to your authenticator app:</div>
                    <div class="font-mono text-sm font-black tracking-widest text-primary select-all break-all">{{ $pendingSecret }}</div>
                    @if ($otpAuthUri)
                        <div class="text-[11px] text-slate-500 break-all">URI: <code>{{ $otpAuthUri }}</code></div>
                    @endif
                </div>

                <form method="POST" action="{{ route('admin.security.mfa.enable') }}" class="space-y-3">
                    @csrf
                    <div>
                        <label for="mfaCode" class="block text-xs font-bold text-slate-700 mb-1">2. Enter 6-Digit Verification Code</label>
                        <input id="mfaCode" name="code" type="text" inputmode="numeric" maxlength="6" required placeholder="123456" class="w-48 rounded-xl border border-slate-200 px-3.5 py-2 text-sm font-mono tracking-widest text-slate-900">
                        @error('code') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
                    </div>
                    <button type="submit" class="px-5 py-2.5 rounded-xl bg-primary text-white text-xs font-bold hover:bg-primary-dark transition cursor-pointer">
                        Verify &amp; Enable Two-Factor Authentication
                    </button>
                </form>
            </div>
        @else
            <div class="mt-6 pt-5 border-t border-slate-100">
                <p class="text-xs text-slate-600 mb-4">Confirmed {{ $user->two_factor_confirmed_at?->diffForHumans() }}. Enter your current password to disable MFA.</p>
                <form method="POST" action="{{ route('admin.security.mfa.disable') }}" class="flex flex-wrap items-end gap-3">
                    @csrf
                    <div>
                        <label for="current_password" class="block text-xs font-bold text-slate-700 mb-1">Current Password</label>
                        <input id="current_password" name="current_password" type="password" required class="w-64 rounded-xl border border-slate-200 px-3.5 py-2 text-xs text-slate-900">
                        @error('current_password') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
                    </div>
                    <button type="submit" class="px-4 py-2 rounded-xl border border-rose-200 bg-rose-50 text-rose-700 text-xs font-bold hover:bg-rose-100 transition cursor-pointer">
                        Disable MFA
                    </button>
                </form>
            </div>
        @endif
    </div>
</div>
@endsection
