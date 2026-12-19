<?php

namespace App\Http\Controllers;

use App\Models\BillingExpense;
use App\Models\InvGoodsReceipt;
use App\Models\InvItem;
use App\Models\InvPurchaseOrder;
use App\Models\InvStore;
use App\Models\InvSupplier;
use App\Services\InventoryService;
use App\Support\Money;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Purchase orders + goods receiving (Phase 5B). */
class PurchaseOrderController extends Controller
{
    public function __construct(private InventoryService $inventory) {}

    public function index(Request $request): View
    {
        $orders = InvPurchaseOrder::search($request->input('q'))
            ->when($request->input('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->with(['supplier', 'creator', 'approver'])->latest('id')->paginate(5)->withQueryString();

        if ($request->boolean('partial')) {
            return view('inventory._po_list', compact('orders'));
        }

        $kpis = [
            'pending' => InvPurchaseOrder::where('status', 'pending')->count(),
            'pending_value' => Money::pkr((int) InvPurchaseOrder::where('status', 'pending')->sum('total_paisa')),
            'open' => InvPurchaseOrder::whereIn('status', ['approved', 'partially_received'])->count(),
            'received_week' => InvGoodsReceipt::where('received_date', '>=', now()->subDays(7)->toDateString())->count(),
        ];

        return view('inventory.purchase-orders.index', compact('orders', 'kpis'));
    }

    public function create(): View
    {
        return view('inventory.purchase-orders.form', [
            'order' => new InvPurchaseOrder,
            'suppliers' => InvSupplier::where('is_active', true)->orderBy('name')->get(),
            'items' => InvItem::where('is_active', true)->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $order = InvPurchaseOrder::create([
            'supplier_id' => $data['supplier_id'],
            'status' => 'draft',
            'order_date' => $data['order_date'],
            'expected_date' => $data['expected_date'] ?? null,
            'notes' => $data['notes'] ?? null,
            'created_by' => $request->user()->id,
        ]);
        $this->syncLines($order, $data['lines']);
        if ($request->boolean('submit')) {
            $this->inventory->submitPo($order, $request->user());
        }

        return redirect()->route('inventory.purchase-orders.show', $order)->with('success', $request->boolean('submit') ? 'Purchase order submitted for approval.' : 'Purchase order saved as draft.');
    }

    public function show(InvPurchaseOrder $order): View
    {
        $order->load(['supplier', 'creator', 'approver', 'items.item', 'receipts.items.item', 'receipts.receiver', 'receipts.store', 'receipts.expense']);
        $stores = InvStore::active()->get();

        return view('inventory.purchase-orders.show', compact('order', 'stores'));
    }

    public function edit(InvPurchaseOrder $order): View|RedirectResponse
    {
        if ($order->status !== 'draft') {
            return redirect()->route('inventory.purchase-orders.show', $order)->withErrors(['po' => 'Only a draft purchase order can be edited.']);
        }
        $order->load('items');

        return view('inventory.purchase-orders.form', [
            'order' => $order,
            'suppliers' => InvSupplier::where('is_active', true)->orderBy('name')->get(),
            'items' => InvItem::where('is_active', true)->orderBy('name')->get(),
        ]);
    }

    public function update(Request $request, InvPurchaseOrder $order): RedirectResponse
    {
        if ($order->status !== 'draft') {
            return back()->withErrors(['po' => 'Only a draft purchase order can be edited.']);
        }
        $data = $this->validated($request);
        $order->update([
            'supplier_id' => $data['supplier_id'],
            'order_date' => $data['order_date'],
            'expected_date' => $data['expected_date'] ?? null,
            'notes' => $data['notes'] ?? null,
        ]);
        $order->items()->delete();
        $this->syncLines($order, $data['lines']);
        if ($request->boolean('submit')) {
            $this->inventory->submitPo($order, $request->user());
        }

        return redirect()->route('inventory.purchase-orders.show', $order)->with('success', 'Purchase order updated.');
    }

    public function submit(Request $request, InvPurchaseOrder $order): RedirectResponse
    {
        $this->inventory->submitPo($order, $request->user());

        return redirect()->route('inventory.purchase-orders.show', $order)->with('success', 'Submitted for approval.');
    }

    public function approve(Request $request, InvPurchaseOrder $order): RedirectResponse
    {
        $this->inventory->approvePo($order, $request->user());

        return redirect()->route('inventory.purchase-orders.show', $order)->with('success', 'Purchase order approved — goods can now be received.');
    }

    public function cancel(Request $request, InvPurchaseOrder $order): RedirectResponse
    {
        $data = $request->validate(['cancel_reason' => ['required', 'string', 'max:1000']]);
        $this->inventory->cancelPo($order, $request->user(), $data['cancel_reason']);

        return redirect()->route('inventory.purchase-orders.show', $order)->with('success', 'Purchase order cancelled.');
    }

    public function receive(Request $request, InvPurchaseOrder $order): RedirectResponse
    {
        $data = $request->validate([
            'store_id' => ['required', 'exists:inv_stores,id'],
            'received_date' => ['nullable', 'date'],
            'vendor_bill_number' => ['nullable', 'string', 'max:80'],
            'vendor_bill_amount' => ['nullable', 'numeric', 'min:0'],
            'method' => ['nullable', Rule::in(array_keys(BillingExpense::METHODS))],
            'notes' => ['nullable', 'string', 'max:1000'],
            'lines' => ['required', 'array'],
            'lines.*' => ['nullable', 'integer', 'min:0'],
        ]);
        $grn = $this->inventory->receiveGoods($order, (int) $data['store_id'], $data['lines'], $request->user(), [
            'received_date' => $data['received_date'] ?? null,
            'vendor_bill_number' => $data['vendor_bill_number'] ?? null,
            'vendor_bill_amount_paisa' => isset($data['vendor_bill_amount']) ? Money::toPaisa($data['vendor_bill_amount']) : null,
            'method' => $data['method'] ?? 'bank',
            'notes' => $data['notes'] ?? null,
        ]);

        return redirect()->route('inventory.purchase-orders.show', $order)->with('success', "Goods received ({$grn->grn_number}) — stock and vendor bill updated.");
    }

    public function print(InvPurchaseOrder $order): View
    {
        $order->load(['supplier', 'items.item', 'creator', 'approver']);

        return view('inventory.purchase-orders.print', compact('order'));
    }

    public function pdf(InvPurchaseOrder $order): Response
    {
        $order->load(['supplier', 'items.item', 'creator', 'approver']);
        $pdf = Pdf::loadView('inventory.purchase-orders.pdf', compact('order'))->setPaper('a4');

        return $pdf->download('purchase-order-'.$order->po_number.'.pdf');
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'supplier_id' => ['required', 'exists:inv_suppliers,id'],
            'order_date' => ['required', 'date'],
            'expected_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.item_id' => ['required', 'exists:inv_items,id'],
            'lines.*.quantity' => ['required', 'integer', 'min:1'],
            'lines.*.rate' => ['required', 'numeric', 'min:0'],
        ]);
    }

    private function syncLines(InvPurchaseOrder $order, array $lines): void
    {
        foreach ($lines as $line) {
            $order->items()->create([
                'item_id' => $line['item_id'],
                'quantity' => (int) $line['quantity'],
                'rate_paisa' => Money::toPaisa($line['rate']),
            ]);
        }
        $order->recalculateTotal();
    }
}
