@props([
    'description' => null,
])

<div>
    <h2 {{ $attributes->merge(['class' => 'text-base font-semibold tracking-[-0.015em] text-bright']) }}>
        {{ $slot }}
    </h2>
    @if ($description)
        <p class="mt-0.5 text-xs text-meta">{{ $description }}</p>
    @endif
</div>
