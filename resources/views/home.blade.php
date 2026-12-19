<x-public-layout>
    {{-- Hero — editorial, white space, serif headline --}}
    <section id="home" class="mx-auto max-w-7xl px-4 sm:px-6">
        <div class="grid items-center gap-12 py-16 lg:grid-cols-2 lg:py-20">
            <div>
                <p class="eyebrow">{{ \App\Models\Setting::get('hospital_name') }} — Care for Families</p>
                <div class="teal-rule"></div>
                <h1 class="mt-5 font-display text-5xl font-semibold leading-[1.02] text-navy-900 sm:text-6xl">
                    Care that feels<br><em class="text-tealmed-600">personal.</em><br>Medicine that<br>feels certain.
                </h1>
                <p class="mt-6 max-w-xl text-[17px] leading-relaxed text-slate-600">
                    {{ \App\Models\Setting::get('about_text') }}
                </p>
                <div class="mt-8 flex flex-wrap gap-3">
                    <a href="#appointment" class="btn-primary !px-6 !py-3 text-[15px]">Book an Appointment <x-icon name="arrow-right" class="h-4 w-4" /></a>
                    <a href="#departments" class="btn-ghost !px-6 !py-3 text-[15px]">Explore Departments</a>
                </div>
                <div class="mt-11 grid grid-cols-2 gap-5 border-t border-navy-200/80 pt-7 sm:grid-cols-4">
                    <div><p class="font-display text-3xl font-semibold text-navy-900">{{ $stats['departments'] }}</p><p class="mt-1 text-[11px] font-medium uppercase tracking-wider text-slate-500">Departments</p></div>
                    <div><p class="font-display text-3xl font-semibold text-navy-900">24/7</p><p class="mt-1 text-[11px] font-medium uppercase tracking-wider text-slate-500">Emergency</p></div>
                    <div><p class="font-display text-3xl font-semibold text-navy-900">{{ $stats['doctors'] }}+</p><p class="mt-1 text-[11px] font-medium uppercase tracking-wider text-slate-500">Specialist Doctors</p></div>
                    <div><p class="font-display text-3xl font-semibold text-navy-900">100%</p><p class="mt-1 text-[11px] font-medium uppercase tracking-wider text-slate-500">Patient-First Care</p></div>
                </div>
            </div>

            <div class="relative pb-8">
                <div class="navy-panel relative h-[420px] overflow-hidden rounded-[28px] lg:h-[520px]">
                    <div class="navy-dots absolute inset-0"></div>
                    <div class="absolute left-6 top-6 rounded-2xl border border-white/25 bg-white/10 px-4 py-3 text-white backdrop-blur">
                        <p class="text-[11px] font-semibold uppercase tracking-eyebrow text-tealmed-200">Emergency</p>
                        <p class="font-display text-xl">{{ \App\Models\Setting::get('emergency_phone') }} — Always Open</p>
                    </div>
                    <div class="absolute inset-0 flex items-center justify-center text-white/90">
                        <x-icon name="cross" class="h-36 w-36" />
                    </div>
                    <div class="absolute bottom-6 right-6 hidden rounded-2xl border border-white/25 bg-white/10 px-4 py-3 text-white backdrop-blur sm:block">
                        <p class="flex items-center gap-2 text-sm font-semibold"><x-icon name="shield-check" class="h-4 w-4 text-tealmed-300" /> Safe &amp; Confidential</p>
                        <p class="mt-0.5 text-xs text-slate-200">Strict access control · Full audit trails</p>
                    </div>
                </div>
                <div class="relative z-10 mx-4 -mt-10 rounded-[18px] border border-navy-200 bg-white p-5 shadow-lift sm:absolute sm:bottom-0 sm:left-6 sm:mx-0 sm:mt-0 sm:w-80">
                    <p class="flex items-center gap-2 text-sm font-bold text-navy-900"><x-icon name="heart-pulse" class="h-5 w-5 text-tealmed-600" /> Complete Care Under One Roof</p>
                    <p class="mt-1 text-xs text-slate-500">OPD · Emergency · Pharmacy · Laboratory · Radiology · Surgery</p>
                    <div class="mt-3.5 flex items-center justify-between border-t border-slate-200 pt-3 text-sm">
                        <span class="text-slate-500">OPD Timings</span>
                        <span class="font-semibold text-navy-900">{{ \App\Models\Setting::get('opd_timings') }}</span>
                    </div>
                </div>
            </div>
        </div>
    </section>

    {{-- Departments — bordered card grid --}}
    <section id="departments" class="border-y border-navy-200/70 bg-[#FBFCFE] py-20">
        <div class="mx-auto max-w-7xl px-4 sm:px-6">
            <div class="flex flex-wrap items-end justify-between gap-6">
                <div>
                    <p class="eyebrow">Our Departments</p>
                    <h2 class="mt-3 font-display text-4xl font-semibold leading-tight text-navy-900 sm:text-[46px]">{{ $stats['departments'] }} specialties,<br>one standard of care.</h2>
                </div>
                <p class="max-w-md text-slate-600">From emergency to diagnostics, every department is staffed by experienced specialists and supported by modern facilities.</p>
            </div>
            <div class="teal-rule"></div>

            <div class="mt-10 grid gap-5 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                @foreach($departments as $department)
                    <a href="#doctors" class="home-card group relative flex h-full flex-col p-6">
                        <span class="absolute right-5 top-5 font-display text-sm font-semibold text-slate-300">{{ str_pad($loop->iteration, 2, '0', STR_PAD_LEFT) }}</span>
                        <span class="flex h-11 w-11 items-center justify-center rounded-full bg-navy-900 text-white">
                            <x-icon :name="$department->icon" class="h-5 w-5" />
                        </span>
                        <span class="mt-4 block font-display text-[20px] font-semibold leading-snug text-navy-900">{{ $department->name }}</span>
                        <span class="teal-rule !mt-3 !w-8"></span>
                        <span class="mt-3 line-clamp-2 block text-sm leading-relaxed text-slate-500">{{ $department->description }}</span>
                        <span class="mt-auto flex items-center justify-between pt-5">
                            @if($department->doctors_count > 0)
                                <span class="badge bg-navy-50 text-navy-700">{{ $department->doctors_count }} Doctor{{ $department->doctors_count === 1 ? '' : 's' }}</span>
                            @else
                                <span class="text-xs font-semibold text-tealmed-600">Appointments Open</span>
                            @endif
                            <x-icon name="arrow-right" class="h-5 w-5 shrink-0 text-tealmed-600 transition group-hover:translate-x-1" />
                        </span>
                    </a>
                @endforeach
            </div>
        </div>
    </section>

    {{-- Services --}}
    <section id="services" class="py-20">
        <div class="mx-auto max-w-7xl px-4 sm:px-6">
            <div class="text-center">
                <p class="eyebrow">What We Offer</p>
                <h2 class="mt-3 font-display text-4xl font-semibold text-navy-900 sm:text-[46px]">Services designed around you</h2>
                <div class="teal-rule-center"></div>
            </div>
            <div class="mt-12 grid gap-6 md:grid-cols-2 lg:grid-cols-3">
                @foreach([
                    ['siren', 'Emergency Care', '24/7 emergency team with rapid response — call us anytime, day or night.'],
                    ['clipboard-list', 'OPD Consultations', 'Specialist outpatient consultations with digital prescriptions, for all ages.'],
                    ['flask-conical', 'Laboratory & Diagnostics', 'Accurate pathology testing with fast, verified, reliable reports.'],
                    ['pill', 'Pharmacy', '24/7 in-house pharmacy dispensing quality medicines against verified prescriptions.'],
                    ['scan', 'Radiology', 'Modern imaging — X-Ray, ultrasound, CT and MRI with expert reporting.'],
                    ['scissors', 'Operation Theatre', 'Equipped theatres with experienced surgical and anaesthesia teams.'],
                ] as [$icon, $title, $text])
                    <div class="home-card p-7">
                        <span class="flex h-12 w-12 items-center justify-center rounded-full bg-navy-900 text-white">
                            <x-icon :name="$icon" class="h-5 w-5" />
                        </span>
                        <h3 class="mt-5 font-display text-[22px] font-semibold text-navy-900">{{ $title }}</h3>
                        <div class="teal-rule !mt-3 !w-8"></div>
                        <p class="mt-3 text-sm leading-relaxed text-slate-500">{{ $text }}</p>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    {{-- Doctors — navy band, white cards --}}
    <section id="doctors" class="bg-navy-900 py-20 text-white">
        <div class="mx-auto max-w-7xl px-4 sm:px-6">
            <p class="eyebrow !text-tealmed-300">Featured Doctors</p>
            <div class="mt-3 flex flex-wrap items-end justify-between gap-4">
                <h2 class="font-display text-4xl font-semibold text-white sm:text-[46px]">Meet our specialists</h2>
                <a href="#appointment" class="inline-flex items-center gap-2 rounded-full border border-white/35 px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-white/10">View All Doctors <x-icon name="arrow-right" class="h-4 w-4" /></a>
            </div>

            @if($doctors->isNotEmpty())
                <div class="mt-12 grid gap-6 sm:grid-cols-2 lg:grid-cols-4">
                    @foreach($doctors as $doctor)
                        <div class="home-card p-6 text-navy-900">
                            @if($doctor->photoUrl())
                                <img src="{{ $doctor->photoUrl() }}" alt="{{ $doctor->name }}" class="h-16 w-16 rounded-full object-cover ring-[5px] ring-tealmed-600/15">
                            @else
                                <span class="flex h-16 w-16 items-center justify-center rounded-full bg-navy-900 font-display text-xl font-semibold text-white ring-[5px] ring-tealmed-600/15">{{ $doctor->initials() }}</span>
                            @endif
                            <h3 class="mt-5 font-display text-[22px] font-semibold leading-tight">{{ $doctor->name }}</h3>
                            <p class="mt-1 text-sm font-semibold text-tealmed-600">{{ $doctor->specialization }}</p>
                            <p class="mt-1.5 text-sm text-slate-500">{{ $doctor->qualifications }}@if($doctor->experience_years) • {{ $doctor->experience_years }} yrs @endif</p>
                            <div class="mt-3 flex flex-wrap gap-2">
                                @if($doctor->department)
                                    <span class="badge bg-navy-50 text-navy-700">{{ $doctor->department->name }}</span>
                                @endif
                                <span class="badge {{ $doctor->is_available ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-700' }}">{{ $doctor->is_available ? 'Available' : 'On Leave' }}</span>
                            </div>
                            <div class="mt-5 flex items-center justify-between border-t border-slate-200 pt-4">
                                <span class="font-display text-lg font-semibold">Rs {{ number_format($doctor->consultation_fee) }}</span>
                                <span class="text-xs text-slate-400">Consultation</span>
                            </div>
                            <a href="#appointment" class="btn-primary mt-4 w-full">Book Appointment</a>
                        </div>
                    @endforeach
                </div>
            @else
                <div class="mt-12 rounded-3xl border border-white/30 bg-white/5 p-10 text-center">
                    <span class="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-white/10 text-tealmed-300"><x-icon name="stethoscope" class="h-7 w-7" /></span>
                    <h3 class="mt-4 font-display text-2xl font-semibold text-white">Doctor profiles coming soon</h3>
                    <p class="mx-auto mt-2 max-w-md text-sm text-slate-300">Our specialist directory is being updated. Please call {{ \App\Models\Setting::get('phone') }} for doctor information.</p>
                </div>
            @endif
        </div>
    </section>

    {{-- Why choose us + Patient journey --}}
    <section id="about" class="py-20">
        <div class="mx-auto grid max-w-7xl gap-14 px-4 sm:px-6 lg:grid-cols-2">
            <div>
                <p class="eyebrow">Why {{ \App\Models\Setting::get('hospital_name') }}</p>
                <h2 class="mt-3 font-display text-4xl font-semibold leading-tight text-navy-900 sm:text-[46px]">A hospital families<br>trust — day &amp; night.</h2>
                <div class="teal-rule"></div>
                <p class="mt-6 leading-relaxed text-slate-600">{{ \App\Models\Setting::get('about_text') }}</p>
                <div class="mt-9 grid gap-6 sm:grid-cols-2">
                    @foreach([
                        ['24/7 Emergency', 'Trained emergency team, always ready.'],
                        ['Modern Diagnostics', 'Lab & radiology under one roof.'],
                        [$stats['doctors'].'+ Specialists', 'Experienced consultants across every department.'],
                        ['Family Care', 'From pediatrics to geriatrics, all ages welcome.'],
                    ] as [$title, $text])
                        <div class="border-l-2 border-tealmed-600 pl-4">
                            <p class="font-display text-[22px] font-semibold text-navy-900">{{ $title }}</p>
                            <p class="mt-1 text-sm text-slate-500">{{ $text }}</p>
                        </div>
                    @endforeach
                </div>
            </div>

            <div class="rounded-[28px] border border-navy-200 bg-gradient-to-br from-slate-50 to-white p-8 shadow-card">
                <p class="eyebrow">Patient Journey</p>
                @foreach([
                    ['01', 'Book Appointment', 'Choose doctor & time — online or by phone.'],
                    ['02', 'Consult & Diagnose', 'Specialist consultation with lab & radiology support.'],
                    ['03', 'Treat & Recover', 'Compassionate inpatient & follow-up care.'],
                ] as [$no, $title, $text])
                    <div class="mt-7 flex gap-5">
                        <span class="font-display text-3xl font-semibold text-tealmed-600">{{ $no }}</span>
                        <div>
                            <p class="font-semibold text-navy-900">{{ $title }}</p>
                            <p class="mt-0.5 text-sm text-slate-500">{{ $text }}</p>
                        </div>
                    </div>
                @endforeach
                <div class="mt-8 flex flex-wrap items-center justify-between gap-3 rounded-2xl bg-navy-900 p-5 text-white">
                    <div>
                        <p class="text-[11px] font-semibold uppercase tracking-eyebrow text-tealmed-300">Emergency?</p>
                        <p class="font-display text-2xl">Call {{ \App\Models\Setting::get('emergency_phone') }} now</p>
                    </div>
                    <a href="tel:{{ \App\Models\Setting::get('emergency_phone') }}" class="rounded-full bg-white px-5 py-2.5 text-sm font-semibold text-navy-900 transition hover:bg-navy-50">Get Help</a>
                </div>
            </div>
        </div>
    </section>

    {{-- Appointment CTA --}}
    <section id="appointment" class="bg-navy-900 text-white">
        <div class="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-8 px-4 py-16 sm:px-6">
            <div>
                <p class="eyebrow !text-tealmed-300">Appointments Open</p>
                <h2 class="mt-3 font-display text-4xl font-semibold leading-tight text-white sm:text-[42px]">Your health deserves<br>a specialist's time.</h2>
                <p class="mt-3 text-slate-300">OPD {{ \App\Models\Setting::get('opd_timings') }} • Emergency 24/7 • Call {{ \App\Models\Setting::get('emergency_phone') }}</p>
                <p class="mt-2 max-w-lg text-sm text-slate-400">Book appointments and download your verified reports from the Patient Portal — log in with your MR number and phone.</p>
            </div>
            <div class="flex flex-wrap gap-3">
                <a href="tel:{{ \App\Models\Setting::get('phone') }}" class="btn-teal !px-6 !py-3"><x-icon name="phone" class="h-4 w-4" /> {{ \App\Models\Setting::get('phone') }}</a>
                <a href="{{ route('portal.login') }}" class="inline-flex items-center gap-2 rounded-full border border-white/35 px-6 py-3 text-sm font-semibold text-white transition hover:bg-white/10"><x-icon name="smartphone" class="h-4 w-4" /> Patient Portal</a>
                <a href="{{ route('login') }}" class="inline-flex items-center gap-2 rounded-full border border-white/35 px-6 py-3 text-sm font-semibold text-white transition hover:bg-white/10">Staff Login</a>
            </div>
        </div>
    </section>
</x-public-layout>
