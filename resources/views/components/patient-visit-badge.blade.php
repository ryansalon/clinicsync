@props(['patient'])

@if ($patient)
    @php
        $isReturning = $patient->isReturning();
    @endphp
    <span {{ $attributes->merge([
        'class' => $isReturning
            ? 'inline-flex items-center gap-1 rounded-full border border-ok-border bg-ok-tint px-2 py-0.5 text-xs font-semibold whitespace-nowrap text-ok'
            : 'inline-flex items-center gap-1 rounded-full border border-warn-border bg-warn-tint px-2 py-0.5 text-xs font-semibold whitespace-nowrap text-warn',
        'title' => $isReturning
            ? 'Returning patient (has prior clinic visits)'
            : 'Newcomer (first clinic visit)',
    ]) }}>
        <span class="h-1.5 w-1.5 shrink-0 rounded-full bg-current opacity-85" aria-hidden="true"></span>
        {{ $patient->visitStatusLabel() }}
    </span>
@endif
