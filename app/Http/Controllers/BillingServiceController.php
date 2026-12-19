<?php

namespace App\Http\Controllers;

use App\Models\BillingService;
use App\Support\AuditLogger;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Services catalog CRUD (name, PKR price stored as paisa, active flag). */
class BillingServiceController extends Controller
{
    public function index(Request $request): View|Response
    {
        $services = BillingService::search($request->input('q'))
            ->orderBy('category')->orderBy('name')
            ->paginate(5)->withQueryString();

        if ($request->boolean('partial')) {
            return response(view('billing._services_list', ['services' => $services])->render());
        }

        return view('billing.services', ['services' => $services]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $service = BillingService::create([
            'name' => $data['name'],
            'code' => $data['code'] ?? null,
            'category' => $data['category'],
            'price_paisa' => Money::toPaisa($data['price']),
            'is_active' => $request->boolean('is_active', true),
        ]);
        AuditLogger::log('billing.service_created', $service, "Service '{$service->name}' created at ".Money::pkr((int) $service->price_paisa));

        return back()->with('success', "Service '{$service->name}' added.");
    }

    public function update(Request $request, BillingService $service): RedirectResponse
    {
        $data = $this->validated($request, $service);
        $service->update([
            'name' => $data['name'],
            'code' => $data['code'] ?? null,
            'category' => $data['category'],
            'price_paisa' => Money::toPaisa($data['price']),
            'is_active' => $request->boolean('is_active'),
        ]);
        AuditLogger::log('billing.service_updated', $service, "Service '{$service->name}' updated to ".Money::pkr((int) $service->price_paisa));

        return back()->with('success', "Service '{$service->name}' updated. Existing charges keep their snapshot price.");
    }

    public function destroy(BillingService $service): RedirectResponse
    {
        if ($service->charges()->exists()) {
            $service->update(['is_active' => false]);
            AuditLogger::log('billing.service_deactivated', $service, "Service '{$service->name}' deactivated (already used on charges)");

            return back()->with('success', "Service '{$service->name}' is used on existing charges, so it was deactivated instead of deleted.");
        }

        $name = $service->name;
        $service->delete();
        AuditLogger::log('billing.service_deleted', null, "Service '{$name}' deleted");

        return back()->with('success', "Service '{$name}' deleted.");
    }

    private function validated(Request $request, ?BillingService $service = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'code' => ['nullable', 'string', 'max:40', Rule::unique('billing_services', 'code')->ignore($service?->id)],
            'category' => ['required', Rule::in(BillingService::CATEGORIES)],
            'price' => ['required', 'numeric', 'min:0', 'max:10000000'],
            'is_active' => ['nullable', 'boolean'],
        ]);
    }
}
