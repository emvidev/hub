<?php

namespace App\Jobs;

use App\Actions\DeleteAccount;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class DeleteAccountJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $userId) {}

    public function handle(DeleteAccount $deleter): void
    {
        $user = User::query()->find($this->userId);

        if ($user === null) {
            return;
        }

        $deleter->handle($user);
    }
}
