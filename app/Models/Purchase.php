<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Database\Factories\PurchaseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class Purchase extends Model
{
    /** @use HasFactory<PurchaseFactory> */
    use BelongsToWorkspace, HasFactory, HasUlids;

    public const TERMS_FULL = 'full';

    public const TERMS_DEPOSIT = 'deposit';

    public const WORK_NOT_STARTED = 'not_started';

    public const WORK_IN_PROGRESS = 'in_progress';

    public const WORK_DELIVERED = 'delivered';

    protected $fillable = [
        'workspace_id',
        'client_id',
        'catalog_item_id',
        'title',
        'description',
        'type',
        'payment_terms',
        'amount_minor',
        'currency',
        'status',
        'work_status',
        'deadline',
        'frequency',
        'anchor_date',
        'end_date',
        'paused_at',
        'resumed_at',
        'cancelled_at',
        'client_reminders_enabled',
        'auto_invoice',
        'internal_notes',
        'created_by',
    ];

    protected $attributes = [
        'status' => 'active',
        'client_reminders_enabled' => true,
        'auto_invoice' => true,
    ];

    protected function casts(): array
    {
        return [
            'amount_minor' => 'integer',
            'deadline' => 'date',
            'anchor_date' => 'date',
            'end_date' => 'date',
            'paused_at' => 'datetime',
            'resumed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'client_reminders_enabled' => 'boolean',
            'auto_invoice' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Client, $this>
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /**
     * @return BelongsTo<CatalogItem, $this>
     */
    public function catalogItem(): BelongsTo
    {
        return $this->belongsTo(CatalogItem::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return HasMany<Charge, $this>
     */
    public function charges(): HasMany
    {
        return $this->hasMany(Charge::class)->orderBy('sequence');
    }

    /**
     * @return MorphMany<Activity, $this>
     */
    public function activities(): MorphMany
    {
        return $this->morphMany(Activity::class, 'subject')->orderByDesc('created_at');
    }

    /**
     * @return HasManyThrough<EmailLog, Charge, $this>
     */
    public function emailLogs(): HasManyThrough
    {
        return $this->hasManyThrough(EmailLog::class, Charge::class)->latest('sent_at');
    }
}
