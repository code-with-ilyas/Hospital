<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\InvItem;
use App\Models\InvPurchaseOrder;
use App\Models\InvStockIssue;
use App\Models\InvStockIssueItem;
use App\Models\InvStore;
use App\Models\InvSupplier;
use App\Services\InventoryService;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** General Inventory (Phase 5B): items, suppliers, stores, stock, issues. */
class InventoryController extends Controller
{
    public function __construct(private InventoryService $inventory) {}

    public function index(Request $request): View
    {
        $items = InvItem::search($request->input('q'))
            ->when($request->input('filter') === 'low', fn ($q) => $q->where('is_active', true))
            ->with('balances.store')->orderBy('name')->paginate(5)->withQueryString();
        if ($request->input('filter') === 'low') {
            // Low-stock filter is computed on totals; keep the page small by
            // filtering the full (small) catalogue then re-paginating manually.
            $low = $this->inventory->lowStockItems();
            $items = new LengthAwarePaginator(
                $low->forPage($request->integer('page', 1), 5)->values(),
                $low->count(), 5, $request->integer('page', 1),
                ['path' => $request->url(), 'query' => $request->query()]
            );
        }

        if ($request->boolean('partial')) {
            return view('inventory._items_list', compact('items'));
        }

        $lowStock = $this->inventory->lowStockItems();
        $kpis = [
            'items_in_stock' => InvItem::where('is_active', true)->with('balances')->get()->filter(fn ($i) => $i->totalQuantity() > 0)->count(),
            'low_stock' => $lowStock->count(),
            'pending_pos' => InvPurchaseOrder::where('status', 'pending')->count(),
            'pending_po_value' => Money::pkr((int) InvPurchaseOrder::where('status', 'pending')->sum('total_paisa')),
            'stock_value' => Money::pkr($this->inventory->storeWiseStock()['grand_total_paisa']),
        ];
        $recentPos = InvPurchaseOrder::with('supplier')->latest('id')->limit(5)->get();
        $report = $this->inventory->storeWiseStock();

        return view('inventory.index', compact('items', 'kpis', 'lowStock', 'recentPos', 'report'));
    }

    // ---------------- Items ----------------

    public function createItem(): View
    {
        return view('inventory.items.form', ['item' => new InvItem]);
    }

    public function storeItem(Request $request): RedirectResponse
    {
        $item = InvItem::create($this->validatedItem($request));

        return redirect()->route('inventory.items.show', $item)->with('success', 'Item added.');
    }

    public function showItem(InvItem $item): View
    {
        $item->load('balances.store');
        $movements = $item->movements()->with(['store', 'mover'])->paginate(5)->withQueryString();
        $stores = InvStore::active()->get();

        return view('inventory.items.show', compact('item', 'movements', 'stores'));
    }

    public function editItem(InvItem $item): View
    {
        return view('inventory.items.form', compact('item'));
    }

    public function updateItem(Request $request, InvItem $item): RedirectResponse
    {
        $item->update($this->validatedItem($request, $item));

        return redirect()->route('inventory.items.show', $item)->with('success', 'Item updated.');
    }

    public function destroyItem(InvItem $item): RedirectResponse
    {
        if ($item->movements()->exists() || $item->totalQuantity() > 0) {
            $item->update(['is_active' => false]);

            return redirect()->route('inventory.index')->with('success', 'Item deactivated (movement history kept).');
        }
        $item->delete();

        return redirect()->route('inventory.index')->with('success', 'Item deleted.');
    }

    // ---------------- Suppliers & stores ----------------

    public function suppliers(Request $request): View
    {
        $suppliers = InvSupplier::search($request->input('q'))->orderBy('name')->paginate(5)->withQueryString();

        if ($request->boolean('partial')) {
            return view('inventory._suppliers_list', compact('suppliers'));
        }

        return view('inventory.suppliers', compact('suppliers'));
    }

    public function storeSupplier(Request $request): RedirectResponse
    {
        InvSupplier::create($this->validatedSupplier($request));

        return redirect()->route('inventory.suppliers')->with('success', 'Supplier added.');
    }

    public function updateSupplier(Request $request, InvSupplier $supplier): RedirectResponse
    {
        $supplier->update($this->validatedSupplier($request));

        return redirect()->route('inventory.suppliers')->with('success', 'Supplier updated.');
    }

    public function destroySupplier(InvSupplier $supplier): RedirectResponse
    {
        if ($supplier->purchaseOrders()->exists()) {
            $supplier->update(['is_active' => false]);

            return redirect()->route('inventory.suppliers')->with('success', 'Supplier deactivated (PO history kept).');
        }
        $supplier->delete();

        return redirect()->route('inventory.suppliers')->with('success', 'Supplier deleted.');
    }

    public function stores(): View
    {
        $stores = InvStore::withCount('balances')->orderBy('name')->paginate(5);

        return view('inventory.stores', compact('stores'));
    }

