<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') — {{ rescue(fn () => \App\Models\Setting::get('hospital_name'), config('app.name')) }}</title>
    @include('partials.favicon')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-white font-sans text-slate-700 antialiased" data-design="white-premium-navy">
<main class="flex min-h-screen items-center justify-center px-4 py-16">
    <div class="w-full max-w-lg text-center">
        <span class="mx-auto flex h-16 w-16 items-center justify-center rounded-full bg-navy-900 text-white">
            <x-icon name="cross" class="h-8 w-8" />
        </span>
        <p class="eyebrow mt-8">@yield('code')</p>
        <h1 class="mt-3 font-display text-4xl font-semibold text-navy-900">@yield('heading')</h1>
        <div class="teal-rule-center"></div>
        <p class="mx-auto mt-5 max-w-md text-sm leading-relaxed text-slate-500">@yield('message')</p>
        <div class="mt-8 flex flex-wrap justify-center gap-3">
            <a href="{{ route('home') }}" class="btn-primary">Back to Home</a>
            @auth
                <a href="{{ route('dashboard') }}" class="btn-ghost">Go to Dashboard</a>
            @else
                <a href="{{ route('login') }}" class="btn-ghost">Sign In</a>
            @endauth
        </div>
        <p class="mt-10 text-xs text-slate-400">{{ rescue(fn () => \App\Models\Setting::get('hospital_name'), config('app.name')) }} · Emergency {{ rescue(fn () => \App\Models\Setting::get('emergency_phone'), '1122') }}</p>
    </div>
</main>
</body>
</html>
