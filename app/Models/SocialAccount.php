<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SocialAccount extends Model
{
    /** @use HasFactory<Factory<self>> */
    use HasFactory;

    public const PROVIDER_GOOGLE = 'google';

    public const PROVIDER_APPLE = 'apple';

    /** @var list<string> */
    public const PROVIDERS = [
        self::PROVIDER_GOOGLE,
        self::PROVIDER_APPLE,
    ];

    protected $fillable = [
        'user_id',
        'provider',
        'provider_user_id',
        'email',
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
