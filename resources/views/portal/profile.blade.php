<x-portal-layout title="My Profile">
    <p class="eyebrow">Patient Portal</p>
    <h1 class="mt-1 font-display text-3xl font-semibold text-navy-900">My Profile</h1><div class="teal-rule !mt-3"></div>

    <div class="card mt-5 p-5">
        <div class="flex items-center gap-4">
            <span class="flex h-14 w-14 shrink-0 items-center justify-center rounded-full bg-navy-900 text-lg font-bold text-white">{{ $patient->initials() }}</span>
            <div class="min-w-0">
                <p class="truncate text-lg font-extrabold text-navy-900">{{ $patient->full_name }}</p>
                <p class="text-sm text-slate-500">{{ $patient->mr_number }} · {{ $patient->ageLabel }}</p>
            </div>
        </div>
        <dl class="mt-5 grid gap-4 text-sm sm:grid-cols-2">
            <div><dt class="text-[11px] font-bold uppercase tracking-widest text-slate-500">Phone</dt><dd class="mt-0.5 font-semibold text-slate-800">{{ $patient->phone }}</dd></div>
            <div><dt class="text-[11px] font-bold uppercase tracking-widest text-slate-500">Email</dt><dd class="mt-0.5 font-semibold text-slate-800">{{ $patient->email ?: '—' }}</dd></div>
            <div><dt class="text-[11px] font-bold uppercase tracking-widest text-slate-500">Gender</dt><dd class="mt-0.5 font-semibold text-slate-800">{{ \App\Models\Patient::GENDERS[$patient->gender] ?? '—' }}</dd></div>
            <div><dt class="text-[11px] font-bold uppercase tracking-widest text-slate-500">Blood Group</dt><dd class="mt-0.5 font-semibold text-slate-800">{{ $patient->blood_group ?: '—' }}</dd></div>
            <div><dt class="text-[11px] font-bold uppercase tracking-widest text-slate-500">Date of Birth</dt><dd class="mt-0.5 font-semibold text-slate-800">{{ $patient->date_of_birth?->format('d-m-Y') ?? '—' }}</dd></div>
            <div><dt class="text-[11px] font-bold uppercase tracking-widest text-slate-500">Address</dt><dd class="mt-0.5 font-semibold text-slate-800">{{ $patient->address ?: '—' }}</dd></div>
        </dl>
        <p class="mt-4 text-xs text-slate-400">To correct your name, CNIC or medical details, please visit the reception desk with your CNIC.</p>
    </div>

    <div class="card mt-5 p-5">
        <h2 class="text-base font-extrabold text-navy-900">Change Phone Number</h2>
        <p class="mt-1 text-sm text-slate-500">Your portal login code is sent to your registered phone. To change it, we send a code to the <strong>new</strong> number first — the change applies only after you enter that code.</p>

        <form method="POST" action="{{ route('portal.profile.phone.request') }}" class="mt-4 flex flex-wrap items-end gap-3">
            @csrf
            <div class="min-w-0 flex-1">
                <label class="hms-label" for="new_phone">New Phone Number</label>
                <input id="new_phone" name="new_phone" type="tel" class="hms-input w-full" placeholder="03XX-XXXXXXX" required>
            </div>
            <button class="btn-ghost">Send Code to New Number</button>
        </form>

        <form method="POST" action="{{ route('portal.profile.phone.verify') }}" class="mt-4 flex flex-wrap items-end gap-3">
            @csrf
            <div class="min-w-0 flex-1">
                <label class="hms-label" for="code">Code Sent to New Number</label>
                <input id="code" name="code" inputmode="numeric" maxlength="6" pattern="[0-9]{6}" class="hms-input w-full text-center text-lg font-bold tracking-[0.3em]" placeholder="••••••" required>
            </div>
            <button class="btn-primary">Confirm New Number</button>
        </form>
    </div>
</x-portal-layout>
