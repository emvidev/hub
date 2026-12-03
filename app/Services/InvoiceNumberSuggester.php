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
            ->orderByDesc('updated_at')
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
        $next = (string) ((int) $digits + 1);
        $padded = str_pad($next, strlen($digits), '0', STR_PAD_LEFT);

        return $prefix.$padded.$suffix;
    }
}
