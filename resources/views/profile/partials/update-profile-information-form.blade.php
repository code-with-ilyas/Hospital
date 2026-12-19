<section>
    <h2 class="flex items-center gap-2 font-bold text-slate-900 dark:text-white"><x-icon name="user-check" class="h-5 w-5 text-medical-600" /> Profile Information</h2>
    <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Update your name, email address and profile photo.</p>

    <form id="send-verification" method="post" action="{{ route('verification.send') }}">
        @csrf
    </form>

    <form method="post" action="{{ route('profile.update') }}" enctype="multipart/form-data" class="mt-6 space-y-6">
        @csrf
        @method('patch')

        <div>
            <label class="hms-label" for="photo">Profile Photo</label>
            <div class="flex flex-wrap items-center gap-4">
                <span class="relative flex h-20 w-20 shrink-0 items-center justify-center overflow-hidden rounded-full ring-1 ring-slate-200 dark:ring-navy-800">
                    <img id="photo-preview" src="{{ $user->photoUrl() }}" class="h-full w-full object-cover {{ $user->photoUrl() ? '' : 'hidden' }}" alt="Your profile photo">
                    <span id="photo-default-mark" class="{{ $user->photoUrl() ? 'hidden' : 'flex' }} h-full w-full items-center justify-center bg-navy-900 font-display text-2xl font-semibold text-white dark:bg-white dark:text-navy-900">{{ $user->initials() }}</span>
                </span>
                <div class="min-w-0 flex-1">
                    <input id="photo" name="photo" type="file" accept=".jpg,.jpeg,.png,.webp" data-preview="photo-preview" data-preview-default="photo-default-mark" class="hms-input file:mr-3 file:rounded-lg file:border-0 file:bg-medical-50 file:px-3 file:py-1 file:text-sm file:font-semibold file:text-medical-700">
                    <p class="mt-1.5 text-xs text-slate-500 dark:text-slate-400">JPG, PNG or WebP, max 5 MB. The photo is center-cropped to a square automatically.</p>
                    <x-input-error :messages="$errors->get('photo')" class="mt-1.5" />
                    @if($user->photoUrl())
                        <label class="mt-2 flex items-center gap-2 text-sm text-red-600">
                            <input type="checkbox" name="remove_photo" value="1" class="h-4 w-4 rounded border-slate-300 text-red-600 focus:ring-red-500">
                            Remove current photo (initials will be shown)
                        </label>
                    @endif
                </div>
            </div>
        </div>

        <div>
            <label class="hms-label" for="name">Name *</label>
            <input id="name" name="name" type="text" value="{{ old('name', $user->name) }}" class="hms-input" required autofocus autocomplete="name">
            <x-input-error :messages="$errors->get('name')" class="mt-1.5" />
        </div>

        <div>
            <label class="hms-label" for="email">Email *</label>
            <input id="email" name="email" type="email" value="{{ old('email', $user->email) }}" class="hms-input" required autocomplete="username">
            <x-input-error :messages="$errors->get('email')" class="mt-1.5" />

            @if ($user instanceof \Illuminate\Contracts\Auth\MustVerifyEmail && ! $user->hasVerifiedEmail())
                <div>
                    <p class="mt-2 text-sm text-slate-600 dark:text-slate-300">
                        {{ __('Your email address is unverified.') }}
                        <button form="send-verification" class="font-medium text-tealmed-700 underline hover:text-tealmed-600 dark:text-tealmed-400">
                            {{ __('Click here to re-send the verification email.') }}
                        </button>
                    </p>

                    @if (session('status') === 'verification-link-sent')
                        <p class="mt-2 text-sm font-medium text-emerald-600">
                            {{ __('A new verification link has been sent to your email address.') }}
                        </p>
                    @endif
                </div>
            @endif
        </div>

        <div class="flex items-center gap-4">
            <button type="submit" class="btn-primary"><x-icon name="check" class="h-5 w-5" /> Save Changes</button>

            @if (session('status') === 'profile-updated')
                <p x-data="{ show: true }" x-show="show" x-transition x-init="setTimeout(() => show = false, 3000)" class="flex items-center gap-1.5 text-sm font-medium text-emerald-600">
                    <x-icon name="check" class="h-4 w-4" /> Saved.
                </p>
            @endif
        </div>
    </form>

    <script>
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
</section>
