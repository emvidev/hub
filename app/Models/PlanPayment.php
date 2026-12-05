<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlanPayment extends Model
{
    use HasUlids;

    public const string STATUS_PENDING = 'pending';

    public const string STATUS_PAID = 'paid';

    public const string STATUS_FAILED = 'failed';

    public const string STATUS_EXPIRED = 'expired';

    protected $fillable = [
        'workspace_id',
        'user_id',
        'workspace_name',
        'payer_name',
        'payer_email',
        'order_number',
        'months',
        'amount_idr',
        'status',
        'payment_url',
        'expires_at',
        'paid_at',
        'payment_channel',
        'pro_until',
    ];

    protected function casts(): array
    {
        return [
            'months' => 'integer',
            'amount_idr' => 'integer',
            'expires_at' => 'datetime',
            'paid_at' => 'datetime',
            'pro_until' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Workspace, $this>
     */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
