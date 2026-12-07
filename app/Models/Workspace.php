<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\WorkspaceFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Storage;

class Workspace extends Model
{
    /** @use HasFactory<WorkspaceFactory> */
    use HasFactory, HasUlids;

    public const string INK_ACCENT = '#18181b';

    protected $fillable = [
        'name',
        'currency',
        'timezone',
        'contact_email',
        'logo_path',
        'brand_color',
        'payment_instructions',
        'payment_link',
        'accepts_payment_links',
        'client_reminders_enabled',
        'client_reminders_enabled_at',
        'digest_enabled',
        'invoice_reminders_enabled',
    ];

    protected $attributes = [
        'currency' => 'USD',
        'timezone' => 'UTC',
        'plan' => 'free',
        'accepts_payment_links' => false,
        'client_reminders_enabled' => false,
        'digest_enabled' => true,
        'invoice_reminders_enabled' => false,
    ];

    protected function casts(): array
    {
        return [
            'plan_expires_at' => 'datetime',
            'accepts_payment_links' => 'boolean',
            'client_reminders_enabled' => 'boolean',
            'client_reminders_enabled_at' => 'datetime',
            'digest_enabled' => 'boolean',
            'invoice_reminders_enabled' => 'boolean',
        ];
    }

    public function effectivePlan(): string
    {
        if ($this->plan === 'pro' && $this->plan_expires_at !== null && CarbonImmutable::parse($this->plan_expires_at)->isFuture()) {
            return 'pro';
        }

        return 'free';
    }

    public function isPro(): bool
    {
        return $this->effectivePlan() === 'pro';
    }

    public function today(): CarbonImmutable
    {
        return CarbonImmutable::now($this->timezone)->startOfDay();
    }

    public function logoUrl(): ?string
    {
        if ($this->logo_path === null || $this->logo_path === '') {
            return null;
        }

        return Storage::disk((string) config('hub.logo_disk', 'public'))->url(ltrim($this->logo_path, '/'));
    }

    public function emailAccentColor(): string
    {
        $color = (string) ($this->brand_color ?? '');

        return preg_match('/^#[0-9a-fA-F]{6}$/', $color) === 1
            ? strtolower($color)
            : self::INK_ACCENT;
    }

    public function emailAccentTextColor(): string
    {
        return self::contrastTextForHex($this->emailAccentColor());
    }

    public static function contrastTextForHex(string $hex): string
    {
        if (preg_match('/^#([0-9a-fA-F]{6})$/', $hex, $matches) !== 1) {
            return '#ffffff';
        }

        $channels = array_map(
            static function (string $pair): float {
                $value = hexdec($pair) / 255;

                return $value <= 0.03928
                    ? $value / 12.92
                    : (($value + 0.055) / 1.055) ** 2.4;
            },
            str_split($matches[1], 2),
        );

        $luminance = (0.2126 * $channels[0]) + (0.7152 * $channels[1]) + (0.0722 * $channels[2]);

        return $luminance > 0.179 ? self::INK_ACCENT : '#ffffff';
    }

    /**
     * @return BelongsToMany<User, $this, WorkspaceUser>
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'workspace_user')
            ->using(WorkspaceUser::class)
            ->withPivot('role')
            ->withTimestamps();
    }

    /**
     * @return HasMany<Client, $this>
     */
    public function clients(): HasMany
    {
        return $this->hasMany(Client::class);
    }

    /**
     * @return HasMany<CatalogItem, $this>
     */
    public function catalogItems(): HasMany
    {
        return $this->hasMany(CatalogItem::class);
    }

    /**
     * @return HasMany<Purchase, $this>
     */
    public function purchases(): HasMany
    {
        return $this->hasMany(Purchase::class);
    }

    /**
     * @return HasMany<Charge, $this>
     */
    public function charges(): HasMany
    {
        return $this->hasMany(Charge::class);
    }

    /**
     * @return HasMany<EmailLog, $this>
     */
    public function emailLogs(): HasMany
    {
        return $this->hasMany(EmailLog::class);
    }

    /**
     * @return HasMany<Activity, $this>
     */
    public function activities(): HasMany
    {
        return $this->hasMany(Activity::class);
    }

    /**
     * @return HasOne<InvoiceSettings, $this>
     */
    public function invoiceSettings(): HasOne
    {
        return $this->hasOne(InvoiceSettings::class);
    }

    /**
     * @return HasMany<Invoice, $this>
     */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }
}
