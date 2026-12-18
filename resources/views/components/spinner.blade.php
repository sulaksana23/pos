@props([
    'class' => 'h-4 w-4',
    'light' => false,
])

<span
    {{ $attributes->merge([
        'class' => 'pointer-events-none inline-block animate-spin rounded-full align-middle '.
            ($light ? 'border-2 border-white/30 border-t-white ' : 'border-2 border-slate-200 border-t-cyan-600 ').
            $class,
    ]) }}
    role="status"
    aria-label="Memuat"
></span>
