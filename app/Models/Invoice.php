<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Invoice extends Model
{
    use HasFactory, HasUlids;

    protected $fillable = [
        'prefix',
        'number',
        'currency',
        'website_id',
        'type',
        'due_date',
        'client_meta',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'due_date' => 'datetime',
            'client_meta' => 'array',
        ];
    }

    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class);
    }
}
