<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\WorkspaceFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Workspace extends Model
{
    /** @use HasFactory<WorkspaceFactory> */
    use HasFactory, HasUlids;

    protected $fillable = [
        'name',
        'currency',
        'timezone',
        'contact_email',
        'logo_path',
        'payment_instructions',
        'payment_link',
        'plan',
        'client_reminders_enabled',
        'client_reminders_enabled_at',
        'digest_enabled',
        'invoice_reminders_enabled',
    ];

    protected $attributes = [
        'currency' => 'USD',
        'timezone' => 'UTC',
        'plan' => 'free',
        'client_reminders_enabled' => false,
        'digest_enabled' => true,
        'invoice_reminders_enabled' => false,
    ];

    protected function casts(): array
    {
        return [
            'client_reminders_enabled' => 'boolean',
            'client_reminders_enabled_at' => 'datetime',
            'digest_enabled' => 'boolean',
            'invoice_reminders_enabled' => 'boolean',
        ];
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

        return rtrim((string) config('app.url'), '/').'/storage/'.ltrim($this->logo_path, '/');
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
}
