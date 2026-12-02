@props([
    'label' => null,
    'name' => null,
    'required' => false,
    'disabled' => false,
    'min' => null,
    'max' => null,
])

@php($fieldId = $name ?: 'date-field-'.\Illuminate\Support\Str::random(8))
@php($model = $attributes->wire('model'))

<div {{ $attributes->only(['class'])->class(['grid gap-1.5']) }}>
    @if ($label)
        <label for="{{ $fieldId }}" class="text-sm font-medium text-zinc-800 dark:text-zinc-200">{{ $label }}</label>
    @endif

    <div
        x-data="{
            value: $wire.entangle(@js($model->value())){{ $model->hasModifier('live') ? '.live' : '' }},
            month: '',
            open: false,
            popupStyle: '',
            init() {
                const initialDate = this.value || this.today();
                this.month = initialDate.slice(0, 7);
            },
            minDate: @js($min),
            maxDate: @js($max),
            today() {
                return this.dateKey(new Date());
            },
            dateKey(date) {
                return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
            },
            dateFromKey(value) {
                const [year, month, day] = value.split('-').map(Number);
                return new Date(year, month - 1, day);
            },
            monthKey(date) {
                return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}`;
            },
            formattedValue() {
                return this.value
                    ? new Intl.DateTimeFormat(undefined, { dateStyle: 'medium' }).format(this.dateFromKey(this.value))
                    : '';
            },
            monthTitle() {
                const [year, month] = this.month.split('-').map(Number);
                return new Intl.DateTimeFormat(undefined, { month: 'long', year: 'numeric' }).format(new Date(year, month - 1, 1));
            },
            get days() {
                const [year, month] = this.month.split('-').map(Number);
                const firstDay = new Date(year, month - 1, 1);
                const calendarStart = new Date(year, month - 1, 1 - ((firstDay.getDay() + 6) % 7));

                return Array.from({ length: 42 }, (_, index) => {
                    const date = new Date(calendarStart.getFullYear(), calendarStart.getMonth(), calendarStart.getDate() + index);
                    const iso = this.dateKey(date);

                    return {
                        iso,
                        day: date.getDate(),
                        inMonth: date.getMonth() === month - 1,
                        today: iso === this.today(),
                        selected: iso === this.value,
                        disabled: (this.minDate && iso < this.minDate) || (this.maxDate && iso > this.maxDate),
                    };
                });
            },
            toggle() {
                if (@js($disabled)) return;
                if (! this.open) {
                    this.month = this.monthKey(this.dateFromKey(this.value || this.today()));
                    this.open = true;
                    this.$nextTick(() => this.positionCalendar());
                    return;
                }
                this.open = false;
            },
            positionCalendar() {
                const trigger = this.$refs.trigger.getBoundingClientRect();
                const width = Math.min(320, window.innerWidth - 32);
                const height = 420;
                const top = window.innerHeight - trigger.bottom >= height + 12
                    ? trigger.bottom + 8
                    : Math.max(16, trigger.top - height - 8);
                const left = Math.min(Math.max(16, trigger.left), window.innerWidth - width - 16);
                this.popupStyle = `top: ${top}px; left: ${left}px; width: ${width}px;`;
            },
            changeMonth(amount) {
                const [year, month] = this.month.split('-').map(Number);
                this.month = this.monthKey(new Date(year, month - 1 + amount, 1));
            },
            selectDate(day) {
                if (day.disabled) return;
                this.value = day.iso;
                this.$refs.valueInput.value = day.iso;
                this.open = false;
                this.$nextTick(() => this.$refs.trigger.focus());
            },
            clearDate() {
                this.value = '';
                this.$refs.valueInput.value = '';
                this.open = false;
                this.$nextTick(() => this.$refs.trigger.focus());
            },
            selectToday() {
                const today = this.days.find(day => day.iso === this.today());
                if (today && ! today.disabled) this.selectDate(today);
            },
        }"
        x-on:click.outside="open = false"
        x-on:keydown.escape.stop="open = false; $nextTick(() => $refs.trigger.focus())"
        x-on:scroll.capture.window="if (open) positionCalendar()"
        x-on:resize.window="if (open) positionCalendar()"
        class="relative"
    >
        <input
            x-ref="valueInput"
            x-model="value"
            type="hidden"
            @if ($name) name="{{ $name }}" @endif
        >

        <button
            id="{{ $fieldId }}"
            x-ref="trigger"
            type="button"
            x-on:click="toggle()"
            aria-haspopup="dialog"
            x-bind:aria-expanded="open"
            aria-controls="{{ $fieldId }}-calendar"
            @if ($required) aria-required="true" @endif
            @disabled($disabled)
            @class([
                'flex min-h-10 w-full items-center justify-between gap-3 rounded-lg border bg-white px-3 text-left text-sm shadow-xs transition-colors duration-150 focus:outline-none focus:ring-2 dark:bg-zinc-900',
                'border-zinc-300 text-zinc-900 hover:border-zinc-400 focus:border-indigo-500 focus:ring-indigo-500/20 dark:border-zinc-700 dark:text-white dark:hover:border-zinc-600 dark:focus:border-indigo-400 dark:focus:ring-indigo-500/25' => ! $errors->has($name),
                'border-red-500 text-zinc-900 focus:ring-red-200 dark:border-red-500 dark:text-white dark:focus:ring-red-900' => $errors->has($name),
                'cursor-not-allowed bg-zinc-100 text-zinc-500 dark:bg-zinc-800 dark:text-zinc-400' => $disabled,
            ])
        >
            <span x-text="formattedValue() || @js(__('Choose a date'))" x-bind:class="value ? '' : 'text-zinc-400 dark:text-zinc-500'"></span>
            <x-ui.icon name="calendar-days" class="shrink-0 text-zinc-500 dark:text-zinc-400" />
        </button>

        <div
            x-cloak
            x-show="open"
            x-transition.origin.top.left
            id="{{ $fieldId }}-calendar"
            role="dialog"
            aria-label="{{ __('Choose a date') }}"
            x-bind:style="popupStyle"
            class="fixed z-[60] rounded-2xl border border-zinc-200 bg-white p-4 shadow-xl dark:border-zinc-700 dark:bg-zinc-900"
        >
            <div class="mb-4 flex items-center justify-between">
                <button type="button" x-on:click="changeMonth(-1)" class="inline-flex size-9 items-center justify-center rounded-lg text-zinc-600 transition hover:bg-zinc-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-zinc-400 dark:text-zinc-300 dark:hover:bg-zinc-800" aria-label="{{ __('Previous month') }}">
                    <x-ui.icon name="arrow-left" />
                </button>
                <p class="text-sm font-semibold text-zinc-900 dark:text-white" x-text="monthTitle()"></p>
                <button type="button" x-on:click="changeMonth(1)" class="inline-flex size-9 items-center justify-center rounded-lg text-zinc-600 transition hover:bg-zinc-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-zinc-400 dark:text-zinc-300 dark:hover:bg-zinc-800" aria-label="{{ __('Next month') }}">
                    <x-ui.icon name="arrow-right" />
                </button>
            </div>

            <div role="grid" aria-label="{{ __('Calendar') }}" class="grid grid-cols-7 gap-1 text-center">
                @foreach ([__('Mon'), __('Tue'), __('Wed'), __('Thu'), __('Fri'), __('Sat'), __('Sun')] as $weekday)
                    <span role="columnheader" class="pb-2 text-xs font-medium text-zinc-500 dark:text-zinc-400">{{ $weekday }}</span>
                @endforeach
                <template x-for="day in days" :key="day.iso">
                    <button
                        type="button"
                        role="gridcell"
                        x-on:click="selectDate(day)"
                        x-bind:disabled="day.disabled"
                        x-bind:aria-label="new Intl.DateTimeFormat(undefined, { dateStyle: 'full' }).format(dateFromKey(day.iso))"
                        x-bind:aria-current="day.today ? 'date' : null"
                        x-bind:aria-pressed="day.selected"
                        x-bind:class="{
                            'bg-indigo-600 font-semibold text-white hover:bg-indigo-700 dark:bg-indigo-500 dark:text-white dark:hover:bg-indigo-400': day.selected,
                            'font-semibold text-indigo-700 ring-1 ring-inset ring-indigo-500 dark:text-indigo-300 dark:ring-indigo-400': day.today && !day.selected,
                            'text-zinc-900 hover:bg-zinc-100 dark:text-zinc-100 dark:hover:bg-zinc-800': day.inMonth && !day.selected && !day.disabled && !day.today,
                            'text-zinc-400 hover:bg-zinc-50 dark:text-zinc-500 dark:hover:bg-zinc-800/50': !day.inMonth && !day.disabled && !day.selected,
                            'cursor-not-allowed text-zinc-300 dark:text-zinc-700': day.disabled,
                        }"
                        class="inline-flex size-9 items-center justify-center rounded-lg text-sm tabular-nums transition-colors duration-150 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                        x-text="day.day"
                    ></button>
                </template>
            </div>

            <div class="mt-4 flex items-center justify-between border-t border-zinc-200 pt-3 dark:border-zinc-700">
                <button type="button" x-on:click="clearDate()" class="inline-flex items-center gap-2 rounded-lg px-2 py-1.5 text-xs font-medium text-zinc-600 hover:bg-zinc-100 dark:text-zinc-300 dark:hover:bg-zinc-800">
                    <x-ui.icon name="xmark" />{{ __('Clear') }}
                </button>
                <button type="button" x-on:click="selectToday()" class="inline-flex items-center gap-2 rounded-lg px-2 py-1.5 text-xs font-medium text-indigo-600 hover:bg-indigo-50 dark:text-indigo-400 dark:hover:bg-indigo-950/40">
                    <x-ui.icon name="calendar-days" />{{ __('Today') }}
                </button>
            </div>
        </div>
    </div>

    @if ($name)
        @error($name)
            <p class="text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
        @enderror
    @endif
</div>
