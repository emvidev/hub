@props([
    'label' => null,
    'name' => '',
    'checked' => false,
])

<label class="inline-flex items-center gap-2 text-sm text-zinc-700 dark:text-zinc-300">
    <input type="checkbox" name="{{ $name }}" value="1" @checked($checked) {{ $attributes->except(['name', 'checked'])->class(['size-4 rounded border-zinc-300 text-indigo-600 focus:ring-indigo-500/30 dark:border-zinc-700 dark:bg-zinc-900 dark:checked:bg-indigo-500']) }}>
    <span>{{ $label ?? $slot }}</span>
</label>
