<?php

namespace App\Mail;

use App\Models\VolunteerApplication;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class VolunteerApplicationApproved extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public VolunteerApplication $application) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "You're now a RiCON volunteer");
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.volunteer.approved',
            text: 'emails.volunteer.approved_text',
        );
    }
}
