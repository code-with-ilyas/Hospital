<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" /> <span class="font-semibold text-tealmed-600">Users</span>
        </nav>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="font-display text-3xl font-semibold text-navy-900 dark:text-white">Users & Staff Accounts</h1><div class="teal-rule !mt-3"></div>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Public registration is closed — create accounts here and assign roles.</p>
            </div>
            @can('users.create')
                <button @click="$dispatch('open-user-modal')" class="btn-primary"><x-icon name="plus" class="h-4 w-4" /> Create User</button>
            @endcan
        </div>
    </x-slot>

    <div x-data="{ modal: false, editing: null, form: {} }"
         @open-user-modal.window="modal = true; editing = null; form = { name:'', email:'', phone:'', role:'Receptionist', is_active:true }">

        <form method="GET" class="mb-4 flex flex-wrap gap-2">
            <div class="relative w-full max-w-sm">
                <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-slate-400"><x-icon name="search" class="h-4 w-4" /></span>
                <input name="search" value="{{ request('search') }}" placeholder="Search name or email…" class="hms-input pl-9">
            </div>
            <select name="role" class="hms-input w-auto">
                <option value="">All Roles</option>
                @foreach($roles as $role)
                    <option value="{{ $role }}" @selected(request('role') === $role)>{{ $role }}</option>
                @endforeach
            </select>
            <button class="btn-ghost">Filter</button>
        </form>

        <div class="table-wrap">
            <div class="overflow-x-auto">
                <table class="hms-table">
                    <thead><tr><th>User</th><th>Role</th><th class="hidden md:table-cell">Phone</th><th>Status</th><th class="hidden lg:table-cell">Last Login</th><th class="text-right">Actions</th></tr></thead>
                    <tbody>
                        @forelse($users as $user)
                            <tr>
                                <td>
                                    <div class="flex items-center gap-3">
                                        @if($user->photoUrl())
                                            <img src="{{ $user->photoUrl() }}" class="h-10 w-10 rounded-full object-cover" alt="">
                                        @else
                                            <span class="flex h-10 w-10 items-center justify-center rounded-full bg-gradient-to-br from-medical-600 to-tealmed-600 text-xs font-bold text-white">{{ $user->initials() }}</span>
                                        @endif
                                        <div class="min-w-0">
                                            <p class="truncate font-semibold text-slate-800 dark:text-slate-100">{{ $user->name }}</p>
                                            <p class="truncate text-xs text-slate-500">{{ $user->email }}</p>
                                        </div>
                                    </div>
                                </td>
                                <td><span class="badge bg-medical-50 text-medical-700 dark:bg-medical-950/50">{{ $user->primaryRole() }}</span></td>
                                <td class="hidden md:table-cell">{{ $user->phone ?? '—' }}</td>
                                <td><span class="badge {{ $user->is_active ? 'bg-emerald-50 text-emerald-700' : 'bg-red-50 text-red-700' }}">{{ $user->is_active ? 'Active' : 'Inactive' }}</span></td>
                                <td class="hidden lg:table-cell">{{ $user->last_login_at?->format('d-m-Y h:i A') ?? 'Never' }}</td>
                                <td class="text-right">
                                    <span class="inline-flex gap-1">
                                        @can('users.update')
                                            <button @click="modal = true; editing = {{ $user->id }}; form = @js(['name' => $user->name, 'email' => $user->email, 'phone' => $user->phone, 'role' => $user->primaryRole(), 'is_active' => $user->is_active])"
                                                    class="rounded-lg p-2 text-medical-600 hover:bg-medical-50 dark:hover:bg-navy-800"><x-icon name="pencil" class="h-4 w-4" /></button>
                                        @endcan
                                        @can('users.delete')
                                            @if($user->id !== auth()->id())
                                                <form method="POST" action="{{ route('users.destroy', $user) }}" onsubmit="return confirm('Delete this user account?')">
                                                    @csrf @method('DELETE')
                                                    <button class="rounded-lg p-2 text-red-600 hover:bg-red-50 dark:hover:bg-red-950/40"><x-icon name="trash-2" class="h-4 w-4" /></button>
                                                </form>
                                            @endif
                                        @endcan
                                    </span>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="py-10 text-center text-slate-500">No users found.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="border-t border-slate-200 px-4 py-3 dark:border-navy-800">{{ $users->links() }}</div>
        </div>

        {{-- Login history --}}
        <div class="card mt-6 p-6">
            <h2 class="flex items-center gap-2 font-bold text-slate-900 dark:text-white"><x-icon name="clock" class="h-5 w-5 text-medical-600" /> Recent Login Activity</h2>
            <div class="mt-4 overflow-x-auto">
                <table class="hms-table">
                    <thead><tr><th>User</th><th>Result</th><th>IP Address</th><th>Time</th></tr></thead>
                    <tbody>
                        @forelse($loginHistories as $history)
                            <tr>
                                <td>{{ $history->user?->name ?? $history->email ?? '—' }}</td>
                                <td><span class="badge {{ $history->successful ? 'bg-emerald-50 text-emerald-700' : 'bg-red-50 text-red-700' }}">{{ $history->successful ? 'Success' : 'Failed' }}</span></td>
                                <td>{{ $history->ip_address ?? '—' }}</td>
                                <td>{{ $history->created_at->format('d-m-Y h:i A') }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="py-6 text-center text-slate-500">No login activity recorded yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        {{-- Modal --}}
        <div x-show="modal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4">
            <div class="absolute inset-0 bg-slate-950/50" @click="modal = false"></div>
            <div class="card relative max-h-[90vh] w-full max-w-lg overflow-y-auto p-6">
                <div class="flex items-center justify-between">
                    <h2 class="text-lg font-bold text-slate-900 dark:text-white" x-text="editing ? 'Edit User' : 'Create User'"></h2>
                    <button @click="modal = false" class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 dark:hover:bg-navy-800"><x-icon name="x" class="h-5 w-5" /></button>
                </div>
                <form method="POST" :action="editing ? `/users/${editing}` : '{{ route('users.store') }}'" class="mt-5 space-y-4">
                    @csrf
                    <template x-if="editing"><input type="hidden" name="_method" value="PUT"></template>
                    <div>
                        <label class="hms-label">Full Name *</label>
                        <input name="name" x-model="form.name" required class="hms-input">
                    </div>
                    <div>
                        <label class="hms-label">Email *</label>
                        <input name="email" type="email" x-model="form.email" required class="hms-input">
                    </div>
                    <div>
                        <label class="hms-label">Phone</label>
                        <input name="phone" x-model="form.phone" class="hms-input">
                    </div>
                    <div>
                        <label class="hms-label">Role *</label>
                        <select name="role" x-model="form.role" required class="hms-input">
                            @foreach($roles as $role)
                                <option value="{{ $role }}">{{ $role }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="hms-label" x-text="editing ? 'New Password (leave blank to keep)' : 'Password *'"></label>
                        <input name="password" type="password" class="hms-input" :required="!editing">
                    </div>
                    <div>
                        <label class="hms-label">Confirm Password</label>
                        <input name="password_confirmation" type="password" class="hms-input">
                    </div>
                    <label class="flex items-center gap-2 text-sm font-medium"><input type="checkbox" name="is_active" value="1" x-model="form.is_active" class="rounded border-slate-300 text-medical-600 focus:ring-medical-500"> Account active</label>
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" @click="modal = false" class="btn-ghost">Cancel</button>
                        <button type="submit" class="btn-primary">Save User</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</x-app-layout>
