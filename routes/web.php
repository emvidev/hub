<?php

use App\Models\Client;
use Illuminate\Support\Facades\Route;
use Laravel\Fortify\Features;

Route::get('/', function () {
    return view('welcome');
})->name('home');

Route::view('dashboard', 'dashboard')
    ->middleware(['auth', 'verified'])
    ->name('dashboard');

Route::middleware(['auth'])->group(function () {
    Route::view('settings', 'settings.profile')->name('settings');
    Route::redirect('settings/profile', 'settings')->name('profile.edit');

    // Clients Routes
    Route::view('clients', 'clients.index')->name('clients.index');
    Route::view('clients/create', 'clients.create')->name('clients.create');
    Route::get('clients/{client}/edit', function (Client $client) {
        return view('clients.edit', ['client' => $client]);
    })->name('clients.edit');
});
