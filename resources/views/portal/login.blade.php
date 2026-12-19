<x-portal-layout title="Patient Portal Login">
    <div class="mx-auto max-w-md">
        <p class="eyebrow">Patient Portal</p>
        <h1 class="mt-1 font-display text-3xl font-semibold text-navy-900">My Health Records</h1><div class="teal-rule !mt-3"></div>
        <p class="mt-2 text-sm text-slate-500">Log in with your MR number and registered phone number. We will send a 6-digit code to your phone — no password to remember.</p>

        <form method="POST" action="{{ route('portal.otp.request') }}" class="card mt-6 space-y-4 p-6">
            @csrf
            <div>
                <label class="hms-label" for="mr_number">MR Number</label>
                <input id="mr_number" name="mr_number" value="{{ old('mr_number') }}" class="hms-input w-full uppercase" placeholder="MR-000001" required autocomplete="off">
                <p class="mt-1 text-xs text-slate-400">Printed on your patient card and hospital receipts.</p>
            </div>
            <div>
                <label class="hms-label" for="phone">Registered Phone Number</label>
                <input id="phone" name="phone" type="tel" value="{{ old('phone') }}" class="hms-input w-full" placeholder="03XX-XXXXXXX" required autocomplete="tel">
                <p class="mt-1 text-xs text-slate-400">The phone number on your hospital record. The login code is sent to this number.</p>
            </div>
            <button class="btn-primary w-full py-3"><x-icon name="smartphone" class="h-5 w-5" /> Send Login Code</button>
        </form>

        <div class="mt-5 flex items-start gap-3 rounded-3xl bg-tealmed-50 px-5 py-4 ring-1 ring-tealmed-100">
            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-tealmed-600 text-white"><x-icon name="shield-check" class="h-5 w-5" /></span>
            <p class="text-sm text-tealmed-900"><strong>Your records stay private.</strong> The code is valid for 5 minutes and can be used once. After 5 wrong attempts, login locks for a short time. You can only ever see your own records.</p>
        </div>

        <p class="mt-5 text-center text-sm text-slate-500">Number changed or need help? Call <a href="tel:{{ \App\Models\Setting::get('phone') }}" class="font-semibold text-medical-600 hover:underline">{{ \App\Models\Setting::get('phone') }}</a> or visit the reception desk.</p>
        <p class="mt-2 text-center text-xs text-slate-400">Hospital staff? <a href="{{ route('login') }}" class="font-semibold text-medical-600 hover:underline">Staff login</a></p>
    </div>
</x-portal-layout>
