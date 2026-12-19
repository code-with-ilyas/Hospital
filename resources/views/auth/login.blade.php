<x-guest-layout>
    <div class="card p-8">
        <h1 class="text-2xl font-extrabold text-slate-900">Welcome back</h1>
        <p class="mt-1.5 text-sm text-slate-600">Sign in to the {{ \App\Models\Setting::get('hospital_name') }} management system.</p>

        <x-auth-session-status class="mt-4" :status="session('status')" />

        <form method="POST" action="{{ route('login') }}" class="mt-6" x-data="{ show: false }">
            @csrf

            <div>
                <label for="email" class="hms-label">Email Address</label>
                <div class="relative">
                    <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-slate-400"><x-icon name="mail" class="h-5 w-5" /></span>
                    <input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username"
                           placeholder="you@hospital.pk" class="hms-input pl-10">
                </div>
                <x-input-error :messages="$errors->get('email')" class="mt-2" />
            </div>

            <div class="mt-5">
                <label for="password" class="hms-label">Password</label>
                <div class="relative">
                    <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-slate-400"><x-icon name="key-round" class="h-5 w-5" /></span>
                    <input id="password" :type="show ? 'text' : 'password'" name="password" required autocomplete="current-password"
                           placeholder="Enter your password" class="hms-input pl-10 pr-11">
                    <button type="button" @click="show = !show" class="absolute inset-y-0 right-3 flex items-center text-slate-400 hover:text-slate-600" tabindex="-1">
                        <span x-show="!show"><x-icon name="eye" class="h-5 w-5" /></span>
                        <span x-show="show" x-cloak><x-icon name="x" class="h-5 w-5" /></span>
                    </button>
                </div>
                <x-input-error :messages="$errors->get('password')" class="mt-2" />
            </div>

            <div class="mt-5 flex items-center justify-between">
                <label for="remember_me" class="inline-flex cursor-pointer items-center gap-2 text-sm text-slate-600">
                    <input id="remember_me" type="checkbox" name="remember" class="rounded border-slate-300 text-medical-600 focus:ring-medical-500">
                    Remember me
                </label>
                @if (Route::has('password.request'))
                    <a href="{{ route('password.request') }}" class="text-sm font-semibold text-medical-600 hover:underline">Forgot password?</a>
                @endif
            </div>

            <button type="submit" class="btn-primary mt-6 w-full py-3 text-base">
                Sign In <x-icon name="arrow-right" class="h-5 w-5" />
            </button>

            <p class="mt-5 rounded-xl bg-medical-50 px-4 py-3 text-center text-xs leading-relaxed text-medical-800 ring-1 ring-medical-100">
                Accounts are created by the hospital administrator. Patients sign in with the credentials given at registration.
            </p>
        </form>
    </div>
</x-guest-layout>
