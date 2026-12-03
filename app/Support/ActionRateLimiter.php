<?php

namespace App\Support;

use Illuminate\Support\Facades\RateLimiter;

class ActionRateLimiter
{
    public const int DECAY_SECONDS = 3600;

    public static function hitOrFail(string $action, string|int $key, int $maxAttempts): ?int
    {
        $limiterKey = "{$action}:{$key}";

        if (RateLimiter::tooManyAttempts($limiterKey, $maxAttempts)) {
            return RateLimiter::availableIn($limiterKey);
        }

        RateLimiter::hit($limiterKey, self::DECAY_SECONDS);

        return null;
    }

    public static function minutesRemaining(int $seconds): int
    {
        return max(1, (int) ceil($seconds / 60));
    }
}
