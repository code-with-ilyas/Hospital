<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" /> <span class="font-semibold text-tealmed-600">Notifications</span>
        </nav>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="font-display text-3xl font-semibold text-navy-900 dark:text-white">Notifications</h1><div class="teal-rule !mt-3"></div>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">System alerts for appointments, admissions, lab results, stock and payments.</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('notifications.center') }}" class="btn-primary"><x-icon name="send" class="h-4 w-4" /> Notification Center</a>
                @can('notifications.update')
                    <form method="POST" action="{{ route('notifications.readAll') }}">
                        @csrf
                        <button class="btn-ghost"><x-icon name="check" class="h-4 w-4" /> Mark all as read</button>
                    </form>
                @endcan
            </div>
        </div>
    </x-slot>

    <div class="space-y-3">
        @forelse($notifications as $notification)
            <div class="card flex items-start gap-4 p-5 {{ $notification->read_at ? 'opacity-70' : '' }}">
                <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl {{ $notification->type === 'warning' ? 'bg-amber-50 text-amber-600' : ($notification->type === 'success' ? 'bg-emerald-50 text-emerald-600' : ($notification->type === 'critical' ? 'bg-red-50 text-red-600' : 'bg-medical-50 text-medical-600')) }} dark:bg-navy-800">
                    <x-icon name="bell" class="h-5 w-5" />
                </span>
                <div class="min-w-0 flex-1">
                    <p class="font-bold text-slate-900 dark:text-white">{{ $notification->title }}</p>
                    <p class="mt-1 text-sm text-slate-600 dark:text-slate-300">{{ $notification->message }}</p>
                    <p class="mt-2 text-xs text-slate-400">{{ $notification->created_at->format('d-m-Y h:i A') }} · {{ $notification->created_at->diffForHumans() }}</p>
                </div>
                @if(! $notification->read_at)
                    @can('notifications.update')
                        <form method="POST" action="{{ route('notifications.read', $notification) }}">
                            @csrf
                            <button class="btn-ghost px-3 py-1.5 text-xs">Mark read</button>
                        </form>
                    @endcan
                @else
                    <span class="badge bg-slate-100 text-slate-500 dark:bg-navy-800">Read</span>
                @endif
            </div>
        @empty
            <div class="card p-12 text-center">
                <span class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-medical-50 text-medical-600 dark:bg-navy-800"><x-icon name="bell" class="h-7 w-7" /></span>
                <p class="mt-4 font-bold text-slate-900 dark:text-white">No notifications yet</p>
                <p class="mt-1 text-sm text-slate-500">Alerts about appointments, lab results, low stock and payments will appear here.</p>
            </div>
        @endforelse
    </div>
    <div class="mt-4">{{ $notifications->links() }}</div>
</x-app-layout>
