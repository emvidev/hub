<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Database\Factories\CatalogItemFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CatalogItem extends Model
{
    /** @use HasFactory<CatalogItemFactory> */
    use BelongsToWorkspace, HasFactory, HasUlids;

    protected $fillable = [
        'workspace_id',
        'name',
        'description',
        'default_price_minor',
        'default_type',
        'default_frequency',
        'archived_at',
    ];

    protected $attributes = [
        'default_price_minor' => 0,
        'default_type' => 'one_time',
    ];

    protected function casts(): array
    {
        return [
            'default_price_minor' => 'integer',
            'archived_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<Purchase, $this>
     */
    public function purchases(): HasMany
    {
        return $this->hasMany(Purchase::class);
    }
}
