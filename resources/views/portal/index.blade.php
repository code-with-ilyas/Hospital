<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <span>Home</span> <x-icon name="chevron-right" class="h-3.5 w-3.5" /> <span class="font-semibold text-tealmed-600">Patient Portal</span>
        </nav>
        <h1 class="font-display text-3xl font-semibold text-navy-900 dark:text-white">Welcome, {{ auth()->user()->name }}</h1><div class="teal-rule !mt-3"></div>
        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Your personal health portal at {{ \App\Models\Setting::get('hospital_name') }}.</p>
    </x-slot>

    <div class="card mx-auto max-w-2xl p-10 text-center">
        <span class="mx-auto flex h-20 w-20 items-center justify-center rounded-full bg-navy-900 text-white shadow-lift dark:bg-white dark:text-navy-900">
            <x-icon name="heart-pulse" class="h-10 w-10" />
        </span>
        <span class="badge mt-6 bg-tealmed-50 text-tealmed-700 ring-1 ring-tealmed-100 dark:bg-tealmed-950/50">Patient Portal · Live</span>
        <h2 class="mt-3 text-xl font-extrabold text-slate-900 dark:text-white">Your Patient Portal is ready</h2>
        <p class="mx-auto mt-2 max-w-md text-sm leading-relaxed text-slate-600 dark:text-slate-300">
            Log in with your MR number and registered phone number to view your appointments, prescriptions, verified lab &amp; radiology reports, discharge summaries and bills — securely, and only your own records.
        </p>
        <a href="{{ route('portal.login') }}" class="btn-primary mt-6 px-6 py-3"><x-icon name="smartphone" class="h-5 w-5" /> Open Patient Portal Login</a>
        <div class="mt-6 grid gap-3 text-left sm:grid-cols-2">
            @foreach([['calendar-days', 'Appointments', 'Book, view and cancel appointments'], ['clipboard-list', 'Prescriptions', 'Your medicines and dosage'], ['flask-conical', 'Lab Reports', 'Download verified results'], ['receipt', 'Bills & Payments', 'Invoices and payment history']] as [$icon, $t, $d])
                <div class="flex gap-3 rounded-2xl bg-slate-50 p-4 ring-1 ring-slate-100 dark:bg-navy-800/60 dark:ring-navy-800">
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-medical-50 text-medical-600 dark:bg-navy-800"><x-icon :name="$icon" class="h-5 w-5" /></span>
                    <div>
                        <p class="text-sm font-bold text-slate-800 dark:text-slate-100">{{ $t }}</p>
                        <p class="text-xs text-slate-500">{{ $d }}</p>
                    </div>
                </div>
            @endforeach
        </div>
        <p class="mt-6 text-sm text-slate-500">Need help now? Call <a href="tel:{{ \App\Models\Setting::get('phone') }}" class="font-semibold text-medical-600 hover:underline">{{ \App\Models\Setting::get('phone') }}</a></p>
    </div>
</x-app-layout>
