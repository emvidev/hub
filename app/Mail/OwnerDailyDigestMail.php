<?php

namespace App\Mail;

use App\Models\Charge;
use App\Models\Client;
use App\Models\EmailLog;
use App\Models\Purchase;
use App\Models\Workspace;
use App\Support\Currency;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Collection;

class OwnerDailyDigestMail extends Mailable
{
    use Queueable, SerializesModels;

    public readonly string $overdueTotalFormatted;

    public readonly string $dueTodayTotalFormatted;

    public readonly CarbonImmutable $localToday;

    public readonly string $preheader;

    /**
     * @param  array{
     *   overdue: Collection<int, Charge>,
     *   due_today: Collection<int, Charge>,
     *   invoice_to_send?: Collection<int, Charge>,
     *   due_soon: Collection<int, Charge>,
     *   deadlines: Collection<int, Purchase>,
     *   generated_yesterday: Collection<int, Charge>,
     *   bounced_clients: Collection<int, Client>,
     *   failed_emails: Collection<int, EmailLog>,
     * }  $sections
     */
    public function __construct(
        public readonly Workspace $workspace,
        public readonly string $localDate,
        public readonly array $sections,
        public readonly bool $showInvoiceLimitNotice = false,
    ) {
        $this->localToday = CarbonImmutable::parse($localDate, $workspace->timezone)->startOfDay();
        $overdueSum = (int) $sections['overdue']->sum('amount_minor');
        $dueTodaySum = (int) $sections['due_today']->sum('amount_minor');

        $this->overdueTotalFormatted = Currency::format($overdueSum, $workspace->currency);
        $this->dueTodayTotalFormatted = Currency::format($dueTodaySum, $workspace->currency);
        $this->preheader = $this->buildPreheader();
    }

    public function formatShortDate(CarbonInterface $date): string
    {
        $localized = CarbonImmutable::instance($date)->toMutable();
        $localized->locale(app()->getLocale());

        return $localized->isoFormat('ddd, MMM D');
    }

    private function buildPreheader(): string
    {
        $overdueCount = $this->sections['overdue']->count();
        $dueTodayCount = $this->sections['due_today']->count();

        if ($overdueCount > 0 || $dueTodayCount > 0) {
            $parts = [];
            if ($overdueCount > 0) {
                $parts[] = __(':count overdue (:total)', [
                    'count' => $overdueCount,
                    'total' => $this->overdueTotalFormatted,
                ]);
            }
            if ($dueTodayCount > 0) {
                $parts[] = __(':count due today (:total)', [
                    'count' => $dueTodayCount,
                    'total' => $this->dueTodayTotalFormatted,
                ]);
            }

            return implode(', ', $parts);
        }

        return __('Your daily summary for :date', [
            'date' => $this->formatShortDate($this->localToday),
        ]);
    }

    public function envelope(): Envelope
    {
        $overdueCount = $this->sections['overdue']->count();
        $dueTodayCount = $this->sections['due_today']->count();
        $dueSoonCount = $this->sections['due_soon']->count();
        $invoiceCount = isset($this->sections['invoice_to_send']) ? $this->sections['invoice_to_send']->count() : 0;
        $onlyInvoiceItems = $invoiceCount > 0
            && $overdueCount === 0
            && $dueTodayCount === 0
            && $dueSoonCount === 0
            && $this->sections['deadlines']->isEmpty()
            && $this->sections['generated_yesterday']->isEmpty()
            && $this->sections['bounced_clients']->isEmpty()
            && $this->sections['failed_emails']->isEmpty();

        if ($overdueCount > 0 || $dueTodayCount > 0) {
            $parts = [];
            if ($overdueCount > 0) {
                $parts[] = __(':count overdue (:total)', [
                    'count' => $overdueCount,
                    'total' => $this->overdueTotalFormatted,
                ]);
            }
            if ($dueTodayCount > 0) {
                $parts[] = __(':count due today (:total)', [
                    'count' => $dueTodayCount,
                    'total' => $this->dueTodayTotalFormatted,
                ]);
            }
            $subject = "{$this->workspace->name}: ".implode(', ', $parts);
        } elseif ($onlyInvoiceItems) {
            $subject = "{$this->workspace->name}: ".trans_choice(
                ':count invoice to send this week|:count invoices to send this week',
                $invoiceCount,
                ['count' => $invoiceCount],
            );
        } elseif ($dueSoonCount > 0) {
            $subject = "{$this->workspace->name}: ".trans_choice(
                ':count payment due this week|:count payments due this week',
                $dueSoonCount,
                ['count' => $dueSoonCount],
            );
        } else {
            $subject = __(':workspace daily summary', ['workspace' => $this->workspace->name]);
        }

        return new Envelope(
            from: new Address(
                (string) config('mail.from.address', 'hello@example.com'),
                (string) config('mail.from.name', config('app.name')),
            ),
            subject: $subject,
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.owner-daily-digest',
            text: 'mail.owner-daily-digest-text',
        );
    }
}
