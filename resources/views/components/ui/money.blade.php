@props([
    'amountMinor' => 0,
    'currency' => 'USD',
])

<span {{ $attributes->class(['whitespace-nowrap tabular-nums']) }}>{{ \App\Support\Currency::format((int) $amountMinor, (string) $currency) }}</span>
