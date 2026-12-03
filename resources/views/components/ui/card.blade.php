@props([
    'flush' => false,
])

<section {{ $attributes->class([
    'rounded-2xl border border-[var(--color-border-subtle)] bg-[var(--color-surface)] shadow-[var(--shadow-card)]',
    'p-5 sm:p-6' => ! $flush,
    'overflow-hidden' => $flush,
]) }}>
    {{ $slot }}
</section>
