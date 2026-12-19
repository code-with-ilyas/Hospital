<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <a href="{{ route('radiology.investigations') }}" class="hover:text-navy-900 dark:hover:text-white">Investigation Catalog</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <span class="font-semibold text-tealmed-600">Edit</span>
        </nav>
        <h1 class="mt-1 font-display text-3xl font-semibold text-navy-900 dark:text-white">Edit {{ $investigation->name }}</h1><div class="teal-rule !mt-3"></div>
    </x-slot>

    @if($errors->any())
        <div class="mb-4 rounded-2xl bg-red-50 px-4 py-3 text-sm font-medium text-red-800 ring-1 ring-red-100 dark:bg-red-950/40 dark:text-red-300">{{ $errors->first() }}</div>
    @endif

    <form method="POST" action="{{ route('radiology.investigations.update', $investigation) }}" class="card max-w-3xl p-6">
        @csrf @method('PUT')
        <div class="grid gap-4 sm:grid-cols-2">
            <div><label class="hms-label">Name *</label><input name="name" required value="{{ old('name', $investigation->name) }}" class="hms-input"></div>
            <div><label class="hms-label">Code *</label><input name="code" required value="{{ old('code', $investigation->code) }}" class="hms-input"></div>
            <div><label class="hms-label">Modality *</label>
                <select name="modality" class="hms-input">@foreach(\App\Models\RadiologyInvestigation::MODALITIES as $key => $label)<option value="{{ $key }}" @selected(old('modality', $investigation->modality) === $key)>{{ $label }}</option>@endforeach</select>
            </div>
            <div><label class="hms-label">Price (PKR) *</label><input name="price" type="number" step="0.01" min="0" required value="{{ old('price', $investigation->price_paisa / 100) }}" class="hms-input"></div>
            <div><label class="hms-label">Default Room</label><input name="default_room" value="{{ old('default_room', $investigation->default_room) }}" class="hms-input"></div>
            <div><label class="hms-label">Duration (minutes)</label><input name="duration_minutes" type="number" min="5" max="480" value="{{ old('duration_minutes', $investigation->duration_minutes) }}" class="hms-input"></div>
            <div class="sm:col-span-2"><label class="hms-label">Preparation Instructions</label><textarea name="preparation_instructions" rows="2" class="hms-input">{{ old('preparation_instructions', $investigation->preparation_instructions) }}</textarea></div>
            <label class="flex items-center gap-2.5 text-sm font-medium"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $investigation->is_active)) class="h-4 w-4 rounded border-slate-300 text-tealmed-600"> Active in catalog</label>
        </div>
        <div class="mt-6 flex flex-wrap gap-2">
            <button class="btn-teal">Save Changes</button>
            <a href="{{ route('radiology.investigations') }}" class="btn-ghost">Back to Catalog</a>
        </div>
    </form>
</x-app-layout>
