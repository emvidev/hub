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

    protected $fillable = [
        'workspace_id',
        'name',
        'company_name',
        'email',
        'phone',
        'address',
        'notes',
        'reminders_enabled',
        'email_bounced_at',
        'archived_at',
    ];

    protected $attributes = [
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

    public function displayName(): string
    {
        return $this->company_name ?: $this->name;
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
