<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="scroll-smooth">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ \App\Models\Setting::get('hospital_name') }} — {{ \App\Models\Setting::get('tagline') }}</title>
    <meta name="description" content="{{ \App\Models\Setting::get('about_text') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-[#F8FAFC] font-sans text-slate-800 antialiased">
@php $hospital = \App\Models\Setting::get('hospital_name'); @endphp

{{-- Emergency strip --}}
<div class="bg-red-600 text-white">
    <div class="mx-auto flex max-w-7xl flex-wrap items-center justify-center gap-x-6 gap-y-1 px-4 py-2 text-center text-sm font-semibold sm:justify-between sm:px-6">
        <span class="inline-flex items-center gap-2"><x-icon name="siren" class="h-4 w-4" /> 24/7 Emergency & Trauma Care</span>
        <a href="tel:{{ \App\Models\Setting::get('emergency_phone') }}" class="inline-flex items-center gap-2 hover:underline">
            <x-icon name="phone" class="h-4 w-4" /> Emergency: {{ \App\Models\Setting::get('emergency_phone') }}
        </a>
    </div>
</div>

{{-- Header --}}
<header class="sticky top-0 z-40 border-b border-slate-200 bg-white/95 backdrop-blur" x-data="{ open: false }">
    <div class="mx-auto flex max-w-7xl items-center gap-4 px-4 py-3 sm:px-6">
        <a href="{{ route('home') }}" class="flex items-center gap-3">
            @if(\App\Models\Setting::logoUrl())
                <img src="{{ \App\Models\Setting::logoUrl() }}" alt="{{ $hospital }}" class="h-12 w-12 rounded-2xl object-cover">
            @else
                <span class="flex h-12 w-12 items-center justify-center rounded-2xl bg-gradient-to-br from-medical-600 to-tealmed-600 text-white shadow-soft">
                    <x-icon name="cross" class="h-7 w-7" />
                </span>
            @endif
            <span>
                <span class="block text-lg font-extrabold leading-tight text-slate-900">{{ $hospital }}</span>
                <span class="block text-xs font-medium text-tealmed-600">{{ \App\Models\Setting::get('tagline') }}</span>
            </span>
        </a>

        <nav class="ml-auto hidden items-center gap-1 lg:flex">
            @foreach(['Home' => '#home', 'Departments' => '#departments', 'Doctors' => '#doctors', 'Services' => '#services', 'About' => '#about', 'Contact' => '#contact'] as $label => $href)
                <a href="{{ $href }}" class="rounded-xl px-4 py-2 text-sm font-semibold text-slate-700 transition hover:bg-medical-50 hover:text-medical-700">{{ $label }}</a>
            @endforeach
        </nav>

        <div class="ml-auto flex items-center gap-2 lg:ml-4">
            @auth
                <a href="{{ route('dashboard') }}" class="btn-primary">Go to Dashboard</a>
            @else
                <a href="{{ route('login') }}" class="btn-ghost">Staff Login</a>
                <a href="#appointment" class="btn-teal hidden sm:inline-flex"><x-icon name="calendar-check" class="h-4 w-4" /> Book Appointment</a>
            @endauth
            <button @click="open = !open" class="rounded-xl p-2 text-slate-700 hover:bg-slate-100 lg:hidden">
                <x-icon name="menu" class="h-6 w-6" />
            </button>
        </div>
    </div>
    <div x-show="open" x-cloak class="border-t border-slate-100 px-4 py-3 lg:hidden">
        @foreach(['Home' => '#home', 'Departments' => '#departments', 'Doctors' => '#doctors', 'Services' => '#services', 'About' => '#about', 'Contact' => '#contact'] as $label => $href)
            <a href="{{ $href }}" @click="open = false" class="block rounded-xl px-3 py-2.5 text-sm font-semibold text-slate-700 hover:bg-medical-50">{{ $label }}</a>
        @endforeach
    </div>
</header>

<main>
    {{ $slot }}
</main>

{{-- Footer --}}
<footer id="contact" class="bg-slate-900 text-slate-300">
    <div class="mx-auto grid max-w-7xl gap-10 px-4 py-14 sm:px-6 md:grid-cols-2 lg:grid-cols-4">
        <div>
            <div class="flex items-center gap-3">
                <span class="flex h-11 w-11 items-center justify-center rounded-xl bg-gradient-to-br from-medical-600 to-tealmed-600 text-white"><x-icon name="cross" class="h-6 w-6" /></span>
                <p class="text-lg font-bold text-white">{{ $hospital }}</p>
            </div>
            <p class="mt-4 text-sm leading-relaxed text-slate-400">{{ \App\Models\Setting::get('about_text') }}</p>
        </div>
        <div>
            <p class="text-sm font-bold uppercase tracking-wider text-white">Quick Links</p>
            <ul class="mt-4 space-y-2 text-sm">
                <li><a href="#departments" class="hover:text-tealmed-400">Departments</a></li>
                <li><a href="#doctors" class="hover:text-tealmed-400">Our Doctors</a></li>
                <li><a href="#services" class="hover:text-tealmed-400">Services</a></li>
                <li><a href="{{ route('login') }}" class="hover:text-tealmed-400">Staff Login</a></li>
            </ul>
        </div>
        <div>
            <p class="text-sm font-bold uppercase tracking-wider text-white">Contact</p>
            <ul class="mt-4 space-y-3 text-sm">
                <li class="flex gap-2"><x-icon name="map-pin" class="mt-0.5 h-4 w-4 shrink-0 text-tealmed-400" /> {{ \App\Models\Setting::get('address') }}</li>
                <li class="flex gap-2"><x-icon name="phone" class="mt-0.5 h-4 w-4 shrink-0 text-tealmed-400" /> {{ \App\Models\Setting::get('phone') }}</li>
                <li class="flex gap-2"><x-icon name="mail" class="mt-0.5 h-4 w-4 shrink-0 text-tealmed-400" /> {{ \App\Models\Setting::get('email') }}</li>
            </ul>
        </div>
        <div>
            <p class="text-sm font-bold uppercase tracking-wider text-white">Timings</p>
            <ul class="mt-4 space-y-3 text-sm">
                <li class="flex gap-2"><x-icon name="clock" class="mt-0.5 h-4 w-4 shrink-0 text-tealmed-400" /> OPD: {{ \App\Models\Setting::get('opd_timings') }}</li>
                <li class="flex gap-2"><x-icon name="siren" class="mt-0.5 h-4 w-4 shrink-0 text-red-400" /> Emergency: Open 24/7</li>
            </ul>
        </div>
    </div>
    <div class="border-t border-white/10 py-5 text-center text-xs text-slate-500">
        © {{ now()->year }} {{ $hospital }}. All rights reserved.
    </div>
</footer>
</body>
</html>
