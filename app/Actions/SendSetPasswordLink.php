<?php

namespace App\Actions;

use App\Models\User;
use Illuminate\Support\Facades\Password;
use Throwable;

class SendSetPasswordLink
{
    /**
     * @return array{ok: bool, message: string}
     */
    public function handle(User $user): array
    {
        try {
            $status = Password::sendResetLink(['email' => $user->email]);
        } catch (Throwable $e) {
            report($e);

            return [
                'ok' => false,
                'message' => __("We couldn't send the link. Please try again or contact support@emvi.dev."),
            ];
        }

        return match ($status) {
            Password::RESET_LINK_SENT => [
                'ok' => true,
                'message' => __('We sent a link to :email so you can set a password.', ['email' => $user->email]),
            ],
            Password::RESET_THROTTLED => [
                'ok' => false,
                'message' => __('Please wait a minute before asking for another link.'),
            ],
            default => [
                'ok' => false,
                'message' => __("We couldn't send the link. Please try again or contact support@emvi.dev."),
            ],
        };
    }
}
