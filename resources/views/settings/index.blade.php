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
                    <div class="sm:col-span-2">
                        <label class="hms-label" for="logo">Hospital Logo</label>
                        <div class="flex flex-wrap items-center gap-4">
                            <span class="relative flex h-16 w-16 shrink-0 items-center justify-center overflow-hidden rounded-2xl bg-navy-50 ring-1 ring-slate-200 dark:bg-navy-900 dark:ring-navy-800">
                                <img id="logo-preview" src="{{ \App\Models\Setting::logoUrl() }}" class="h-full w-full object-cover {{ \App\Models\Setting::logoUrl() ? '' : 'hidden' }}" alt="Current logo">
                                <span id="logo-default-mark" class="{{ \App\Models\Setting::logoUrl() ? 'hidden' : 'flex' }} h-full w-full items-center justify-center bg-navy-900 text-white">
                                    <x-icon name="cross" class="h-8 w-8" />
                                </span>
                            </span>
                            <div class="min-w-0 flex-1">
                                <input id="logo" name="logo" type="file" accept=".png,.jpg,.jpeg,.svg,.webp" data-preview="logo-preview" data-preview-default="logo-default-mark" class="hms-input file:mr-3 file:rounded-lg file:border-0 file:bg-medical-50 file:px-3 file:py-1 file:text-sm file:font-semibold file:text-medical-700">
                                <p class="mt-1.5 text-xs text-slate-500 dark:text-slate-400">Shown in the sidebar, home header and login screen. PNG, JPG, SVG or WebP, max 2 MB. Square image recommended.</p>
                                <x-input-error :messages="$errors->get('logo')" class="mt-1.5" />
                                @if(\App\Models\Setting::logoUrl())
                                    <label class="mt-2 flex items-center gap-2 text-sm text-red-600">
                                        <input type="checkbox" name="remove_logo" value="1" class="h-4 w-4 rounded border-slate-300 text-red-600 focus:ring-red-500">
                                        Remove current logo (default mark will be shown)
                                    </label>
                                @endif
                            </div>
                        </div>
                    </div>
                    <div class="sm:col-span-2">
                        <label class="hms-label" for="favicon">Browser Favicon</label>
                        <div class="flex flex-wrap items-center gap-4">
                            <span class="flex shrink-0 items-end gap-2">
                                <img id="favicon-preview" src="{{ \App\Models\Setting::uploadedFaviconUrl() ?? asset('favicon.svg') }}" class="h-12 w-12 rounded-xl object-cover ring-1 ring-slate-200 dark:ring-navy-800" alt="Current favicon">
                                <img src="{{ \App\Models\Setting::faviconUrl() }}" class="h-4 w-4 rounded-[3px] object-cover ring-1 ring-slate-200 dark:ring-navy-800" alt="Favicon at browser-tab size" title="Browser tab size">
                            </span>
                            <div class="min-w-0 flex-1">
                                <input id="favicon" name="favicon" type="file" accept=".png,.ico,.svg" data-preview="favicon-preview" class="hms-input file:mr-3 file:rounded-lg file:border-0 file:bg-medical-50 file:px-3 file:py-1 file:text-sm file:font-semibold file:text-medical-700">
                                <p class="mt-1.5 text-xs text-slate-500 dark:text-slate-400">The small icon in the browser tab, on every page. PNG, ICO or SVG, max 512 KB. A square PNG (512×512) also generates the phone home-screen icon automatically.</p>
                                <x-input-error :messages="$errors->get('favicon')" class="mt-1.5" />
                                @if(\App\Models\Setting::uploadedFaviconUrl())
                                    <label class="mt-2 flex items-center gap-2 text-sm text-red-600">
                                        <input type="checkbox" name="remove_favicon" value="1" class="h-4 w-4 rounded border-slate-300 text-red-600 focus:ring-red-500">
                                        Remove current favicon (default icon will be used)
                                    </label>
                                @endif
                            </div>
                        </div>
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
                        <label class="hms-label" for="billing_discount_limit_percent">Cashier Discount Limit %</label>
                        <input id="billing_discount_limit_percent" name="billing_discount_limit_percent" type="number" step="0.01" min="0" max="100" value="{{ old('billing_discount_limit_percent', $settings['billing_discount_limit_percent'] ?? 5) }}" class="hms-input">
                        <p class="mt-1 text-xs text-slate-500">Discounts above this need Admin approval (Phase 5A).</p>
                    </div>
                    <div>
                        <label class="hms-label" for="invoice_footer">Invoice Footer</label>
                        <textarea id="invoice_footer" name="invoice_footer" rows="2" class="hms-input">{{ old('invoice_footer', $settings['invoice_footer']) }}</textarea>
                    </div>
                    <div>
                        <label class="hms-label" for="receipt_footer">Receipt Footer</label>
                        <textarea id="receipt_footer" name="receipt_footer" rows="2" class="hms-input">{{ old('receipt_footer', $settings['receipt_footer']) }}</textarea>
                    </div>
                    <div class="rounded-2xl bg-slate-50 p-4 ring-1 ring-slate-100 dark:bg-navy-800/60 dark:ring-navy-800 sm:col-span-2">
                        <p class="text-sm font-bold text-slate-800 dark:text-slate-100">SMS Gateway (Notifications)</p>
                        <p class="mt-1 text-xs text-slate-500">Leave the URL empty to keep SMS off — messages will show honestly as Skipped in the Notification Center. WhatsApp uses the wa.me link method and needs no gateway.</p>
                        <div class="mt-3 grid gap-4 sm:grid-cols-2">
                            <div>
                                <label class="hms-label" for="sms_gateway_url">SMS Gateway URL</label>
                                <input id="sms_gateway_url" name="sms_gateway_url" type="url" value="{{ old('sms_gateway_url', $settings['sms_gateway_url'] ?? '') }}" class="hms-input" placeholder="https://gateway.example.com/send">
                            </div>
                            <div>
                                <label class="hms-label" for="sms_gateway_token">SMS Gateway Token</label>
                                <input id="sms_gateway_token" name="sms_gateway_token" type="password" value="{{ old('sms_gateway_token', $settings['sms_gateway_token'] ?? '') }}" class="hms-input" autocomplete="off">
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card p-6">
                <h2 class="flex items-center gap-2 font-bold text-slate-900 dark:text-white"><x-icon name="shield-check" class="h-5 w-5 text-medical-600" /> Security &amp; Backups</h2>
                <div class="mt-5 space-y-5">
                    <div>
                        <label class="hms-label" for="session_timeout_minutes">Idle Session Timeout (minutes)</label>
                        <input id="session_timeout_minutes" name="session_timeout_minutes" type="number" min="0" max="1440" value="{{ old('session_timeout_minutes', $settings['session_timeout_minutes'] ?? 120) }}" class="hms-input">
                        <p class="mt-1 text-xs text-slate-500">Staff and patient-portal sessions sign out after this much inactivity. 0 disables the timeout.</p>
                        <x-input-error :messages="$errors->get('session_timeout_minutes')" class="mt-1.5" />
                    </div>
                    <div>
                        <label class="hms-label" for="password_min_length">Password Minimum Length</label>
                        <input id="password_min_length" name="password_min_length" type="number" min="6" max="64" value="{{ old('password_min_length', $settings['password_min_length'] ?? 10) }}" class="hms-input">
                        <p class="mt-1 text-xs text-slate-500">Applies to new passwords only — existing passwords keep working until changed.</p>
                        <x-input-error :messages="$errors->get('password_min_length')" class="mt-1.5" />
                    </div>
                    <label class="flex items-center gap-2 text-sm text-slate-700 dark:text-slate-200">
                        <input type="checkbox" name="password_require_mixed_case" value="1" @checked(old('password_require_mixed_case', $settings['password_require_mixed_case'] ?? '1') == '1') class="h-4 w-4 rounded border-slate-300 text-tealmed-600 focus:ring-tealmed-500">
                        Require upper and lower case letters
                    </label>
                    <label class="flex items-center gap-2 text-sm text-slate-700 dark:text-slate-200">
                        <input type="checkbox" name="password_require_number" value="1" @checked(old('password_require_number', $settings['password_require_number'] ?? '1') == '1') class="h-4 w-4 rounded border-slate-300 text-tealmed-600 focus:ring-tealmed-500">
                        Require a number
                    </label>
                    <div>
                        <label class="hms-label" for="backup_retention_count">Backups to Keep</label>
                        <input id="backup_retention_count" name="backup_retention_count" type="number" min="1" max="30" value="{{ old('backup_retention_count', $settings['backup_retention_count'] ?? 7) }}" class="hms-input">
                        <p class="mt-1 text-xs text-slate-500">Older backups are deleted automatically. A backup also runs daily at 02:00 (server scheduler required).</p>
                        <x-input-error :messages="$errors->get('backup_retention_count')" class="mt-1.5" />
                    </div>
                </div>
            </div>

            @can('settings.update')
                <button type="submit" class="btn-primary w-full py-3"><x-icon name="check" class="h-5 w-5" /> Save Settings</button>
            @endcan
        </div>
    </form>

    <script>
        // Live preview for branding uploads before saving.
        document.querySelectorAll('input[type="file"][data-preview]').forEach(function (input) {
            input.addEventListener('change', function () {
                const file = input.files && input.files[0];
                if (!file) return;
                const img = document.getElementById(input.dataset.preview);
                const fallback = input.dataset.previewDefault ? document.getElementById(input.dataset.previewDefault) : null;
                const reader = new FileReader();
                reader.onload = function (e) {
                    if (img) { img.src = e.target.result; img.classList.remove('hidden'); }
                    if (fallback) fallback.classList.add('hidden');
                };
                reader.readAsDataURL(file);
            });
        });
    </script>
</x-app-layout>
