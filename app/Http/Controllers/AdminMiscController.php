<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Spatie\Permission\Models\Role;

class AdminMiscController extends Controller
{
    public function roles(): View
    {
        return view('roles.index', [
            'roles' => Role::with('permissions')->withCount('users')->orderBy('name')->get(),
        ]);
    }

    public function audit(Request $request): View
    {
        $logs = AuditLog::with('user')
            ->when($request->filled('action'), fn ($q) => $q->where('action', 'like', '%'.$request->action.'%'))
            ->latest()
            ->paginate(15)->withQueryString();

        return view('audit.index', compact('logs'));
    }

    public function portal(): View
    {
        return view('portal.index');
    }
}
