<?php

namespace App\Mail;

use App\Services\RunnerAccountLink;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** A new account link, for someone whose old one expired. */
class RunnerAccountInvite extends Mailable
{
    public function __construct(public string $email) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Your RiCON account link');
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.registration.account',
            text: 'emails.registration.account_text',
            with: ['account' => RunnerAccountLink::button($this->email), 'days' => RunnerAccountLink::DAYS],
        );
    }
}
