<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Database\Factories\FeedbackFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Feedback extends Model
{
    /** @use HasFactory<FeedbackFactory> */
    use BelongsToWorkspace, HasFactory;

    public const TYPE_BUG = 'bug';

    public const TYPE_FEATURE = 'feature';

    public const STATUS_NEW = 'new';

    public const STATUS_UNDER_REVIEW = 'under_review';

    public const STATUS_PLANNED = 'planned';

    public const STATUS_RELEASED = 'released';

    public const STATUS_DECLINED = 'declined';

    public const STATUS_DUPLICATE = 'duplicate';

    /** @var list<string> */
    public const STATUSES = [
        self::STATUS_NEW,
        self::STATUS_UNDER_REVIEW,
        self::STATUS_PLANNED,
        self::STATUS_RELEASED,
        self::STATUS_DECLINED,
        self::STATUS_DUPLICATE,
    ];

    /** @var list<string> */
    public const NOTIFIABLE_STATUSES = [
        self::STATUS_PLANNED,
        self::STATUS_RELEASED,
        self::STATUS_DECLINED,
    ];

    protected $table = 'feedback';

    protected $fillable = [
        'workspace_id',
        'user_id',
        'type',
        'title',
        'description',
        'status',
        'page_url',
        'user_agent',
        'app_version',
        'feature_consent_accepted_at',
        'feature_consent_version',
        'admin_note',
        'duplicate_of_id',
        'status_changed_at',
    ];

    protected function casts(): array
    {
        return [
            'feature_consent_accepted_at' => 'datetime',
            'status_changed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<FeedbackAttachment, $this>
     */
    public function attachments(): HasMany
    {
        return $this->hasMany(FeedbackAttachment::class);
    }

    /**
     * @return BelongsTo<Feedback, $this>
     */
    public function duplicateOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'duplicate_of_id')->withoutGlobalScope('workspace');
    }

    /**
     * @return HasMany<Feedback, $this>
     */
    public function duplicates(): HasMany
    {
        return $this->hasMany(self::class, 'duplicate_of_id')->withoutGlobalScope('workspace');
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_NEW => __('New'),
            self::STATUS_UNDER_REVIEW => __('Under review'),
            self::STATUS_PLANNED => __('Planned'),
            self::STATUS_RELEASED => __('Released'),
            self::STATUS_DECLINED => __('Declined'),
            self::STATUS_DUPLICATE => __('Duplicate'),
            default => ucfirst(str_replace('_', ' ', $this->status)),
        };
    }

    public function typeLabel(): string
    {
        return $this->type === self::TYPE_BUG ? __('Bug report') : __('Feature request');
    }
}
