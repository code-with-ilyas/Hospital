<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" /> <span class="font-semibold text-tealmed-600">My Profile</span>
        </nav>
        <h1 class="font-display text-3xl font-semibold text-navy-900 dark:text-white">My Profile</h1><div class="teal-rule !mt-3"></div>
        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Your photo appears in the top bar, sidebar and staff lists.</p>
    </x-slot>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <div class="card p-6">
                @include('profile.partials.update-profile-information-form')
            </div>

            <div class="card p-6">
                @include('profile.partials.update-password-form')
            </div>
        </div>

        <div class="space-y-6">
            <div class="card p-6 text-center">
                @if($user->photoUrl())
                    <img src="{{ $user->photoUrl() }}" class="mx-auto h-24 w-24 rounded-full object-cover ring-4 ring-tealmed-600/15" alt="{{ $user->name }}">
                @else
                    <span class="mx-auto flex h-24 w-24 items-center justify-center rounded-full bg-navy-900 font-display text-3xl font-semibold text-white ring-4 ring-tealmed-600/15 dark:bg-white dark:text-navy-900">{{ $user->initials() }}</span>
                @endif
                <h2 class="mt-4 font-display text-xl font-semibold text-navy-900 dark:text-white">{{ $user->name }}</h2>
                <p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">{{ $user->email }}</p>
                <span class="mt-3 inline-flex items-center gap-1.5 rounded-full bg-tealmed-600/10 px-3 py-1 text-xs font-semibold text-tealmed-700 dark:text-tealmed-400">
                    <x-icon name="shield-check" class="h-3.5 w-3.5" /> {{ $user->primaryRole() }}
                </span>
                <dl class="mt-5 space-y-2 border-t border-slate-100 pt-4 text-left text-sm dark:border-navy-800">
                    <div class="flex justify-between gap-3"><dt class="text-slate-500 dark:text-slate-400">Phone</dt><dd class="font-medium text-slate-800 dark:text-slate-100">{{ $user->phone ?: '—' }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-slate-500 dark:text-slate-400">Last login</dt><dd class="font-medium text-slate-800 dark:text-slate-100">{{ $user->last_login_at?->format('d-m-Y h:i A') ?: '—' }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-slate-500 dark:text-slate-400">Member since</dt><dd class="font-medium text-slate-800 dark:text-slate-100">{{ $user->created_at?->format('d-m-Y') }}</dd></div>
                </dl>
            </div>

            <div class="card border-red-200/70 p-6 dark:border-red-900/50">
                @include('profile.partials.delete-user-form')
            </div>
        </div>
    </div>
</x-app-layout>
