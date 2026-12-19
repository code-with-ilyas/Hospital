<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreUserRequest;
use App\Models\LoginHistory;
use App\Models\User;
use App\Support\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;
use Spatie\Permission\Models\Role;

class UserController extends Controller
{
    public function index(Request $request): View
    {
        $users = User::with('roles')
            ->when($request->filled('search'), fn ($q) => $q->where(fn ($w) => $w
                ->where('name', 'like', '%'.$request->search.'%')
                ->orWhere('email', 'like', '%'.$request->search.'%')))
            ->when($request->filled('role'), fn ($q) => $q->role($request->role))
            ->orderBy('name')
            ->paginate(10)->withQueryString();

        return view('users.index', [
            'users' => $users,
            'roles' => Role::orderBy('name')->pluck('name'),
            'loginHistories' => LoginHistory::with('user')->latest()->limit(10)->get(),
        ]);
    }

    public function store(StoreUserRequest $request): RedirectResponse
    {
        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'phone' => $request->phone,
            'password' => Hash::make($request->password),
            'is_active' => $request->boolean('is_active'),
            'email_verified_at' => now(),
        ]);
        $user->syncRoles([$request->role]);

        AuditLogger::log('users.created', $user, "User '{$user->name}' created with role {$request->role}");

        return back()->with('success', 'User created successfully.');
    }

    public function update(StoreUserRequest $request, User $user): RedirectResponse
    {
        $data = [
            'name' => $request->name,
            'email' => $request->email,
            'phone' => $request->phone,
            'is_active' => $request->boolean('is_active'),
        ];
        if ($request->filled('password')) {
            $data['password'] = Hash::make($request->password);
        }

        $previousRoles = $user->getRoleNames()->all();
        $user->update($data);
        $user->syncRoles([$request->role]);

        AuditLogger::log('users.updated', $user, "User '{$user->name}' updated (role {$request->role})");
        // Phase 7: role changes get their own searchable audit action.
        if ($previousRoles !== [$request->role]) {
            AuditLogger::log('users.role_changed', $user, "User '{$user->name}' role changed from ".implode(', ', $previousRoles ?: ['none'])." to {$request->role}");
        }

        return back()->with('success', 'User updated successfully.');
    }

    public function destroy(User $user): RedirectResponse
    {
        if ($user->id === auth()->id()) {
            return back()->with('error', 'You cannot delete your own account.');
        }
        if ($user->hasRole('Super Admin') && User::role('Super Admin')->count() <= 1) {
            return back()->with('error', 'The last Super Admin account cannot be deleted.');
        }

        $name = $user->name;
        $user->delete();
        AuditLogger::log('users.deleted', null, "User '{$name}' deleted");

        return back()->with('success', 'User deleted successfully.');
    }
}
