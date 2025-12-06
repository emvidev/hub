<?php

namespace Tests\Feature\Livewire\Clients;

use App\Livewire\Clients\ClientDetail;
use Livewire\Livewire;
use Tests\TestCase;

class ClientDetailTest extends TestCase
{
    public function test_renders_successfully()
    {
        Livewire::test(ClientDetail::class)
            ->assertStatus(200);
    }
}
