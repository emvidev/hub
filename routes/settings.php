<?php

use App\Models\InvoiceSettings;
use App\Models\Workspace;
use App\Services\CurrentWorkspace;
use App\Services\InvoicePdfRenderer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

Route::middleware(['auth'])->group(function (): void {
    Route::redirect('settings', 'settings/workspace');

    Route::livewire('settings/profile', 'pages::settings.profile')->middleware(['verified', 'workspace'])->name('profile.edit');
    Route::livewire('settings/set-password/{token}', 'pages::settings.set-password')->middleware(['verified'])->name('password.set');

    Route::get('exports/{workspace}/{file}', function (Request $request, Workspace $workspace, string $file): StreamedResponse {
        $user = $request->user();
        abort_if($user === null || ! $user->workspaces()->whereKey($workspace->id)->exists(), 403);

        $safeFile = basename($file);
        $path = "exports/{$workspace->id}/{$safeFile}";
        $disk = Storage::disk((string) config('hub.export_disk', 'local'));
        abort_unless($disk->exists($path), 404);

        return $disk->download($path, $safeFile);
    })->middleware('signed')->name('exports.download');
});

Route::middleware(['auth', 'verified', 'workspace'])->group(function (): void {
    Route::livewire('settings/appearance', 'pages::settings.appearance')->name('appearance.edit');
    Route::livewire('settings/workspace', 'pages::settings.workspace')->name('workspace.settings');
    Route::livewire('settings/reminders', 'pages::settings.reminders')->name('settings.reminders');
    Route::livewire('settings/invoices', 'pages::settings.invoices')->name('settings.invoices');
    Route::livewire('settings/plan', 'pages::settings.plan')->name('settings.plan');
    Route::get('settings/invoices/sample', function (Request $request) {
        $workspace = app(CurrentWorkspace::class)->get() ?? abort(404);
        $settings = InvoiceSettings::forWorkspace($workspace);
        $requestedTemplate = $request->query('template');
        $templateOverride = is_string($requestedTemplate) && in_array($requestedTemplate, InvoiceSettings::TEMPLATES, true)
            ? $requestedTemplate
            : null;
        $pdf = app(InvoicePdfRenderer::class)->renderSample($workspace, $settings, $templateOverride);

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="sample-invoice.pdf"',
        ]);
    })->name('settings.invoices.sample');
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
