<?php

use App\Models\Workspace;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

Route::middleware(['auth'])->group(function (): void {
    Route::redirect('settings', 'settings/workspace');

    Route::livewire('settings/profile', 'pages::settings.profile')->middleware(['verified', 'workspace'])->name('profile.edit');

    Route::get('exports/{workspace}/{file}', function (Request $request, Workspace $workspace, string $file): BinaryFileResponse {
        $user = $request->user();
        abort_if($user === null || ! $user->workspaces()->whereKey($workspace->id)->exists(), 403);

        $safeFile = basename($file);
        $path = "exports/{$workspace->id}/{$safeFile}";
        abort_unless(Storage::disk('local')->exists($path), 404);

        return response()->download(Storage::disk('local')->path($path), $safeFile);
    })->middleware('signed')->name('exports.download');
});

Route::middleware(['auth', 'verified', 'workspace'])->group(function (): void {
    Route::livewire('settings/appearance', 'pages::settings.appearance')->name('appearance.edit');
    Route::livewire('settings/workspace', 'pages::settings.workspace')->name('workspace.settings');
    Route::livewire('settings/reminders', 'pages::settings.reminders')->name('settings.reminders');
    Route::livewire('settings/data', 'pages::settings.data')->name('settings.data');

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
