<x-public-layout>
    {{-- Hero --}}
    <section id="home" class="relative overflow-hidden bg-gradient-to-br from-medical-700 via-medical-600 to-tealmed-600 text-white">
        <div class="pointer-events-none absolute -right-24 -top-24 h-96 w-96 rounded-full bg-white/10 blur-3xl"></div>
        <div class="pointer-events-none absolute -bottom-32 -left-16 h-80 w-80 rounded-full bg-tealmed-400/20 blur-3xl"></div>
        <div class="relative mx-auto grid max-w-7xl items-center gap-10 px-4 py-16 sm:px-6 lg:grid-cols-2 lg:py-24">
            <div>
                <span class="badge bg-white/15 text-white ring-1 ring-white/30"><x-icon name="shield-check" class="h-4 w-4" /> Trusted Healthcare Since Day One</span>
                <h1 class="mt-5 text-4xl font-extrabold leading-tight sm:text-5xl">
                    Your Health,<br>Our <span class="text-tealmed-200">Priority</span>
                </h1>
                <p class="mt-5 max-w-xl text-lg leading-relaxed text-medical-100">
                    {{ \App\Models\Setting::get('about_text') }}
                </p>
                <div class="mt-8 flex flex-wrap gap-3">
                    <a href="#appointment" class="btn-teal px-6 py-3 text-base shadow-soft"><x-icon name="calendar-check" class="h-5 w-5" /> Book an Appointment</a>
                    <a href="#departments" class="inline-flex items-center gap-2 rounded-xl bg-white/10 px-6 py-3 text-base font-semibold ring-1 ring-white/40 backdrop-blur transition hover:bg-white/20">Explore Departments <x-icon name="arrow-right" class="h-5 w-5" /></a>
                </div>
                <div class="mt-10 grid max-w-lg grid-cols-3 gap-4">
                    <div class="rounded-2xl bg-white/10 p-4 ring-1 ring-white/20 backdrop-blur">
                        <p class="text-2xl font-extrabold">{{ $stats['departments'] }}+</p>
                        <p class="text-xs font-medium text-medical-100">Departments</p>
                    </div>
                    <div class="rounded-2xl bg-white/10 p-4 ring-1 ring-white/20 backdrop-blur">
                        <p class="text-2xl font-extrabold">{{ $stats['doctors'] }}+</p>
                        <p class="text-xs font-medium text-medical-100">Specialist Doctors</p>
                    </div>
                    <div class="rounded-2xl bg-white/10 p-4 ring-1 ring-white/20 backdrop-blur">
                        <p class="text-2xl font-extrabold">24/7</p>
                        <p class="text-xs font-medium text-medical-100">Emergency Care</p>
                    </div>
                </div>
            </div>
            <div class="hidden lg:block">
                <div class="relative rounded-3xl bg-white/10 p-6 ring-1 ring-white/25 backdrop-blur">
                    <div class="flex items-center gap-4">
                        <span class="flex h-14 w-14 items-center justify-center rounded-2xl bg-white text-medical-600"><x-icon name="heart-pulse" class="h-8 w-8" /></span>
                        <div>
                            <p class="text-lg font-bold">Complete Care Under One Roof</p>
                            <p class="text-sm text-medical-100">OPD · Emergency · Pharmacy · Laboratory · Radiology · Surgery</p>
                        </div>
                    </div>
                    <div class="mt-6 grid grid-cols-2 gap-3 text-sm">
                        @foreach([['calendar-check', 'Easy Appointments'], ['flask-conical', 'Modern Laboratory'], ['pill', '24/7 Pharmacy'], ['scan', 'Advanced Radiology'], ['bed-double', 'Comfortable Wards'], ['ambulance', 'Ambulance Service']] as [$icon, $label])
                            <div class="flex items-center gap-2.5 rounded-xl bg-white/10 px-3.5 py-3 ring-1 ring-white/15">
                                <x-icon :name="$icon" class="h-5 w-5 text-tealmed-200" /> {{ $label }}
                            </div>
                        @endforeach
                    </div>
                    <div class="mt-6 rounded-2xl bg-red-500/90 px-4 py-3.5 text-sm font-semibold">
                        <span class="inline-flex items-center gap-2"><x-icon name="siren" class="h-5 w-5" /> Emergency? Call {{ \App\Models\Setting::get('emergency_phone') }} — we respond round the clock.</span>
                    </div>
                </div>
            </div>
        </div>
    </section>

    {{-- Departments --}}
    <section id="departments" class="mx-auto max-w-7xl px-4 py-16 sm:px-6 lg:py-20">
        <div class="mx-auto max-w-2xl text-center">
            <span class="badge bg-medical-50 text-medical-700 ring-1 ring-medical-100">Our Departments</span>
            <h2 class="mt-4 text-3xl font-extrabold text-slate-900 sm:text-4xl">Specialist Care for Every Need</h2>
            <p class="mt-3 text-slate-600">Experienced consultants and modern facilities across {{ $stats['departments'] }} departments.</p>
        </div>
        <div class="mt-10 grid gap-5 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-5">
            @foreach($departments as $department)
                <div class="card group p-5 transition hover:-translate-y-1 hover:shadow-soft">
                    <span class="flex h-12 w-12 items-center justify-center rounded-2xl bg-gradient-to-br from-medical-50 to-tealmed-50 text-medical-600 ring-1 ring-medical-100 transition group-hover:from-medical-600 group-hover:to-tealmed-600 group-hover:text-white">
                        <x-icon :name="$department->icon" class="h-6 w-6" />
                    </span>
                    <h3 class="mt-4 font-bold text-slate-900">{{ $department->name }}</h3>
                    <p class="mt-1.5 line-clamp-3 text-sm leading-relaxed text-slate-600">{{ $department->description }}</p>
                    <p class="mt-3 text-xs font-semibold text-tealmed-600">{{ $department->doctors_count }} doctor{{ $department->doctors_count === 1 ? '' : 's' }}</p>
                </div>
            @endforeach
        </div>
    </section>

    {{-- Services --}}
    <section id="services" class="bg-white py-16 lg:py-20">
        <div class="mx-auto max-w-7xl px-4 sm:px-6">
            <div class="mx-auto max-w-2xl text-center">
                <span class="badge bg-tealmed-50 text-tealmed-700 ring-1 ring-tealmed-100">Our Services</span>
                <h2 class="mt-4 text-3xl font-extrabold text-slate-900 sm:text-4xl">Everything You Need, In One Place</h2>
            </div>
            <div class="mt-10 grid gap-5 md:grid-cols-2 lg:grid-cols-4">
                @foreach([
                    ['siren', 'Emergency Care', 'Rapid triage and trauma care, 24 hours a day, 7 days a week.', 'red'],
                    ['clipboard-list', 'OPD Consultations', 'Specialist outpatient consultations with digital prescriptions.', 'medical'],
                    ['flask-conical', 'Laboratory', 'Accurate pathology testing with verified digital reports.', 'tealmed'],
                    ['scan', 'Radiology', 'X-Ray, ultrasound, CT and MRI with expert reporting.', 'medical'],
                    ['pill', 'Pharmacy', 'Quality medicines dispensed against verified prescriptions.', 'tealmed'],
                    ['bed-double', 'Inpatient Wards', 'Private rooms, general wards, ICU and CCU care.', 'medical'],
                    ['scissors', 'Operation Theatres', 'Modern theatres with experienced surgical teams.', 'tealmed'],
                    ['ambulance', 'Ambulance', 'Fast emergency transport with trained staff.', 'red'],
                ] as [$icon, $title, $text, $tone])
                    <div class="card p-6">
                        <span class="flex h-12 w-12 items-center justify-center rounded-2xl {{ $tone === 'red' ? 'bg-red-50 text-red-600 ring-1 ring-red-100' : ($tone === 'tealmed' ? 'bg-tealmed-50 text-tealmed-600 ring-1 ring-tealmed-100' : 'bg-medical-50 text-medical-600 ring-1 ring-medical-100') }}">
                            <x-icon :name="$icon" class="h-6 w-6" />
                        </span>
                        <h3 class="mt-4 font-bold text-slate-900">{{ $title }}</h3>
                        <p class="mt-1.5 text-sm leading-relaxed text-slate-600">{{ $text }}</p>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    {{-- Doctors --}}
    <section id="doctors" class="mx-auto max-w-7xl px-4 py-16 sm:px-6 lg:py-20">
        <div class="mx-auto max-w-2xl text-center">
            <span class="badge bg-medical-50 text-medical-700 ring-1 ring-medical-100">Our Doctors</span>
            <h2 class="mt-4 text-3xl font-extrabold text-slate-900 sm:text-4xl">Meet Our Specialists</h2>
            <p class="mt-3 text-slate-600">Qualified, experienced and compassionate — here to care for you and your family.</p>
        </div>

        @if($doctors->isNotEmpty())
            <div class="mt-10 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
                @foreach($doctors as $doctor)
                    <div class="card overflow-hidden text-center transition hover:-translate-y-1 hover:shadow-soft">
                        <div class="bg-gradient-to-br from-medical-600 to-tealmed-600 px-6 pb-10 pt-8">
                            @if($doctor->photoUrl())
                                <img src="{{ $doctor->photoUrl() }}" alt="{{ $doctor->name }}" class="mx-auto h-24 w-24 rounded-full object-cover ring-4 ring-white/40">
                            @else
                                <span class="mx-auto flex h-24 w-24 items-center justify-center rounded-full bg-white/20 text-3xl font-extrabold text-white ring-4 ring-white/40">{{ $doctor->initials() }}</span>
                            @endif
                        </div>
                        <div class="px-5 pb-6 pt-4">
                            <h3 class="font-bold text-slate-900">{{ $doctor->name }}</h3>
                            <p class="text-sm font-semibold text-tealmed-600">{{ $doctor->specialization }}</p>
                            <p class="mt-1 text-xs text-slate-500">{{ $doctor->qualifications }}</p>
                            <div class="mt-3 flex items-center justify-center gap-2">
                                @if($doctor->department)
                                    <span class="badge bg-medical-50 text-medical-700">{{ $doctor->department->name }}</span>
                                @endif
                                <span class="badge {{ $doctor->is_available ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-700' }}">{{ $doctor->is_available ? 'Available' : 'On Leave' }}</span>
                            </div>
                            <p class="mt-3 text-sm text-slate-600">{{ $doctor->experience_years }}+ years experience</p>
                            <a href="#appointment" class="btn-primary mt-4 w-full">Book Appointment</a>
                        </div>
                    </div>
                @endforeach
            </div>
        @else
            <div class="card mx-auto mt-10 max-w-xl p-10 text-center">
                <span class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-medical-50 text-medical-600"><x-icon name="stethoscope" class="h-7 w-7" /></span>
                <h3 class="mt-4 text-lg font-bold text-slate-900">Doctor profiles coming soon</h3>
                <p class="mt-2 text-sm text-slate-600">Our specialist directory is being updated. Please call {{ \App\Models\Setting::get('phone') }} for doctor information.</p>
            </div>
        @endif
    </section>

    {{-- Why choose us / About --}}
    <section id="about" class="bg-gradient-to-br from-slate-900 to-medical-900 py-16 text-white lg:py-20">
        <div class="mx-auto grid max-w-7xl items-center gap-10 px-4 sm:px-6 lg:grid-cols-2">
            <div>
                <span class="badge bg-white/10 text-tealmed-200 ring-1 ring-white/20">Why Choose Us</span>
                <h2 class="mt-4 text-3xl font-extrabold sm:text-4xl">Care You Can Trust,<br>Technology You Can Rely On</h2>
                <p class="mt-4 leading-relaxed text-slate-300">{{ \App\Models\Setting::get('about_text') }}</p>
                <div class="mt-8 space-y-4">
                    @foreach([
                        ['shield-check', 'Safe & Confidential', 'Your medical records are protected with strict access control and audit trails.'],
                        ['award', 'Expert Specialists', 'Consultants across every major specialty, available when you need them.'],
                        ['clock', 'Round-the-Clock Care', 'Emergency, pharmacy and laboratory services operate 24/7.'],
                    ] as [$icon, $title, $text])
                        <div class="flex gap-4">
                            <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-tealmed-600/20 text-tealmed-300 ring-1 ring-tealmed-400/30"><x-icon :name="$icon" class="h-5 w-5" /></span>
                            <div>
                                <p class="font-bold">{{ $title }}</p>
                                <p class="text-sm text-slate-300">{{ $text }}</p>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
            <div class="grid grid-cols-2 gap-4">
                @foreach([['24/7', 'Emergency Services'], [$stats['departments'].'+', 'Departments'], [$stats['doctors'].'+', 'Specialist Doctors'], ['100%', 'Patient-First Care']] as [$big, $small])
                    <div class="rounded-3xl bg-white/5 p-6 text-center ring-1 ring-white/10">
                        <p class="text-3xl font-extrabold text-tealmed-300">{{ $big }}</p>
                        <p class="mt-1 text-sm text-slate-300">{{ $small }}</p>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    {{-- Appointment CTA --}}
    <section id="appointment" class="mx-auto max-w-7xl px-4 py-16 sm:px-6 lg:py-20">
        <div class="overflow-hidden rounded-3xl bg-gradient-to-r from-medical-600 to-tealmed-600 shadow-soft">
            <div class="grid items-center gap-8 p-8 text-white sm:p-12 lg:grid-cols-2">
                <div>
                    <h2 class="text-3xl font-extrabold">Book Your Appointment Today</h2>
                    <p class="mt-3 max-w-lg text-medical-100">Choose your doctor and department, and our team will confirm your visit. Online booking opens with the Patient Portal — for now, call us or visit the reception desk.</p>
                    <div class="mt-6 flex flex-wrap gap-3">
                        <a href="tel:{{ \App\Models\Setting::get('phone') }}" class="inline-flex items-center gap-2 rounded-xl bg-white px-5 py-3 font-semibold text-medical-700 transition hover:bg-medical-50"><x-icon name="phone" class="h-5 w-5" /> {{ \App\Models\Setting::get('phone') }}</a>
                        <a href="{{ route('login') }}" class="inline-flex items-center gap-2 rounded-xl bg-white/10 px-5 py-3 font-semibold ring-1 ring-white/40 transition hover:bg-white/20">Patient / Staff Login</a>
                    </div>
                </div>
                <div class="rounded-2xl bg-white/10 p-6 ring-1 ring-white/20 backdrop-blur">
                    <p class="flex items-center gap-2 font-bold"><x-icon name="clock" class="h-5 w-5" /> OPD Timings</p>
                    <p class="mt-2 text-medical-100">{{ \App\Models\Setting::get('opd_timings') }}</p>
                    <p class="mt-4 flex items-center gap-2 font-bold"><x-icon name="map-pin" class="h-5 w-5" /> Visit Us</p>
                    <p class="mt-2 text-medical-100">{{ \App\Models\Setting::get('address') }}</p>
                </div>
            </div>
        </div>
    </section>
</x-public-layout>
