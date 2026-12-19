<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? \App\Models\Setting::get('hospital_name') }} — HMS</title>
    @include('partials.favicon')
    <script>
        if (localStorage.getItem('hms-theme') === 'dark' || (!localStorage.getItem('hms-theme') && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
            document.documentElement.classList.add('dark');
        }
    </script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-[#FBFCFE] font-sans text-slate-700 antialiased dark:bg-[#081A30] dark:text-slate-100" data-design="white-premium-navy">
<div x-data="{ sidebarOpen: false, sidebarCollapsed: false }" class="flex min-h-screen">

    {{-- Sidebar --}}
    <aside class="fixed inset-y-0 left-0 z-40 flex w-72 flex-col border-r border-navy-200/80 bg-white text-slate-700 shadow-xl transition-all duration-300 dark:border-navy-800 dark:bg-navy-950 lg:static lg:shadow-none lg:translate-x-0"
           :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full'">
        <div class="flex items-center gap-3 border-b border-navy-200/80 px-5 py-5 dark:border-navy-800">
            @if(\App\Models\Setting::logoUrl())
                <img src="{{ \App\Models\Setting::logoUrl() }}" alt="Logo" class="h-11 w-11 rounded-xl object-cover">
            @else
                <span class="flex h-11 w-11 items-center justify-center rounded-full bg-navy-900 text-white dark:bg-white dark:text-navy-900">
                    <x-icon name="cross" class="h-6 w-6" />
                </span>
            @endif
            <div class="min-w-0">
                <p class="truncate font-display text-lg font-semibold leading-tight text-navy-900 dark:text-white">{{ \App\Models\Setting::get('hospital_name') }}</p>
                <p class="text-[11px] font-medium uppercase tracking-eyebrow text-slate-400">Hospital Management</p>
            </div>
            <button @click="sidebarOpen = false" class="ml-auto rounded-full p-1.5 text-slate-400 hover:bg-navy-50 hover:text-navy-900 dark:hover:bg-navy-800 dark:hover:text-white lg:hidden">
                <x-icon name="x" class="h-5 w-5" />
            </button>
        </div>

        <nav class="flex-1 space-y-6 overflow-y-auto px-3 py-5">
            @foreach(\App\Support\Menu::groups() as $group => $items)
                @php $visible = collect($items)->filter(fn ($i) => ((!isset($i['permission']) || auth()->user()->can($i['permission'])) && (!isset($i['permission_any']) || auth()->user()->canAny($i['permission_any']))) && (!($i['doctor_only'] ?? false) || auth()->user()->doctorProfile)); @endphp
                @if($visible->isNotEmpty())
                    <div>
                        <p class="side-group-label">{{ $group }}</p>
                        <div class="space-y-1">
                            @foreach($visible as $item)
                                @php $active = request()->routeIs($item['route']) || (str_starts_with($item['route'], 'billing.') && request()->routeIs('billing.*')) || (str_starts_with($item['route'], 'accounts.') && request()->routeIs('accounts.*')); @endphp
                                <a href="{{ route($item['route']) }}"
                                   class="side-link {{ $active ? 'side-link-active' : '' }}">
                                    <x-icon :name="$item['icon']" class="h-5 w-5 shrink-0" />
                                    <span class="flex-1 truncate">{{ $item['label'] }}</span>
                                    @isset($item['phase'])
                                        <span class="rounded-full bg-navy-50 px-2 py-0.5 text-[10px] font-semibold text-navy-600 ring-1 ring-navy-100 dark:bg-navy-800 dark:text-slate-300 dark:ring-navy-700">P{{ $item['phase'] }}</span>
                                    @endisset
                                </a>
                            @endforeach
                        </div>
                    </div>
                @endif
            @endforeach
        </nav>

        <div class="border-t border-navy-200/80 px-5 py-4 dark:border-navy-800">
            <div class="flex items-center gap-3">
                @if(auth()->user()->photoUrl())
                    <img src="{{ auth()->user()->photoUrl() }}" class="h-10 w-10 rounded-full object-cover" alt="">
                @else
                    <span class="flex h-10 w-10 items-center justify-center rounded-full bg-navy-900 text-sm font-bold text-white dark:bg-white dark:text-navy-900">{{ auth()->user()->initials() }}</span>
                @endif
                <div class="min-w-0">
                    <p class="truncate text-sm font-semibold text-navy-900 dark:text-white">{{ auth()->user()->name }}</p>
                    <p class="truncate text-xs text-slate-400">{{ auth()->user()->primaryRole() }}</p>
                </div>
            </div>
        </div>
    </aside>

    {{-- Mobile backdrop --}}
    <div x-show="sidebarOpen" x-cloak @click="sidebarOpen = false" class="fixed inset-0 z-30 bg-navy-950/50 lg:hidden"></div>

    {{-- Main column --}}
    <div class="flex min-w-0 flex-1 flex-col">
        {{-- Topbar --}}
        <header class="sticky top-0 z-20 border-b border-navy-200/80 bg-white/95 backdrop-blur dark:border-navy-800 dark:bg-navy-950/90">
            <div class="flex items-center gap-3 px-4 py-3 sm:px-6">
                <button @click="sidebarOpen = true" class="rounded-full p-2 text-navy-900 hover:bg-navy-50 dark:text-slate-200 dark:hover:bg-navy-800 lg:hidden">
                    <x-icon name="menu" class="h-6 w-6" />
                </button>

                {{-- Global search --}}
                <div class="relative w-full max-w-md" x-data="globalSearch()" @click.outside="open = false">
                    <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-slate-400">
                        <x-icon name="search" class="h-5 w-5" />
                    </span>
                    <input x-model="q" @input.debounce.250ms="fetchResults()" @focus="open = results.length > 0"
                           type="text" placeholder="Search doctors, departments, staff…"
                           class="hms-input pl-10 pr-4">
                    <div x-show="open" x-cloak class="absolute inset-x-0 top-full z-30 mt-2 overflow-hidden rounded-2xl border border-navy-200/80 bg-white shadow-lift dark:border-navy-800 dark:bg-navy-900">
                        <template x-if="loading"><p class="px-4 py-3 text-sm text-slate-500">Searching…</p></template>
                        <template x-if="!loading && results.length === 0"><p class="px-4 py-3 text-sm text-slate-500">No results found.</p></template>
                        <template x-for="r in results" :key="r.url + r.title">
                            <a :href="r.url" class="flex items-center gap-3 px-4 py-2.5 text-sm hover:bg-navy-50 dark:hover:bg-navy-800">
                                <span class="flex h-8 w-8 items-center justify-center rounded-full bg-navy-50 text-navy-900 dark:bg-navy-800 dark:text-tealmed-300">
                                    <svg class="h-4 w-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
                                </span>
                                <span class="min-w-0">
                                    <span class="block truncate font-medium text-slate-800 dark:text-slate-100" x-text="r.title"></span>
                                    <span class="block truncate text-xs text-slate-500" x-text="r.group + ' · ' + r.subtitle"></span>
                                </span>
                            </a>
                        </template>
                    </div>
                </div>

                <div class="ml-auto flex items-center gap-2">
                    {{-- Dark mode --}}
                    <button @click="document.documentElement.classList.toggle('dark'); localStorage.setItem('hms-theme', document.documentElement.classList.contains('dark') ? 'dark' : 'light')"
                            class="rounded-full p-2.5 text-navy-900 transition hover:bg-navy-50 dark:text-slate-200 dark:hover:bg-navy-800" title="Toggle dark mode">
                        <span class="dark:hidden"><x-icon name="moon" class="h-5 w-5" /></span>
                        <span class="hidden dark:inline"><x-icon name="sun" class="h-5 w-5" /></span>
                    </button>

                    {{-- Notifications --}}
                    <div class="relative" x-data="{ open: false }" @click.outside="open = false">
                        <button @click="open = !open" class="relative rounded-full p-2.5 text-navy-900 transition hover:bg-navy-50 dark:text-slate-200 dark:hover:bg-navy-800">
                            <x-icon name="bell" class="h-5 w-5" />
                            @php $unread = auth()->user()->unreadNotificationsCount(); @endphp
                            @if($unread > 0)
                                <span class="absolute -right-0.5 -top-0.5 flex h-5 min-w-5 items-center justify-center rounded-full bg-red-500 px-1 text-[10px] font-bold text-white">{{ $unread > 9 ? '9+' : $unread }}</span>
                            @endif
                        </button>
                        <div x-show="open" x-cloak class="absolute right-0 top-full z-30 mt-2 w-[min(20rem,calc(100vw-2rem))] overflow-hidden rounded-2xl border border-navy-200/80 bg-white shadow-lift dark:border-navy-800 dark:bg-navy-900">
                            <div class="flex items-center justify-between border-b border-navy-200/80 px-4 py-3 dark:border-navy-800">
                                <p class="font-display text-base font-semibold text-navy-900 dark:text-white">Notifications</p>
                                <a href="{{ route('notifications.index') }}" class="text-xs font-semibold text-tealmed-600 hover:underline">View all</a>
                            </div>
                            @forelse(\App\Models\AppNotification::visibleTo(auth()->user())->latest()->limit(5)->get() as $n)
                                <div class="border-b border-slate-50 px-4 py-3 last:border-0 dark:border-navy-800/60">
                                    <p class="text-sm font-semibold {{ $n->read_at ? 'text-slate-500' : 'text-slate-800 dark:text-slate-100' }}">{{ $n->title }}</p>
                                    <p class="mt-0.5 line-clamp-2 text-xs text-slate-500">{{ $n->message }}</p>
                                    <p class="mt-1 text-[11px] text-slate-400">{{ $n->created_at->diffForHumans() }}</p>
                                </div>
                            @empty
                                <p class="px-4 py-6 text-center text-sm text-slate-500">No notifications yet.</p>
                            @endforelse
                        </div>
                    </div>

                    {{-- Profile --}}
                    <div class="relative" x-data="{ open: false }" @click.outside="open = false">
                        <button @click="open = !open" class="flex items-center gap-2 rounded-full p-1.5 transition hover:bg-navy-50 dark:hover:bg-navy-800">
                            @if(auth()->user()->photoUrl())
                                <img src="{{ auth()->user()->photoUrl() }}" class="h-9 w-9 rounded-full object-cover" alt="">
                            @else
                                <span class="flex h-9 w-9 items-center justify-center rounded-full bg-navy-900 text-xs font-bold text-white dark:bg-white dark:text-navy-900">{{ auth()->user()->initials() }}</span>
                            @endif
                            <span class="hidden text-left sm:block">
                                <span class="block max-w-32 truncate text-sm font-semibold">{{ auth()->user()->name }}</span>
                                <span class="block text-xs text-slate-500">{{ auth()->user()->primaryRole() }}</span>
                            </span>
                            <x-icon name="chevron-down" class="h-4 w-4 text-slate-400" />
                        </button>
                        <div x-show="open" x-cloak class="absolute right-0 top-full z-30 mt-2 w-64 overflow-hidden rounded-2xl border border-navy-200/80 bg-white py-1 shadow-lift dark:border-navy-800 dark:bg-navy-900">
                            <div class="flex items-center gap-3 border-b border-navy-100 px-4 py-3 dark:border-navy-800">
                                @if(auth()->user()->photoUrl())
                                    <img src="{{ auth()->user()->photoUrl() }}" class="h-11 w-11 shrink-0 rounded-full object-cover" alt="">
                                @else
                                    <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-navy-900 text-sm font-bold text-white dark:bg-white dark:text-navy-900">{{ auth()->user()->initials() }}</span>
                                @endif
                                <span class="min-w-0">
                                    <span class="block truncate text-sm font-semibold text-navy-900 dark:text-white">{{ auth()->user()->name }}</span>
                                    <span class="block truncate text-xs text-slate-500 dark:text-slate-400">{{ auth()->user()->email }}</span>
                                    <span class="mt-0.5 block text-[11px] font-semibold uppercase tracking-eyebrow text-tealmed-600">{{ auth()->user()->primaryRole() }}</span>
                                </span>
                            </div>
                            <a href="{{ route('profile.edit') }}" class="block px-4 py-2.5 text-sm hover:bg-navy-50 dark:hover:bg-navy-800">My Profile</a>
                            @can('settings.view')
                                <a href="{{ route('settings.index') }}" class="block px-4 py-2.5 text-sm hover:bg-navy-50 dark:hover:bg-navy-800">Settings</a>
                            @endcan
                            <a href="{{ route('home') }}" class="block px-4 py-2.5 text-sm hover:bg-navy-50 dark:hover:bg-navy-800">View Website</a>
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button class="flex w-full items-center gap-2 px-4 py-2.5 text-left text-sm text-red-600 hover:bg-red-50 dark:hover:bg-red-950/40">
                                    <x-icon name="log-out" class="h-4 w-4" /> Log Out
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </header>

        {{-- Page heading / breadcrumbs --}}
        <div class="px-4 pt-6 sm:px-6">
            @isset($header)
                {{ $header }}
            @endisset
            @if(session('success'))
                {{-- Small success toast (bottom-right, auto-dismiss) — no big popups --}}
                <div x-data="{ show: true }" x-show="show" x-init="setTimeout(() => show = false, 6000)"
                     class="fixed bottom-5 right-5 z-50 flex max-w-sm items-start gap-2.5 rounded-2xl bg-navy-900 px-4 py-3 text-sm font-medium text-white shadow-lift dark:bg-white dark:text-navy-900">
                    <x-icon name="check" class="mt-0.5 h-5 w-5 shrink-0 text-tealmed-300 dark:text-tealmed-600" />
                    <span>{{ session('success') }}</span>
                    <button @click="show = false" class="ml-1 shrink-0 text-white/60 hover:text-white dark:text-navy-400 dark:hover:text-navy-900"><x-icon name="x" class="h-4 w-4" /></button>
                </div>
            @endif
            @if(session('error'))
                <div class="mb-4 flex items-start gap-3 rounded-2xl bg-red-50 px-4 py-3 text-sm font-medium text-red-800 ring-1 ring-red-200 dark:bg-red-950/40 dark:text-red-300 dark:ring-red-900">
                    <x-icon name="x" class="mt-0.5 h-5 w-5 shrink-0" /> {{ session('error') }}
                </div>
            @endif
        </div>

        <main class="flex-1 px-4 pb-10 pt-2 sm:px-6">
            {{ $slot }}
        </main>

        <footer class="border-t border-navy-200/80 px-6 py-4 text-center text-xs text-slate-400 dark:border-navy-800">
            {{ \App\Models\Setting::get('hospital_name') }} — Hospital Management System · Phase 1 Foundation
        </footer>
    </div>
</div>

<script>
    function globalSearch() {
        return {
            q: '', results: [], open: false, loading: false,
            async fetchResults() {
                if (this.q.trim().length < 2) { this.results = []; this.open = false; return; }
                this.loading = true; this.open = true;
                try {
                    const res = await fetch('{{ route('search') }}?q=' + encodeURIComponent(this.q), { headers: { 'Accept': 'application/json' } });
                    const data = await res.json();
                    this.results = data.results || [];
                } catch (e) { this.results = []; }
                this.loading = false;
            }
        };
    }
</script>
</body>
</html>
