<?php

namespace App\Actions;

use App\Models\CatalogItem;
use App\Models\Charge;
use App\Models\Client;
use App\Models\Feedback;
use App\Models\Invoice;
use App\Models\Purchase;
use App\Models\Workspace;
use App\Support\Currency;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use ZipArchive;

class ExportWorkspaceData
{
    public function handle(Workspace $workspace): string
    {
        $diskName = (string) config('hub.export_disk', 'local');
        $directory = "exports/{$workspace->id}";
        $filename = 'hub-export-'.now()->format('Ymd-His').'-'.substr($workspace->id, -6).'.zip';
        $relativePath = "{$directory}/{$filename}";

        $tempPath = tempnam(sys_get_temp_dir(), 'hub-export-');
        if ($tempPath === false) {
            throw new RuntimeException('Unable to create temporary export file.');
        }

        try {
            $zip = new ZipArchive;
            if ($zip->open($tempPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException("Unable to create export archive at [{$tempPath}].");
            }

            $zip->addFromString('workspace.csv', $this->workspaceCsv($workspace));
            $zip->addFromString('clients.csv', $this->clientsCsv($workspace));
            $zip->addFromString('catalog_items.csv', $this->catalogItemsCsv($workspace));
            $zip->addFromString('purchases.csv', $this->purchasesCsv($workspace));
            $zip->addFromString('charges.csv', $this->chargesCsv($workspace));
            $zip->addFromString('invoices.csv', $this->invoicesCsv($workspace));
            $zip->addFromString('feedback.csv', $this->feedbackCsv($workspace));
            $zip->addFromString('social_accounts.csv', $this->socialAccountsCsv($workspace));

            $zip->close();

            $stream = fopen($tempPath, 'rb');
            if ($stream === false) {
                throw new RuntimeException("Unable to read export archive at [{$tempPath}].");
            }

            try {
                Storage::disk($diskName)->put($relativePath, $stream);
            } finally {
                fclose($stream);
            }
        } finally {
            @unlink($tempPath);
        }

        return $relativePath;
    }

    private function invoicesCsv(Workspace $workspace): string
    {
        $rows = [];
        foreach (Invoice::withoutGlobalScope('workspace')->where('workspace_id', $workspace->id)->orderBy('created_at')->cursor() as $invoice) {
            /** @var array<string, mixed> $snapshot */
            $snapshot = $invoice->snapshot;
            $amountMinor = is_int($snapshot['amount_minor'] ?? null) ? $snapshot['amount_minor'] : 0;
            $currency = is_string($snapshot['currency'] ?? null) ? $snapshot['currency'] : $workspace->currency;

            $rows[] = [
                $invoice->number,
                $invoice->status,
                $invoice->issued_on->toDateString(),
                $invoice->due_date?->toDateString(),
                is_string($snapshot['client_name'] ?? null) ? $snapshot['client_name'] : null,
                is_string($snapshot['purchase_title'] ?? null) ? $snapshot['purchase_title'] : null,
                Currency::fromMinor($amountMinor, $currency),
                $currency,
                $this->formatDateTime($invoice->sent_at),
            ];
        }

        return $this->buildCsv(
            ['number', 'status', 'issued_on', 'due_date', 'client', 'purchase', 'amount', 'currency', 'sent_at'],
            $rows,
        );
    }

    private function workspaceCsv(Workspace $workspace): string
    {
        return $this->buildCsv(
            ['id', 'name', 'currency', 'timezone', 'contact_email', 'payment_instructions', 'payment_link'],
            [[
                $workspace->id,
                $workspace->name,
                $workspace->currency,
                $workspace->timezone,
                $workspace->contact_email,
                $workspace->payment_instructions,
                $workspace->payment_link,
            ]],
        );
    }

    private function clientsCsv(Workspace $workspace): string
    {
        $rows = [];
        foreach (Client::withoutGlobalScope('workspace')->where('workspace_id', $workspace->id)->orderBy('created_at')->cursor() as $client) {
            $rows[] = [
                $client->id,
                $client->name,
                $client->address,
                $client->contact_name,
                $client->email,
                $client->phone,
                $client->notes,
                $client->reminders_enabled ? '1' : '0',
                $this->formatDateTime($client->email_bounced_at),
                $this->formatDateTime($client->archived_at),
                $this->formatDateTime($client->created_at),
            ];
        }

        return $this->buildCsv(
            ['id', 'name', 'address', 'contact_name', 'email', 'phone', 'notes', 'reminders_enabled', 'email_bounced_at', 'archived_at', 'created_at'],
            $rows,
        );
    }

    private function catalogItemsCsv(Workspace $workspace): string
    {
        $rows = [];
        foreach (CatalogItem::withoutGlobalScope('workspace')->where('workspace_id', $workspace->id)->orderBy('created_at')->cursor() as $item) {
            $rows[] = [
                $item->id,
                $item->name,
                $item->description,
                (string) $item->default_price_minor,
                $item->default_type,
                $item->default_frequency,
                $this->formatDateTime($item->archived_at),
                $this->formatDateTime($item->created_at),
            ];
        }

        return $this->buildCsv(
            ['id', 'name', 'description', 'default_price_minor', 'default_type', 'default_frequency', 'archived_at', 'created_at'],
            $rows,
        );
    }

    private function purchasesCsv(Workspace $workspace): string
    {
        $rows = [];
        foreach (Purchase::withoutGlobalScope('workspace')->where('workspace_id', $workspace->id)->orderBy('created_at')->cursor() as $purchase) {
            $rows[] = [
                $purchase->id,
                $purchase->client_id,
                $purchase->catalog_item_id,
                $purchase->title,
                $purchase->description,
                $purchase->type,
                (string) $purchase->amount_minor,
                $purchase->currency,
                $purchase->status,
                $purchase->work_status,
                $this->formatDate($purchase->deadline),
                $purchase->frequency,
                $this->formatDate($purchase->anchor_date),
                $this->formatDate($purchase->end_date),
                $this->formatDateTime($purchase->paused_at),
                $this->formatDateTime($purchase->resumed_at),
                $this->formatDateTime($purchase->cancelled_at),
                $purchase->client_reminders_enabled ? '1' : '0',
                $purchase->internal_notes,
                $this->formatDateTime($purchase->created_at),
            ];
        }

        return $this->buildCsv(
            ['id', 'client_id', 'catalog_item_id', 'title', 'description', 'type', 'amount_minor', 'currency', 'status', 'work_status', 'deadline', 'frequency', 'anchor_date', 'end_date', 'paused_at', 'resumed_at', 'cancelled_at', 'client_reminders_enabled', 'internal_notes', 'created_at'],
            $rows,
        );
    }

    private function chargesCsv(Workspace $workspace): string
    {
        $rows = [];
        foreach (Charge::withoutGlobalScope('workspace')->where('workspace_id', $workspace->id)->orderBy('due_date')->cursor() as $charge) {
            $rows[] = [
                $charge->id,
                $charge->purchase_id,
                (string) $charge->sequence,
                $charge->kind,
                (string) $charge->amount_minor,
                $charge->currency,
                $this->formatDate($charge->due_date),
                $this->formatDate($charge->period_start),
                $this->formatDate($charge->period_end),
                $this->formatDateTime($charge->paid_at),
                $charge->paid_by !== null ? (string) $charge->paid_by : null,
                $this->formatDateTime($charge->voided_at),
                $charge->notes,
                $charge->invoice_number,
                $this->formatDateTime($charge->created_at),
            ];
        }

        return $this->buildCsv(
            ['id', 'purchase_id', 'sequence', 'kind', 'amount_minor', 'currency', 'due_date', 'period_start', 'period_end', 'paid_at', 'paid_by', 'voided_at', 'notes', 'invoice_number', 'created_at'],
            $rows,
        );
    }

    private function feedbackCsv(Workspace $workspace): string
    {
        $rows = [];
        foreach (Feedback::withoutGlobalScope('workspace')->where('workspace_id', $workspace->id)->orderBy('created_at')->cursor() as $feedback) {
            $rows[] = [
                (string) $feedback->id,
                $feedback->type,
                $feedback->title,
                $feedback->description,
                $feedback->status,
                $feedback->page_url,
                $feedback->admin_note,
                $this->formatDateTime($feedback->created_at),
                $this->formatDateTime($feedback->status_changed_at),
            ];
        }

        return $this->buildCsv(
            ['id', 'type', 'title', 'description', 'status', 'page_url', 'admin_note', 'created_at', 'status_changed_at'],
            $rows,
        );
    }

    private function socialAccountsCsv(Workspace $workspace): string
    {
        $rows = [];
        foreach ($workspace->users()->with('socialAccounts')->get() as $user) {
            foreach ($user->socialAccounts as $account) {
                $rows[] = [
                    $account->provider,
                    $account->email,
                    $this->formatDateTime($account->created_at),
                ];
            }
        }

        return $this->buildCsv(
            ['provider', 'email', 'connected_at'],
            $rows,
        );
    }

    private function formatDate(DateTimeInterface|string|null $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return CarbonImmutable::parse($value)->toDateString();
    }

    private function formatDateTime(DateTimeInterface|string|null $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return CarbonImmutable::parse($value)->toIso8601String();
    }

    /**
     * @param  list<string>  $headers
     * @param  list<list<string|null>>  $rows
     */
    private function buildCsv(array $headers, array $rows): string
    {
        $handle = fopen('php://temp', 'w+');
        if ($handle === false) {
            return '';
        }

        fputcsv($handle, $headers);

        foreach ($rows as $row) {
            fputcsv($handle, array_map(fn (?string $value): string => $value ?? '', $row));
        }

        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);

        return "\xEF\xBB\xBF".($csv === false ? '' : $csv);
    }
}
