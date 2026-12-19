<x-guest-layout>
    <p class="eyebrow">Password Help</p>
    <h2 class="mt-1.5 font-display text-[26px] font-semibold text-navy-900">Forgot your password?</h2>
    <div class="teal-rule"></div>

    <div class="mt-4 text-sm leading-relaxed text-slate-500">
        {{ __('Forgot your password? No problem. Just let us know your email address and we will email you a password reset link that will allow you to choose a new one.') }}
    </div>

    <!-- Session Status -->
    <x-auth-session-status class="mb-4 mt-4" :status="session('status')" />

    <form method="POST" action="{{ route('password.email') }}" class="mt-5">
        @csrf

        <!-- Email Address -->
        <div>
            <x-input-label for="email" :value="__('Email')" />
            <x-text-input id="email" class="block mt-1 w-full !py-3" type="email" name="email" :value="old('email')" required autofocus />
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>

        <div class="flex items-center justify-end mt-5">
            <x-primary-button class="w-full sm:w-auto">
                {{ __('Email Password Reset Link') }}
            </x-primary-button>
        </div>

        <p class="mt-5 text-center text-sm text-slate-500">
            <a href="{{ route('login') }}" class="font-semibold text-navy-900 hover:underline">Back to Sign In</a>
        </p>
    </form>
</x-guest-layout>
