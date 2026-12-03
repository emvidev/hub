@props(['color' => 'zinc', 'size' => 'md'])

<x-ui.status-pill :status="$color" {{ $attributes }}>{{ $slot }}</x-ui.status-pill>
