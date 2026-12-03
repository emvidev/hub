<?php

use App\Http\Controllers\PostmarkWebhookController;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Route;

Route::get('/', function (): RedirectResponse {
    if (auth()->check()) {
        return redirect()->route('dashboard');
    }

    return redirect()->route('login');
})->name('home');

Route::middleware(['auth', 'verified'])->group(function (): void {
    Route::livewire('onboarding', 'pages::onboarding')->name('onboarding');
});

Route::middleware(['auth', 'verified', 'workspace'])->group(function (): void {
    Route::livewire('dashboard', 'pages::dashboard.index')->name('dashboard');
    Route::livewire('clients', 'pages::clients.index')->name('clients.index');
    Route::get('clients/template', function () {
        $csv = "\xEF\xBB\xBFname,company_name,email,phone,address,notes\nAvery Chen,Kestrel Coffee,avery@kestrel.test,+1 555 0100,\"123 Main St, Portland OR\",Monthly retainer client\n";

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="clients-template.csv"',
        ]);
    })->name('clients.template');
    Route::livewire('clients/{client}', 'pages::clients.show')->name('clients.show');
    Route::livewire('catalog', 'pages::catalog.index')->name('catalog.index');
    Route::livewire('catalog/{catalogItem}', 'pages::catalog.show')->name('catalog.show');
    Route::livewire('purchases', 'pages::purchases.index')->name('purchases.index');
    Route::livewire('purchases/{purchase}', 'pages::purchases.show')->name('purchases.show');
});

Route::view('terms', 'pages.legal.terms')->name('terms');
Route::view('privacy', 'pages.legal.privacy')->name('privacy');
Route::post('webhooks/postmark', PostmarkWebhookController::class)->name('webhooks.postmark');

require __DIR__.'/settings.php';
