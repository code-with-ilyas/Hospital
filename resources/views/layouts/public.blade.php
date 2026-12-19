<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="scroll-smooth">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ \App\Models\Setting::get('hospital_name') }} — {{ \App\Models\Setting::get('tagline') }}</title>
    @include('partials.favicon')
    <meta name="description" content="{{ \App\Models\Setting::get('about_text') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-white font-sans text-slate-700 antialiased" data-design="white-premium-navy">
@php $hospital = \App\Models\Setting::get('hospital_name'); @endphp

{{-- Emergency strip (navy) --}}
<div class="bg-navy-900 text-white">
    <div class="mx-auto flex max-w-7xl flex-wrap items-center justify-center gap-x-6 gap-y-1 px-4 py-2.5 text-center text-[13px] sm:justify-between sm:px-6">
        <span class="inline-flex items-center gap-2.5">
            <span class="h-2 w-2 rounded-full bg-tealmed-300"></span>
            <strong>24/7 Emergency</strong>
            <span class="text-slate-300">• Call</span>
            <a href="tel:{{ \App\Models\Setting::get('emergency_phone') }}" class="font-bold hover:underline">{{ \App\Models\Setting::get('emergency_phone') }}</a>
        </span>
        <span class="text-slate-300">OPD {{ \App\Models\Setting::get('opd_timings') }} &nbsp;•&nbsp; Emergency 24/7</span>
    </div>
</div>

{{-- Header --}}
<header class="sticky top-0 z-40 border-b border-navy-200/80 bg-white/95 backdrop-blur" x-data="{ open: false }">
    <div class="mx-auto flex max-w-7xl flex-wrap items-center gap-4 px-4 py-[18px] sm:px-6">
        <a href="{{ route('home') }}" class="flex items-center gap-3">
            @if(\App\Models\Setting::logoUrl())
                <img src="{{ \App\Models\Setting::logoUrl() }}" alt="{{ $hospital }}" class="h-11 w-11 rounded-full object-cover ring-1 ring-slate-200">
            @else
                <span class="flex h-11 w-11 items-center justify-center rounded-full bg-navy-900 text-white">
                    <x-icon name="cross" class="h-6 w-6" />
                </span>
            @endif
            <span>
                <span class="block font-display text-[22px] font-semibold leading-none text-navy-900">{{ $hospital }}</span>
                <span class="mt-1 block text-[11px] font-medium uppercase tracking-eyebrow text-slate-500">{{ \App\Models\Setting::get('tagline') }}</span>
            </span>
        </a>

        <nav class="ml-auto hidden items-center gap-7 lg:flex">
            @foreach(['Home' => '#home', 'Departments' => '#departments', 'Doctors' => '#doctors', 'Services' => '#services', 'About' => '#about', 'Contact' => '#contact'] as $label => $href)
                <a href="{{ $href }}" class="pb-1 text-sm font-medium text-slate-700 transition hover:text-navy-900 {{ $label === 'Home' ? 'border-b-2 border-tealmed-600 text-navy-900' : '' }}">{{ $label }}</a>
            @endforeach
        </nav>

        <div class="ml-auto flex items-center gap-2.5 lg:ml-6">
            @auth
                <a href="{{ route('dashboard') }}" class="btn-primary">Go to Dashboard</a>
            @else
                <a href="{{ route('login') }}" class="btn-ghost !px-[18px] !py-2.5">Login</a>
                <a href="#appointment" class="btn-primary hidden !px-5 !py-2.5 sm:inline-flex">Book Appointment</a>
            @endauth
            <button @click="open = !open" class="rounded-full p-2 text-navy-900 hover:bg-navy-50 lg:hidden" aria-label="Menu">
                <x-icon name="menu" class="h-6 w-6" />
            </button>
        </div>
    </div>
    <div x-show="open" x-cloak class="border-t border-navy-200/80 px-4 py-3 lg:hidden">
        @foreach(['Home' => '#home', 'Departments' => '#departments', 'Doctors' => '#doctors', 'Services' => '#services', 'About' => '#about', 'Contact' => '#contact'] as $label => $href)
            <a href="{{ $href }}" @click="open = false" class="block rounded-xl px-3 py-2.5 text-sm font-medium text-slate-700 hover:bg-navy-50">{{ $label }}</a>
        @endforeach
    </div>
</header>

<main>
    {{ $slot }}
</main>

{{-- Footer (white, editorial) --}}
<footer id="contact" class="border-t border-navy-200/80 bg-white">
    <div class="mx-auto grid max-w-7xl gap-10 px-4 py-14 sm:px-6 md:grid-cols-2 lg:grid-cols-4">
        <div>
            <p class="font-display text-2xl font-semibold text-navy-900">{{ $hospital }}</p>
            <div class="teal-rule"></div>
            <p class="mt-4 text-sm leading-relaxed text-slate-500">{{ \App\Models\Setting::get('about_text') }}</p>
        </div>
        <div>
            <p class="eyebrow">Quick Links</p>
            <ul class="mt-4 space-y-2 text-sm text-slate-600">
                <li><a href="#departments" class="hover:text-navy-900">Departments</a></li>
                <li><a href="#doctors" class="hover:text-navy-900">Our Doctors</a></li>
                <li><a href="#services" class="hover:text-navy-900">Services</a></li>
                <li><a href="{{ route('login') }}" class="hover:text-navy-900">Staff Login</a></li>
            </ul>
        </div>
        <div>
            <p class="eyebrow">Timings</p>
            <ul class="mt-4 space-y-2 text-sm text-slate-600">
                <li>OPD: {{ \App\Models\Setting::get('opd_timings') }}</li>
                <li>Emergency: 24/7</li>
                <li>Pharmacy: 24/7</li>
                <li>Laboratory: 24/7</li>
            </ul>
        </div>
        <div>
            <p class="eyebrow">Contact</p>
            <ul class="mt-4 space-y-2.5 text-sm text-slate-600">
                <li>Emergency: <a href="tel:{{ \App\Models\Setting::get('emergency_phone') }}" class="font-bold text-navy-900">{{ \App\Models\Setting::get('emergency_phone') }}</a></li>
                <li class="flex gap-2"><x-icon name="map-pin" class="mt-0.5 h-4 w-4 shrink-0 text-tealmed-600" /> {{ \App\Models\Setting::get('address') }}</li>
                <li class="flex gap-2"><x-icon name="phone" class="mt-0.5 h-4 w-4 shrink-0 text-tealmed-600" /> {{ \App\Models\Setting::get('phone') }}</li>
                <li class="flex gap-2"><x-icon name="mail" class="mt-0.5 h-4 w-4 shrink-0 text-tealmed-600" /> {{ \App\Models\Setting::get('email') }}</li>
            </ul>
            <a href="#appointment" class="btn-primary mt-5 !px-5 !py-2.5">Book Appointment</a>
        </div>
    </div>
    <div class="border-t border-navy-200/80 py-5 text-center text-xs text-slate-400">
        © {{ now()->year }} {{ $hospital }}. All rights reserved.
    </div>
</footer>
</body>
</html>
