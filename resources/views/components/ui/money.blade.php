@props([
    'amount',
    'currency',
])

<span {{ $attributes->class(['whitespace-nowrap tabular-nums']) }}>{{ \Illuminate\Support\Number::currency((float) $amount, $currency, app()->getLocale()) }}</span>
