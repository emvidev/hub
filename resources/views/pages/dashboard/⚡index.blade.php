<?php

use App\Models\Workspace;
use App\Services\CurrentWorkspace;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Dashboard')] class extends Component
{
    #[Computed]
    public function workspace(): ?Workspace
    {
        return app(CurrentWorkspace::class)->get();
    }
};
?>

<div class="mx-auto flex w-full max-w-6xl flex-col gap-8 p-6 lg:p-10">
    <header class="flex flex-col gap-1.5">
        <x-ui.heading size="xl" level="1">{{ $this->workspace?->name ?? __('Dashboard') }}</x-ui.heading>
        <x-ui.text>{{ __('Your workspace is ready. Clients, catalog, and purchases are coming in the next phases.') }}</x-ui.text>
    </header>
</div>
