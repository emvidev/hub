<?php

namespace App\Mail;

use App\Models\Workspace;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class WorkspaceExportReadyMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly Workspace $workspace,
        public readonly string $downloadUrl,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: __(':workspace data export is ready', ['workspace' => $this->workspace->name]),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.workspace-export-ready',
            text: 'mail.workspace-export-ready-text',
        );
    }
}
