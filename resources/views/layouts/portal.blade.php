<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'Patient Portal' }} — {{ \App\Models\Setting::get('hospital_name') }}</title>
    @include('partials.favicon')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-dvh bg-slate-50 font-sans text-slate-700 antialiased" data-design="white-premium-navy">

@php
    $hospitalName = \App\Models\Setting::get('hospital_name');
    $patient = $portalPatient ?? null;
    $nav = [
        ['label' => 'Dashboard', 'icon' => 'layout-dashboard', 'route' => 'portal.dashboard'],
        ['label' => 'Appointments', 'icon' => 'calendar-days', 'route' => 'portal.appointments'],
        ['label' => 'Reports', 'icon' => 'flask-conical', 'route' => 'portal.reports'],
        ['label' => 'Visits & Prescriptions', 'icon' => 'clipboard-list', 'route' => 'portal.visits'],
        ['label' => 'Discharge Summaries', 'icon' => 'file-text', 'route' => 'portal.discharges'],
        ['label' => 'Bills', 'icon' => 'receipt', 'route' => 'portal.bills'],
        ['label' => 'Notifications', 'icon' => 'bell', 'route' => 'portal.notifications'],
        ['label' => 'My Profile', 'icon' => 'user', 'route' => 'portal.profile'],
    ];
@endphp

<div class="mx-auto flex min-h-dvh w-full max-w-6xl flex-col lg:grid lg:grid-cols-[260px_1fr]">
    {{-- Sidebar (desktop) --}}
    <aside class="navy-panel relative hidden overflow-hidden text-white lg:flex lg:flex-col">
        <div class="navy-dots absolute inset-0"></div>
        <div class="relative flex flex-1 flex-col px-5 py-6">
            <a href="{{ route('portal.dashboard') }}" class="flex items-center gap-3">
                @if(\App\Models\Setting::logoUrl())
                    <img src="{{ \App\Models\Setting::logoUrl() }}" class="h-11 w-11 shrink-0 rounded-full object-cover ring-1 ring-white/40" alt="">
                @else
                    <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full border border-white/30 bg-white/10"><x-icon name="cross" class="h-5 w-5" /></span>
                @endif
                <span class="min-w-0">
                    <span class="block truncate font-display text-lg font-semibold leading-tight">{{ $hospitalName }}</span>
                    <span class="block text-[10px] font-semibold uppercase tracking-eyebrow text-tealmed-300">Patient Portal</span>
                </span>
            </a>

            @if($patient)
                <div class="mt-6 flex items-center gap-3 rounded-2xl bg-white/10 px-4 py-3 ring-1 ring-white/15">
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-tealmed-600 text-sm font-bold">{{ $patient->initials() }}</span>
                    <span class="min-w-0">
                        <span class="block truncate text-sm font-bold">{{ $patient->full_name }}</span>
                        <span class="block text-xs text-tealmed-200">{{ $patient->mr_number }}</span>
                    </span>
                </div>

                <nav class="mt-6 space-y-1">
                    @foreach($nav as $item)
                        <a href="{{ route($item['route']) }}" class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold {{ request()->routeIs($item['route']) ? 'bg-white text-navy-900' : 'text-white/85 hover:bg-white/10' }}">
                            <x-icon :name="$item['icon']" class="h-4.5 w-4.5 shrink-0" /> {{ $item['label'] }}
                        </a>
                    @endforeach
                </nav>

                <form method="POST" action="{{ route('portal.logout') }}" class="mt-auto pt-6">
                    @csrf
                    <button class="flex w-full items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold text-white/85 hover:bg-white/10"><x-icon name="log-out" class="h-4.5 w-4.5" /> Log Out</button>
                </form>
            @endif
        </div>
    </aside>

    {{-- Main column --}}
    <div class="flex min-w-0 flex-1 flex-col">
        {{-- Mobile top bar --}}
        <header class="navy-panel relative shrink-0 overflow-hidden px-4 py-3 text-white lg:hidden">
            <div class="navy-dots absolute inset-0"></div>
            <div class="relative flex items-center justify-between gap-3">
                <span class="flex min-w-0 items-center gap-2.5">
                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full border border-white/30 bg-white/10"><x-icon name="cross" class="h-4 w-4" /></span>
                    <span class="min-w-0">
                        <span class="block truncate font-display text-base font-semibold leading-tight">{{ $hospitalName }}</span>
                        <span class="block text-[9px] font-semibold uppercase tracking-eyebrow text-tealmed-300">Patient Portal</span>
                    </span>
                </span>
                @if($patient)
                    <form method="POST" action="{{ route('portal.logout') }}">
                        @csrf
                        <button class="rounded-xl bg-white/10 px-3 py-2 text-xs font-bold ring-1 ring-white/20">Log Out</button>
                    </form>
                @endif
            </div>
            @if($patient)
                <p class="relative mt-2 truncate text-sm font-bold">{{ $patient->full_name }} <span class="font-medium text-tealmed-200">· {{ $patient->mr_number }}</span></p>
            @endif
        </header>

        <main class="mx-auto w-full max-w-3xl flex-1 px-4 pb-24 pt-5 sm:px-6 lg:max-w-none lg:pb-10">
            @if(session('success'))
                <div class="mb-4 flex items-start gap-3 rounded-2xl bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800 ring-1 ring-emerald-100" x-data="{ show: true }" x-show="show">
                    <x-icon name="check-circle" class="mt-0.5 h-4 w-4 shrink-0" />
                    <span class="flex-1">{{ session('success') }}</span>
                    <button type="button" @click="show = false" class="shrink-0 text-emerald-500"><x-icon name="x" class="h-4 w-4" /></button>
                </div>
            @endif
            @if(session('error'))
                <div class="mb-4 rounded-2xl bg-red-50 px-4 py-3 text-sm font-medium text-red-800 ring-1 ring-red-100">{{ session('error') }}</div>
            @endif
            @if($errors->any())
                <div class="mb-4 rounded-2xl bg-red-50 px-4 py-3 text-sm font-medium text-red-800 ring-1 ring-red-100">{{ $errors->first() }}</div>
            @endif

            {{ $slot }}
        </main>

        {{-- Mobile bottom nav --}}
        @if($patient)
            <nav class="fixed inset-x-0 bottom-0 z-40 border-t border-slate-200 bg-white/95 backdrop-blur lg:hidden">
                <div class="grid grid-cols-5">
                    @foreach(array_slice($nav, 0, 5) as $item)
                        <a href="{{ route($item['route']) }}" class="flex flex-col items-center gap-0.5 px-1 py-2 text-[10px] font-bold {{ request()->routeIs($item['route']) ? 'text-tealmed-600' : 'text-slate-500' }}">
                            <x-icon :name="$item['icon']" class="h-5 w-5" />
                            <span class="max-w-full truncate">{{ \Illuminate\Support\Str::before($item['label'], ' &') }}</span>
                        </a>
                    @endforeach
                </div>
            </nav>
        @endif
    </div>
</div>

</body>
</html>
