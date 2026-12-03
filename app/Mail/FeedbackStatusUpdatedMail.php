<?php

namespace App\Mail;

use App\Models\Feedback;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class FeedbackStatusUpdatedMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly string $feedbackTitle,
        public readonly string $feedbackType,
        public readonly string $newStatus,
        public readonly ?string $adminNote,
    ) {}

    public static function fromFeedback(Feedback $feedback): self
    {
        return new self(
            feedbackTitle: $feedback->title,
            feedbackType: $feedback->type,
            newStatus: $feedback->status,
            adminNote: $feedback->admin_note,
        );
    }

    public function envelope(): Envelope
    {
        $statusLabel = match ($this->newStatus) {
            Feedback::STATUS_PLANNED => __('Planned'),
            Feedback::STATUS_RELEASED => __('Released'),
            Feedback::STATUS_DECLINED => __('Declined'),
            default => ucfirst(str_replace('_', ' ', $this->newStatus)),
        };

        return new Envelope(
            subject: __('Update on your Hub feedback: :status', ['status' => $statusLabel]),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.feedback-status-updated',
            text: 'mail.feedback-status-updated-text',
        );
    }
}
