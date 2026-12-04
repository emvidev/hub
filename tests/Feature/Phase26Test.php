<?php

use App\Actions\IssueInvoice;
use App\Models\Charge;
use App\Models\Client;
use App\Models\Invoice;
use App\Models\InvoiceSettings;
use App\Models\Purchase;
use App\Models\User;
use App\Models\Workspace;
use App\Services\CurrentWorkspace;
use App\Services\InvoicePdfRenderer;
use App\Support\Currency;
use Livewire\Livewire;

/**
 * @param  array<string, mixed>  $workspaceOverrides
 * @return array{0: User, 1: Workspace}
 */
function createPhase26Owner(array $workspaceOverrides = []): array
{
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(array_merge([
        'currency' => 'IDR',
        'contact_email' => 'billing@studiosenja.example.test',
        'payment_instructions' => "Bank BCA\n000-123-4567",
        'payment_link' => 'https://pay.example.test/senja',
        'brand_color' => '#1e3a8a',
    ], $workspaceOverrides));
    $workspace->users()->attach($user->id, ['role' => 'owner']);

    return [$user, $workspace];
}

it('renders all three styles with required content and stays under 150 KB per sample PDF', function (): void {
    [$owner, $workspace] = createPhase26Owner(['name' => 'Studio Senja']);
    $settings = InvoiceSettings::factory()->enabled()->create([
        'workspace_id' => $workspace->id,
        'consent_accepted_by' => $owner->id,
    ]);

    $renderer = app(InvoicePdfRenderer::class);

    foreach (InvoiceSettings::TEMPLATES as $template) {
        $pdfBytes = $renderer->renderSample($workspace, $settings, $template);

        expect(strlen($pdfBytes))->toBeLessThanOrEqual(150 * 1024)
            ->and($pdfBytes)->toStartWith('%PDF');

        $html = view('invoices.pdf', [
            'template' => $template,
            'number' => 'INV-2026-0001',
            'issuedOn' => 'Dec 5, 2026',
            'dueDate' => 'Dec 12, 2026',
            'snapshot' => [
                'template' => $template,
                'business_name' => 'Studio Senja',
                'contact_email' => $workspace->contact_email,
                'brand_color' => $workspace->emailAccentColor(),
                'client_name' => 'Kopi Nusantara',
                'purchase_title' => 'Website Care',
                'line_label' => 'Full payment',
                'amount_minor' => 150000000,
                'currency' => 'IDR',
                'payment_instructions' => $workspace->payment_instructions,
                'payment_link' => $workspace->payment_link,
                'footer_note' => 'Thank you for your business.',
            ],
            'logoDataUri' => null,
            'isSample' => false,
        ])->render();

        expect($html)->toContain('data-template="'.$template.'"')
            ->toContain('INV-2026-0001')
            ->toContain(Currency::format(150000000, 'IDR'))
            ->toContain('Reference')
            ->toContain('Bank BCA')
            ->toContain('https://pay.example.test/senja')
            ->toContain('This invoice does not include VAT or other taxes and is not a tax invoice.');
    }
});

it('shows fallback payment contact details when payment instructions and link are empty', function (): void {
    [$owner, $workspace] = createPhase26Owner([
        'name' => 'Studio Senja',
        'contact_email' => 'hello@studiosenja.example.test',
        'payment_instructions' => null,
        'payment_link' => null,
    ]);

    foreach (InvoiceSettings::TEMPLATES as $template) {
        $html = view('invoices.pdf', [
            'template' => $template,
            'number' => 'INV-2026-0002',
            'issuedOn' => 'Dec 5, 2026',
            'dueDate' => 'Dec 12, 2026',
            'snapshot' => [
                'template' => $template,
                'business_name' => 'Studio Senja',
                'contact_email' => 'hello@studiosenja.example.test',
                'brand_color' => '#18181b',
                'client_name' => 'Kopi Nusantara',
                'purchase_title' => 'Website Care',
                'line_label' => 'Full payment',
                'amount_minor' => 50000000,
                'currency' => 'IDR',
                'payment_instructions' => null,
                'payment_link' => null,
                'footer_note' => null,
            ],
            'logoDataUri' => null,
            'isSample' => false,
        ])->render();

        expect($html)->toContain('Contact Studio Senja for payment details')
            ->toContain('hello@studiosenja.example.test');
    }
});

