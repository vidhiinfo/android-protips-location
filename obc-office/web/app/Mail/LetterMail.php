<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** A letter on the leader's letterhead, sent as an HTML email. */
class LetterMail extends Mailable
{
    public function __construct(public array $letter) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->letter['subject'], replyTo: setting('mail_reply_to') ? [new Address(setting('mail_reply_to'))] : []);
    }

    public function content(): Content
    {
        return new Content(view: 'emails.letter', with: $this->letter);
    }
}
