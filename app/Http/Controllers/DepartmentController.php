<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreDepartmentRequest;
use App\Models\Department;
use App\Support\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class DepartmentController extends Controller
{
    public function index(Request $request): View
    {
        $departments = Department::withCount(['doctors' => fn ($q) => $q->where('is_active', true)])
            ->when($request->filled('search'), fn ($q) => $q->where('name', 'like', '%'.$request->search.'%'))
            ->orderBy('sort_order')->orderBy('name')
            ->paginate(10)->withQueryString();

        return view('departments.index', compact('departments'));
    }

    public function store(StoreDepartmentRequest $request): RedirectResponse
    {
        $department = Department::create([
            ...$request->validated(),
            'slug' => Str::slug($request->name),
            'sort_order' => (Department::max('sort_order') ?? 0) + 1,
        ]);

        AuditLogger::log('departments.created', $department, "Department '{$department->name}' created");

        return back()->with('success', 'Department created successfully.');
    }

    public function update(StoreDepartmentRequest $request, Department $department): RedirectResponse
    {
        $department->update([
            ...$request->validated(),
            'slug' => Str::slug($request->name),
        ]);

        AuditLogger::log('departments.updated', $department, "Department '{$department->name}' updated");

        return back()->with('success', 'Department updated successfully.');
    }

    public function destroy(Department $department): RedirectResponse
    {
        if ($department->doctors()->exists()) {
            return back()->with('error', 'This department has doctors assigned. Reassign them before deleting.');
        }

        $name = $department->name;
        $department->delete();
        AuditLogger::log('departments.deleted', null, "Department '{$name}' deleted");

        return back()->with('success', 'Department deleted successfully.');
    }
}