it('freezes the chosen template in the snapshot and defaults legacy snapshots to payment_first', function (): void {
    [$owner, $workspace] = createPhase26Owner();
    $workspace->forceFill(['plan' => 'pro', 'plan_expires_at' => now()->addMonth()])->save();
    $settings = InvoiceSettings::factory()->enabled()->create([
        'workspace_id' => $workspace->id,
        'template' => InvoiceSettings::TEMPLATE_CLASSIC,
        'consent_accepted_by' => $owner->id,
    ]);

    $client = Client::factory()->create(['workspace_id' => $workspace->id]);
    $purchase = Purchase::factory()->create([
        'workspace_id' => $workspace->id,
        'client_id' => $client->id,
        'created_by' => $owner->id,
    ]);
    $charge = Charge::factory()->create([
        'workspace_id' => $workspace->id,
        'purchase_id' => $purchase->id,
        'kind' => Charge::KIND_FULL,
        'due_date' => $workspace->today()->addDays(3)->toDateString(),
    ]);

    $invoice = app(IssueInvoice::class)->handle($charge, $owner, manual: true);
    expect($invoice->snapshot['template'] ?? null)->toBe(InvoiceSettings::TEMPLATE_CLASSIC);

    // Change setting to minimal after issue; issued invoice still renders as classic
    $settings->update(['template' => InvoiceSettings::TEMPLATE_MINIMAL]);
    $frozenHtml = view('invoices.pdf', [
        'template' => $invoice->snapshot['template'] ?? InvoiceSettings::TEMPLATE_PAYMENT_FIRST,
        'number' => $invoice->number,
        'issuedOn' => $invoice->issued_on->format('M j, Y'),
        'dueDate' => $invoice->due_date?->format('M j, Y'),
        'snapshot' => $invoice->snapshot,
        'logoDataUri' => null,
        'isSample' => false,
    ])->render();
    expect($frozenHtml)->toContain('data-template="classic"');

    // Legacy snapshot without template key defaults to payment_first
    $legacyInvoice = Invoice::factory()->create([
        'workspace_id' => $workspace->id,
        'charge_id' => $charge->id,
        'number' => 'INV-2026-0999',
        'snapshot' => [
            'business_name' => 'Legacy Studio',
            'client_name' => 'Legacy Client',
            'purchase_title' => 'Legacy Item',
            'line_label' => 'Full payment',
            'amount_minor' => 100000,
            'currency' => 'USD',
        ],
    ]);
    expect(app(InvoicePdfRenderer::class)->render($legacyInvoice))->toStartWith('%PDF');

    $legacyHtml = view('invoices.pdf', [
        'template' => $legacyInvoice->snapshot['template'] ?? null,
        'number' => $legacyInvoice->number,
        'issuedOn' => $legacyInvoice->issued_on->format('M j, Y'),
        'dueDate' => $legacyInvoice->due_date?->format('M j, Y'),
        'snapshot' => $legacyInvoice->snapshot,
        'logoDataUri' => null,
        'isSample' => false,
    ])->render();
    expect($legacyHtml)->toContain('data-template="payment_first"');
});

it('prevents members from changing style and previews unsaved style selections', function (): void {
    [$owner, $workspace] = createPhase26Owner();
    $workspace->forceFill(['plan' => 'pro', 'plan_expires_at' => now()->addMonth()])->save();
    InvoiceSettings::factory()->enabled()->create([
        'workspace_id' => $workspace->id,
        'template' => InvoiceSettings::TEMPLATE_CLASSIC,
        'consent_accepted_by' => $owner->id,
    ]);

    $member = User::factory()->create();
    $workspace->users()->attach($member->id, ['role' => 'member']);

    $this->actingAs($owner);
    app(CurrentWorkspace::class)->set($workspace);

    Livewire::test('pages::settings.invoices')
        ->set('template', InvoiceSettings::TEMPLATE_MINIMAL)
        ->call('saveSettings')
        ->assertHasNoErrors();

    expect(InvoiceSettings::forWorkspace($workspace)->fresh()?->template)->toBe(InvoiceSettings::TEMPLATE_MINIMAL);

    // Unsaved style preview route accepts ?template=classic even while DB has minimal
    $this->actingAs($owner)
        ->get(route('settings.invoices.sample', ['template' => InvoiceSettings::TEMPLATE_CLASSIC]))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');

    // Member cannot change style
    $this->actingAs($member);
    app(CurrentWorkspace::class)->set($workspace);

    Livewire::test('pages::settings.invoices')
        ->set('template', InvoiceSettings::TEMPLATE_PAYMENT_FIRST)
        ->call('saveSettings')
        ->assertForbidden();

    expect(InvoiceSettings::forWorkspace($workspace)->fresh()?->template)->toBe(InvoiceSettings::TEMPLATE_MINIMAL);
});
