<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'Sign In' }} — {{ \App\Models\Setting::get('hospital_name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="flex min-h-screen flex-col bg-white font-sans text-slate-700 antialiased" data-design="white-premium-navy">

{{-- Emergency strip --}}
<div class="bg-navy-900 px-4 py-2.5 text-center text-[13px] text-white">
    24/7 Emergency • Call <a href="tel:{{ \App\Models\Setting::get('emergency_phone') }}" class="font-bold hover:underline">{{ \App\Models\Setting::get('emergency_phone') }}</a>
    <span class="text-slate-300">&nbsp;|&nbsp; OPD {{ \App\Models\Setting::get('opd_timings') }}</span>
</div>

<main class="flex flex-1 items-center justify-center px-4 py-14 sm:px-6">
    <div class="w-full max-w-[460px]">
        {{-- Navy panel header --}}
        <div class="navy-panel relative overflow-hidden rounded-t-3xl px-8 py-9 text-center text-white">
            <div class="navy-dots absolute inset-0"></div>
            <div class="relative">
                @if(\App\Models\Setting::logoUrl())
                    <img src="{{ \App\Models\Setting::logoUrl() }}" class="mx-auto h-14 w-14 rounded-full object-cover ring-1 ring-white/40" alt="">
                @else
                    <span class="mx-auto flex h-14 w-14 items-center justify-center rounded-full border border-white/30 bg-white/10">
                        <x-icon name="cross" class="h-7 w-7" />
                    </span>
                @endif
                <h1 class="mt-4 font-display text-[30px] font-semibold leading-tight text-white">{{ \App\Models\Setting::get('hospital_name') }}</h1>
                <p class="mt-2 text-[11px] font-semibold uppercase tracking-eyebrow text-tealmed-300">Staff &amp; Patient Portal</p>
            </div>
        </div>
        <div class="h-[3px] bg-tealmed-600"></div>

        <div class="rounded-b-3xl border border-t-0 border-slate-200 bg-white px-8 py-9 shadow-card">
            {{ $slot }}
        </div>

        <div class="mt-8 flex justify-center gap-10 text-center">
            <div><p class="font-display text-xl font-semibold text-navy-900">{{ \App\Models\Department::where('is_active', true)->count() }}</p><p class="mt-0.5 text-[11px] font-medium uppercase tracking-wider text-slate-400">Departments</p></div>
            <div><p class="font-display text-xl font-semibold text-navy-900">24/7</p><p class="mt-0.5 text-[11px] font-medium uppercase tracking-wider text-slate-400">Emergency</p></div>
            <div><p class="font-display text-xl font-semibold text-navy-900">{{ \App\Models\Doctor::active()->count() }}+</p><p class="mt-0.5 text-[11px] font-medium uppercase tracking-wider text-slate-400">Specialists</p></div>
        </div>
    </div>
</main>

<footer class="px-4 pb-8 text-center text-xs text-slate-400">
    © {{ now()->year }} {{ \App\Models\Setting::get('hospital_name') }} — Emergency {{ \App\Models\Setting::get('emergency_phone') }} ·
    <a href="{{ route('home') }}" class="font-semibold text-navy-900 hover:underline">Back to hospital website</a>
</footer>
</body>
</html>
