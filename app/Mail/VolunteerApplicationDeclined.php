<?php

namespace App\Mail;

use App\Models\VolunteerApplication;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class VolunteerApplicationDeclined extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public VolunteerApplication $application) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'About your RiCON volunteer application');
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.volunteer.declined',
            text: 'emails.volunteer.declined_text',
        );
    }
}
