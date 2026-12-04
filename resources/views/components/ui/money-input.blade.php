@props([
    'label' => null,
    'name' => null,
    'currency' => 'USD',
    'disabled' => false,
    'required' => false,
    'placeholder' => null,
])

@php
    $fieldId = $name ?: 'money-field-'.\Illuminate\Support\Str::random(8);
    $model = $attributes->wire('model');
    $fractionDigits = \App\Support\Currency::fractionDigits((string) $currency);
    $defaultPlaceholder = $placeholder ?? ($fractionDigits === 0 ? '1,500,000' : '1,500.00');
@endphp

<div
    x-data="{
        raw: $wire.entangle(@js($model->value())){{ $model->hasModifier('live') ? '.live' : '' }},
        display: '',
        digits: @js($fractionDigits),
        init() {
            this.display = this.formatValue(this.raw);
            this.$watch('raw', (value) => {
                const next = this.formatValue(value);
                if (this.sanitize(this.display) !== this.sanitize(value)) {
                    this.display = next;
                } else if (next !== this.display && document.activeElement !== this.$refs.input) {
                    this.display = next;
                }
            });
        },
        sanitize(val) {
            if (val === null || val === undefined) {
                return '';
            }
            let str = String(val).replace(this.digits > 0 ? /[^\d.]/g : /\D/g, '');
            if (this.digits > 0 && str.includes('.')) {
                const parts = str.split('.');
                const whole = parts[0].replace(/^0+(?=\d)/, '');
                const frac = parts.slice(1).join('').slice(0, this.digits);
                return (whole === '' ? '0' : whole) + '.' + frac;
            }
            return str.replace(/^0+(?=\d)/, '');
        },
        formatValue(val) {
            const clean = this.sanitize(val);
            if (clean === '') {
                return '';
            }
            const hasDot = clean.includes('.');
            const [whole, frac = ''] = clean.split('.');
            const grouped = whole.replace(/\B(?=(\d{3})+(?!\d))/g, ',');
            return hasDot && this.digits > 0 ? `${grouped}.${frac}` : grouped;
        },
        onInput(event) {
            const input = event.target;
            const cursor = input.selectionStart ?? input.value.length;
            const tokensBefore = input.value.slice(0, cursor).replace(this.digits > 0 ? /[^\d.]/g : /\D/g, '').length;

            const clean = this.sanitize(input.value);
            this.raw = clean;
            const formatted = this.formatValue(clean);
            this.display = formatted;
            input.value = formatted;

            let seen = 0;
            let nextPos = formatted.length;
            for (let i = 0; i < formatted.length; i++) {
                if ((this.digits > 0 ? /[\d.]/ : /\d/).test(formatted[i])) {
                    seen++;
                }
                if (seen >= tokensBefore) {
                    nextPos = i + 1;
                    break;
                }
            }
            if (tokensBefore === 0) {
                nextPos = 0;
            }
            this.$nextTick(() => {
                if (document.activeElement === input) {
                    input.setSelectionRange(nextPos, nextPos);
                }
            });
        },
    }"
    {{ $attributes->only(['class'])->class(['grid gap-1.5']) }}
>
    @if ($label)
        <label for="{{ $fieldId }}" class="text-sm font-medium text-zinc-800 dark:text-zinc-200">{{ $label }}</label>
    @endif

    <div class="relative">
        <span class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-xs font-medium tracking-wide text-ink-muted select-none">
            {{ $currency }}
        </span>
        <input
            x-ref="input"
            id="{{ $fieldId }}"
            @if ($name) name="{{ $name }}" @endif
            type="text"
            inputmode="decimal"
            autocomplete="off"
            :value="display"
            x-on:input="onInput($event)"
            placeholder="{{ $defaultPlaceholder }}"
            @disabled($disabled)
            @required($required)
            class="min-h-11 w-full rounded-xl border border-border-subtle bg-surface py-2 pr-3 pl-12 text-base sm:text-sm text-ink tabular-nums shadow-xs outline-none transition-colors duration-150 placeholder:text-zinc-400 focus:border-accent focus:ring-2 focus:ring-accent/20 disabled:cursor-not-allowed disabled:opacity-60 dark:placeholder:text-zinc-500"
        />
    </div>

    @if ($name)
        @error($name)
            <p class="text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
        @enderror
    @endif
</div>
