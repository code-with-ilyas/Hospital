<div class="grid gap-4 sm:grid-cols-2">
    <div>
        <label class="hms-label">Ward name *</label>
        <input name="name" required value="{{ old('name', $ward->name ?? '') }}" class="hms-input" placeholder="e.g. Medical Ward A">
        @error('name')<p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>@enderror
    </div>
    <div>
        <label class="hms-label">Ward type *</label>
        <select name="type" class="hms-input" required>
            @foreach(\App\Models\Ward::TYPES as $value => $label)<option value="{{ $value }}" @selected(old('type', $ward->type ?? 'general') === $value)>{{ $label }}</option>@endforeach
        </select>
    </div>
    <div>
        <label class="hms-label">Floor</label>
        <input name="floor" value="{{ old('floor', $ward->floor ?? '') }}" class="hms-input" placeholder="e.g. 2nd Floor">
    </div>
    <div>
        <label class="hms-label">Daily charge (PKR)</label>
        <input name="daily_charge" type="number" step="0.01" min="0" value="{{ old('daily_charge', $ward->daily_charge ?? 0) }}" class="hms-input">
        <p class="mt-1 text-xs text-slate-400">Stored now, billed in Phase 5. A bed can override this rate.</p>
    </div>
    <div class="sm:col-span-2">
        <label class="hms-label">Description</label>
        <textarea name="description" rows="2" class="hms-input" placeholder="Short note about this ward…">{{ old('description', $ward->description ?? '') }}</textarea>
    </div>
    <label class="flex items-center gap-2 text-sm font-medium sm:col-span-2">
        <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $ward->is_active ?? true)) class="h-4 w-4 rounded border-slate-300 text-tealmed-600 focus:ring-tealmed-600">
        Active — this ward can take admissions
    </label>
    @isset($ward)
        <p class="text-xs text-slate-400 sm:col-span-2">Capacity: {{ $ward->beds_count ?? $ward->beds()->count() }} bed(s) — counted automatically from beds on the bed board.</p>
    @endisset
</div>
