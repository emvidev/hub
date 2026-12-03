<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;
use Spatie\Backup\Notifications\Notifiable;

class BackupNotifiable extends Notifiable
{
    /**
     * @return array<int, string>|string
     */
    public function routeNotificationForMail(?Notification $notification = null): array|string
    {
        $adminEmail = config('hub.admin_email');

        return is_string($adminEmail) && $adminEmail !== '' ? $adminEmail : [];
    }
}
