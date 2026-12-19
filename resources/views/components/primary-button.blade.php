<button {{ $attributes->merge(['type' => 'submit', 'class' => 'inline-flex items-center justify-center gap-2 rounded-full bg-navy-900 px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-navy-800 focus:outline-none focus:ring-2 focus:ring-tealmed-600/40 disabled:opacity-60 dark:bg-white dark:text-navy-900 dark:hover:bg-navy-100']) }}>
    {{ $slot }}
</button>
