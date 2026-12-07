<?php

use App\Support\HubVersion;

it('shows About Hub links on login, sign-up, forgot-password, and terms pages', function (): void {
    $aboutUrl = route('about');

    $this->get(route('login'))
        ->assertOk()
        ->assertSee($aboutUrl)
        ->assertSee('About Hub');

    $this->get(route('register'))
        ->assertOk()
        ->assertSee($aboutUrl)
        ->assertSee('About Hub');

    $this->get(route('password.request'))
        ->assertOk()
        ->assertSee(HubVersion::publicLabel())
        ->assertSee($aboutUrl)
        ->assertSee('About Hub')
        ->assertSee(route('terms'))
        ->assertSee(route('privacy'));

    $this->get(route('terms'))
        ->assertOk()
        ->assertSee($aboutUrl)
        ->assertSee('About Hub');
});
