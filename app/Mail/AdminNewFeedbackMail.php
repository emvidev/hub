<?php

namespace App\Mail;

use App\Models\Feedback;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class AdminNewFeedbackMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly int $feedbackId,
        public readonly string $feedbackType,
        public readonly string $feedbackTitle,
        public readonly string $feedbackDescription,
        public readonly string $workspaceName,
        public readonly string $submitterEmail,
        public readonly ?string $pageUrl,
        public readonly int $attachmentCount,
    ) {}

    public static function fromFeedback(Feedback $feedback, string $workspaceName, string $submitterEmail, int $attachmentCount): self
    {
        return new self(
            feedbackId: (int) $feedback->id,
            feedbackType: $feedback->type,
            feedbackTitle: $feedback->title,
            feedbackDescription: $feedback->description,
            workspaceName: $workspaceName,
            submitterEmail: $submitterEmail,
            pageUrl: $feedback->page_url,
            attachmentCount: $attachmentCount,
        );
    }

    public function envelope(): Envelope
    {
        $prefix = $this->feedbackType === Feedback::TYPE_BUG ? __('Bug report') : __('Feature request');

        return new Envelope(
            subject: "[Hub {$prefix}] {$this->feedbackTitle}",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.admin-new-feedback',
            text: 'mail.admin-new-feedback-text',
        );
    }
}
