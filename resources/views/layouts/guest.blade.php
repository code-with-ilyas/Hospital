<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'Sign In' }} — {{ \App\Models\Setting::get('hospital_name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-[#F8FAFC] font-sans text-slate-800 antialiased">
<div class="flex min-h-screen">
    {{-- Branding panel --}}
    <div class="relative hidden w-1/2 overflow-hidden bg-gradient-to-br from-medical-800 via-medical-600 to-tealmed-600 text-white lg:flex lg:flex-col lg:justify-between">
        <div class="pointer-events-none absolute -right-20 -top-20 h-80 w-80 rounded-full bg-white/10 blur-3xl"></div>
        <div class="pointer-events-none absolute -bottom-24 -left-10 h-72 w-72 rounded-full bg-tealmed-400/20 blur-3xl"></div>
        <div class="relative p-10">
            <a href="{{ route('home') }}" class="flex items-center gap-3">
                @if(\App\Models\Setting::logoUrl())
                    <img src="{{ \App\Models\Setting::logoUrl() }}" class="h-12 w-12 rounded-2xl object-cover" alt="">
                @else
                    <span class="flex h-12 w-12 items-center justify-center rounded-2xl bg-white/15 ring-1 ring-white/30"><x-icon name="cross" class="h-7 w-7" /></span>
                @endif
                <span>
                    <span class="block text-lg font-extrabold leading-tight">{{ \App\Models\Setting::get('hospital_name') }}</span>
                    <span class="block text-xs text-medical-100">{{ \App\Models\Setting::get('tagline') }}</span>
                </span>
            </a>
        </div>
        <div class="relative px-10 pb-6">
            <h1 class="text-4xl font-extrabold leading-tight">Care that puts<br>patients first.</h1>
            <p class="mt-4 max-w-md text-medical-100">One secure system for appointments, clinical care, pharmacy, laboratory and billing — built for the whole hospital team.</p>
            <div class="mt-8 grid max-w-md grid-cols-3 gap-3">
                <div class="rounded-2xl bg-white/10 p-4 ring-1 ring-white/20">
                    <p class="text-xl font-extrabold">{{ \App\Models\Department::where('is_active', true)->count() }}+</p>
                    <p class="text-[11px] font-medium text-medical-100">Departments</p>
                </div>
                <div class="rounded-2xl bg-white/10 p-4 ring-1 ring-white/20">
                    <p class="text-xl font-extrabold">{{ \App\Models\Doctor::active()->count() }}+</p>
                    <p class="text-[11px] font-medium text-medical-100">Doctors</p>
                </div>
                <div class="rounded-2xl bg-white/10 p-4 ring-1 ring-white/20">
                    <p class="text-xl font-extrabold">24/7</p>
                    <p class="text-[11px] font-medium text-medical-100">Emergency</p>
                </div>
            </div>
        </div>
        <div class="relative p-10 pt-0">
            <p class="flex items-center gap-2 text-sm text-medical-100"><x-icon name="shield-check" class="h-4 w-4" /> Secure, role-based access · All activity is audited</p>
        </div>
    </div>

    {{-- Form panel --}}
    <div class="flex flex-1 flex-col justify-center px-4 py-10 sm:px-10">
        <div class="mx-auto w-full max-w-md">
            <a href="{{ route('home') }}" class="mb-8 flex items-center gap-3 lg:hidden">
                <span class="flex h-11 w-11 items-center justify-center rounded-xl bg-gradient-to-br from-medical-600 to-tealmed-600 text-white"><x-icon name="cross" class="h-6 w-6" /></span>
                <span class="text-lg font-extrabold text-slate-900">{{ \App\Models\Setting::get('hospital_name') }}</span>
            </a>
            {{ $slot }}
            <p class="mt-8 text-center text-xs text-slate-500">
                <a href="{{ route('home') }}" class="font-semibold text-medical-600 hover:underline">← Back to hospital website</a>
            </p>
        </div>
    </div>
</div>
</body>
</html>
