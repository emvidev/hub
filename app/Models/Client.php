<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Database\Factories\ClientFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

class Client extends Model
{
    /** @use HasFactory<ClientFactory> */
    use BelongsToWorkspace, HasFactory, HasUlids;

    public const TYPE_BUSINESS = 'business';

    public const TYPE_INDIVIDUAL = 'individual';

    /** @var list<string> */
    public const TYPES = [
        self::TYPE_BUSINESS,
        self::TYPE_INDIVIDUAL,
    ];

    protected $fillable = [
        'workspace_id',
        'type',
        'name',
        'legal_name',
        'tax_id',
        'address',
        'billing_address',
        'contact_name',
        'contact_role',
        'email',
        'phone',
        'notes',
        'reminders_enabled',
        'email_bounced_at',
        'archived_at',
    ];

    protected $attributes = [
        'type' => self::TYPE_BUSINESS,
        'reminders_enabled' => true,
    ];

    protected function casts(): array
    {
        return [
            'reminders_enabled' => 'boolean',
            'email_bounced_at' => 'datetime',
            'archived_at' => 'datetime',
        ];
    }

    public function isBusiness(): bool
    {
        return $this->type !== self::TYPE_INDIVIDUAL;
    }

    public function displayName(): string
    {
        return $this->name;
    }

    public function greetingName(): string
    {
        if ($this->isBusiness() && is_string($this->contact_name) && $this->contact_name !== '') {
            return $this->contact_name;
        }

        return $this->name;
    }

    public function billingAddress(): ?string
    {
        return is_string($this->billing_address) && $this->billing_address !== ''
            ? $this->billing_address
            : $this->address;
    }

    public function secondaryLabel(): ?string
    {
        if ($this->isBusiness()) {
            return is_string($this->contact_name) && $this->contact_name !== '' ? $this->contact_name : null;
        }

        return is_string($this->email) && $this->email !== '' ? $this->email : null;
    }

    /**
     * @return HasMany<Purchase, $this>
     */
    public function purchases(): HasMany
    {
        return $this->hasMany(Purchase::class);
    }

    /**
     * @return HasManyThrough<Charge, Purchase, $this>
     */
    public function charges(): HasManyThrough
    {
        return $this->hasManyThrough(Charge::class, Purchase::class);
    }
}
