<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Carbon\CarbonInterface;
use Database\Factories\ChargeFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

class Charge extends Model
{
    /** @use HasFactory<ChargeFactory> */
    use BelongsToWorkspace, HasFactory, HasUlids;

    protected $fillable = [
        'workspace_id',
        'purchase_id',
        'sequence',
        'amount_minor',
        'currency',
        'due_date',
        'period_start',
        'period_end',
        'paid_at',
        'paid_by',
        'voided_at',
        'notes',
        'invoice_number',
        'invoice_number_set_at',
    ];

    protected $attributes = [
        'sequence' => 0,
    ];

    protected static function booted(): void
    {
        static::saving(function (Charge $charge): void {
            if ($charge->isDirty('invoice_number') && ! $charge->isDirty('invoice_number_set_at')) {
                $charge->invoice_number_set_at = filled($charge->invoice_number) ? now() : null;
            }
        });
    }

    protected function casts(): array
    {
        return [
            'sequence' => 'integer',
            'amount_minor' => 'integer',
            'due_date' => 'date',
            'period_start' => 'date',
            'period_end' => 'date',
            'paid_at' => 'datetime',
            'voided_at' => 'datetime',
            'invoice_number_set_at' => 'datetime',
        ];
    }

    /**
     * @param  Builder<Charge>  $query
     * @return Builder<Charge>
     */
    public function scopeUnpaid(Builder $query): Builder
    {
        return $query->whereNull('paid_at');
    }

    /**
     * @param  Builder<Charge>  $query
     * @return Builder<Charge>
     */
    public function scopePaid(Builder $query): Builder
    {
        return $query->whereNotNull('paid_at');
    }

    /**
     * @param  Builder<Charge>  $query
     * @return Builder<Charge>
     */
    public function scopeNotVoid(Builder $query): Builder
    {
        return $query->whereNull('voided_at');
    }

    /**
     * @param  Builder<Charge>  $query
     * @return Builder<Charge>
     */
    public function scopeOverdue(Builder $query, Workspace $workspace): Builder
    {
        return $query->unpaid()
            ->notVoid()
            ->whereDate('due_date', '<', $workspace->today()->toDateString());
    }

    /**
     * @param  Builder<Charge>  $query
     * @return Builder<Charge>
     */
    public function scopeOutstanding(Builder $query, Workspace $workspace): Builder
    {
        return $query->unpaid()
            ->notVoid()
            ->whereDate('due_date', '<=', $workspace->today()->toDateString());
    }

    /**
     * @param  Builder<Charge>  $query
     * @return Builder<Charge>
     */
    public function scopeDueBetween(Builder $query, CarbonInterface|string $start, CarbonInterface|string $end): Builder
    {
        $startDate = $start instanceof CarbonInterface ? $start->toDateString() : Carbon::parse($start)->toDateString();
        $endDate = $end instanceof CarbonInterface ? $end->toDateString() : Carbon::parse($end)->toDateString();

        return $query->unpaid()
            ->notVoid()
            ->whereDate('due_date', '>=', $startDate)
            ->whereDate('due_date', '<=', $endDate);
    }

    /**
     * @return BelongsTo<Purchase, $this>
     */
    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function paidBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paid_by');
    }
}
