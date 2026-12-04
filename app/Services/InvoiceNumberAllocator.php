<?php

namespace App\Services;

use App\Models\Charge;
use App\Models\Invoice;
use App\Models\InvoiceSettings;
use App\Models\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class InvoiceNumberAllocator
{
    public function allocate(Workspace $workspace): string
    {
        return DB::transaction(function () use ($workspace): string {
            InvoiceSettings::forWorkspace($workspace);

            /** @var InvoiceSettings $locked */
            $locked = InvoiceSettings::withoutGlobalScope('workspace')
                ->where('workspace_id', $workspace->id)
                ->lockForUpdate()
                ->firstOrFail();

            $now = CarbonImmutable::now($workspace->timezone);
            $period = $this->periodKey($locked, $now);
            $sequence = $locked->sequence_period !== $period ? 1 : max(1, $locked->next_sequence);

            while (true) {
                $candidate = $this->format($locked, $sequence, $now);

                $existsInInvoices = Invoice::withoutGlobalScope('workspace')
                    ->where('workspace_id', $workspace->id)
                    ->where('number', $candidate)
                    ->exists();

                $existsInCharges = Charge::withoutGlobalScope('workspace')
                    ->where('workspace_id', $workspace->id)
                    ->where('invoice_number', $candidate)
                    ->exists();

                if (! $existsInInvoices && ! $existsInCharges) {
                    break;
                }

                $sequence++;
            }

            $locked->update([
                'next_sequence' => $sequence + 1,
                'sequence_period' => $period,
            ]);

            return $candidate;
        });
    }

    public function previewNext(InvoiceSettings $settings, Workspace $workspace, ?int $overrideSequence = null): string
    {
        $now = CarbonImmutable::now($workspace->timezone);
        $period = $this->periodKey($settings, $now);
        $sequence = $overrideSequence ?? ($settings->sequence_period !== $period ? 1 : max(1, $settings->next_sequence));

        return $this->format($settings, max(1, $sequence), $now);
    }

    public function periodKey(InvoiceSettings $settings, CarbonImmutable $now): ?string
    {
        return match ($settings->sequence_reset) {
            InvoiceSettings::RESET_NEVER => null,
            InvoiceSettings::RESET_MONTHLY => $now->format('Y-m'),
            default => $now->format('Y'),
        };
    }

    public function format(InvoiceSettings $settings, int $sequence, CarbonImmutable $now): string
    {
        $padding = max(3, min(6, $settings->sequence_padding));
        $padded = str_pad((string) $sequence, $padding, '0', STR_PAD_LEFT);
        $prefix = $settings->prefix;

        return match ($settings->number_format) {
            InvoiceSettings::FORMAT_PREFIX_SEQ => $prefix.$padded,
            InvoiceSettings::FORMAT_PREFIX_YEARMONTH_SEQ => $prefix.$now->format('Ym').'-'.$padded,
            default => $prefix.$now->format('Y').'-'.$padded,
        };
    }
}
