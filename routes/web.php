<?php

use App\Models\Client;
use App\Models\Invoice;
use App\Models\Plan;
use App\Models\Service;
use App\Models\Website;
use Illuminate\Support\Facades\Route;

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
    Route::get('clients/{client}', function (Client $client) {
        return view('clients.show', ['client' => $client]);
    })->name('clients.show');
    Route::get('clients/{client}/edit', function (Client $client) {
        return view('clients.edit', ['client' => $client]);
    })->name('clients.edit');

    // Websites Routes
    Route::view('websites', 'websites.index')->name('websites.index');
    Route::view('websites/create', 'websites.create')->name('websites.create');
    Route::get('websites/{website}', function (Website $website) {
        return view('websites.show', ['website' => $website]);
    })->name('websites.show');
    Route::get('websites/{website}/edit', function (Website $website) {
        return view('websites.edit', ['website' => $website]);
    })->name('websites.edit');

    // Services Routes
    Route::view('services', 'services.index')->name('services.index');
    Route::view('services/create', 'services.create')->name('services.create');
    Route::get('services/{service}', function (Service $service) {
        return view('services.show', ['service' => $service]);
    })->name('services.show');
    Route::get('services/{service}/edit', function (Service $service) {
        return view('services.edit', ['service' => $service]);
    })->name('services.edit');

    // Plans Routes
    Route::view('plans', 'plans.index')->name('plans.index');
    Route::view('plans/create', 'plans.create')->name('plans.create');
    Route::get('plans/{plan}', function (Plan $plan) {
        return view('plans.show', ['plan' => $plan]);
    })->name('plans.show');
    Route::get('plans/{plan}/edit', function (Plan $plan) {
        return view('plans.edit', ['plan' => $plan]);
    })->name('plans.edit');

    // Invoices Routes
    Route::view('invoices', 'invoices.index')->name('invoices.index');
    Route::view('invoices/create', 'invoices.create')->name('invoices.create');
    Route::get('invoices/{invoice}', function (Invoice $invoice) {
        return view('invoices.show', ['invoice' => $invoice]);
    })->name('invoices.show');
    Route::get('invoices/{invoice}/edit', function (Invoice $invoice) {
        return view('invoices.edit', ['invoice' => $invoice]);
    })->name('invoices.edit');
});
