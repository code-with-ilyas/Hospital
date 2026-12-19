<x-portal-layout title="Enter Login Code">
    <div class="mx-auto max-w-md">
        <p class="eyebrow">Patient Portal · {{ $mrNumber }}</p>
        <h1 class="mt-1 font-display text-3xl font-semibold text-navy-900">Enter Your Code</h1><div class="teal-rule !mt-3"></div>
        <p class="mt-2 text-sm text-slate-500">If the MR number and phone matched our records, a 6-digit code has been sent to the registered phone by SMS/WhatsApp. It is valid for <strong>5 minutes</strong> and works <strong>once</strong>.</p>

        <form method="POST" action="{{ route('portal.otp.verify') }}" class="card mt-6 space-y-4 p-6">
            @csrf
            <div>
                <label class="hms-label" for="code">6-Digit Code</label>
                <input id="code" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" pattern="[0-9]{6}" class="hms-input w-full text-center text-2xl font-bold tracking-[0.4em]" placeholder="••••••" required>
            </div>
            <button class="btn-primary w-full py-3"><x-icon name="check" class="h-5 w-5" /> Log In to My Portal</button>
        </form>

        <div class="mt-5 flex flex-wrap items-center justify-between gap-3 text-sm">
            <a href="{{ route('portal.login') }}" class="font-semibold text-medical-600 hover:underline">← Use a different MR / phone</a>
            <form method="POST" action="{{ route('portal.otp.request') }}">
                @csrf
                <input type="hidden" name="mr_number" value="{{ $mrNumber }}">
                <input type="hidden" name="phone" value="{{ session('portal_pending_phone') }}">
                <button class="font-semibold text-medical-600 hover:underline">Resend code</button>
            </form>
        </div>

        <p class="mt-5 text-center text-xs text-slate-400">Never share this code with anyone — hospital staff will never ask for it.</p>
    </div>
</x-portal-layout>
