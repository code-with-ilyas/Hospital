<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <a href="{{ route('inventory.purchase-orders.index') }}" class="hover:text-navy-900 dark:hover:text-white">Purchase Orders</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <span class="font-semibold text-tealmed-600">{{ $order->exists ? 'Edit PO' : 'New PO' }}</span>
        </nav>
        <p class="eyebrow">Procurement</p>
        <h1 class="mt-1 font-display text-3xl font-semibold text-navy-900 dark:text-white">{{ $order->exists ? 'Edit Purchase Order' : 'New Purchase Order' }}</h1><div class="teal-rule !mt-3"></div>
    </x-slot>
    @if($errors->any())<div class="mb-4 rounded-2xl bg-red-50 px-4 py-3 text-sm font-medium text-red-800 ring-1 ring-red-100 dark:bg-red-950/40 dark:text-red-300">{{ $errors->first() }}</div>@endif
    <form method="POST" action="{{ $order->exists ? route('inventory.purchase-orders.update', $order) : route('inventory.purchase-orders.store') }}" class="card p-6" x-data="poForm()">
        @csrf @if($order->exists) @method('PUT') @endif
        <div class="grid gap-5 sm:grid-cols-3">
            <div><label class="hms-label">Supplier *</label><select name="supplier_id" required class="hms-input"><option value="">— Select supplier —</option>@foreach($suppliers as $s)<option value="{{ $s->id }}" @selected(old('supplier_id', $order->supplier_id) == $s->id)>{{ $s->name }}</option>@endforeach</select></div>
            <div><label class="hms-label">Order Date *</label><input name="order_date" type="date" value="{{ old('order_date', $order->order_date?->toDateString() ?? now()->toDateString()) }}" required class="hms-input"></div>
            <div><label class="hms-label">Expected Date</label><input name="expected_date" type="date" value="{{ old('expected_date', $order->expected_date?->toDateString()) }}" class="hms-input"></div>
        </div>
        <h2 class="mt-8 font-bold text-slate-900 dark:text-white">Items</h2><div class="teal-rule !mt-2"></div>
        <div class="mt-4 space-y-3">
            <template x-for="(line, i) in lines" :key="i">
                <div class="grid gap-3 rounded-2xl bg-slate-50 p-3 ring-1 ring-slate-100 dark:bg-navy-800/60 dark:ring-navy-700 sm:grid-cols-4">
                    <select :name="`lines[${i}][item_id]`" x-model="line.item_id" required class="hms-input sm:col-span-2">
                        <option value="">— Select item —</option>
                        @foreach($items as $item)<option value="{{ $item->id }}">{{ $item->name }} ({{ $item->code }})</option>@endforeach
                    </select>
                    <input :name="`lines[${i}][quantity]`" x-model.number="line.quantity" type="number" min="1" required placeholder="Qty" class="hms-input">
                    <div class="flex gap-2">
                        <input :name="`lines[${i}][rate]`" x-model.number="line.rate" type="number" step="0.01" min="0" required placeholder="Rate PKR" class="hms-input">
                        <button type="button" @click="removeLine(i)" class="btn-ghost !px-3 text-red-600">×</button>
                    </div>
                </div>
            </template>
        </div>
        <div class="mt-3 flex flex-wrap items-center justify-between gap-3">
            <button type="button" @click="addLine()" class="btn-ghost">+ Add Line</button>
            <p class="text-sm font-bold">Total: PKR <span x-text="total().toLocaleString('en-PK', {minimumFractionDigits: 0})"></span></p>
        </div>
        <div class="mt-5"><label class="hms-label">Notes</label><textarea name="notes" rows="2" class="hms-input">{{ old('notes', $order->notes) }}</textarea></div>
        <div class="mt-6 flex flex-wrap gap-2">
            <button name="submit" value="1" class="btn-teal"><x-icon name="check" class="h-4 w-4" /> Submit for Approval</button>
            <button class="btn-ghost">Save as Draft</button>
            <a href="{{ route('inventory.purchase-orders.index') }}" class="btn-ghost">Cancel</a>
        </div>
    </form>
    @php($poLines = old('lines', $order->exists ? $order->items->map(fn ($i) => ['item_id' => $i->item_id, 'quantity' => $i->quantity, 'rate' => \App\Support\Money::rupees((int) $i->rate_paisa)])->values() : [['item_id' => '', 'quantity' => 1, 'rate' => 0]]))
    <script>
        function poForm() {
            return {
                lines: @json($poLines),
                addLine() { this.lines.push({ item_id: '', quantity: 1, rate: 0 }); },
                removeLine(i) { if (this.lines.length > 1) this.lines.splice(i, 1); },
                total() { return this.lines.reduce((sum, l) => sum + (Number(l.quantity) || 0) * (Number(l.rate) || 0), 0); }
            };
        }
    </script>
</x-app-layout>
