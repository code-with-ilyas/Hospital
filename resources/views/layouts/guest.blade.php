<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'Sign In' }} — {{ \App\Models\Setting::get('hospital_name') }}</title>
    @include('partials.favicon')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="h-dvh overflow-hidden bg-white font-sans text-slate-700 antialiased" data-design="white-premium-navy">

@php
    $hospitalName = \App\Models\Setting::get('hospital_name');
    $emergencyPhone = \App\Models\Setting::get('emergency_phone');
    $opdTimings = \App\Models\Setting::get('opd_timings');
    $departmentCount = \App\Models\Department::where('is_active', true)->count();
    $doctorCount = \App\Models\Doctor::active()->count();
    $featuredDepartments = \App\Models\Department::where('is_active', true)
        ->orderBy('sort_order')->orderBy('name')->limit(6)->get();
@endphp

<div class="flex h-full flex-col lg:grid lg:grid-cols-[1.05fr_1fr]">

    {{-- Mobile branding strip --}}
    <header class="navy-panel relative shrink-0 overflow-hidden px-5 py-4 text-white lg:hidden">
        <div class="navy-dots absolute inset-0"></div>
        <div class="relative flex items-center justify-between gap-4">
            <a href="{{ route('home') }}" class="flex min-w-0 items-center gap-3">
                @if(\App\Models\Setting::logoUrl())
                    <img src="{{ \App\Models\Setting::logoUrl() }}" class="h-10 w-10 shrink-0 rounded-full object-cover ring-1 ring-white/40" alt="">
                @else
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full border border-white/30 bg-white/10">
                        <x-icon name="cross" class="h-5 w-5" />
                    </span>
                @endif
                <span class="min-w-0">
                    <span class="block truncate font-display text-lg font-semibold leading-tight text-white">{{ $hospitalName }}</span>
                    <span class="block text-[10px] font-semibold uppercase tracking-eyebrow text-tealmed-300">Staff &amp; Patient Portal</span>
                </span>
            </a>
            <a href="tel:{{ $emergencyPhone }}" class="shrink-0 rounded-full border border-white/35 px-3 py-1.5 text-xs font-semibold text-white">
                Emergency {{ $emergencyPhone }}
            </a>
        </div>
    </header>

    {{-- Branding panel (desktop) --}}
    <aside data-auth-branding class="navy-panel relative hidden overflow-hidden text-white lg:flex lg:flex-col">
        <div class="navy-dots absolute inset-0"></div>
        <div class="pointer-events-none absolute -right-24 -top-24 h-72 w-72 rounded-full bg-tealmed-600/20 blur-3xl"></div>
        <div class="pointer-events-none absolute -bottom-32 -left-16 h-80 w-80 rounded-full bg-white/5 blur-3xl"></div>

        <div class="relative flex h-full flex-col justify-between gap-6 px-10 py-9 xl:px-14">
            <a href="{{ route('home') }}" class="flex items-center gap-3.5">
                @if(\App\Models\Setting::logoUrl())
                    <img src="{{ \App\Models\Setting::logoUrl() }}" class="h-12 w-12 rounded-full object-cover ring-1 ring-white/40" alt="">
                @else
                    <span class="flex h-12 w-12 items-center justify-center rounded-full border border-white/30 bg-white/10">
                        <x-icon name="cross" class="h-6 w-6" />
                    </span>
                @endif
                <span>
                    <span class="block font-display text-[26px] font-semibold leading-tight text-white">{{ $hospitalName }}</span>
                    <span class="block text-[10px] font-semibold uppercase tracking-eyebrow text-tealmed-300">Care for Families</span>
                </span>
            </a>

            <div>
                <p class="text-[11px] font-bold uppercase tracking-eyebrow text-tealmed-300">Staff &amp; Patient Portal</p>
                <h2 class="mt-3 font-display text-[40px] font-semibold leading-[1.08] text-white xl:text-[46px]">
                    Care that feels <em class="text-tealmed-300">personal.</em><br>
                    Medicine that feels certain.
                </h2>
                <div class="mt-4 h-0.5 w-12 bg-tealmed-600"></div>
                <p class="mt-4 max-w-md text-[15px] leading-relaxed text-slate-200 [@media(max-height:760px)]:hidden">
                    One secure sign-in for hospital staff and patients — appointments, records, reports and billing, protected by role-based access.
                </p>

                <div class="mt-7 grid max-w-md grid-cols-3 gap-4 border-t border-white/20 pt-5">
                    <div><p class="font-display text-[26px] font-semibold leading-none text-white">{{ $departmentCount }}</p><p class="mt-1.5 text-[10px] font-semibold uppercase tracking-wider text-slate-300">Departments</p></div>
                    <div><p class="font-display text-[26px] font-semibold leading-none text-white">{{ $doctorCount }}+</p><p class="mt-1.5 text-[10px] font-semibold uppercase tracking-wider text-slate-300">Specialists</p></div>
                    <div><p class="font-display text-[26px] font-semibold leading-none text-white">24/7</p><p class="mt-1.5 text-[10px] font-semibold uppercase tracking-wider text-slate-300">Emergency</p></div>
                </div>

                @if($featuredDepartments->isNotEmpty())
                    <div class="mt-6 max-w-md [@media(max-height:820px)]:hidden">
                        <p class="text-[10px] font-bold uppercase tracking-eyebrow text-slate-300">Departments</p>
                        <div class="mt-3 grid grid-cols-2 gap-x-5 gap-y-2">
                            @foreach($featuredDepartments as $department)
                                <span class="flex items-center gap-2 text-sm text-slate-100">
                                    <x-icon :name="$department->icon" class="h-4 w-4 shrink-0 text-tealmed-300" />
                                    <span class="truncate">{{ $department->name }}</span>
                                </span>
                            @endforeach
                        </div>
                    </div>
                @endif
            </div>

            <div>
                <div class="flex max-w-md flex-wrap items-center justify-between gap-3 rounded-2xl border border-white/25 bg-white/10 px-5 py-4 backdrop-blur">
                    <div>
                        <p class="text-[10px] font-bold uppercase tracking-eyebrow text-tealmed-300">24/7 Emergency</p>
                        <p class="mt-0.5 font-display text-xl font-semibold text-white">Call {{ $emergencyPhone }}</p>
                        <p class="text-xs text-slate-300">OPD {{ $opdTimings }}</p>
                    </div>
                    <a href="tel:{{ $emergencyPhone }}" class="inline-flex items-center gap-2 rounded-full bg-white px-4 py-2 text-sm font-semibold text-navy-900 transition hover:bg-navy-50">
                        <x-icon name="phone" class="h-4 w-4" /> Get Help
                    </a>
                </div>
                <p class="mt-4 text-xs text-slate-400">
                    © {{ now()->year }} {{ $hospitalName }} ·
                    <a href="{{ route('home') }}" class="font-semibold text-slate-200 hover:underline">Back to hospital website</a>
                </p>
            </div>
        </div>
    </aside>

    {{-- Form panel --}}
    <main data-auth-form class="relative flex min-h-0 flex-1 items-center justify-center overflow-y-auto bg-white px-4 py-6 sm:px-8 lg:py-8">
        <div class="w-full max-w-[420px]">
            {{ $slot }}

            <p class="mt-6 text-center text-xs text-slate-400 lg:hidden">
                © {{ now()->year }} {{ $hospitalName }} ·
                <a href="{{ route('home') }}" class="font-semibold text-navy-900 hover:underline">Back to hospital website</a>
            </p>
        </div>
    </main>
</div>
</body>
</html>
