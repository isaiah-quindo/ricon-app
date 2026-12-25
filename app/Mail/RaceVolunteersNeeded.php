<?php

namespace App\Mail;

use App\Models\Race;
use App\Models\VolunteerApplication;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Tells an approved volunteer they can apply to help at a race. */
class RaceVolunteersNeeded extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Race $race, public VolunteerApplication $application) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "We need volunteers for {$this->race->name}");
    }

    public function content(): Content
    {
        return new Content(view: 'emails.volunteer.race_needed', text: 'emails.volunteer.race_needed_text');
    }
}
