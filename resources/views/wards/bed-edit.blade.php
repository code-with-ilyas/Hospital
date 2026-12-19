<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <a href="{{ route('wards.index', ['ward' => $bed->ward_id, 'bed' => $bed->id]) }}" class="hover:text-navy-900 dark:hover:text-white">Wards &amp; Beds</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <span class="font-semibold text-tealmed-600">Edit Bed {{ $bed->bed_number }}</span>
        </nav>
        <h1 class="font-display text-3xl font-semibold text-navy-900 dark:text-white">Edit Bed {{ $bed->bed_number }}</h1><div class="teal-rule !mt-3"></div>
        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">{{ $bed->ward->name }} · Current status: {{ $bed->statusLabel() }}</p>
    </x-slot>

    @if($errors->any())
        <div class="mb-4 max-w-3xl rounded-2xl bg-red-50 px-4 py-3 text-sm font-medium text-red-800 ring-1 ring-red-100 dark:bg-red-950/40 dark:text-red-300">{{ $errors->first() }}</div>
    @endif

    <form method="POST" action="{{ route('beds.update', $bed) }}" class="card max-w-3xl p-6">
        @csrf @method('PUT')
        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label class="hms-label">Bed number *</label>
                <input name="bed_number" required value="{{ old('bed_number', $bed->bed_number) }}" class="hms-input">
                @error('bed_number')<p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="hms-label">Bed type</label>
                <select name="bed_type" class="hms-input">@foreach(\App\Models\Bed::TYPES as $value => $label)<option value="{{ $value }}" @selected(old('bed_type', $bed->bed_type) === $value)>{{ $label }}</option>@endforeach</select>
            </div>
            <div>
                <label class="hms-label">Status</label>
                <select name="status" class="hms-input">
                    @foreach(\App\Models\Bed::STATUSES as $value => $label)<option value="{{ $value }}" @selected(old('status', $bed->status) === $value)>{{ $label }}</option>@endforeach
                </select>
                <p class="mt-1 text-xs text-slate-400">Occupied is set only by admissions — discharge or transfer moves the bed.</p>
            </div>
            <div>
                <label class="hms-label">Daily charge override (PKR)</label>
                <input name="daily_charge" type="number" step="0.01" min="0" value="{{ old('daily_charge', $bed->daily_charge) }}" class="hms-input" placeholder="Ward rate: {{ number_format($bed->ward->daily_charge) }}">
            </div>
            <div class="sm:col-span-2">
                <label class="hms-label">Notes</label>
                <textarea name="notes" rows="2" class="hms-input" placeholder="e.g. Near nursing station, oxygen point…">{{ old('notes', $bed->notes) }}</textarea>
            </div>
            <label class="flex items-center gap-2 text-sm font-medium sm:col-span-2">
                <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $bed->is_active)) class="h-4 w-4 rounded border-slate-300 text-tealmed-600 focus:ring-tealmed-600">
                Active — this bed can be allocated
            </label>
        </div>
        <div class="mt-6 flex flex-wrap gap-2">
            <button class="btn-teal"><x-icon name="check" class="h-4 w-4" /> Save Bed</button>
            <a href="{{ route('wards.index', ['ward' => $bed->ward_id, 'bed' => $bed->id]) }}" class="btn-ghost">Cancel</a>
        </div>
    </form>

    @can('wards.delete')
        <div class="mt-6 card max-w-3xl border-red-200 p-5 dark:border-red-900">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <p class="font-bold text-red-700 dark:text-red-300">Delete this bed</p>
                    <p class="text-sm text-slate-500">Works only when the bed has no admission history. Otherwise set it to Maintenance.</p>
                </div>
                <form method="POST" action="{{ route('beds.destroy', $bed) }}" onsubmit="return confirm('Delete Bed {{ $bed->bed_number }}?')">
                    @csrf @method('DELETE')
                    <button class="btn-danger">Delete Bed</button>
                </form>
            </div>
        </div>
    @endcan
</x-app-layout>
