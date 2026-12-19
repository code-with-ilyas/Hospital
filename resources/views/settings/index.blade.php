<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" /> <span class="font-semibold text-tealmed-600">Settings</span>
        </nav>
        <h1 class="font-display text-3xl font-semibold text-navy-900 dark:text-white">Hospital Settings</h1><div class="teal-rule !mt-3"></div>
        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Branding and system configuration. Changes reflect on the home page, login and dashboard immediately.</p>
    </x-slot>

    <form method="POST" action="{{ route('settings.update') }}" enctype="multipart/form-data" class="grid gap-6 lg:grid-cols-3">
        @csrf
        @method('PUT')

        <div class="space-y-6 lg:col-span-2">
            <div class="card p-6">
                <h2 class="flex items-center gap-2 font-bold text-slate-900 dark:text-white"><x-icon name="building-2" class="h-5 w-5 text-medical-600" /> Hospital Identity</h2>
                <div class="mt-5 grid gap-5 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <label class="hms-label" for="hospital_name">Hospital Name *</label>
                        <input id="hospital_name" name="hospital_name" value="{{ old('hospital_name', $settings['hospital_name']) }}" class="hms-input" required>
                        <x-input-error :messages="$errors->get('hospital_name')" class="mt-1.5" />
                    </div>
                    <div class="sm:col-span-2">
                        <label class="hms-label" for="tagline">Tagline</label>
                        <input id="tagline" name="tagline" value="{{ old('tagline', $settings['tagline']) }}" class="hms-input">
                    </div>
                    <div>
                        <label class="hms-label" for="logo">Hospital Logo</label>
                        <input id="logo" name="logo" type="file" accept="image/*" class="hms-input file:mr-3 file:rounded-lg file:border-0 file:bg-medical-50 file:px-3 file:py-1 file:text-sm file:font-semibold file:text-medical-700">
                        <x-input-error :messages="$errors->get('logo')" class="mt-1.5" />
                    </div>
                    <div class="flex items-end">
                        @if(\App\Models\Setting::logoUrl())
                            <img src="{{ \App\Models\Setting::logoUrl() }}" class="h-14 w-14 rounded-xl object-cover ring-1 ring-slate-200" alt="Current logo">
                        @else
                            <p class="text-sm text-slate-500">No logo uploaded — the default medical icon is shown.</p>
                        @endif
                    </div>
                    <div class="sm:col-span-2">
                        <label class="hms-label" for="about_text">About Text (home page)</label>
                        <textarea id="about_text" name="about_text" rows="3" class="hms-input">{{ old('about_text', $settings['about_text']) }}</textarea>
                    </div>
                </div>
            </div>

            <div class="card p-6">
                <h2 class="flex items-center gap-2 font-bold text-slate-900 dark:text-white"><x-icon name="phone" class="h-5 w-5 text-tealmed-600" /> Contact Information</h2>
                <div class="mt-5 grid gap-5 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <label class="hms-label" for="address">Address</label>
                        <input id="address" name="address" value="{{ old('address', $settings['address']) }}" class="hms-input">
                    </div>
                    <div>
                        <label class="hms-label" for="phone">Phone</label>
                        <input id="phone" name="phone" value="{{ old('phone', $settings['phone']) }}" class="hms-input">
                    </div>
                    <div>
                        <label class="hms-label" for="emergency_phone">Emergency Number</label>
                        <input id="emergency_phone" name="emergency_phone" value="{{ old('emergency_phone', $settings['emergency_phone']) }}" class="hms-input">
                    </div>
                    <div>
                        <label class="hms-label" for="email">Email</label>
                        <input id="email" name="email" type="email" value="{{ old('email', $settings['email']) }}" class="hms-input">
                    </div>
                    <div>
                        <label class="hms-label" for="website">Website</label>
                        <input id="website" name="website" value="{{ old('website', $settings['website']) }}" class="hms-input">
                    </div>
                    <div class="sm:col-span-2">
                        <label class="hms-label" for="opd_timings">OPD Timings</label>
                        <input id="opd_timings" name="opd_timings" value="{{ old('opd_timings', $settings['opd_timings']) }}" class="hms-input">
                    </div>
                </div>
            </div>
        </div>

        <div class="space-y-6">
            <div class="card p-6">
                <h2 class="flex items-center gap-2 font-bold text-slate-900 dark:text-white"><x-icon name="settings" class="h-5 w-5 text-medical-600" /> Localization & Billing</h2>
                <div class="mt-5 space-y-5">
                    <div>
                        <label class="hms-label" for="currency">Currency *</label>
                        <input id="currency" name="currency" value="{{ old('currency', $settings['currency']) }}" class="hms-input" required>
                    </div>
                    <div>
                        <label class="hms-label" for="timezone">Timezone *</label>
                        <input id="timezone" name="timezone" value="{{ old('timezone', $settings['timezone']) }}" class="hms-input" required>
                    </div>
                    <div>
                        <label class="hms-label" for="date_format">Date Format *</label>
                        <select id="date_format" name="date_format" class="hms-input">
                            @foreach(['d-m-Y' => 'DD-MM-YYYY', 'd/m/Y' => 'DD/MM/YYYY', 'Y-m-d' => 'YYYY-MM-DD', 'd M Y' => 'DD MMM YYYY'] as $fmt => $label)
                                <option value="{{ $fmt }}" @selected(old('date_format', $settings['date_format']) === $fmt)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="hms-label" for="tax_percent">Tax %</label>
                        <input id="tax_percent" name="tax_percent" type="number" step="0.01" min="0" max="100" value="{{ old('tax_percent', $settings['tax_percent']) }}" class="hms-input">
                    </div>
                    <div>
                        <label class="hms-label" for="invoice_footer">Invoice Footer</label>
                        <textarea id="invoice_footer" name="invoice_footer" rows="2" class="hms-input">{{ old('invoice_footer', $settings['invoice_footer']) }}</textarea>
                    </div>
                    <div>
                        <label class="hms-label" for="receipt_footer">Receipt Footer</label>
                        <textarea id="receipt_footer" name="receipt_footer" rows="2" class="hms-input">{{ old('receipt_footer', $settings['receipt_footer']) }}</textarea>
                    </div>
                </div>
            </div>

            @can('settings.update')
                <button type="submit" class="btn-primary w-full py-3"><x-icon name="check" class="h-5 w-5" /> Save Settings</button>
            @endcan
        </div>
    </form>
</x-app-layout>
