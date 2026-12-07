<?php

use App\Http\Controllers\DokuWebhookController;
use App\Http\Controllers\ResendWebhookController;
use App\Http\Controllers\SocialAuthController;
use App\Models\Feedback;
use App\Models\FeedbackAttachment;
use App\Models\Invoice;
use App\Services\CurrentWorkspace;
use App\Services\InvoicePdfRenderer;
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
    Route::livewire('admin', 'pages::admin.dashboard')->name('admin.dashboard');
    Route::livewire('admin/subscribers', 'pages::admin.subscribers')->name('admin.subscribers');
    Route::livewire('admin/users', 'pages::admin.users')->name('admin.users');
    Route::livewire('admin/payments', 'pages::admin.payments')->name('admin.payments');
    Route::livewire('admin/emails', 'pages::admin.emails')->name('admin.emails');
    Route::livewire('admin/feedback', 'pages::admin.feedback')->name('admin.feedback');
    Route::livewire('admin/log', 'pages::admin.log')->name('admin.log');
});

Route::middleware(['auth', 'verified'])->group(function (): void {
    Route::livewire('onboarding', 'pages::onboarding')->name('onboarding');
});

Route::middleware(['auth', 'verified', 'workspace'])->group(function (): void {
    Route::livewire('dashboard', 'pages::dashboard.index')->name('dashboard');
    Route::livewire('clients', 'pages::clients.index')->name('clients.index');
    Route::get('clients/template', function () {
        $csv = "\xEF\xBB\xBFname,address,contact_name,email,phone,notes\n"
            ."Kestrel Coffee,\"123 Main St, Portland OR\",Avery Chen,avery@kestrel.test,+1 555 0100,Monthly retainer client\n";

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
    Route::get('invoices/{invoice}/pdf', function (string $invoice) {
        $workspace = app(CurrentWorkspace::class)->get() ?? abort(404);
        $record = Invoice::withoutGlobalScope('workspace')
            ->where('workspace_id', $workspace->id)
            ->findOrFail($invoice);

        $pdf = app(InvoicePdfRenderer::class)->render($record);
        $safeNumber = preg_replace('/[^A-Za-z0-9\-_.]/', '-', $record->number) ?: 'invoice';

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$safeNumber.'.pdf"',
        ]);
    })->name('invoices.pdf');
    Route::livewire('feedback', 'pages::feedback.index')->name('feedback.index');
});

Route::middleware(['auth', 'verified'])->group(function (): void {
    Route::get('feedback/{feedback}/attachments/{attachment}', function (int $feedback, FeedbackAttachment $attachment) {
        $record = Feedback::withoutGlobalScopes()->findOrFail($feedback);

        abort_unless($attachment->feedback_id === $record->id, 404);

        $currentWorkspaceId = app(CurrentWorkspace::class)->id();
        $canView = ($currentWorkspaceId !== null && $record->workspace_id === $currentWorkspaceId)
            || Gate::allows('admin');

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
Route::post('webhooks/doku', DokuWebhookController::class)->name('webhooks.doku');

Route::middleware('throttle:social-auth')->group(function (): void {
    Route::get('auth/{provider}/redirect', [SocialAuthController::class, 'redirect'])->name('auth.social.redirect');
    Route::match(['get', 'post'], 'auth/{provider}/callback', [SocialAuthController::class, 'callback'])->name('auth.social.callback');
});

require __DIR__.'/settings.php';
