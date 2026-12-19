<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" /> <span class="font-semibold text-tealmed-600">Doctors</span>
        </nav>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="font-display text-3xl font-semibold text-navy-900 dark:text-white">Doctors</h1><div class="teal-rule !mt-3"></div>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Doctor registry with weekly schedules, leave and attendance · <strong>{{ $availableToday }}</strong> available today.</p>
            </div>
            <span class="flex flex-wrap gap-2">
                <a href="{{ route('doctors.attendance.index') }}" class="btn-ghost"><x-icon name="clipboard-list" class="h-4 w-4" /> Attendance</a>
                @can('doctors.create')
                    <button @click="$dispatch('open-doctor-modal')" class="btn-primary"><x-icon name="plus" class="h-4 w-4" /> Add Doctor</button>
                @endcan
            </span>
        </div>
    </x-slot>

    <div x-data="{ modal: false, editing: null, form: {} }"
         @open-doctor-modal.window="modal = true; editing = null; form = { name:'', specialization:'', department_id:'', user_id:'', qualifications:'', consultation_fee:0, commission_percent:0, experience_years:0, bio:'', is_featured:false, is_available:true, is_active:true }">

        <form method="GET" class="mb-4 flex flex-wrap gap-2">
            <div class="relative w-full max-w-sm">
                <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-slate-400"><x-icon name="search" class="h-4 w-4" /></span>
                <input name="search" value="{{ request('search') }}" placeholder="Search name or specialization…" class="hms-input pl-9">
            </div>
            <select name="department" class="hms-input w-auto">
                <option value="">All Departments</option>
                @foreach($departments as $department)
                    <option value="{{ $department->id }}" @selected(request('department') == $department->id)>{{ $department->name }}</option>
                @endforeach
            </select>
            <button class="btn-ghost">Filter</button>
        </form>

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
            @forelse($doctors as $doctor)
                <div class="card p-5">
                    <div class="flex items-start gap-4">
                        @if($doctor->photoUrl())
                            <img src="{{ $doctor->photoUrl() }}" class="h-16 w-16 rounded-2xl object-cover" alt="">
                        @else
                            <span class="flex h-16 w-16 items-center justify-center rounded-2xl bg-gradient-to-br from-medical-600 to-tealmed-600 text-xl font-extrabold text-white">{{ $doctor->initials() }}</span>
                        @endif
                        <div class="min-w-0 flex-1">
                            <p class="truncate font-bold text-slate-900 dark:text-white">{{ $doctor->name }}</p>
                            <p class="truncate text-sm font-semibold text-tealmed-600">{{ $doctor->specialization }}</p>
                            <p class="truncate text-xs text-slate-500">{{ $doctor->qualifications }}</p>
                        </div>
                    </div>
                    <div class="mt-4 flex flex-wrap gap-2">
                        @if($doctor->department)<span class="badge bg-medical-50 text-medical-700 dark:bg-medical-950/50">{{ $doctor->department->name }}</span>@endif
                        <span class="badge {{ $doctor->isAvailableOn() ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-700' }}">{{ $doctor->isAvailableOn() ? 'Available Today' : 'Not Available Today' }}</span>
                        @if($doctor->is_featured)<span class="badge bg-tealmed-50 text-tealmed-700">Featured</span>@endif
                        @unless($doctor->is_active)<span class="badge bg-slate-100 text-slate-500">Inactive</span>@endunless
                    </div>
                    <div class="mt-4 flex items-center justify-between border-t border-slate-200 pt-4 text-sm dark:border-navy-800">
                        <span class="text-slate-600 dark:text-slate-300">Fee: <strong>Rs {{ number_format($doctor->consultation_fee) }}</strong> · {{ $doctor->experience_years }} yrs</span>
                        <span class="inline-flex gap-1">
                            <a href="{{ route('doctors.show', $doctor) }}" title="View profile, schedule & leave" class="rounded-lg p-2 text-tealmed-600 hover:bg-tealmed-50 dark:hover:bg-navy-800"><x-icon name="eye" class="h-4 w-4" /></a>
                            @can('doctors.update')
                                <button @click="modal = true; editing = {{ $doctor->id }}; form = @js($doctor->only(['name','specialization','department_id','user_id','qualifications','consultation_fee','commission_percent','experience_years','bio','is_featured','is_available','is_active']))"
                                        class="rounded-lg p-2 text-medical-600 hover:bg-medical-50 dark:hover:bg-navy-800"><x-icon name="pencil" class="h-4 w-4" /></button>
                            @endcan
                            @can('doctors.delete')
                                <form method="POST" action="{{ route('doctors.destroy', $doctor) }}" onsubmit="return confirm('Remove this doctor?')">
                                    @csrf @method('DELETE')
                                    <button class="rounded-lg p-2 text-red-600 hover:bg-red-50 dark:hover:bg-red-950/40"><x-icon name="trash-2" class="h-4 w-4" /></button>
                                </form>
                            @endcan
                        </span>
                    </div>
                </div>
            @empty
                <div class="card p-10 text-center sm:col-span-2 xl:col-span-3">
                    <span class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-medical-50 text-medical-600 dark:bg-navy-800"><x-icon name="stethoscope" class="h-7 w-7" /></span>
                    <p class="mt-4 font-bold text-slate-900 dark:text-white">No doctors found</p>
                    <p class="mt-1 text-sm text-slate-500">Add your first doctor to show them on the home page.</p>
                </div>
            @endforelse
        </div>
        <div class="mt-4">{{ $doctors->links() }}</div>

        {{-- Modal --}}
        <div x-show="modal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4">
            <div class="absolute inset-0 bg-slate-950/50" @click="modal = false"></div>
            <div class="card relative max-h-[90vh] w-full max-w-2xl overflow-y-auto p-6">
                <div class="flex items-center justify-between">
                    <h2 class="text-lg font-bold text-slate-900 dark:text-white" x-text="editing ? 'Edit Doctor' : 'Add Doctor'"></h2>
                    <button @click="modal = false" class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 dark:hover:bg-navy-800"><x-icon name="x" class="h-5 w-5" /></button>
                </div>
                <form method="POST" enctype="multipart/form-data" :action="editing ? `/doctors/${editing}` : '{{ route('doctors.store') }}'" class="mt-5 grid gap-4 sm:grid-cols-2">
                    @csrf
                    <template x-if="editing"><input type="hidden" name="_method" value="PUT"></template>
                    <div>
                        <label class="hms-label">Name *</label>
                        <input name="name" x-model="form.name" required class="hms-input" placeholder="Dr. …">
                    </div>
                    <div>
                        <label class="hms-label">Specialization *</label>
                        <input name="specialization" x-model="form.specialization" required class="hms-input" placeholder="Consultant Cardiologist">
                    </div>
                    <div>
                        <label class="hms-label">Department</label>
                        <select name="department_id" x-model="form.department_id" class="hms-input">
                            <option value="">— Select —</option>
                            @foreach($departments as $department)
                                <option value="{{ $department->id }}">{{ $department->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="hms-label">Qualifications</label>
                        <input name="qualifications" x-model="form.qualifications" class="hms-input" placeholder="MBBS, FCPS">
                    </div>
                    <div class="sm:col-span-2">
                        <label class="hms-label">Linked User Account (Doctor login)</label>
                        <select name="user_id" x-model="form.user_id" class="hms-input">
                            <option value="">— Not linked —</option>
                            @foreach($doctorUsers as $doctorUser)
                                <option value="{{ $doctorUser->id }}">{{ $doctorUser->name }} · {{ $doctorUser->email }}</option>
                            @endforeach
                        </select>
                        <p class="mt-1 text-xs text-slate-400">Linking gives this doctor their own “My Schedule” page after login.</p>
                    </div>
                    <div>
                        <label class="hms-label">Consultation Fee (Rs)</label>
                        <input name="consultation_fee" type="number" step="0.01" min="0" x-model="form.consultation_fee" class="hms-input">
                    </div>
                    <div>
                        <label class="hms-label">Commission % (on collected billing)</label>
                        <input name="commission_percent" type="number" step="0.01" min="0" max="100" x-model="form.commission_percent" class="hms-input">
                        <p class="mt-1 text-xs text-slate-400">Payroll commission is calculated only on amounts actually collected (baqaya earns nothing). 0 = salary only.</p>
                    </div>
                    <div>
                        <label class="hms-label">Experience (years)</label>
                        <input name="experience_years" type="number" min="0" max="60" x-model="form.experience_years" class="hms-input">
                    </div>
                    <div class="sm:col-span-2">
                        <label class="hms-label">Photo</label>
                        <input name="photo" type="file" accept="image/*" class="hms-input file:mr-3 file:rounded-lg file:border-0 file:bg-medical-50 file:px-3 file:py-1 file:text-sm file:font-semibold file:text-medical-700">
                    </div>
                    <div class="sm:col-span-2">
                        <label class="hms-label">Bio</label>
                        <textarea name="bio" x-model="form.bio" rows="2" class="hms-input"></textarea>
                    </div>
                    <div class="flex flex-wrap gap-5 sm:col-span-2">
                        <label class="flex items-center gap-2 text-sm font-medium"><input type="checkbox" name="is_featured" value="1" x-model="form.is_featured" class="rounded border-slate-300 text-medical-600 focus:ring-medical-500"> Featured on home page</label>
                        <label class="flex items-center gap-2 text-sm font-medium"><input type="checkbox" name="is_available" value="1" x-model="form.is_available" class="rounded border-slate-300 text-medical-600 focus:ring-medical-500"> Available</label>
                        <label class="flex items-center gap-2 text-sm font-medium"><input type="checkbox" name="is_active" value="1" x-model="form.is_active" class="rounded border-slate-300 text-medical-600 focus:ring-medical-500"> Active</label>
                    </div>
                    <div class="flex justify-end gap-2 sm:col-span-2">
                        <button type="button" @click="modal = false" class="btn-ghost">Cancel</button>
                        <button type="submit" class="btn-primary">Save Doctor</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</x-app-layout>
