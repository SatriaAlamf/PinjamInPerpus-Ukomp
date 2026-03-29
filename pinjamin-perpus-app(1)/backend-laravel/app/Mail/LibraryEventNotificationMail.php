<?php

namespace App\Mail;

use App\Models\Member;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class LibraryEventNotificationMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public string $bodyMessage = '';

    public function __construct(
        public Member $member,
        public string $subjectLine,
        public string $title,
        string $bodyMessage,
        public string $eventType,
        public array $payload = []
    ) {
        $this->bodyMessage = $bodyMessage;
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->subjectLine);
    }

    public function content(): Content
    {
        $bodyMessage = $this->bodyMessage;

        // Backward compatibility for queued jobs serialized before bodyMessage existed.
        if ($bodyMessage === '') {
            $legacyMessage = get_object_vars($this)['message'] ?? null;
            if (is_string($legacyMessage)) {
                $bodyMessage = $legacyMessage;
            }
        }

        return new Content(
            view: 'emails.notifications.library-event',
            with: [
                'member' => $this->member,
                'title' => $this->title,
                'bodyMessage' => $bodyMessage,
                'eventType' => $this->eventType,
                'payload' => $this->payload,
            ]
        );
    }
}
