<?php

namespace App\Mail;

use App\Enums\RaceVolunteerStatus;
use App\Models\RaceVolunteer;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Tells a volunteer their role and times at a race, or that they're on the waitlist. */
class RaceVolunteerPlaced extends Mailable
{
    use Queueable, SerializesModels;

    public bool $waitlisted;

    /** @param  bool  $changed  they were told something else before */
    public function __construct(public RaceVolunteer $volunteer, public bool $changed = false)
    {
        $this->waitlisted = $volunteer->status === RaceVolunteerStatus::Waitlisted;
    }

    public function envelope(): Envelope
    {
        $race = $this->volunteer->race->name;

        return new Envelope(subject: match (true) {
            $this->waitlisted => "You're on the volunteer waitlist for {$race}",
            $this->changed    => "Your volunteer assignment for {$race} changed",
            default           => "Your volunteer role for {$race}",
        });
    }

    public function content(): Content
    {
        return new Content(view: 'emails.volunteer.race_placed', text: 'emails.volunteer.race_placed_text');
    }
}
