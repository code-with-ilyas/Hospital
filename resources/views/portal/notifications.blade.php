<x-portal-layout title="My Notifications">
    <p class="eyebrow">Patient Portal</p>
    <h1 class="mt-1 font-display text-3xl font-semibold text-navy-900">My Notifications</h1><div class="teal-rule !mt-3"></div>
    <p class="mt-1 text-sm text-slate-500">Appointment reminders, report-ready alerts and bill reminders sent to you by the hospital.</p>

    <div class="mt-5 space-y-3">
        @forelse($messages as $message)
            <div class="card flex items-start gap-3 p-4">
                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-tealmed-50 text-tealmed-600"><x-icon name="bell" class="h-5 w-5" /></span>
                <span class="min-w-0 flex-1">
                    <span class="block text-sm font-bold text-slate-800">{{ $message->templateLabel() }}</span>
                    <span class="mt-0.5 block text-sm text-slate-600">{{ $message->body_snapshot }}</span>
                    <span class="mt-1 block text-xs text-slate-400">{{ $message->created_at->format('d-m-Y h:i A') }} · {{ $message->channelLabel() }}</span>
                </span>
                <span class="badge {{ $message->statusBadgeClasses() }} ring-1">{{ $message->statusLabel() }}</span>
            </div>
        @empty
            <div class="card p-10 text-center">
                <p class="font-bold text-slate-800">No notifications yet</p>
                <p class="mt-1 text-sm text-slate-500">Reminders and alerts from the hospital will appear here.</p>
            </div>
        @endforelse
    </div>
    <div class="mt-4">{{ $messages->links() }}</div>
</x-portal-layout>