    public function storeStore(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique('inv_stores', 'name')],
            'code' => ['nullable', 'string', 'max:20', Rule::unique('inv_stores', 'code')],
            'location' => ['nullable', 'string', 'max:255'],
        ]);
        InvStore::create($data + ['is_active' => true]);

        return redirect()->route('inventory.stores')->with('success', 'Store added.');
    }

    public function updateStore(Request $request, InvStore $store): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique('inv_stores', 'name')->ignore($store->id)],
            'code' => ['nullable', 'string', 'max:20', Rule::unique('inv_stores', 'code')->ignore($store->id)],
            'location' => ['nullable', 'string', 'max:255'],
            'is_active' => ['nullable', 'boolean'],
        ]);
        $data['is_active'] = $request->boolean('is_active');
        $store->update($data);

        return redirect()->route('inventory.stores')->with('success', 'Store updated.');
    }

    // ---------------- Issues / returns / adjustments ----------------

    public function issues(Request $request): View
    {
        $issues = InvStockIssue::search($request->input('q'))->with(['store', 'issuer'])
            ->latest('id')->paginate(5)->withQueryString();
        $items = InvItem::where('is_active', true)->orderBy('name')->get();
        $stores = InvStore::active()->get();
        $departments = Department::active()->get();

        if ($request->boolean('partial')) {
            return view('inventory._issues_list', compact('issues'));
        }

        return view('inventory.issues', compact('issues', 'items', 'stores', 'departments'));
    }

    public function storeIssue(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'store_id' => ['required', 'exists:inv_stores,id'],
            'issued_to_type' => ['required', Rule::in(array_keys(InvStockIssue::TO_TYPES))],
            'issued_to_name' => ['required', 'string', 'max:120'],
            'department_id' => ['nullable', 'exists:departments,id'],
            'issue_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'lines' => ['required', 'array'],
            'lines.*' => ['nullable', 'integer', 'min:0'],
        ]);
        $issue = $this->inventory->issueStock(
            (int) $data['store_id'], $data['issued_to_type'], $data['issued_to_name'],
            $data['department_id'] ?? null, $data['lines'], $request->user(),
            $data['notes'] ?? null, $data['issue_date'] ?? null
        );

        return redirect()->route('inventory.issues.show', $issue)->with('success', 'Stock issued — balances updated.');
    }

    public function showIssue(InvStockIssue $issue): View
    {
        $issue->load(['store', 'issuer', 'items.item']);

        return view('inventory.issue-show', compact('issue'));
    }

    public function returnIssueItem(Request $request, InvStockIssueItem $issueItem): RedirectResponse
    {
        $data = $request->validate([
            'quantity' => ['required', 'integer', 'min:1'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);
        $this->inventory->returnStock($issueItem->id, (int) $data['quantity'], $request->user(), $data['reason'] ?? null);

        return redirect()->route('inventory.issues.show', $issueItem->stock_issue_id)->with('success', 'Stock returned to store.');
    }

    public function openingStock(Request $request, InvItem $item): RedirectResponse
    {
        $data = $request->validate([
            'store_id' => ['required', 'exists:inv_stores,id'],
            'quantity' => ['required', 'integer', 'min:1'],
            'rate' => ['required', 'numeric', 'min:0'],
            'reason' => ['required', 'string', 'max:1000'],
        ]);
        $this->inventory->openingStock($item, (int) $data['store_id'], (int) $data['quantity'], Money::toPaisa($data['rate']), $data['reason'], $request->user());

        return redirect()->route('inventory.items.show', $item)->with('success', 'Opening stock recorded.');
    }

    public function adjustStock(Request $request, InvItem $item): RedirectResponse
    {
        $data = $request->validate([
            'store_id' => ['required', 'exists:inv_stores,id'],
            'quantity' => ['required', 'integer', 'not_in:0'],
            'reason' => ['required', 'string', 'max:1000'],
        ]);
        $this->inventory->adjustStock($item, (int) $data['store_id'], (int) $data['quantity'], $data['reason'], $request->user());

        return redirect()->route('inventory.items.show', $item)->with('success', 'Stock adjustment recorded.');
    }

    public function report(): View
    {
        $report = $this->inventory->storeWiseStock();
        $lowStock = $this->inventory->lowStockItems();

        return view('inventory.report', compact('report', 'lowStock'));
    }

    // ---------------- helpers ----------------

    private function validatedItem(Request $request, ?InvItem $item = null): array
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:40', Rule::unique('inv_items', 'code')->ignore($item?->id)],
            'name' => ['required', 'string', 'max:160'],
            'category' => ['required', 'string', 'max:80'],
            'unit' => ['required', 'string', 'max:30'],
            'reorder_level' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
        ]);
        $data['reorder_level'] = $data['reorder_level'] ?? 0;
        $data['is_active'] = $request->boolean('is_active', true);

        return $data;
    }

    private function validatedSupplier(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'contact_person' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:120'],
            'address' => ['nullable', 'string', 'max:1000'],
            'ntn' => ['nullable', 'string', 'max:30'],
            'is_active' => ['nullable', 'boolean'],
        ]);
        $data['is_active'] = $request->boolean('is_active', true);

        return $data;
    }
}
