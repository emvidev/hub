<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Database\Factories\ActivityFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * @property array<string, mixed>|null $properties
 */
class Activity extends Model
{
    /** @use HasFactory<ActivityFactory> */
    use BelongsToWorkspace, HasFactory, HasUlids;

    public const UPDATED_AT = null;

    protected $fillable = [
        'workspace_id',
        'subject_type',
        'subject_id',
        'actor_id',
        'event',
        'properties',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'properties' => 'array',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    public function label(): string
    {
        $props = $this->properties;
        if (in_array($this->event, ['invoice.sent', 'purchase.delivered'], true) && is_array($props) && is_string($props['message'] ?? null)) {
            return $props['message'];
        }

        return match ($this->event) {
            'charge.invoice_number_set' => __('Invoice number updated'),
            'charge.marked_paid', 'charge.paid' => __('Payment marked received'),
            'charge.marked_unpaid', 'charge.unpaid' => __('Payment marked unpaid'),
            'charge.generated' => __('Payment scheduled'),
            'charge.voided' => __('Payment voided'),
            'charge.removed' => __('Payment removed'),
            'purchase.created' => __('Purchase created'),
            'purchase.updated' => __('Purchase updated'),
            'purchase.paused' => __('Purchase paused'),
            'purchase.resumed' => __('Purchase resumed'),
            'purchase.cancelled' => __('Purchase cancelled'),
            'purchase.ended' => __('Purchase ended'),
            'purchase.work_status_changed' => __('Work status updated'),
            'purchase.delivered' => __('Work delivered'),
            'purchase.reminders_toggled' => __('Reminders updated'),
            'invoice_settings.enabled' => __('Hub invoices turned on'),
            'invoice_settings.payment_details_updated' => __('Payment details updated'),
            'invoice_settings.saved_payment_link_removed' => __('Saved payment link removed'),
            'plan.upgrade_requested' => __('Upgrade to Pro requested'),
            'plan.pro_activated' => is_array($props) && is_string($props['pro_until'] ?? null)
                ? __('Pro activated until :date (DOKU)', ['date' => $props['pro_until']])
                : __('Pro activated (DOKU)'),
            'plan.changed' => is_array($props) && is_string($props['plan'] ?? null)
                ? __('Plan updated to :plan', ['plan' => ucfirst($props['plan'])])
                : __('Plan updated'),
            'plan.changed_by_support' => __('Plan changed by Hub support'),
            'invoice.issued' => is_array($props) && is_string($props['number'] ?? null)
                ? __('Invoice :number issued', ['number' => $props['number']])
                : __('Invoice issued'),
            'invoice.voided' => is_array($props) && is_string($props['number'] ?? null)
                ? __('Invoice :number voided', ['number' => $props['number']])
                : __('Invoice voided'),
            'invoice.sent' => is_array($props) && is_string($props['number'] ?? null) && is_string($props['recipient'] ?? null)
                ? __('Invoice :number sent to :recipient', ['number' => $props['number'], 'recipient' => $props['recipient']])
                : __('Invoice sent'),
            'email.sent' => __('Reminder email sent'),
            'email.bounced' => __('Email bounced'),
            'email.complained' => __('Email marked as spam'),
            'user.social_linked' => __('Sign-in method connected'),
            'user.social_unlinked' => __('Sign-in method disconnected'),
            'user.password_set' => __('Password set'),
            default => __(ucfirst(str_replace(['.', '_'], ' ', $this->event))),
        };
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
