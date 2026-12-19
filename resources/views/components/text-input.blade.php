@props(['disabled' => false])

<input @disabled($disabled) {{ $attributes->merge(['class' => 'border-slate-300 focus:border-medical-500 focus:ring-medical-500 rounded-md shadow-sm']) }}>
