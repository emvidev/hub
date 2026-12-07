<?php

use App\Actions\CancelPurchase;
use App\Actions\DeletePurchase;
use App\Actions\EndPurchase;
use App\Actions\IssueInvoice;
use App\Actions\MarkChargePaid;
use App\Actions\MarkChargeUnpaid;
use App\Actions\PausePurchase;
use App\Actions\ResumePurchase;
use App\Actions\SetChargeInvoiceNumber;
use App\Actions\UpdatePurchaseWorkStatus;
use App\Actions\VoidInvoice;
use App\Jobs\SendClientInvoiceJob;
use App\Jobs\SendHubInvoiceJob;
use App\Models\Activity;
use App\Models\Charge;
use App\Models\EmailLog;
use App\Models\Invoice;
use App\Models\InvoiceSettings;
use App\Models\Purchase;
use App\Models\User;
use App\Models\Workspace;
use App\Services\ActivityLogger;
use App\Services\ChargeGenerator;
use App\Services\CurrentWorkspace;
use App\Services\InvoiceNumberAllocator;
use App\Services\PlanEntitlements;
use App\Support\ActionRateLimiter;
use App\Support\Currency;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;

new #[Title('Purchase details')] class extends Component
{
    use WithFileUploads;

    public Purchase $purchase;

    public bool $showEditModal = false;

    public string $title = '';

    public string $description = '';

    public string $amount = '0.00';

    public string $frequency = 'monthly';

    public string $anchorDate = '';

    public string $endDate = '';

    public string $paymentTerms = Purchase::TERMS_FULL;

    public string $depositAmount = '';

    public string $depositDueDate = '';

    #[Url]
    public ?string $invoice = null;

    #[Url(as: 'send-invoice')]
    public ?string $sendInvoiceQuery = null;

    public bool $showSendInvoiceModal = false;

    public bool $sendInvoiceAfterDelivery = false;

    public bool $sendInvoiceLimitNotice = false;

    public ?string $sendInvoiceChargeId = null;

    public string $sendInvoiceModalTitle = '';

    public string $sendInvoiceNumber = '';

    public ?string $sendInvoiceExistingHubNumber = null;

    public mixed $invoicePdf = null;

    public bool $showCreateInvoiceModal = false;

    public bool $createInvoiceAfterDelivery = false;

    public string $createInvoiceModalTitle = '';

    public ?string $createInvoiceChargeId = null;

    public string $invoicePaymentMethod = Charge::PAYMENT_METHOD_BANK;

    public string $invoicePaymentLink = '';

    public string $createInvoicePreviewNumber = '';

    public string $createInvoiceLineLabel = '';

    public string $createInvoiceAmount = '';

    public string $createInvoiceDueDate = '';

    public ?string $initialInvoiceChargeId = null;

    public string $deadline = '';

    public string $internalNotes = '';

    public bool $clientRemindersEnabled = true;

    public bool $autoInvoice = true;

    public function mount(Purchase $purchase): void
    {
        Gate::authorize('view', $purchase);
        $this->purchase = $purchase->load(['client', 'catalogItem']);
        $this->fillFormFromPurchase();

        if ($this->invoice !== null && $this->invoice !== '') {
            $target = $this->purchase->charges()
                ->whereNull('voided_at')
                ->find($this->invoice);
            if ($target !== null) {
                $this->initialInvoiceChargeId = $target->id;
            }
        }

        if ($this->sendInvoiceQuery !== null && $this->sendInvoiceQuery !== '') {
            $target = $this->purchase->charges()
                ->whereNull('paid_at')
                ->whereNull('voided_at')
                ->find($this->sendInvoiceQuery);
            if ($target !== null) {
                $this->openSendInvoice($target->id);
            }
        }
    }

    /**
     * @return Collection<int, Charge>
     */
    #[Computed]
    public function charges(): Collection
    {
        return $this->purchase->charges()
            ->with(['paidBy', 'issuedInvoice'])
            ->orderByDesc('due_date')
            ->orderByDesc('id')
            ->get();
    }

    #[Computed]
    public function invoiceSettings(): InvoiceSettings
    {
        return InvoiceSettings::forWorkspace($this->workspace());
    }

    /**
     * @return Collection<int, Activity>
     */
    #[Computed]
    public function activities(): Collection
    {
        return $this->purchase->activities()
            ->with('actor')
            ->latest('created_at')
            ->limit(50)
            ->get();
    }

    /**
     * @return Collection<int, EmailLog>
     */
    #[Computed]
    public function emailLogs(): Collection
    {
        return $this->purchase->emailLogs()
            ->latest('email_logs.created_at')
            ->limit(50)
            ->get();
    }

    #[Computed]
    public function hasCharges(): bool
    {
        return $this->purchase->charges()->exists();
    }

    #[Computed]
    public function hasPaidCharges(): bool
    {
        return $this->purchase->charges()->whereNotNull('paid_at')->exists();
    }

    /**
     * @return array{label: string, color: string}
     */
    #[Computed]
    public function paymentState(): array
    {
        $today = $this->workspace()->today()->toDateString();
        $charges = $this->charges;

        if ($charges->isEmpty()) {
            return ['label' => __('No payments yet'), 'color' => 'zinc'];
        }

        $unpaid = $charges->filter(fn (Charge $charge): bool => $charge->paid_at === null && $charge->voided_at === null);

        if ($unpaid->isNotEmpty()) {
            $datedUnpaid = $unpaid->filter(fn (Charge $charge): bool => $charge->due_date !== null);
            if ($datedUnpaid->isEmpty()) {
                return ['label' => __('Due on delivery'), 'color' => 'zinc'];
            }

            $oldestUnpaid = $datedUnpaid->sortBy('due_date')->first();
            $dueString = $oldestUnpaid?->due_date?->toDateString();

            if ($dueString !== null && $dueString < $today) {
                return ['label' => __('Overdue'), 'color' => 'red'];
            }

            if ($dueString === $today) {
                return ['label' => __('Due today'), 'color' => 'amber'];
            }

            return ['label' => __('Upcoming'), 'color' => 'blue'];
        }

        if ($charges->contains(fn (Charge $charge): bool => $charge->paid_at !== null)) {
            return ['label' => __('Received'), 'color' => 'green'];
        }

        return ['label' => __('Voided'), 'color' => 'zinc'];
    }

    public function markPaid(string $chargeId, MarkChargePaid $action): void
    {
        Gate::authorize('update', $this->purchase);

        $charge = $this->purchase->charges()->findOrFail($chargeId);
        $actor = Auth::user();
        if (! $actor instanceof User) {
            abort(403);
        }

        $action->handle($charge, $actor);
        $this->refreshPurchase();

        $this->dispatch('notify', message: __('Payment marked as received.'));
    }

    public function markUnpaid(string $chargeId, MarkChargeUnpaid $action): void
    {
        Gate::authorize('update', $this->purchase);

        $charge = $this->purchase->charges()->findOrFail($chargeId);
        $actor = Auth::user();
        if (! $actor instanceof User) {
            abort(403);
        }

        $action->handle($charge, $actor);
        $this->refreshPurchase();

        $this->dispatch('notify', message: __('Payment undone.'));
    }

    #[On('invoice-number-updated')]
    public function refreshFromInvoiceEditor(): void
    {
        $this->refreshPurchase();
    }

    public function updateWorkStatus(string $status, UpdatePurchaseWorkStatus $action, IssueInvoice $issueInvoice, InvoiceNumberAllocator $allocator): void
    {
        Gate::authorize('update', $this->purchase);

        if ($this->purchase->type !== 'one_time') {
            throw ValidationException::withMessages([
                'workStatus' => __('Recurring purchases do not have a work status.'),
            ]);
        }

        if (! in_array($status, [Purchase::WORK_NOT_STARTED, Purchase::WORK_IN_PROGRESS, Purchase::WORK_DELIVERED], true)) {
            return;
        }

        $actor = Auth::user();
        $action->handle($this->purchase, $status, $actor instanceof User ? $actor : null);

        $this->refreshPurchase();
        $this->dispatch('notify', message: __('Work status updated.'));

        if ($status === Purchase::WORK_DELIVERED) {
            $deliveryCharge = $this->purchase->charges()
                ->with('issuedInvoice')
                ->whereIn('kind', [Charge::KIND_FULL, Charge::KIND_BALANCE])
                ->whereNull('paid_at')
                ->whereNull('voided_at')
                ->whereNull('invoice_sent_at')
                ->first();

            if ($deliveryCharge !== null) {
                $workspace = $this->workspace();
                $settings = InvoiceSettings::forWorkspace($workspace);

                if ($settings->enabled) {
                    if ($deliveryCharge->issuedInvoice !== null) {
                        return;
                    }

                    if (! app(PlanEntitlements::class)->canIssueHubInvoice($workspace)) {
                        $this->openSendInvoice($deliveryCharge->id, afterDelivery: true, showLimitNotice: true);

                        return;
                    }

                    if ($issueInvoice->canIssue($deliveryCharge, $settings, manual: true)) {
                        $this->openCreateInvoicePreview($deliveryCharge->id, $issueInvoice, $allocator, afterDelivery: true);

                        return;
                    }
                }

                $this->openSendInvoice($deliveryCharge->id, afterDelivery: true);
            }
        }
    }

    public function openSendInvoice(string $chargeId, bool $afterDelivery = false, bool $showLimitNotice = false): void
    {
        Gate::authorize('update', $this->purchase);

        $charge = $this->purchase->charges()
            ->whereNull('paid_at')
            ->whereNull('voided_at')
            ->findOrFail($chargeId);

        $this->resetValidation();
        $this->sendInvoiceChargeId = $charge->id;
        $this->sendInvoiceAfterDelivery = $afterDelivery;
        $this->sendInvoiceLimitNotice = $showLimitNotice;
        $this->sendInvoiceNumber = $charge->invoice_number ?? '';
        $this->sendInvoiceExistingHubNumber = $charge->issuedInvoice?->number;
        $this->invoicePdf = null;
        $this->sendInvoiceModalTitle = $afterDelivery
            ? ($charge->kind === Charge::KIND_FULL
                ? __('Send the invoice for the payment?')
                : __('Send the invoice for the balance?'))
            : __('Send invoice');
        $choice = $this->resolveInitialPaymentChoice($charge, $this->workspace());
        $this->invoicePaymentMethod = $choice['method'];
        $this->invoicePaymentLink = $choice['link'];
        $this->showSendInvoiceModal = true;
    }

    public function sendInvoice(SetChargeInvoiceNumber $setInvoiceNumber): void
    {
        Gate::authorize('update', $this->purchase);
        $workspace = $this->workspace();
        $client = $this->purchase->client;

        if (! is_string($client->email) || $client->email === '' || $client->email_bounced_at !== null) {
            $this->addError('invoicePdf', __('Update the email first.'));

            return;
        }

        $retryAfter = ActionRateLimiter::hitOrFail('send-invoice', $workspace->id, 30);
        if ($retryAfter !== null) {
            $minutes = ActionRateLimiter::minutesRemaining($retryAfter);
            $this->addError('invoicePdf', trans_choice('Too many invoice sends. Please try again in :count minute.|Too many invoice sends. Please try again in :count minutes.', $minutes, ['count' => $minutes]));

            return;
        }

        $validated = $this->validate([
            'invoicePdf' => ['required', 'file', 'mimes:pdf', 'max:5120'],
            'sendInvoiceNumber' => ['nullable', 'string', 'max:50'],
            'invoicePaymentMethod' => $workspace->accepts_payment_links
                ? ['required', 'string', 'in:bank,link']
                : ['nullable', 'string'],
            'invoicePaymentLink' => $workspace->accepts_payment_links && $this->invoicePaymentMethod === Charge::PAYMENT_METHOD_LINK
                ? ['required', 'url:https', 'max:500']
                : ['nullable', 'string', 'max:500'],
        ]);

        $charge = $this->purchase->charges()
            ->with('issuedInvoice')
            ->whereNull('paid_at')
            ->whereNull('voided_at')
            ->findOrFail((string) $this->sendInvoiceChargeId);

        $chosenMethod = $workspace->accepts_payment_links
            ? (string) ($validated['invoicePaymentMethod'] ?? Charge::PAYMENT_METHOD_BANK)
            : Charge::PAYMENT_METHOD_BANK;
        $chosenLink = $chosenMethod === Charge::PAYMENT_METHOD_LINK
            ? ($validated['invoicePaymentLink'] ?? null)
            : null;

        $this->saveChargePaymentChoice($charge, $chosenMethod, $chosenLink);

        $actor = Auth::user();
        $actorUser = $actor instanceof User ? $actor : null;

        if ($charge->issuedInvoice !== null) {
            app(VoidInvoice::class)->handle($charge->issuedInvoice, $actorUser);
            $charge->refresh();
        }

        $trimmedNumber = trim((string) ($validated['sendInvoiceNumber'] ?? ''));
        if ($trimmedNumber !== ($charge->invoice_number ?? '')) {
            $setInvoiceNumber->handle($charge, $trimmedNumber !== '' ? $trimmedNumber : null, $actorUser);
        }

        $originalName = $this->invoicePdf->getClientOriginalName();
        $storedPath = Storage::disk('local')->putFileAs('outgoing-invoices', $this->invoicePdf, (string) Str::ulid().'.pdf');

        $log = EmailLog::withoutGlobalScope('workspace')->create([
            'workspace_id' => $workspace->id,
            'type' => EmailLog::TYPE_CLIENT_INVOICE,
            'charge_id' => $charge->id,
            'client_id' => $client->id,
            'user_id' => $actorUser?->id,
            'recipient_email' => (string) $client->email,
            'attachment_name' => Str::limit($originalName, 255, ''),
            'dedupe_key' => EmailLog::TYPE_CLIENT_INVOICE.':'.$charge->id.':'.Str::ulid(),
            'status' => 'queued',
        ]);

        SendClientInvoiceJob::dispatch($log->id, (string) $storedPath);

        $this->reset(['showSendInvoiceModal', 'sendInvoiceAfterDelivery', 'sendInvoiceLimitNotice', 'sendInvoiceChargeId', 'sendInvoiceNumber', 'sendInvoiceExistingHubNumber', 'invoicePdf']);
        $this->refreshPurchase();
        $this->dispatch('notify', message: __('Invoice sent to :name', ['name' => $client->greetingName()]));
    }

    public function openCreateInvoicePreview(string $chargeId, IssueInvoice $issueInvoice, InvoiceNumberAllocator $allocator, bool $afterDelivery = false): void
    {
        Gate::authorize('update', $this->purchase);

        $charge = $this->purchase->charges()
            ->whereNull('paid_at')
            ->whereNull('voided_at')
            ->findOrFail($chargeId);

        $workspace = $this->workspace();
        $settings = InvoiceSettings::forWorkspace($workspace);

        if (! app(PlanEntitlements::class)->canIssueHubInvoice($workspace)) {
            $this->resetValidation();
            $this->addError('hubInvoiceLimit', __("You've used your 10 Hub invoices this month. Upgrade to Pro for unlimited invoices."));

            return;
        }

        if (! $issueInvoice->canIssue($charge, $settings, manual: true)) {
            $this->dispatch('notify', message: __('This payment is not eligible for a Hub invoice.'));

            return;
        }

        $this->resetValidation();
        $this->createInvoiceChargeId = $charge->id;
        $this->createInvoiceAfterDelivery = $afterDelivery;
        $this->createInvoiceModalTitle = $afterDelivery
            ? ($charge->kind === Charge::KIND_FULL
                ? __('Send the invoice for the payment?')
                : __('Send the invoice for the balance?'))
            : __('Create invoice');
        $this->createInvoicePreviewNumber = $allocator->previewNext($settings, $workspace);
        $this->createInvoiceLineLabel = $this->purchase->type === 'recurring' && $charge->period_start !== null && $charge->period_end !== null
            ? $charge->period_start->format('M j').' – '.$charge->period_end->format('M j, Y')
            : ($charge->kindLabel() ?? __('Full payment'));
        $this->createInvoiceAmount = Currency::format($charge->amount_minor, $charge->currency);
        $this->createInvoiceDueDate = $charge->due_date?->format('M j, Y') ?? __('Due on delivery');
        $choice = $this->resolveInitialPaymentChoice($charge, $workspace);
        $this->invoicePaymentMethod = $choice['method'];
        $this->invoicePaymentLink = $choice['link'];
        $this->showCreateInvoiceModal = true;
    }

    public function switchToUploadInvoice(): void
    {
        $chargeId = $this->createInvoiceChargeId;
        $afterDelivery = $this->createInvoiceAfterDelivery;
        $this->reset(['showCreateInvoiceModal', 'createInvoiceAfterDelivery', 'createInvoiceModalTitle', 'createInvoiceChargeId']);

        if (is_string($chargeId) && $chargeId !== '') {
            $this->openSendInvoice($chargeId, afterDelivery: $afterDelivery);
        }
    }

    public function switchToCreateInvoice(IssueInvoice $issueInvoice, InvoiceNumberAllocator $allocator): void
    {
        $chargeId = $this->sendInvoiceChargeId;
        $afterDelivery = $this->sendInvoiceAfterDelivery;
        $this->reset(['showSendInvoiceModal', 'sendInvoiceAfterDelivery', 'sendInvoiceLimitNotice', 'sendInvoiceChargeId', 'sendInvoiceNumber', 'sendInvoiceExistingHubNumber', 'invoicePdf']);

        if (is_string($chargeId) && $chargeId !== '') {
            $this->openCreateInvoicePreview($chargeId, $issueInvoice, $allocator, afterDelivery: $afterDelivery);
        }
    }

    public function issueAndSendInvoice(IssueInvoice $issueInvoice): void
    {
        Gate::authorize('update', $this->purchase);
        $workspace = $this->workspace();
        $client = $this->purchase->client;

        if (! is_string($client->email) || $client->email === '' || $client->email_bounced_at !== null) {
            $this->addError('createInvoice', __('Update the email first.'));

            return;
        }

        if (! app(PlanEntitlements::class)->canIssueHubInvoice($workspace)) {
            $this->addError('createInvoice', __("You've used your 10 Hub invoices this month. Upgrade to Pro for unlimited invoices."));

            return;
        }

        $retryAfter = ActionRateLimiter::hitOrFail('send-invoice', $workspace->id, 30);
        if ($retryAfter !== null) {
            $minutes = ActionRateLimiter::minutesRemaining($retryAfter);
            $this->addError('createInvoice', trans_choice('Too many invoice sends. Please try again in :count minute.|Too many invoice sends. Please try again in :count minutes.', $minutes, ['count' => $minutes]));

            return;
        }

        $validated = $this->validate([
            'invoicePaymentMethod' => $workspace->accepts_payment_links
                ? ['required', 'string', 'in:bank,link']
                : ['nullable', 'string'],
            'invoicePaymentLink' => $workspace->accepts_payment_links && $this->invoicePaymentMethod === Charge::PAYMENT_METHOD_LINK
                ? ['required', 'url:https', 'max:500']
                : ['nullable', 'string', 'max:500'],
        ]);

        $charge = $this->purchase->charges()
            ->whereNull('paid_at')
            ->whereNull('voided_at')
            ->findOrFail((string) $this->createInvoiceChargeId);

        $chosenMethod = $workspace->accepts_payment_links
            ? (string) ($validated['invoicePaymentMethod'] ?? Charge::PAYMENT_METHOD_BANK)
            : Charge::PAYMENT_METHOD_BANK;
        $chosenLink = $chosenMethod === Charge::PAYMENT_METHOD_LINK
            ? ($validated['invoicePaymentLink'] ?? null)
            : null;

        $this->saveChargePaymentChoice($charge, $chosenMethod, $chosenLink);

        $actor = Auth::user();
        $actorUser = $actor instanceof User ? $actor : null;

        $invoice = $issueInvoice->handle($charge, $actorUser, manual: true);
        $this->queueHubInvoiceEmail($workspace, $client, $charge, $invoice, $actorUser);

        $this->reset(['showCreateInvoiceModal', 'createInvoiceChargeId']);
        $this->refreshPurchase();
        $this->dispatch('notify', message: __('Invoice :number sent to :name', ['number' => $invoice->number, 'name' => $client->greetingName()]));
    }

    /**
     * @return array{method: string, link: string}
     */
    private function resolveInitialPaymentChoice(Charge $charge, Workspace $workspace): array
    {
        if (! $workspace->accepts_payment_links) {
            return [
                'method' => Charge::PAYMENT_METHOD_BANK,
                'link' => '',
            ];
        }

        if (in_array($charge->payment_method, [Charge::PAYMENT_METHOD_BANK, Charge::PAYMENT_METHOD_LINK], true)) {
            return [
                'method' => $charge->payment_method,
                'link' => $charge->payment_method === Charge::PAYMENT_METHOD_LINK
                    ? ($charge->payment_link ?? '')
                    : '',
            ];
        }

        $hasBank = is_string($workspace->payment_instructions) && trim($workspace->payment_instructions) !== '';

        return [
            'method' => $hasBank ? Charge::PAYMENT_METHOD_BANK : Charge::PAYMENT_METHOD_LINK,
            'link' => '',
        ];
    }

    private function saveChargePaymentChoice(Charge $charge, string $method, ?string $link): void
    {
        $trimmedLink = is_string($link) ? trim($link) : '';

        $charge->forceFill([
            'payment_method' => $method,
            'payment_link' => $method === Charge::PAYMENT_METHOD_LINK && $trimmedLink !== '' ? $trimmedLink : null,
        ])->save();
    }

    public function resendHubInvoice(string $invoiceId): void
    {
        Gate::authorize('update', $this->purchase);
        $workspace = $this->workspace();
        $client = $this->purchase->client;

        if (! is_string($client->email) || $client->email === '' || $client->email_bounced_at !== null) {
            $this->dispatch('notify', message: __('Update the email first.'));

            return;
        }

        $retryAfter = ActionRateLimiter::hitOrFail('send-invoice', $workspace->id, 30);
        if ($retryAfter !== null) {
            $minutes = ActionRateLimiter::minutesRemaining($retryAfter);
            $this->dispatch('notify', message: trans_choice('Too many invoice sends. Please try again in :count minute.|Too many invoice sends. Please try again in :count minutes.', $minutes, ['count' => $minutes]));

            return;
        }

        $invoice = Invoice::withoutGlobalScope('workspace')
            ->where('workspace_id', $workspace->id)
            ->where('status', Invoice::STATUS_ISSUED)
            ->findOrFail($invoiceId);

        $charge = $this->purchase->charges()->findOrFail($invoice->charge_id);
        $actor = Auth::user();
        $actorUser = $actor instanceof User ? $actor : null;

        $this->queueHubInvoiceEmail($workspace, $client, $charge, $invoice, $actorUser);

        $this->refreshPurchase();
        $this->dispatch('notify', message: __('Invoice :number resent to :name', ['number' => $invoice->number, 'name' => $client->greetingName()]));
    }

    public function voidHubInvoice(string $invoiceId, VoidInvoice $voidInvoice): void
    {
        Gate::authorize('update', $this->purchase);
        $workspace = $this->workspace();

        $invoice = Invoice::withoutGlobalScope('workspace')
            ->where('workspace_id', $workspace->id)
            ->findOrFail($invoiceId);

        $actor = Auth::user();
        $voidInvoice->handle($invoice, $actor instanceof User ? $actor : null);

        $this->refreshPurchase();
        $this->dispatch('notify', message: __('Invoice :number voided.', ['number' => $invoice->number]));
    }

    private function queueHubInvoiceEmail(
        Workspace $workspace,
        \App\Models\Client $client,
        Charge $charge,
        Invoice $invoice,
        ?User $actorUser,
    ): void {
        $safeNumber = preg_replace('/[^A-Za-z0-9\-_.]/', '-', $invoice->number) ?: 'invoice';
        $attachmentName = $safeNumber.'.pdf';

        $log = EmailLog::withoutGlobalScope('workspace')->create([
            'workspace_id' => $workspace->id,
            'type' => EmailLog::TYPE_CLIENT_INVOICE,
            'charge_id' => $charge->id,
            'client_id' => $client->id,
            'user_id' => $actorUser?->id,
            'recipient_email' => (string) $client->email,
            'attachment_name' => $attachmentName,
            'dedupe_key' => EmailLog::TYPE_CLIENT_INVOICE.':'.$charge->id.':'.Str::ulid(),
            'status' => 'queued',
        ]);

        SendHubInvoiceJob::dispatch($log->id, $invoice->id);
    }

    public function toggleReminders(ActivityLogger $activityLogger): void
    {
        Gate::authorize('update', $this->purchase);

        $next = ! $this->purchase->client_reminders_enabled;
        $this->purchase->forceFill(['client_reminders_enabled' => $next])->save();

        $actor = Auth::user();
        $activityLogger->log(
            workspace: $this->workspace(),
            subject: $this->purchase,
            event: 'purchase.reminders_toggled',
            actor: $actor instanceof User ? $actor : null,
            properties: ['enabled' => $next],
        );

        $this->refreshPurchase();
        $this->dispatch('notify', message: $next ? __('Client reminders enabled.') : __('Client reminders muted for this purchase.'));
    }

    public function openEditModal(): void
    {
        Gate::authorize('update', $this->purchase);
        $this->resetValidation();
        $this->fillFormFromPurchase();
        $this->showEditModal = true;
    }

    public function saveEdit(ActivityLogger $activityLogger, ChargeGenerator $generator): void
    {
        Gate::authorize('update', $this->purchase);
        $workspace = $this->workspace();
        $oneTimeLocked = $this->purchase->type === 'one_time' && $this->hasPaidCharges;

        $rules = [
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'deadline' => ['nullable', 'date'],
            'endDate' => ['nullable', 'date'],
            'internalNotes' => ['nullable', 'string', 'max:5000'],
            'clientRemindersEnabled' => ['boolean'],
            'autoInvoice' => ['boolean'],
        ];

        if (! $oneTimeLocked) {
            $rules['amount'] = ['required', 'numeric', 'min:0'];
        }

        if ($this->purchase->type === 'one_time' && ! $oneTimeLocked) {
            $rules['paymentTerms'] = ['required', Rule::in([Purchase::TERMS_FULL, Purchase::TERMS_DEPOSIT])];
            if ($this->paymentTerms === Purchase::TERMS_DEPOSIT) {
                $rules['depositAmount'] = ['required', 'numeric', 'gt:0', 'decimal:0,'.Currency::fractionDigits($this->purchase->currency)];
                $rules['depositDueDate'] = ['required', 'date'];
            }
        }

        if ($this->purchase->type === 'recurring' && ! $this->hasCharges) {
            $rules['frequency'] = ['required', Rule::in(['monthly', 'yearly'])];
            $rules['anchorDate'] = ['required', 'date'];
        }

        $validated = $this->validate($rules);

        $actor = Auth::user();
        $actorUser = $actor instanceof User ? $actor : null;

        $depositMinor = null;
        if ($this->purchase->type === 'one_time' && ! $oneTimeLocked && ($validated['paymentTerms'] ?? Purchase::TERMS_FULL) === Purchase::TERMS_DEPOSIT) {
            $totalMinor = Currency::toMinor((string) $validated['amount'], $this->purchase->currency);
            $depositMinor = Currency::toMinor((string) $validated['depositAmount'], $this->purchase->currency);
            if ($depositMinor <= 0 || $depositMinor >= $totalMinor) {
                $this->addError('depositAmount', __('Deposit must be greater than 0 and less than the total amount.'));

                return;
            }
        }

        DB::transaction(function () use ($validated, $workspace, $oneTimeLocked, $depositMinor, $activityLogger, $generator, $actorUser): void {
            $oldAmountMinor = $this->purchase->amount_minor;
            $newAmountMinor = $oneTimeLocked
                ? $oldAmountMinor
                : Currency::toMinor((string) $validated['amount'], $this->purchase->currency);

            $updates = [
                'title' => trim($validated['title']),
                'description' => $validated['description'] !== '' ? trim((string) $validated['description']) : null,
                'amount_minor' => $newAmountMinor,
                'deadline' => $validated['deadline'] !== '' ? $validated['deadline'] : null,
                'end_date' => $this->purchase->type === 'recurring' && $validated['endDate'] !== '' ? $validated['endDate'] : null,
                'internal_notes' => $validated['internalNotes'] !== '' ? trim((string) $validated['internalNotes']) : null,
                'client_reminders_enabled' => (bool) $validated['clientRemindersEnabled'],
                'auto_invoice' => (bool) ($validated['autoInvoice'] ?? true),
            ];

            if ($this->purchase->type === 'recurring' && ! $this->hasCharges) {
                $updates['frequency'] = $validated['frequency'];
                $updates['anchor_date'] = $validated['anchorDate'];
            }

            if ($this->purchase->type === 'one_time' && ! $oneTimeLocked) {
                $newTerms = (string) ($validated['paymentTerms'] ?? Purchase::TERMS_FULL);
                $updates['payment_terms'] = $newTerms;
            }

            $this->purchase->forceFill($updates)->save();

            if ($this->purchase->type === 'one_time' && ! $oneTimeLocked) {
                $newTerms = (string) ($validated['paymentTerms'] ?? Purchase::TERMS_FULL);
                $deliveryDueDate = $this->purchase->work_status === Purchase::WORK_DELIVERED
                    ? $workspace->today()->toDateString()
                    : null;

                $this->purchase->charges()
                    ->whereNull('paid_at')
                    ->whereNull('voided_at')
                    ->delete();

                if ($newTerms === Purchase::TERMS_DEPOSIT && $depositMinor !== null) {
                    Charge::withoutGlobalScope('workspace')->create([
                        'workspace_id' => $workspace->id,
                        'purchase_id' => $this->purchase->id,
                        'sequence' => 0,
                        'kind' => Charge::KIND_DEPOSIT,
                        'amount_minor' => $depositMinor,
                        'currency' => $this->purchase->currency,
                        'due_date' => $validated['depositDueDate'],
                    ]);
                    Charge::withoutGlobalScope('workspace')->create([
                        'workspace_id' => $workspace->id,
                        'purchase_id' => $this->purchase->id,
                        'sequence' => 1,
                        'kind' => Charge::KIND_BALANCE,
                        'amount_minor' => $newAmountMinor - $depositMinor,
                        'currency' => $this->purchase->currency,
                        'due_date' => $deliveryDueDate,
                    ]);
                } else {
                    Charge::withoutGlobalScope('workspace')->create([
                        'workspace_id' => $workspace->id,
                        'purchase_id' => $this->purchase->id,
                        'sequence' => 0,
                        'kind' => Charge::KIND_FULL,
                        'amount_minor' => $newAmountMinor,
                        'currency' => $this->purchase->currency,
                        'due_date' => $deliveryDueDate,
                    ]);
                }
            }

            if ($this->purchase->type === 'recurring') {
                if ($newAmountMinor !== $oldAmountMinor) {
                    $this->purchase->charges()
                        ->whereNull('paid_at')
                        ->whereNull('voided_at')
                        ->whereDate('due_date', '>=', $workspace->today()->toDateString())
                        ->update(['amount_minor' => $newAmountMinor]);
                }

                if ($updates['end_date'] !== null) {
                    $afterEndDate = CarbonImmutable::parse($updates['end_date'], $workspace->timezone)
                        ->addDay()
                        ->max($workspace->today());
                    $generator->voidForecasts($this->purchase, $afterEndDate, $actorUser);
                }

                if ($this->purchase->status === 'active') {
                    $generator->generateForPurchase($this->purchase, actor: $actorUser);
                }
            }

            $activityLogger->log(
                workspace: $workspace,
                subject: $this->purchase,
                event: 'purchase.updated',
                actor: $actorUser,
                properties: [
                    'title' => $this->purchase->title,
                    'old_amount_minor' => $oldAmountMinor,
                    'new_amount_minor' => $newAmountMinor,
                ],
            );
        });

        $this->showEditModal = false;
        $this->refreshPurchase();
        $this->dispatch('notify', message: __('Purchase updated.'));
    }

    public function pause(PausePurchase $action): void
    {
        Gate::authorize('update', $this->purchase);

        $actor = Auth::user();
        $action->handle($this->purchase, $actor instanceof User ? $actor : null);
        $this->refreshPurchase();

        $this->dispatch('notify', message: __('Purchase paused.'));
    }

    public function resume(ResumePurchase $action): void
    {
        Gate::authorize('update', $this->purchase);

        $actor = Auth::user();
        $action->handle($this->purchase, $actor instanceof User ? $actor : null);
        $this->refreshPurchase();

        $this->dispatch('notify', message: __('Purchase resumed.'));
    }

    public function cancel(CancelPurchase $action): void
    {
        Gate::authorize('update', $this->purchase);

        $actor = Auth::user();
        $action->handle($this->purchase, $actor instanceof User ? $actor : null);
        $this->refreshPurchase();

        $this->dispatch('notify', message: __('Purchase cancelled.'));
    }

    public function end(EndPurchase $action): void
    {
        Gate::authorize('update', $this->purchase);

        $actor = Auth::user();
        $action->handle($this->purchase, $actor instanceof User ? $actor : null);
        $this->refreshPurchase();

        $this->dispatch('notify', message: __('Purchase ended.'));
    }

    public function deletePurchase(DeletePurchase $action): void
    {
        Gate::authorize('delete', $this->purchase);

        try {
            $action->handle($this->purchase);
        } catch (ValidationException $exception) {
            $message = $exception->validator->errors()->first('delete') ?: __('Unable to delete purchase.');
            $this->addError('delete', $message);

            return;
        }

        session()->flash('notify', __('Purchase deleted.'));
        $this->redirectRoute('purchases.index', navigate: true);
    }

    private function fillFormFromPurchase(): void
    {
        $this->title = $this->purchase->title;
        $this->description = $this->purchase->description ?? '';
        $this->amount = Currency::fromMinor($this->purchase->amount_minor, $this->purchase->currency);
        $this->paymentTerms = $this->purchase->payment_terms ?? Purchase::TERMS_FULL;
        $depositCharge = $this->purchase->charges()->where('kind', Charge::KIND_DEPOSIT)->first();
        $this->depositAmount = $depositCharge !== null
            ? Currency::fromMinor($depositCharge->amount_minor, $this->purchase->currency)
            : '';
        $this->depositDueDate = $depositCharge?->due_date?->toDateString() ?? $this->workspace()->today()->toDateString();
        $this->frequency = $this->purchase->frequency ?? 'monthly';
        $this->anchorDate = $this->purchase->anchor_date?->toDateString() ?? $this->workspace()->today()->toDateString();
        $this->endDate = $this->purchase->end_date?->toDateString() ?? '';
        $this->deadline = $this->purchase->deadline?->toDateString() ?? '';
        $this->internalNotes = $this->purchase->internal_notes ?? '';
        $this->clientRemindersEnabled = $this->purchase->client_reminders_enabled;
        $this->autoInvoice = $this->purchase->auto_invoice;
    }

    private function refreshPurchase(): void
    {
        $this->purchase->refresh()->load(['client', 'catalogItem']);
        unset($this->charges, $this->activities, $this->emailLogs, $this->hasCharges, $this->hasPaidCharges, $this->paymentState, $this->invoiceSettings);
    }

    private function workspace(): Workspace
    {
        return app(CurrentWorkspace::class)->get() ?? abort(404);
    }
};
?>

