<?php

use App\Support\Currency;

it('formats IDR without trailing zero decimals while keeping non-zero fractions and USD cents', function () {
    expect(Currency::fractionDigits('IDR'))->toBe(2);
    expect(Currency::format(117121700, 'IDR', 'en_US'))->not->toContain('.00');
    expect(Currency::format(117121700, 'IDR', 'en_US'))->toContain('1,171,217');
    expect(Currency::format(117121750, 'IDR', 'en_US'))->toContain('1,171,217.50');
    expect(Currency::format(10000, 'USD', 'en_US'))->toBe('$100.00');
});
