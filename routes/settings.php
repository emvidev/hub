<?php

use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function (): void {
    Route::redirect('settings', 'settings/workspace');

    Route::livewire('settings/profile', 'pages::settings.profile')->middleware(['verified', 'workspace'])->name('profile.edit');
});

Route::middleware(['auth', 'verified', 'workspace'])->group(function (): void {
    Route::livewire('settings/appearance', 'pages::settings.appearance')->name('appearance.edit');
    Route::livewire('settings/workspace', 'pages::settings.workspace')->name('workspace.settings');
    Route::livewire('settings/reminders', 'pages::settings.reminders')->name('settings.reminders');

    Route::livewire('settings/security', 'pages::settings.security')
        ->middleware([
            'password.confirm',
        ])
        ->name('security.edit');
});

Route::get('.well-known/passkey-endpoints', function () {
    return response()->json([
        'enroll' => route('security.edit'),
        'manage' => route('security.edit'),
    ]);
})->name('well-known.passkeys');
