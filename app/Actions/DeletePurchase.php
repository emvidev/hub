<?php

namespace App\Actions;

use App\Models\Purchase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DeletePurchase
{
    public function handle(Purchase $purchase): void
    {
        if ($purchase->charges()->paid()->exists()) {
            throw ValidationException::withMessages([
                'delete' => __('Purchases with paid charges cannot be deleted. Cancel or end the purchase instead.'),
            ]);
        }

        DB::transaction(function () use ($purchase): void {
            $purchase->activities()->delete();
            $purchase->delete();
        });
    }
}
