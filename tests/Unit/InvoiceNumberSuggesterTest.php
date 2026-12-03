<?php

use App\Services\InvoiceNumberSuggester;

it('increments the last run of digits while preserving zero padding and handles edge cases', function () {
    $suggester = new InvoiceNumberSuggester;

    expect($suggester->increment('2026-041'))->toBe('2026-042');
    expect($suggester->increment('INV-0099'))->toBe('INV-0100');
    expect($suggester->increment('099'))->toBe('100');
    expect($suggester->increment('INV-99999999999999999999'))->toBe('INV-100000000000000000000');
    expect($suggester->increment('INV-009-A'))->toBe('INV-010-A');
    expect($suggester->increment('NO-DIGITS'))->toBeNull();
    expect($suggester->increment(''))->toBeNull();
    expect($suggester->increment(null))->toBeNull();
});
