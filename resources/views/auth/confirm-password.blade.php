<x-guest-layout>
    <p class="eyebrow">Secure Area</p>
    <h2 class="mt-1.5 font-display text-[26px] font-semibold text-navy-900">Confirm your password</h2>
    <div class="teal-rule"></div>

    <div class="mt-4 text-sm leading-relaxed text-slate-500">
        {{ __('This is a secure area of the application. Please confirm your password before continuing.') }}
    </div>

    <form method="POST" action="{{ route('password.confirm') }}" class="mt-5">
        @csrf

        <!-- Password -->
        <div>
            <x-input-label for="password" :value="__('Password')" />

            <x-text-input id="password" class="block mt-1 w-full"
                            type="password"
                            name="password"
                            required autocomplete="current-password" />

            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>

        <div class="flex justify-end mt-4">
            <x-primary-button>
                {{ __('Confirm') }}
            </x-primary-button>
        </div>
    </form>
</x-guest-layout>
