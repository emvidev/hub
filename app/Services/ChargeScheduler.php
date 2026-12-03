<?php

namespace App\Services;

use App\Models\Purchase;
use Carbon\CarbonImmutable;

class ChargeScheduler
{
    /**
     * Compute all charge dates for a purchase up to the given horizon (inclusive).
     *
     * @return list<array{sequence: int, due_date: CarbonImmutable, period_start: ?CarbonImmutable, period_end: ?CarbonImmutable}>
     */
    public function scheduleFor(
        Purchase $purchase,
        CarbonImmutable $horizon,
        ?CarbonImmutable $oneTimeDueDate = null,
        int $startSequence = 0,
    ): array {
        $timezone = $purchase->workspace->timezone;

        if ($purchase->type === 'one_time') {
            $dueDate = $oneTimeDueDate ?? $purchase->workspace->today()->addDays(14);

            return [[
                'sequence' => 0,
                'due_date' => $dueDate->startOfDay(),
                'period_start' => null,
                'period_end' => null,
            ]];
        }

        if ($purchase->anchor_date === null || ! in_array($purchase->status, ['active', 'paused'], true)) {
            return [];
        }

        $anchor = CarbonImmutable::parse($purchase->anchor_date, $timezone)->startOfDay();
        $horizonDay = $horizon->startOfDay();
        $endDate = $purchase->end_date !== null
            ? CarbonImmutable::parse($purchase->end_date, $timezone)->startOfDay()
            : null;

        $pausedDay = $purchase->paused_at !== null
            ? CarbonImmutable::parse($purchase->paused_at)->timezone($timezone)->startOfDay()
            : null;
        $resumedDay = $purchase->resumed_at !== null
            ? CarbonImmutable::parse($purchase->resumed_at)->timezone($timezone)->startOfDay()
            : null;

        $results = [];
        $sequence = max(0, $startSequence);

        while (true) {
            $dueDate = $this->dueDateForSequence($anchor, (string) $purchase->frequency, $sequence);

            if ($dueDate->gt($horizonDay)) {
                break;
            }

            if ($endDate !== null && $dueDate->gt($endDate)) {
                break;
            }

            if ($purchase->status === 'paused' && $pausedDay !== null && $dueDate->gte($pausedDay)) {
                break;
            }

            if ($pausedDay !== null && $resumedDay !== null && $dueDate->gte($pausedDay) && $dueDate->lt($resumedDay)) {
                $sequence++;

                continue;
            }

            $nextDueDate = $this->dueDateForSequence($anchor, (string) $purchase->frequency, $sequence + 1);

            $results[] = [
                'sequence' => $sequence,
                'due_date' => $dueDate,
                'period_start' => $dueDate,
                'period_end' => $nextDueDate->subDay(),
            ];

            $sequence++;
        }

        return $results;
    }

    private function dueDateForSequence(CarbonImmutable $anchor, string $frequency, int $sequence): CarbonImmutable
    {
        return $frequency === 'yearly'
            ? $anchor->addYearsNoOverflow($sequence)
            : $anchor->addMonthsNoOverflow($sequence);
    }
}
