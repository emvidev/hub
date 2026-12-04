@props([
    'workspace' => null,
])
@php
    $supportEmail = config('hub.support_email');
    $workspaceName = $workspace?->name ?? config('app.name', 'Hub');
    $mailto = is_string($supportEmail) && $supportEmail !== ''
        ? 'mailto:'.$supportEmail.'?subject='.rawurlencode("Upgrade Hub — {$workspaceName}")
        : null;
@endphp
@if ($mailto)
    <a href="{{ $mailto }}" class="font-medium text-ink underline decoration-border-subtle underline-offset-4 hover:decoration-ink">
        {{ __('Need more? Contact us to upgrade.') }}
    </a>
@endif
@if ($workspace !== null && ! $workspace->isPro())
    <a href="{{ route('settings.plan') }}" wire:navigate class="ml-1 font-medium text-ink underline decoration-border-subtle underline-offset-4 hover:decoration-ink">
        {{ __('Upgrade to Pro') }}
    </a>
@endif
