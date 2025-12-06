<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Service extends Model
{
    use HasFactory, HasUlids;

    protected $fillable = [
        'name',
        'service_category',
        'type',
    ];

    public function plans(): HasMany
    {
        return $this->hasMany(Plan::class);
    }

    public function websites(): BelongsToMany
    {
        return $this->belongsToMany(Website::class, 'website_services')
            ->withPivot('start_date', 'end_date')
            ->withTimestamps();
    }
}
