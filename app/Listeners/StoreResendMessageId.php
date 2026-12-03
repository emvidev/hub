<?php

namespace App\Listeners;

use App\Models\EmailLog;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Str;
use Symfony\Component\Mailer\Header\MetadataHeader;
use Symfony\Component\Mime\Email;

class StoreResendMessageId
{
    public function handle(MessageSent $event): void
    {
        $message = $event->sent->getOriginalMessage();

        if (! $message instanceof Email) {
            return;
        }

        $headers = $message->getHeaders();
        $resendEmailId = $headers->get('X-Resend-Email-ID')?->getBodyAsString();

        if (! is_string($resendEmailId) || trim($resendEmailId) === '') {
            return;
        }

        $emailLogId = null;
        foreach ($headers->all() as $header) {
            if ($header instanceof MetadataHeader && $header->getKey() === 'email_log_id') {
                $emailLogId = $header->getValue();
                break;
            }
        }

        if (! is_string($emailLogId) || trim($emailLogId) === '') {
            return;
        }

        EmailLog::withoutGlobalScope('workspace')
            ->whereKey(trim($emailLogId))
            ->update([
                'provider_message_id' => Str::limit(trim($resendEmailId), 191, ''),
            ]);
    }
}