<div class="mx-auto flex w-full max-w-6xl flex-col gap-6 p-4 sm:p-6 lg:p-8" x-data="{ actionsOpen: false }">
    {{-- Summary header card --}}
    @php
        $today = $this->workspace()->today()->toDateString();
        $nextUnpaidCharge = $this->charges->first(fn ($c) => $c->paid_at === null && $c->voided_at === null);
        $lifecycleStatus = match ($purchase->status) {
            'active' => 'received',
            'paused' => 'due_today',
            'cancelled' => 'overdue',
            default => 'neutral',
        };
        $workStatusKey = match ($purchase->work_status) {
            \App\Models\Purchase::WORK_DELIVERED => 'received',
            \App\Models\Purchase::WORK_IN_PROGRESS => 'upcoming',
            default => 'neutral',
        };
        $workLabel = match ($purchase->work_status) {
            \App\Models\Purchase::WORK_DELIVERED => __('Delivered'),
            \App\Models\Purchase::WORK_IN_PROGRESS => __('In progress'),
            default => __('Not started'),
        };
        $paymentPillStatus = match ($this->paymentState['color'] ?? 'zinc') {
            'green' => 'received',
            'red' => 'overdue',
            'amber' => 'due_today',
            'blue' => 'upcoming',
            default => 'neutral',
        };
    @endphp

    <div class="flex items-center justify-between">
        <a href="{{ route('purchases.index') }}" wire:navigate class="inline-flex w-fit items-center gap-2 text-sm font-medium text-ink-muted transition-colors duration-150 hover:text-ink">
            <x-ui.icon name="arrow-left" />
            <span>{{ __('Back to purchases') }}</span>
        </a>
    </div>

    <x-ui.card>
        <div class="flex flex-col gap-5 lg:flex-row lg:items-start lg:justify-between">
            <div class="min-w-0 space-y-3">
                <div class="flex flex-wrap items-center gap-2">
                    <x-ui.heading size="xl" level="1">{{ $purchase->title }}</x-ui.heading>
                    <x-ui.status-pill status="neutral" :label="$purchase->type === 'recurring' ? ucfirst($purchase->frequency ?? 'recurring') : __('One-time')" />
                    <x-ui.status-pill :status="$lifecycleStatus" :label="ucfirst($purchase->status)" />
                    @if ($purchase->type === 'one_time' && $purchase->work_status)
                        <x-ui.status-pill :status="$workStatusKey" :label="$workLabel" />
                    @endif
                    <x-ui.status-pill :status="$paymentPillStatus" :label="$this->paymentState['label']" />
                </div>

                @php
                    $paidMinor = (int) $this->charges->whereNotNull('paid_at')->sum('amount_minor');
                    $paidCount = $this->charges->whereNotNull('paid_at')->count();
                    $activeChargesCount = $this->charges->whereNull('voided_at')->count();
                @endphp

                <div class="flex flex-wrap items-baseline gap-x-5 gap-y-2">
                    <span class="text-2xl font-semibold tracking-tight tabular-nums text-ink">
                        <x-ui.money :amount-minor="$purchase->amount_minor" :currency="$purchase->currency" />
                    </span>
                    @if ($purchase->type === 'one_time' && $activeChargesCount > 1)
                        <span class="text-xs font-medium tabular-nums text-ink-muted">
                            {{ __(':paid of :total payments received', ['paid' => $paidCount, 'total' => $activeChargesCount]) }}
                            (<x-ui.money :amount-minor="$paidMinor" :currency="$purchase->currency" />)
                        </span>
                    @endif
                    <span class="text-sm text-ink-muted">
                        {{ __('Client:') }}
                        <a href="{{ route('clients.show', $purchase->client) }}" wire:navigate class="font-medium text-ink underline decoration-border-subtle underline-offset-4 hover:decoration-ink">
                            {{ $purchase->client->displayName() }}
                        </a>
                    </span>
                    @if ($nextUnpaidCharge !== null)
                        <span class="text-sm tabular-nums text-ink-muted">
                            {{ __('Next due:') }}
                            <strong class="font-medium text-ink">
                                {{ $nextUnpaidCharge->due_date !== null ? $nextUnpaidCharge->due_date->format('M j, Y') : __('Due on delivery') }}
                            </strong>
                        </span>
                    @endif
                    @if ($purchase->deadline)
                        <span class="text-sm tabular-nums text-ink-muted">{{ __('Deadline:') }} <strong class="font-medium text-ink">{{ $purchase->deadline->format('M j, Y') }}</strong></span>
                    @endif
                </div>
            </div>

            {{-- Primary action + mobile "⋯" sheet trigger --}}
            <div class="flex shrink-0 items-center gap-2">
                @if ($purchase->type === 'recurring' && $purchase->status === 'paused')
                    <x-ui.button
                        variant="primary"
                        icon="play"
                        data-confirm="{{ json_encode([
                            'title' => __('Resume purchase'),
                            'message' => __('Resume :title? Future payments will start generating again from today.', ['title' => $purchase->title]),
                            'confirmLabel' => __('Resume'),
                            'variant' => 'primary',
                            'componentId' => $this->getId(),
                            'method' => 'resume',
                        ], JSON_THROW_ON_ERROR) }}"
                        x-on:click="$dispatch('confirm-action', JSON.parse($el.dataset.confirm))"
                    >{{ __('Resume') }}</x-ui.button>
                @endif

                <x-ui.button variant="outline" icon="pencil" wire:click="openEditModal">{{ __('Edit') }}</x-ui.button>

                {{-- Mobile overflow menu button --}}
                @if (($purchase->type === 'recurring' && $purchase->status === 'active') || in_array($purchase->status, ['active', 'paused'], true) || ! $this->hasPaidCharges)
                    <button
                        type="button"
                        x-ref="actionsTrigger"
                        x-on:click="actionsOpen = true"
                        aria-label="{{ __('More actions') }}"
                        class="flex size-11 items-center justify-center rounded-xl border border-border-subtle bg-surface text-ink hover:bg-surface-subtle md:hidden"
                    >
                        <x-ui.icon name="ellipsis" />
                    </button>
                @endif

                {{-- Desktop secondary actions (md+) --}}
                <div class="hidden flex-wrap items-center gap-2 md:flex">
                    @if ($purchase->type === 'recurring' && $purchase->status === 'active')
                        <x-ui.button
                            variant="outline"
                            icon="pause"
                            data-confirm="{{ json_encode([
                                'title' => __('Pause purchase'),
                                'message' => __('Pause :title? Upcoming unpaid payments will be removed, and no new ones are created until you resume.', ['title' => $purchase->title]),
                                'confirmLabel' => __('Pause'),
                                'variant' => 'primary',
                                'componentId' => $this->getId(),
                                'method' => 'pause',
                            ], JSON_THROW_ON_ERROR) }}"
                            x-on:click="$dispatch('confirm-action', JSON.parse($el.dataset.confirm))"
                        >{{ __('Pause') }}</x-ui.button>
                    @endif

                    @if (in_array($purchase->status, ['active', 'paused'], true))
                        <x-ui.button
                            variant="outline"
                            icon="circle-check"
                            data-confirm="{{ json_encode([
                                'title' => __('End purchase'),
                                'message' => __('Mark :title as ended? Existing unpaid charges remain due, and no future charges will be generated.', ['title' => $purchase->title]),
                                'confirmLabel' => __('End purchase'),
                                'variant' => 'primary',
                                'componentId' => $this->getId(),
                                'method' => 'end',
                            ], JSON_THROW_ON_ERROR) }}"
                            x-on:click="$dispatch('confirm-action', JSON.parse($el.dataset.confirm))"
                        >{{ __('End') }}</x-ui.button>

                        <x-ui.button
                            variant="outline"
                            icon="x-mark"
                            data-confirm="{{ json_encode([
                                'title' => __('Cancel purchase'),
                                'message' => __('Cancel :title? Any future unpaid charges will be voided.', ['title' => $purchase->title]),
                                'confirmLabel' => __('Cancel purchase'),
                                'variant' => 'danger',
                                'componentId' => $this->getId(),
                                'method' => 'cancel',
                            ], JSON_THROW_ON_ERROR) }}"
                            x-on:click="$dispatch('confirm-action', JSON.parse($el.dataset.confirm))"
                        >{{ __('Cancel') }}</x-ui.button>
                    @endif

                    @if (! $this->hasPaidCharges)
                        <x-ui.button
                            variant="danger"
                            icon="trash"
                            data-confirm="{{ json_encode([
                                'title' => __('Delete purchase'),
                                'message' => __('Permanently delete :title and its unpaid charges? This cannot be undone.', ['title' => $purchase->title]),
                                'confirmLabel' => __('Delete'),
                                'variant' => 'danger',
                                'componentId' => $this->getId(),
                                'method' => 'deletePurchase',
                            ], JSON_THROW_ON_ERROR) }}"
                            x-on:click="$dispatch('confirm-action', JSON.parse($el.dataset.confirm))"
                        >{{ __('Delete') }}</x-ui.button>
                    @endif
                </div>
            </div>
        </div>
    </x-ui.card>

    {{-- Mobile secondary actions bottom sheet --}}
    <div
        x-cloak
        x-show="actionsOpen"
        x-trap.noscroll.inert="actionsOpen"
        x-on:keydown.escape.window="if (actionsOpen) { actionsOpen = false; $nextTick(() => $refs.actionsTrigger?.focus()) }"
        class="fixed inset-0 z-50 flex items-end justify-center md:hidden"
        role="dialog"
        aria-modal="true"
        aria-label="{{ __('Purchase actions') }}"
    >
        <button type="button" class="absolute inset-0 bg-black/60" aria-label="{{ __('Close menu') }}" x-on:click="actionsOpen = false; $nextTick(() => $refs.actionsTrigger?.focus())"></button>
        <div class="relative z-10 w-full rounded-t-sheet border-t border-border-subtle bg-surface px-4 pt-3 pb-[calc(1rem+env(safe-area-inset-bottom))] shadow-sheet">
            <div class="mx-auto mb-3 h-1 w-10 rounded-full bg-zinc-300 dark:bg-zinc-700" aria-hidden="true"></div>
            <div class="space-y-1">
                @if ($purchase->type === 'recurring' && $purchase->status === 'active')
                    <button
                        type="button"
                        data-confirm="{{ json_encode([
                            'title' => __('Pause purchase'),
                            'message' => __('Pause :title? Upcoming unpaid payments will be removed, and no new ones are created until you resume.', ['title' => $purchase->title]),
                            'confirmLabel' => __('Pause'),
                            'variant' => 'primary',
                            'componentId' => $this->getId(),
                            'method' => 'pause',
                        ], JSON_THROW_ON_ERROR) }}"
                        x-on:click="actionsOpen = false; $dispatch('confirm-action', JSON.parse($el.dataset.confirm))"
                        class="flex min-h-12 w-full items-center gap-3 rounded-xl px-3 text-left text-sm font-medium text-ink hover:bg-surface-subtle"
                    >
                        <x-ui.icon name="pause" class="w-4 text-center text-ink-muted" />
                        <span>{{ __('Pause') }}</span>
                    </button>
                @endif

                @if (in_array($purchase->status, ['active', 'paused'], true))
                    <button
                        type="button"
                        data-confirm="{{ json_encode([
                            'title' => __('End purchase'),
                            'message' => __('Mark :title as ended? Existing unpaid charges remain due, and no future charges will be generated.', ['title' => $purchase->title]),
                            'confirmLabel' => __('End purchase'),
                            'variant' => 'primary',
                            'componentId' => $this->getId(),
                            'method' => 'end',
                        ], JSON_THROW_ON_ERROR) }}"
                        x-on:click="actionsOpen = false; $dispatch('confirm-action', JSON.parse($el.dataset.confirm))"
                        class="flex min-h-12 w-full items-center gap-3 rounded-xl px-3 text-left text-sm font-medium text-ink hover:bg-surface-subtle"
                    >
                        <x-ui.icon name="circle-check" class="w-4 text-center text-ink-muted" />
                        <span>{{ __('End') }}</span>
                    </button>

                    <button
                        type="button"
                        data-confirm="{{ json_encode([
                            'title' => __('Cancel purchase'),
                            'message' => __('Cancel :title? Any future unpaid charges will be voided.', ['title' => $purchase->title]),
                            'confirmLabel' => __('Cancel purchase'),
                            'variant' => 'danger',
                            'componentId' => $this->getId(),
                            'method' => 'cancel',
                        ], JSON_THROW_ON_ERROR) }}"
                        x-on:click="actionsOpen = false; $dispatch('confirm-action', JSON.parse($el.dataset.confirm))"
                        class="flex min-h-12 w-full items-center gap-3 rounded-xl px-3 text-left text-sm font-medium text-status-overdue-text hover:bg-status-overdue-bg/40"
                    >
                        <x-ui.icon name="x-mark" class="w-4 text-center" />
                        <span>{{ __('Cancel') }}</span>
                    </button>
                @endif

                @if (! $this->hasPaidCharges)
                    <button
                        type="button"
                        data-confirm="{{ json_encode([
                            'title' => __('Delete purchase'),
                            'message' => __('Permanently delete :title and its unpaid charges? This cannot be undone.', ['title' => $purchase->title]),
                            'confirmLabel' => __('Delete'),
                            'variant' => 'danger',
                            'componentId' => $this->getId(),
                            'method' => 'deletePurchase',
                        ], JSON_THROW_ON_ERROR) }}"
                        x-on:click="actionsOpen = false; $dispatch('confirm-action', JSON.parse($el.dataset.confirm))"
                        class="flex min-h-12 w-full items-center gap-3 rounded-xl px-3 text-left text-sm font-medium text-status-overdue-text hover:bg-status-overdue-bg/40"
                    >
                        <x-ui.icon name="trash" class="w-4 text-center" />
                        <span>{{ __('Delete') }}</span>
                    </button>
                @endif
            </div>
        </div>
    </div>

    @error('delete')
        <x-ui.callout color="red" :heading="__('Cannot delete purchase')">
            {{ $message }}
        </x-ui.callout>
    @enderror

    @error('hubInvoiceLimit')
        <x-ui.callout color="amber" :heading="__('Monthly invoice limit reached')">
            {{ $message }}
            <a href="{{ route('settings.plan') }}" wire:navigate class="ml-1 font-medium underline">{{ __('Upgrade to Pro') }}</a>
        </x-ui.callout>
    @enderror

    @php
        $latestInvoiceLog = $this->emailLogs->firstWhere('type', \App\Models\EmailLog::TYPE_CLIENT_INVOICE);
    @endphp
    @if ($latestInvoiceLog !== null && $latestInvoiceLog->status === 'failed')
        <x-ui.callout color="red" :heading="__('Invoice delivery failed')">
            {{ __("Invoice couldn't be sent, please try again.") }}
        </x-ui.callout>
    @endif

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="flex flex-col gap-6 lg:col-span-2">
            {{-- Charges / Payments --}}
            <x-ui.card :flush="true">
                <div class="flex items-center justify-between border-b border-border-subtle px-4 py-4 sm:px-5">
                    <div>
                        <x-ui.heading size="lg">{{ __('Payments') }}</x-ui.heading>
                        <x-ui.text class="text-xs text-ink-muted">
                            {{ __('Mark payments as received when the client pays.') }}
                        </x-ui.text>
                    </div>
                </div>

                @if ($this->charges->isEmpty())
                    <div class="p-4 sm:p-5">
                        <x-ui.empty-state
                            icon="calendar"
                            :title="__('No payments yet')"
                            :description="__('No payments have been generated for this purchase yet.')"
                        />
                    </div>
                @else
                    {{-- Mobile charge list (< md) --}}
                    <div class="divide-y divide-border-subtle md:hidden">
                        @foreach ($this->charges as $charge)
                            @php
                                $isPaid = $charge->paid_at !== null;
                                $isVoided = $charge->voided_at !== null;
                                $isDueOnDelivery = ! $isPaid && ! $isVoided && $charge->due_date === null;
                                $isOverdue = ! $isPaid && ! $isVoided && $charge->due_date !== null && $charge->due_date->toDateString() < $today;
                                $isDueToday = ! $isPaid && ! $isVoided && $charge->due_date !== null && $charge->due_date->toDateString() === $today;
                                $overdueDays = $isOverdue ? max(1, (int) $charge->due_date->diffInDays($this->workspace()->today())) : 0;
                                $chargeStatus = match (true) {
                                    $isPaid => 'received',
                                    $isVoided, $isDueOnDelivery => 'neutral',
                                    $isOverdue => 'overdue',
                                    $isDueToday => 'due_today',
                                    default => 'upcoming',
                                };
                                $chargeLabel = match (true) {
                                    $isPaid => __('Received'),
                                    $isVoided => __('Voided'),
                                    $isDueOnDelivery => __('Due on delivery'),
                                    $isOverdue => trans_choice(':count day overdue|:count days overdue', $overdueDays, ['count' => $overdueDays]),
                                    $isDueToday => __('Due today'),
                                    default => __('Upcoming'),
                                };
                                $subtitleParts = array_filter([
                                    $charge->kindLabel(),
                                    $charge->period_start && $charge->period_end
                                        ? $charge->period_start->format('M j').' – '.$charge->period_end->format('M j, Y')
                                        : null,
                                    $charge->invoice_number ? __('Invoice #:number', ['number' => $charge->invoice_number]) : null,
                                ]);
                                $issuedInvoice = $charge->issuedInvoice;
                                $canCreateHubInvoice = $this->invoiceSettings->enabled
                                    && ! $isPaid
                                    && ! $isVoided
                                    && $charge->due_date !== null
                                    && $charge->invoice_sent_at === null
                                    && ($charge->invoice_number === null || $charge->invoice_number === '')
                                    && $issuedInvoice === null;
                            @endphp
                            <x-ui.list-row
                                wire:key="charge-mobile-{{ $charge->id }}"
                                :title="$charge->due_date !== null ? $charge->due_date->format('M j, Y') : __('Due on delivery')"
                                :subtitle="implode(' · ', $subtitleParts) ?: null"
                                :amount-minor="$charge->amount_minor"
                                :currency="$charge->currency"
                                :status="$chargeStatus"
                                :status-label="$chargeLabel"
                            >
                                <x-slot:actions>
                                    <x-ui.invoice-pill
                                        :charge="$charge"
                                        :invoice-reminders-enabled="$this->workspace()->invoice_reminders_enabled"
                                        :today="$this->workspace()->today()"
                                    />

                                    @if ($isPaid)
                                        <x-ui.button
                                            size="sm"
                                            variant="ghost"
                                            data-confirm="{{ json_encode([
                                                'title' => __('Mark payment unpaid'),
                                                'message' => __('Mark this payment as unpaid? It will become open again and may trigger overdue reminders if past due.'),
                                                'confirmLabel' => __('Mark unpaid'),
                                                'variant' => 'danger',
                                                'componentId' => $this->getId(),
                                                'method' => 'markUnpaid',
                                                'params' => [$charge->id],
                                            ], JSON_THROW_ON_ERROR) }}"
                                            x-on:click="$dispatch('confirm-action', JSON.parse($el.dataset.confirm))"
                                        >{{ __('Mark unpaid') }}</x-ui.button>
                                    @elseif (! $isVoided)
                                        @if ($issuedInvoice !== null)
                                            <x-ui.button size="sm" variant="outline" icon="download" :href="route('invoices.pdf', $issuedInvoice)" target="_blank">
                                                {{ __('Download PDF') }}
                                            </x-ui.button>
                                            <x-ui.button size="sm" variant="outline" icon="paper-plane" wire:click="resendHubInvoice('{{ $issuedInvoice->id }}')">
                                                {{ __('Resend') }}
                                            </x-ui.button>
                                            <x-ui.button
                                                size="sm"
                                                variant="ghost"
                                                data-confirm="{{ json_encode([
                                                    'title' => __('Void invoice'),
                                                    'message' => __('Void Hub invoice :number? A new invoice can be issued afterwards.', ['number' => $issuedInvoice->number]),
                                                    'confirmLabel' => __('Void'),
                                                    'variant' => 'danger',
                                                    'componentId' => $this->getId(),
                                                    'method' => 'voidHubInvoice',
                                                    'params' => [$issuedInvoice->id],
                                                ], JSON_THROW_ON_ERROR) }}"
                                                x-on:click="$dispatch('confirm-action', JSON.parse($el.dataset.confirm))"
                                            >{{ __('Void') }}</x-ui.button>
                                        @else
                                            @if ($canCreateHubInvoice)
                                                <x-ui.button size="sm" variant="outline" icon="file-lines" wire:click="openCreateInvoicePreview('{{ $charge->id }}')">
                                                    {{ __('Create invoice') }}
                                                </x-ui.button>
                                            @endif
                                            <x-ui.button size="sm" variant="outline" icon="paper-plane" wire:click="openSendInvoice('{{ $charge->id }}')">
                                                {{ $charge->invoice_sent_at !== null ? __('Send again') : __('Send invoice') }}
                                            </x-ui.button>
                                        @endif
                                        <x-ui.button size="sm" variant="primary" wire:click="markPaid('{{ $charge->id }}')">
                                            {{ __('Mark received') }}
                                        </x-ui.button>
                                    @endif
                                </x-slot:actions>
                            </x-ui.list-row>
                        @endforeach
                    </div>

                    {{-- Desktop table (md+) --}}
                    <div class="hidden overflow-x-auto md:block">
                        <table class="w-full divide-y divide-border-subtle">
                            <thead>
                                <tr class="text-left text-xs font-medium text-ink-muted">
                                    <th class="px-4 py-3 sm:px-5">{{ __('Payment') }}</th>
                                    <th class="px-4 py-3">{{ __('Amount') }}</th>
                                    <th class="px-4 py-3">{{ __('Status') }}</th>
                                    <th class="px-4 py-3 text-right sm:px-5">{{ __('Actions') }}</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-border-subtle">
                                @foreach ($this->charges as $charge)
                                    @php
                                        $isPaid = $charge->paid_at !== null;
                                        $isVoided = $charge->voided_at !== null;
                                        $isDueOnDelivery = ! $isPaid && ! $isVoided && $charge->due_date === null;
                                        $isOverdue = ! $isPaid && ! $isVoided && $charge->due_date !== null && $charge->due_date->toDateString() < $today;
                                        $isDueToday = ! $isPaid && ! $isVoided && $charge->due_date !== null && $charge->due_date->toDateString() === $today;
                                        $overdueDays = $isOverdue ? max(1, (int) $charge->due_date->diffInDays($this->workspace()->today())) : 0;
                                        $issuedInvoice = $charge->issuedInvoice;
                                        $canCreateHubInvoice = $this->invoiceSettings->enabled
                                            && ! $isPaid
                                            && ! $isVoided
                                            && $charge->due_date !== null
                                            && $charge->invoice_sent_at === null
                                            && ($charge->invoice_number === null || $charge->invoice_number === '')
                                            && $issuedInvoice === null;
                                        $invoiceMismatch = $issuedInvoice !== null
                                            && (
                                                $charge->amount_minor !== ($issuedInvoice->snapshot['amount_minor'] ?? null)
                                                || $charge->due_date?->toDateString() !== $issuedInvoice->due_date?->toDateString()
                                            );
                                    @endphp
                                    <tr wire:key="charge-{{ $charge->id }}" class="transition-colors hover:bg-surface-subtle/40">
                                        <td class="px-4 py-3.5 align-middle sm:px-5">
                                            <div class="flex flex-wrap items-center gap-2">
                                                <span class="whitespace-nowrap text-sm font-medium text-ink">
                                                    {{ $charge->due_date !== null ? $charge->due_date->format('M j, Y') : __('Due on delivery') }}
                                                </span>
                                                @if ($charge->kindLabel())
                                                    <span class="inline-flex shrink-0 items-center whitespace-nowrap rounded-md bg-surface-subtle px-2 py-0.5 text-[11px] font-medium text-ink-muted">{{ $charge->kindLabel() }}</span>
                                                @endif
                                            </div>
                                            <div class="mt-1.5 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-ink-muted">
                                                <x-ui.invoice-pill
                                                    :charge="$charge"
                                                    :invoice-reminders-enabled="$this->workspace()->invoice_reminders_enabled"
                                                    :today="$this->workspace()->today()"
                                                />
                                                @if ($charge->period_start && $charge->period_end)
                                                    <span class="whitespace-nowrap">
                                                        {{ $charge->period_start->format('M j') }} – {{ $charge->period_end->format('M j, Y') }}
                                                    </span>
                                                @endif
                                                @if ($charge->invoice_sent_at !== null && ! $isPaid && ! $isVoided)
                                                    <span class="whitespace-nowrap">
                                                        {{ __('Invoice sent :date', ['date' => $charge->invoice_sent_at->timezone($this->workspace()->timezone)->format('j M')]) }}
                                                    </span>
                                                @endif
                                            </div>
                                            @if ($invoiceMismatch)
                                                <p class="mt-1.5 text-xs text-status-due-today-text">
                                                    {{ __('This payment changed after invoice :number was issued. Void it and create a new one?', ['number' => $issuedInvoice->number]) }}
                                                </p>
                                            @endif
                                        </td>
                                        <td class="whitespace-nowrap px-4 py-3.5 align-middle text-sm font-semibold tabular-nums text-ink">
                                            <x-ui.money :amount-minor="$charge->amount_minor" :currency="$charge->currency" />
                                        </td>
                                        <td class="whitespace-nowrap px-4 py-3.5 align-middle">
                                            @if ($isPaid)
                                                <x-ui.status-pill status="received" :label="__('Received')" />
                                                <div class="mt-1 text-xs text-ink-muted">
                                                    {{ $charge->paid_at->format('M j, Y') }}
                                                    @if ($charge->paidBy)
                                                        · {{ $charge->paidBy->name }}
                                                    @endif
                                                </div>
                                            @elseif ($isVoided)
                                                <x-ui.status-pill status="neutral" :label="__('Voided')" />
                                            @elseif ($isDueOnDelivery)
                                                <x-ui.status-pill status="neutral" :label="__('Due on delivery')" />
                                            @elseif ($isOverdue)
                                                <x-ui.status-pill status="overdue" :label="trans_choice(':count day overdue|:count days overdue', $overdueDays, ['count' => $overdueDays])" />
                                            @elseif ($isDueToday)
                                                <x-ui.status-pill status="due_today" :label="__('Due today')" />
                                            @else
                                                <x-ui.status-pill status="upcoming" :label="__('Upcoming')" />
                                            @endif
                                        </td>
                                        <td class="whitespace-nowrap px-4 py-3.5 text-right align-middle sm:px-5">
                                            @if ($isPaid)
                                                <x-ui.button
                                                    size="sm"
                                                    variant="ghost"
                                                    class="whitespace-nowrap"
                                                    data-confirm="{{ json_encode([
                                                        'title' => __('Mark payment unpaid'),
                                                        'message' => __('Mark this payment as unpaid? It will become open again and may trigger overdue reminders if past due.'),
                                                        'confirmLabel' => __('Mark unpaid'),
                                                        'variant' => 'danger',
                                                        'componentId' => $this->getId(),
                                                        'method' => 'markUnpaid',
                                                        'params' => [$charge->id],
                                                    ], JSON_THROW_ON_ERROR) }}"
                                                    x-on:click="$dispatch('confirm-action', JSON.parse($el.dataset.confirm))"
                                                >
                                                    {{ __('Mark unpaid') }}
                                                </x-ui.button>
                                            @elseif (! $isVoided)
                                                <div class="inline-flex flex-wrap items-center justify-end gap-1.5">
                                                    @if ($issuedInvoice !== null)
                                                        <x-ui.button size="sm" variant="outline" icon="download" class="whitespace-nowrap" :href="route('invoices.pdf', $issuedInvoice)" target="_blank">
                                                            {{ __('Download PDF') }}
                                                        </x-ui.button>
                                                        <x-ui.button size="sm" variant="outline" icon="paper-plane" class="whitespace-nowrap" wire:click="resendHubInvoice('{{ $issuedInvoice->id }}')">
                                                            {{ __('Resend') }}
                                                        </x-ui.button>
                                                        <x-ui.button
                                                            size="sm"
                                                            variant="ghost"
                                                            class="whitespace-nowrap"
                                                            data-confirm="{{ json_encode([
                                                                'title' => __('Void invoice'),
                                                                'message' => __('Void Hub invoice :number? A new invoice can be issued afterwards.', ['number' => $issuedInvoice->number]),
                                                                'confirmLabel' => __('Void'),
                                                                'variant' => 'danger',
                                                                'componentId' => $this->getId(),
                                                                'method' => 'voidHubInvoice',
                                                                'params' => [$issuedInvoice->id],
                                                            ], JSON_THROW_ON_ERROR) }}"
                                                            x-on:click="$dispatch('confirm-action', JSON.parse($el.dataset.confirm))"
                                                        >{{ __('Void') }}</x-ui.button>
                                                    @else
                                                        @if ($canCreateHubInvoice)
                                                            <x-ui.button size="sm" variant="outline" icon="file-lines" class="whitespace-nowrap" wire:click="openCreateInvoicePreview('{{ $charge->id }}')">
                                                                {{ __('Create invoice') }}
                                                            </x-ui.button>
                                                        @endif
                                                        <x-ui.button size="sm" variant="outline" icon="paper-plane" class="whitespace-nowrap" wire:click="openSendInvoice('{{ $charge->id }}')">
                                                            {{ $charge->invoice_sent_at !== null ? __('Send again') : __('Send invoice') }}
                                                        </x-ui.button>
                                                    @endif
                                                    <x-ui.button size="sm" variant="primary" class="whitespace-nowrap" wire:click="markPaid('{{ $charge->id }}')">
                                                        {{ __('Mark received') }}
                                                    </x-ui.button>
                                                </div>
                                            @else
                                                <span class="text-xs text-ink-muted">—</span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-ui.card>

            {{-- Activity log --}}
            <x-ui.card>
                <x-ui.heading size="lg">{{ __('Activity') }}</x-ui.heading>

                @if ($this->activities->isEmpty())
                    <x-ui.text class="mt-3 text-sm text-ink-muted">{{ __('No activity recorded yet.') }}</x-ui.text>
                @else
                    <ul class="mt-4 divide-y divide-border-subtle">
                        @foreach ($this->activities as $activity)
                            <li wire:key="activity-{{ $activity->id }}" class="flex items-start justify-between gap-4 py-2.5 text-sm">
                                <div>
                                    <span class="font-medium text-ink">
                                        {{ $activity->label() }}
                                    </span>
                                    <span class="text-ink-muted">
                                        · {{ $activity->actor?->name ?? __('System') }}
                                    </span>
                                </div>
                                <span class="shrink-0 text-xs text-ink-muted">
                                    {{ $activity->created_at?->diffForHumans() }}
                                </span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-ui.card>

            {{-- Emails sent --}}
            <x-ui.card>
                <x-ui.heading size="lg">{{ __('Emails sent') }}</x-ui.heading>

                @if ($this->emailLogs->isEmpty())
                    <x-ui.text class="mt-3 text-sm text-ink-muted">{{ __('No reminder emails have been sent for this purchase yet.') }}</x-ui.text>
                @else
                    <ul class="mt-4 divide-y divide-border-subtle">
                        @foreach ($this->emailLogs as $log)
                            <li wire:key="email-log-{{ $log->id }}" class="flex items-center justify-between gap-4 py-2.5 text-sm">
                                <div class="min-w-0">
                                    <div class="truncate font-medium text-ink">{{ $log->subject }}</div>
                                    <div class="text-xs text-ink-muted">{{ $log->to_email }} · {{ ucfirst($log->status) }}</div>
                                </div>
                                <span class="shrink-0 text-xs text-ink-muted">
                                    {{ ($log->sent_at ?? $log->created_at)?->format('M j, Y') }}
                                </span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-ui.card>
        </div>

        {{-- Right column: work status, reminder toggle, details --}}
        <div class="flex flex-col gap-6">
            @if ($purchase->type === 'one_time')
                <x-ui.card class="flex flex-col gap-4">
                    <div>
                        <x-ui.heading size="lg">{{ __('Work status') }}</x-ui.heading>
                        <x-ui.text class="mt-0.5 text-xs text-ink-muted">{{ __('Track delivery progress for this job.') }}</x-ui.text>
                    </div>
                    <div class="grid grid-cols-1 gap-2">
                        @foreach ([
                            \App\Models\Purchase::WORK_NOT_STARTED => __('Not started'),
                            \App\Models\Purchase::WORK_IN_PROGRESS => __('In progress'),
                            \App\Models\Purchase::WORK_DELIVERED => __('Delivered'),
                        ] as $value => $label)
                            <button
                                type="button"
                                @if ($purchase->work_status !== $value)
                                    x-on:click="$dispatch('confirm-action', @js([
                                        'title' => __('Change work status'),
                                        'message' => __('Change work status to :status?', ['status' => $label]),
                                        'confirmLabel' => __('Update status'),
                                        'variant' => 'primary',
                                        'componentId' => $this->getId(),
                                        'method' => 'updateWorkStatus',
                                        'params' => [$value],
                                    ]))"
                                @endif
                                @class([
                                    'flex min-h-11 items-center justify-between rounded-xl border px-3.5 py-2 text-sm font-medium transition-colors',
                                    'border-accent bg-accent/10 text-accent' => $purchase->work_status === $value,
                                    'border-border-subtle bg-surface text-ink hover:bg-surface-subtle' => $purchase->work_status !== $value,
                                ])
                            >
                                <span>{{ $label }}</span>
                                @if ($purchase->work_status === $value)
                                    <x-ui.icon name="check" />
                                @endif
                            </button>
                        @endforeach
                    </div>
                </x-ui.card>
            @endif

            <x-ui.card>
                <div class="flex items-center justify-between gap-3">
                    <div>
                        <x-ui.heading size="lg">{{ __('Reminders') }}</x-ui.heading>
                        <x-ui.text class="mt-0.5 text-xs text-ink-muted">
                            {{ $purchase->client_reminders_enabled ? __('Automatic payment reminders are on.') : __('Muted for this purchase.') }}
                        </x-ui.text>
                    </div>
                    <x-ui.button size="sm" variant="outline" wire:click="toggleReminders">
                        {{ $purchase->client_reminders_enabled ? __('Mute') : __('Enable') }}
                    </x-ui.button>
                </div>
            </x-ui.card>

            <x-ui.card class="flex flex-col gap-3">
                <x-ui.heading size="lg">{{ __('Details') }}</x-ui.heading>
                <dl class="flex flex-col gap-3 text-sm">
                    @if ($purchase->type === 'one_time')
                        <div>
                            <dt class="text-xs font-medium text-ink-muted">{{ __('Payment terms') }}</dt>
                            <dd class="mt-0.5 text-ink">
                                {{ $purchase->payment_terms === \App\Models\Purchase::TERMS_DEPOSIT ? __('Deposit + balance') : __('Full payment') }}
                            </dd>
                        </div>
                    @endif

                    @if ($purchase->description)
                        <div>
                            <dt class="text-xs font-medium text-ink-muted">{{ __('Description') }}</dt>
                            <dd class="mt-1 whitespace-pre-line text-ink">{{ $purchase->description }}</dd>
                        </div>
                    @endif

                    @if ($purchase->type === 'recurring')
                        <div>
                            <dt class="text-xs font-medium text-ink-muted">{{ __('Anchor date') }}</dt>
                            <dd class="mt-0.5 text-ink">{{ $purchase->anchor_date?->format('M j, Y') ?? '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium text-ink-muted">{{ __('End date') }}</dt>
                            <dd class="mt-0.5 text-ink">{{ $purchase->end_date?->format('M j, Y') ?? __('Ongoing') }}</dd>
                        </div>
                    @endif

                    @if ($purchase->catalogItem)
                        <div>
                            <dt class="text-xs font-medium text-ink-muted">{{ __('Catalog item') }}</dt>
                            <dd class="mt-0.5 text-ink">{{ $purchase->catalogItem->name }}</dd>
                        </div>
                    @endif

                    @if ($purchase->internal_notes)
                        <div>
                            <dt class="text-xs font-medium text-ink-muted">{{ __('Internal notes') }}</dt>
                            <dd class="mt-1 whitespace-pre-line text-ink-muted">{{ $purchase->internal_notes }}</dd>
                        </div>
                    @endif
                </dl>
            </x-ui.card>
        </div>
    </div>

    <x-ui.modal wire:model="showEditModal" :flush="true" class="max-w-xl">
        <form wire:submit="saveEdit" class="flex min-h-0 flex-1 flex-col">
            <div class="shrink-0 border-b border-zinc-200 px-6 py-4 dark:border-zinc-800">
                <x-ui.heading size="lg">{{ __('Edit purchase') }}</x-ui.heading>
                <x-ui.text class="mt-0.5">{{ __('Update purchase details and schedule settings.') }}</x-ui.text>
            </div>

            <div class="flex-1 space-y-4 overflow-y-auto px-6 py-5">
                <x-ui.input name="title" wire:model="title" :label="__('Title')" type="text" placeholder="Website Redesign" required />

                @php $oneTimeLocked = $purchase->type === 'one_time' && $this->hasPaidCharges; @endphp

                <div>
                    <x-ui.money-input name="amount" wire:model="amount" :currency="$purchase->currency" :label="__('Amount')" placeholder="1500" :disabled="$oneTimeLocked" required />
                    @if ($purchase->type === 'recurring')
                        <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">
                            {{ __('Changes apply to upcoming unpaid payments. Past payments keep their amount.') }}
                        </p>
                    @elseif ($oneTimeLocked)
                        <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">
                            {{ __('Amount and due date are locked because payment has been received.') }}
                        </p>
                    @endif
                </div>

                @if ($purchase->type === 'one_time')
                    <div class="space-y-3 rounded-xl border border-zinc-200 bg-zinc-50/70 p-4 dark:border-zinc-800 dark:bg-zinc-800/40">
                        <div class="grid gap-2">
                            <span class="text-sm font-medium text-zinc-800 dark:text-zinc-200">{{ __('How is it paid?') }}</span>
                            <div class="inline-flex w-fit rounded-lg bg-zinc-200/70 p-1 dark:bg-zinc-900" role="radiogroup">
                                @foreach ([\App\Models\Purchase::TERMS_FULL => __('Full payment'), \App\Models\Purchase::TERMS_DEPOSIT => __('Deposit + balance')] as $termsKey => $termsLabel)
                                    <button
                                        type="button"
                                        @if (! $oneTimeLocked) wire:click="$set('paymentTerms', '{{ $termsKey }}')" @endif
                                        @disabled($oneTimeLocked)
                                        @class([
                                            'rounded-md px-3 py-1.5 text-xs font-medium transition-colors duration-150 disabled:cursor-not-allowed disabled:opacity-60',
                                            'bg-white text-zinc-950 shadow-xs dark:bg-zinc-800 dark:text-white' => $paymentTerms === $termsKey,
                                            'text-zinc-600 hover:text-zinc-950 dark:text-zinc-400 dark:hover:text-white' => $paymentTerms !== $termsKey,
                                        ])
                                    >{{ $termsLabel }}</button>
                                @endforeach
                            </div>
                        </div>

                        @if ($paymentTerms === \App\Models\Purchase::TERMS_DEPOSIT)
                            <div class="grid gap-4 sm:grid-cols-2">
                                <x-ui.money-input
                                    name="depositAmount"
                                    wire:model="depositAmount"
                                    :currency="$purchase->currency"
                                    :label="__('Deposit amount')"
                                    placeholder="500"
                                    :disabled="$oneTimeLocked"
                                    required
                                />
                                <x-ui.date-picker
                                    name="depositDueDate"
                                    wire:model="depositDueDate"
                                    :label="__('Deposit due date')"
                                    :disabled="$oneTimeLocked"
                                    required
                                />
                            </div>
                        @endif

                        @if ($oneTimeLocked)
                            <p class="text-xs text-zinc-500 dark:text-zinc-400">
                                {{ __('Payment terms and deposit amount are locked because a payment has been received.') }}
                            </p>
                        @endif
                    </div>
                @endif

                @if ($purchase->type === 'recurring')
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <x-ui.select name="frequency" wire:model="frequency" :label="__('Frequency')" :disabled="$this->hasCharges">
                                <option value="monthly">{{ __('Monthly') }}</option>
                                <option value="yearly">{{ __('Yearly') }}</option>
                            </x-ui.select>
                            @if ($this->hasCharges)
                                <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">{{ __('Cannot change after payments exist.') }}</p>
                            @endif
                        </div>

                        <div>
                            <x-ui.date-picker name="anchorDate" wire:model="anchorDate" :label="__('Anchor date')" :disabled="$this->hasCharges" />
                            @if ($this->hasCharges)
                                <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">{{ __('Cannot change after payments exist.') }}</p>
                            @endif
                        </div>
                    </div>

                    <x-ui.date-picker name="endDate" wire:model="endDate" :label="__('End date (optional)')" />
                @endif

                <x-ui.date-picker name="deadline" wire:model="deadline" :label="__('Deadline (optional)')" />

                <x-ui.textarea name="description" wire:model="description" :label="__('Description')" :placeholder="__('Scope, deliverables, or billing period...')" rows="2" />

                <x-ui.textarea name="internalNotes" wire:model="internalNotes" :label="__('Internal notes')" :placeholder="__('Private notes for your team...')" rows="2" />

                <label class="flex items-center gap-2 text-sm text-zinc-700 dark:text-zinc-300">
                    <input type="checkbox" wire:model="clientRemindersEnabled" class="rounded border-zinc-300 text-zinc-900 focus:ring-zinc-900 dark:border-zinc-700 dark:bg-zinc-900" />
                    <span>{{ __('Send automatic client payment reminders') }}</span>
                </label>

                @if ($this->invoiceSettings->enabled)
                    <x-ui.switch wire:model="autoInvoice" :label="__('Let Hub invoice this purchase')" :description="__('Turn off if you send an official or taxed invoice for this client.')" />
                @endif
            </div>

            <div class="flex shrink-0 items-center justify-end gap-2 border-t border-zinc-200 px-6 py-4 dark:border-zinc-800">
                <x-ui.button type="button" variant="ghost" x-on:click="open = false">{{ __('Cancel') }}</x-ui.button>
                <x-ui.button type="submit" variant="primary">{{ __('Save changes') }}</x-ui.button>
            </div>
        </form>
    </x-ui.modal>

    <x-ui.modal wire:model="showCreateInvoiceModal" :flush="true" class="max-w-md">
        <div class="flex min-h-0 flex-1 flex-col">
            <div class="shrink-0 border-b border-border-subtle px-6 py-4">
                <x-ui.heading size="lg">{{ $createInvoiceModalTitle ?: __('Create invoice') }}</x-ui.heading>
                <x-ui.text class="mt-0.5 text-xs text-ink-muted">{{ __('Review the details before issuing and sending this PDF invoice.') }}</x-ui.text>
            </div>

            <div class="flex-1 space-y-3 px-6 py-5 text-sm">
                @error('createInvoice')
                    <x-ui.callout color="amber" :heading="__('Cannot send invoice')">
                        {{ $message }}
                    </x-ui.callout>
                @enderror

                <div class="rounded-xl border border-border-subtle bg-surface-subtle/60 p-4 space-y-2">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-xs text-ink-muted">{{ __('Invoice number') }}</span>
                        <span class="font-semibold tabular-nums text-ink">{{ $createInvoicePreviewNumber }}</span>
                    </div>
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-xs text-ink-muted">{{ __('Client') }}</span>
                        <span class="font-medium text-ink">{{ $purchase->client->displayName() }}</span>
                    </div>
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-xs text-ink-muted">{{ __('For') }}</span>
                        <span class="font-medium text-ink">{{ $purchase->title }} · {{ $createInvoiceLineLabel }}</span>
                    </div>
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-xs text-ink-muted">{{ __('Due date') }}</span>
                        <span class="text-ink">{{ $createInvoiceDueDate }}</span>
                    </div>
                    <div class="flex items-center justify-between gap-2 border-t border-border-subtle pt-2">
                        <span class="text-xs font-medium text-ink-muted">{{ __('Total') }}</span>
                        <span class="text-base font-semibold tabular-nums text-ink">{{ $createInvoiceAmount }}</span>
                    </div>
                </div>

                <p class="text-xs text-ink-muted">
                    {{ __('This invoice does not include VAT or other taxes and is not a tax invoice.') }}
                </p>

                @include('partials.invoice-payment-method')

                @if ($createInvoiceAfterDelivery)
                    <div class="pt-1">
                        <button type="button" wire:click="switchToUploadInvoice" class="text-xs font-medium text-ink-muted underline hover:text-ink">
                            {{ __('Attach your own PDF instead') }}
                        </button>
                    </div>
                @endif
            </div>

            <div class="flex shrink-0 justify-end gap-3 border-t border-border-subtle bg-surface-subtle/60 px-6 py-4">
                <x-ui.button type="button" variant="ghost" wire:click="$set('showCreateInvoiceModal', false)">
                    {{ $createInvoiceAfterDelivery ? __('Not now') : __('Cancel') }}
                </x-ui.button>
                <x-ui.button type="button" variant="primary" icon="paper-plane" wire:click="issueAndSendInvoice">{{ __('Issue and send') }}</x-ui.button>
            </div>
        </div>
    </x-ui.modal>

    @include('partials.send-invoice-modal')
    <livewire:pages::charges.invoice-number-editor :initial-charge-id="$initialInvoiceChargeId" />
</div>
