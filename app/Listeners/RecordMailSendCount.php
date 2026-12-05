<?php

namespace App\Listeners;

use App\Mail\ResendLimitWarningMail;
use App\Models\MailSendCount;
use Carbon\CarbonImmutable;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mime\Email;
use Throwable;

class RecordMailSendCount
{
    public function handle(MessageSent $event): void
    {
        try {
            $nowUtc = CarbonImmutable::now('UTC');
            $todayDate = $nowUtc->toDateString();

            DB::table('mail_send_counts')->upsert(
                [
                    'date' => $todayDate,
                    'sent' => 1,
                    'created_at' => $nowUtc,
                    'updated_at' => $nowUtc,
                ],
                ['date'],
                [
                    'sent' => DB::raw('sent + 1'),
                    'updated_at' => $nowUtc,
                ]
            );

            $message = $event->sent->getOriginalMessage();
            if ($message instanceof Email && $message->getHeaders()->has('X-Hub-Resend-Warning')) {
                return;
            }

            $adminEmail = config('hub.admin_email');
            if (! is_string($adminEmail) || $adminEmail === '') {
                return;
            }

            $dailyLimit = max(1, (int) config('hub.resend_plan.daily_limit', 100));
            $monthlyLimit = max(1, (int) config('hub.resend_plan.monthly_limit', 3000));

            $todaySent = (int) MailSendCount::query()->whereDate('date', $todayDate)->value('sent');
            if ($todaySent >= (int) ceil($dailyLimit * 0.80)) {
                $dailyCacheKey = "resend-warning:daily:{$todayDate}";
                if (Cache::add($dailyCacheKey, true, $nowUtc->endOfDay())) {
                    Mail::to($adminEmail)->send(new ResendLimitWarningMail('daily', $todaySent, $dailyLimit));
                }
            }

            $monthStart = $nowUtc->startOfMonth()->toDateString();
            $monthSent = (int) MailSendCount::query()
                ->whereDate('date', '>=', $monthStart)
                ->whereDate('date', '<=', $todayDate)
                ->sum('sent');
            $projectedMonth = (int) round(($monthSent / max(1, $nowUtc->day)) * $nowUtc->daysInMonth);

            if ($projectedMonth >= (int) ceil($monthlyLimit * 0.90)) {
                $monthlyCacheKey = "resend-warning:monthly:{$todayDate}";
                if (Cache::add($monthlyCacheKey, true, $nowUtc->endOfDay())) {
                    Mail::to($adminEmail)->send(new ResendLimitWarningMail('monthly', $projectedMonth, $monthlyLimit, $monthSent));
                }
            }
        } catch (Throwable $e) {
            report($e);
        }
    }
}
