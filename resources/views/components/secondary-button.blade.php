<button {{ $attributes->merge(['type' => 'button', 'class' => 'inline-flex items-center justify-center gap-2 rounded-full border border-slate-300 bg-white px-4 py-2.5 text-sm font-medium text-navy-900 transition hover:border-navy-300 hover:bg-navy-50 focus:outline-none focus:ring-2 focus:ring-tealmed-600/30 disabled:opacity-60 dark:border-navy-700 dark:bg-navy-900 dark:text-slate-100 dark:hover:bg-navy-800']) }}>
    {{ $slot }}
</button>
