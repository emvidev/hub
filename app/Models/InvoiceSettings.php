<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Database\Factories\InvoiceSettingsFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InvoiceSettings extends Model
{
    /** @use HasFactory<InvoiceSettingsFactory> */
    use BelongsToWorkspace, HasFactory, HasUlids;

    public const string CONSENT_VERSION = '2026-12-04';

    public const string FORMAT_PREFIX_SEQ = 'prefix_seq';

    public const string FORMAT_PREFIX_YEAR_SEQ = 'prefix_year_seq';

    public const string FORMAT_PREFIX_YEARMONTH_SEQ = 'prefix_yearmonth_seq';

    public const string RESET_NEVER = 'never';

    public const string RESET_YEARLY = 'yearly';

    public const string RESET_MONTHLY = 'monthly';

    public const string TEMPLATE_CLASSIC = 'classic';

    public const string TEMPLATE_PAYMENT_FIRST = 'payment_first';

    public const string TEMPLATE_MINIMAL = 'minimal';

    /** @var list<string> */
    public const array TEMPLATES = [
        self::TEMPLATE_CLASSIC,
        self::TEMPLATE_PAYMENT_FIRST,
        self::TEMPLATE_MINIMAL,
    ];

    protected $fillable = [
        'workspace_id',
        'enabled',
        'template',
        'consent_accepted_at',
        'consent_version',
        'consent_accepted_by',
        'prefix',
        'number_format',
        'sequence_padding',
        'sequence_reset',
        'next_sequence',
        'sequence_period',
        'business_name',
        'business_address',
        'business_phone',
        'registration_number',
        'footer_note',
        'show_logo',
    ];

    protected $attributes = [
        'enabled' => false,
        'template' => self::TEMPLATE_PAYMENT_FIRST,
        'prefix' => 'INV-',
        'number_format' => self::FORMAT_PREFIX_YEAR_SEQ,
        'sequence_padding' => 4,
        'sequence_reset' => self::RESET_YEARLY,
        'next_sequence' => 1,
        'show_logo' => true,
    ];

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'consent_accepted_at' => 'datetime',
            'sequence_padding' => 'integer',
            'next_sequence' => 'integer',
            'show_logo' => 'boolean',
        ];
    }

    public static function forWorkspace(Workspace $workspace): self
    {
        return self::withoutGlobalScope('workspace')->firstOrCreate(
            ['workspace_id' => $workspace->id],
            [
                'enabled' => false,
                'template' => self::TEMPLATE_PAYMENT_FIRST,
                'prefix' => 'INV-',
                'number_format' => self::FORMAT_PREFIX_YEAR_SEQ,
                'sequence_padding' => 4,
                'sequence_reset' => self::RESET_YEARLY,
                'next_sequence' => 1,
                'show_logo' => true,
            ],
        );
    }

    public function needsConsent(): bool
    {
        return $this->consent_accepted_at === null
            || $this->consent_version !== self::CONSENT_VERSION;
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function consentAcceptedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'consent_accepted_by');
    }
}
