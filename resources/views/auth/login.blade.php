<x-guest-layout>
    <p class="eyebrow">Welcome back</p>
    <h2 class="mt-1.5 font-display text-[26px] font-semibold text-navy-900">Sign in to continue</h2>
    <div class="teal-rule"></div>
    <p class="mt-2.5 text-sm text-slate-500">Sign in to the {{ \App\Models\Setting::get('hospital_name') }} management system.</p>

    <x-auth-session-status class="mt-3" :status="session('status')" />

    <form method="POST" action="{{ route('login') }}" class="mt-5" x-data="{ show: false }">
        @csrf

        <div>
            <label for="email" class="hms-label">Email Address</label>
            <div class="relative">
                <span class="pointer-events-none absolute inset-y-0 left-3.5 flex items-center text-slate-400"><x-icon name="mail" class="h-5 w-5" /></span>
                <input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username"
                       placeholder="you@hospital.pk" class="hms-input !rounded-xl !py-3 pl-11">
            </div>
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>

        <div class="mt-4">
            <label for="password" class="hms-label">Password</label>
            <div class="relative">
                <span class="pointer-events-none absolute inset-y-0 left-3.5 flex items-center text-slate-400"><x-icon name="key-round" class="h-5 w-5" /></span>
                <input id="password" :type="show ? 'text' : 'password'" name="password" required autocomplete="current-password"
                       placeholder="Enter your password" class="hms-input !rounded-xl !py-3 pl-11 pr-11">
                <button type="button" @click="show = !show" class="absolute inset-y-0 right-2 flex w-9 items-center justify-center rounded-full text-slate-400 transition hover:bg-navy-50 hover:text-navy-900" tabindex="-1" aria-label="Show or hide password">
                    <span x-show="!show"><x-icon name="eye" class="h-5 w-5" /></span>
                    <span x-show="show" x-cloak><x-icon name="x" class="h-5 w-5" /></span>
                </button>
            </div>
            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>

        <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
            <label for="remember_me" class="inline-flex cursor-pointer items-center gap-2 text-sm text-slate-600">
                <input id="remember_me" type="checkbox" name="remember" class="h-4 w-4 rounded border-slate-300 text-tealmed-600 focus:ring-tealmed-600">
                Remember me
            </label>
            @if (Route::has('password.request'))
                <a href="{{ route('password.request') }}" class="text-sm font-semibold text-tealmed-600 hover:underline">Forgot password?</a>
            @endif
        </div>

        <button type="submit" class="btn-primary mt-5 w-full !py-3 text-[15px]">
            Sign In <x-icon name="arrow-right" class="h-5 w-5" />
        </button>

        <p class="mt-4 text-center text-[13px] text-slate-400">Staff &amp; patient portal access</p>
        <p class="mt-1.5 text-center text-sm text-slate-500">
            New here? <a href="{{ route('home') }}#appointment" class="font-semibold text-navy-900 hover:underline">Book an appointment</a>
            · <a href="{{ route('home') }}" class="font-semibold text-navy-900 hover:underline">Back to Home</a>
        </p>
        <p class="mt-4 rounded-xl bg-navy-50 px-4 py-2.5 text-center text-xs leading-relaxed text-navy-800 ring-1 ring-navy-200">
            Accounts are created by the hospital administrator. Patients sign in with the credentials given at registration.
        </p>
    </form>
</x-guest-layout>
