@props([
    'flush' => false,
])

<section {{ $attributes->class([
    'rounded-2xl border border-border-subtle bg-surface shadow-card',
    'p-5 sm:p-6' => ! $flush,
    'overflow-hidden' => $flush,
]) }}>
    {{ $slot }}
</section>
