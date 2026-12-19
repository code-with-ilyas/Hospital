{{-- Site favicon: uploaded branding when available, default mark otherwise. Defensive: error pages render even if the DB is down. --}}
@php
    $faviconUrl = rescue(fn () => \App\Models\Setting::faviconUrl(), asset('favicon.svg'));
    $faviconType = rescue(fn () => \App\Models\Setting::faviconType(), 'image/svg+xml');
    $appleTouchIconUrl = rescue(fn () => \App\Models\Setting::appleTouchIconUrl(), null);
@endphp
<link rel="icon" href="{{ $faviconUrl }}" type="{{ $faviconType }}">
@if($appleTouchIconUrl)
    <link rel="apple-touch-icon" sizes="180x180" href="{{ $appleTouchIconUrl }}">
@endif
