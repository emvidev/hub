@props([
    'title' => null,
    'name' => null,
    'flush' => false,
])

<x-ui.bottom-sheet :title="$title" :flush="$flush" {{ $attributes }}>
    {{ $slot }}
</x-ui.bottom-sheet>
