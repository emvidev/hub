<?php

use App\Http\Controllers\ResendWebhookController;
use App\Http\Controllers\SocialAuthController;
use App\Models\Feedback;
use App\Models\FeedbackAttachment;
use App\Services\CurrentWorkspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

Route::get('/', function (): RedirectResponse {
    if (auth()->check()) {
        return redirect()->route('dashboard');
    }

    return redirect()->route('login');
})->name('home');

Route::middleware(['auth'])->group(function (): void {
    Route::livewire('admin/feedback', 'pages::admin.feedback')->name('admin.feedback');
});

Route::middleware(['auth', 'verified'])->group(function (): void {
    Route::livewire('onboarding', 'pages::onboarding')->name('onboarding');
});

Route::middleware(['auth', 'verified', 'workspace'])->group(function (): void {
    Route::livewire('dashboard', 'pages::dashboard.index')->name('dashboard');
    Route::livewire('clients', 'pages::clients.index')->name('clients.index');
    Route::get('clients/template', function () {
        $csv = "\xEF\xBB\xBFtype,name,legal_name,tax_id,address,billing_address,contact_name,contact_role,email,phone,notes\n"
            ."business,Kestrel Coffee,PT Kestrel Coffee Roasters,01.234.567.8-901.000,\"123 Main St, Portland OR\",,Avery Chen,Finance,avery@kestrel.test,+1 555 0100,Monthly retainer client\n"
            ."individual,Maren Lind,,,\"45 Oak Ave, Seattle WA\",,,,maren@alder.test,+1 555 0199,One-off design client\n";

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
    Route::livewire('feedback', 'pages::feedback.index')->name('feedback.index');
});

Route::middleware(['auth', 'verified'])->group(function (): void {
    Route::get('feedback/{feedback}/attachments/{attachment}', function (int $feedback, FeedbackAttachment $attachment) {
        $record = Feedback::withoutGlobalScopes()->findOrFail($feedback);

        abort_unless($attachment->feedback_id === $record->id, 404);

        $currentWorkspaceId = app(CurrentWorkspace::class)->id();
        $canView = ($currentWorkspaceId !== null && $record->workspace_id === $currentWorkspaceId)
            || Gate::allows('admin-feedback');

        abort_unless($canView, 404);

        $disk = Storage::disk($attachment->disk);
        abort_unless($disk->exists($attachment->path), 404);

        return $disk->response($attachment->path, $attachment->original_name, [
            'Content-Type' => $attachment->mime_type,
        ]);
    })->name('feedback.attachments.show');
});

Route::view('about', 'pages.about')->name('about');
Route::view('terms', 'pages.legal.terms')->name('terms');
Route::view('privacy', 'pages.legal.privacy')->name('privacy');
Route::post('webhooks/resend', ResendWebhookController::class)->name('webhooks.resend');

Route::middleware('throttle:social-auth')->group(function (): void {
    Route::get('auth/{provider}/redirect', [SocialAuthController::class, 'redirect'])->name('auth.social.redirect');
    Route::match(['get', 'post'], 'auth/{provider}/callback', [SocialAuthController::class, 'callback'])->name('auth.social.callback');
});

require __DIR__.'/settings.php';
