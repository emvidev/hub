<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Database\Factories\InvoiceFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property Carbon $issued_on
 * @property ?Carbon $due_date
 * @property array{
 *   template?: string,
 *   business_name: string,
 *   business_address: ?string,
 *   business_phone: ?string,
 *   registration_number: ?string,
 *   contact_email?: ?string,
 *   logo_path: ?string,
 *   show_logo: bool,
 *   brand_color: string,
 *   client_name: string,
 *   client_address: ?string,
 *   client_contact_name: ?string,
 *   client_email: ?string,
 *   purchase_title: string,
 *   line_label: string,
 *   amount_minor: int,
 *   currency: string,
 *   payment_instructions: ?string,
 *   payment_link: ?string,
 *   footer_note: ?string,
 * } $snapshot
 */
class Invoice extends Model
{
    /** @use HasFactory<InvoiceFactory> */
    use BelongsToWorkspace, HasFactory, HasUlids;

    public const string STATUS_ISSUED = 'issued';

    public const string STATUS_VOID = 'void';

    protected $fillable = [
        'workspace_id',
        'charge_id',
        'number',
        'issued_on',
        'due_date',
        'snapshot',
        'status',
        'voided_at',
        'sent_at',
        'created_by',
    ];

    protected $attributes = [
        'status' => self::STATUS_ISSUED,
    ];

    protected function casts(): array
    {
        return [
            'issued_on' => 'date',
            'due_date' => 'date',
            'snapshot' => 'array',
            'voided_at' => 'datetime',
            'sent_at' => 'datetime',
        ];
    }

    public function isIssued(): bool
    {
        return $this->status === self::STATUS_ISSUED;
    }

    public function isVoid(): bool
    {
        return $this->status === self::STATUS_VOID;
    }

    /**
     * @return BelongsTo<Charge, $this>
     */
    public function charge(): BelongsTo
    {
        return $this->belongsTo(Charge::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
