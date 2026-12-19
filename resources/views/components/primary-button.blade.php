<button {{ $attributes->merge(['type' => 'submit', 'class' => 'inline-flex items-center px-4 py-2 bg-medical-600 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-medical-700 focus:bg-medical-700 active:bg-medical-800 focus:outline-none focus:ring-2 focus:ring-medical-500 focus:ring-offset-2 transition ease-in-out duration-150']) }}>
    {{ $slot }}
</button>
