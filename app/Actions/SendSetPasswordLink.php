<?php

namespace App\Actions;

use App\Mail\SetPasswordLinkMail;
use App\Models\User;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Support\Facades\Mail;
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
            /** @var PasswordBroker $broker */
            $broker = Password::broker();

            if ($broker->getRepository()->recentlyCreatedToken($user)) {
                return [
                    'ok' => false,
                    'message' => __('Please wait a minute before asking for another link.'),
                ];
            }

            $token = $broker->createToken($user);
            $expireMinutes = (int) config('auth.passwords.users.expire', 60);
            $url = route('password.set', ['token' => $token]);

            try {
                Mail::to($user->email)->send(new SetPasswordLinkMail($url, $expireMinutes));
            } catch (Throwable $e) {
                $broker->deleteToken($user);
                throw $e;
            }
        } catch (Throwable $e) {
            report($e);

            return [
                'ok' => false,
                'message' => __("We couldn't send the link. Please try again or contact support@emvi.dev."),
            ];
        }

        return [
            'ok' => true,
            'message' => __('We sent a link to :email so you can set a password.', ['email' => $user->email]),
        ];
    }
}
