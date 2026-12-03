<?php

namespace App\Services;

use App\Models\Charge;
use App\Models\Workspace;

class InvoiceNumberSuggester
{
    public function suggestForWorkspace(Workspace $workspace): ?string
    {
        $latest = Charge::withoutGlobalScope('workspace')
            ->where('workspace_id', $workspace->id)
            ->whereNull('voided_at')
            ->whereNotNull('invoice_number')
            ->where('invoice_number', '!=', '')
            ->orderByDesc('invoice_number_set_at')
            ->orderByDesc('id')
            ->value('invoice_number');

        return is_string($latest) ? $this->increment($latest) : null;
    }

    public function increment(?string $lastNumber): ?string
    {
        if ($lastNumber === null) {
            return null;
        }

        $trimmed = trim($lastNumber);
        if ($trimmed === '') {
            return null;
        }

        if (preg_match('/^(.*?)(\d+)([^\d]*)$/', $trimmed, $matches) !== 1) {
            return null;
        }

        $prefix = $matches[1];
        $digits = $matches[2];
        $suffix = $matches[3];

        $chars = str_split($digits);
        $carry = 1;
        for ($i = count($chars) - 1; $i >= 0 && $carry > 0; $i--) {
            $sum = ((int) $chars[$i]) + $carry;
            $chars[$i] = (string) ($sum % 10);
            $carry = intdiv($sum, 10);
        }

        $nextDigits = ($carry > 0 ? '1' : '').implode('', $chars);

        return $prefix.$nextDigits.$suffix;
    }
}
