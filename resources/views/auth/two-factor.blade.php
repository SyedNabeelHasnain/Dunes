<x-guest-layout>
    <div class="mb-6 text-center">
        <h1 class="text-xl font-black text-slate-900 sm:text-2xl">{{ __('Verify your sign-in') }}</h1>
        <p id="two_factor_help" class="mt-1 text-sm text-slate-600">{{ __('Enter a code from your authenticator app or one of your recovery codes.') }}</p>
    </div>

    <form method="POST" action="{{ route('login.two-factor.verify') }}" class="space-y-4">
        @csrf

        <div>
            <label for="code" class="mb-1.5 block text-sm font-bold text-slate-700">{{ __('Authenticator or recovery code') }}</label>
            <input id="code" name="code" type="text" autocomplete="one-time-code" autocapitalize="characters"
                   spellcheck="false" maxlength="14" required autofocus
                   aria-describedby="two_factor_help @error('code') two_factor_error @enderror"
                   @error('code') aria-invalid="true" @enderror
                   class="h-11 w-full rounded-xl border border-slate-300 bg-slate-50 px-4 font-mono text-sm text-slate-900 focus:border-primary focus:ring-2 focus:ring-primary/20">
            @error('code')
                <p id="two_factor_error" role="alert" class="mt-1.5 text-sm text-rose-700">{{ $message }}</p>
            @enderror
        </div>

        <button type="submit" class="flex h-11 w-full items-center justify-center rounded-xl bg-primary px-4 text-sm font-bold text-white hover:bg-primary-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary">
            {{ __('Verify and sign in') }}
        </button>

        <a href="{{ route('login') }}" class="block text-center text-sm font-semibold text-slate-600 underline hover:text-slate-900">
            {{ __('Return to sign-in') }}
        </a>
    </form>
</x-guest-layout>
