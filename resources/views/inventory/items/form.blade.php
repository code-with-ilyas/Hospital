<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <a href="{{ route('inventory.index') }}" class="hover:text-navy-900 dark:hover:text-white">Inventory</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <span class="font-semibold text-tealmed-600">{{ $item->exists ? 'Edit Item' : 'Add Item' }}</span>
        </nav>
        <p class="eyebrow">Phase 5B · Inventory</p>
        <h1 class="mt-1 font-display text-3xl font-semibold text-navy-900 dark:text-white">{{ $item->exists ? 'Edit Item' : 'Add Item' }}</h1><div class="teal-rule !mt-3"></div>
    </x-slot>
    @if($errors->any())<div class="mb-4 rounded-2xl bg-red-50 px-4 py-3 text-sm font-medium text-red-800 ring-1 ring-red-100 dark:bg-red-950/40 dark:text-red-300">{{ $errors->first() }}</div>@endif
    <form method="POST" action="{{ $item->exists ? route('inventory.items.update', $item) : route('inventory.items.store') }}" class="card p-6">
        @csrf @if($item->exists) @method('PUT') @endif
        <div class="grid gap-5 sm:grid-cols-2">
            <div><label class="hms-label">Item Code *</label><input name="code" value="{{ old('code', $item->code) }}" required placeholder="SG-M-001" class="hms-input"></div>
            <div><label class="hms-label">Item Name *</label><input name="name" value="{{ old('name', $item->name) }}" required placeholder="Surgical Gloves (M)" class="hms-input"></div>
            <div><label class="hms-label">Category *</label>
                <select name="category" required class="hms-input">@foreach(\App\Models\InvItem::CATEGORIES as $cat)<option value="{{ $cat }}" @selected(old('category', $item->category) === $cat)>{{ $cat }}</option>@endforeach</select>
            </div>
            <div><label class="hms-label">Unit *</label><input name="unit" value="{{ old('unit', $item->unit ?? 'pcs') }}" required placeholder="pcs, pairs, kits, ream…" class="hms-input"></div>
            <div><label class="hms-label">Reorder Level</label><input name="reorder_level" type="number" min="0" value="{{ old('reorder_level', $item->reorder_level ?? 0) }}" class="hms-input"><p class="mt-1 text-xs text-slate-400">Low-stock alert when total stock reaches this level.</p></div>
        </div>
        <label class="mt-5 flex items-center gap-2 text-sm font-medium"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $item->is_active ?? true)) class="rounded border-slate-300 text-tealmed-600 focus:ring-tealmed-500"> Active item</label>
        <div class="mt-6 flex flex-wrap gap-2"><button class="btn-teal"><x-icon name="check" class="h-4 w-4" /> {{ $item->exists ? 'Update Item' : 'Add Item' }}</button><a href="{{ route('inventory.index') }}" class="btn-ghost">Cancel</a></div>
    </form>
</x-app-layout>
