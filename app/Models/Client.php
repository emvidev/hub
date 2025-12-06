<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Client extends Model
{
    use HasFactory, HasUlids;

    protected $fillable = [
        'name',
        'email',
        'phone',
        'address',
    ];

    public function websites(): HasMany
    {
        return $this->hasMany(Website::class);
    }
}
