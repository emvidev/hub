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
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

class Charge extends Model
{
    /** @use HasFactory<ChargeFactory> */
    use BelongsToWorkspace, HasFactory, HasUlids;

    public const KIND_RECURRING = 'recurring';

    public const KIND_FULL = 'full';

    public const KIND_DEPOSIT = 'deposit';

    public const KIND_BALANCE = 'balance';

    public const PAYMENT_METHOD_BANK = 'bank';

    public const PAYMENT_METHOD_LINK = 'link';

    protected $fillable = [
        'workspace_id',
        'purchase_id',
        'sequence',
        'kind',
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
        'payment_method',
        'payment_link',
        'invoice_sent_at',
    ];

    protected $attributes = [
        'sequence' => 0,
        'kind' => self::KIND_RECURRING,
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
            'invoice_sent_at' => 'datetime',
        ];
    }

    /**
     * @return array{instructions: ?string, link: ?string}
     */
    public function paymentDetails(?Workspace $workspace = null): array
    {
        $ws = $workspace ?? $this->workspace;
        $rawInstructions = is_string($ws->payment_instructions) && trim($ws->payment_instructions) !== ''
            ? trim($ws->payment_instructions)
            : null;
        $rawDefaultLink = is_string($ws->payment_link) && str_starts_with(strtolower($ws->payment_link), 'https://')
            ? $ws->payment_link
            : null;

        if ($this->payment_method === self::PAYMENT_METHOD_BANK) {
            return [
                'instructions' => $rawInstructions,
                'link' => null,
            ];
        }

        if ($this->payment_method === self::PAYMENT_METHOD_LINK) {
            $chargeLink = is_string($this->payment_link) && str_starts_with(strtolower($this->payment_link), 'https://')
                ? $this->payment_link
                : null;

            return [
                'instructions' => null,
                'link' => $chargeLink ?? $rawDefaultLink,
            ];
        }

        return [
            'instructions' => $rawInstructions,
            'link' => $rawDefaultLink,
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
            ->whereNotNull('due_date')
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
            ->whereNotNull('due_date')
            ->whereDate('due_date', '<=', $workspace->today()->toDateString());
    }

    /**
     * @param  Builder<Charge>  $query
     * @return Builder<Charge>
     */
    public function scopeAwaitingDelivery(Builder $query): Builder
    {
        return $query->unpaid()
            ->notVoid()
            ->whereNull('due_date');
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
            ->whereNotNull('due_date')
            ->whereDate('due_date', '>=', $startDate)
            ->whereDate('due_date', '<=', $endDate);
    }

    public function kindLabel(): ?string
    {
        return match ($this->kind) {
            self::KIND_DEPOSIT => 'Deposit',
            self::KIND_BALANCE => 'Balance',
            default => null,
        };
    }

    public function isDueOnDelivery(): bool
    {
        return $this->due_date === null;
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

    /**
     * @return HasMany<Invoice, $this>
     */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    /**
     * @return HasOne<Invoice, $this>
     */
    public function issuedInvoice(): HasOne
    {
        return $this->hasOne(Invoice::class)->where('status', Invoice::STATUS_ISSUED);
    }
}
