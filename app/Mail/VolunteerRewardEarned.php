<?php

namespace App\Mail;

use App\Models\RaceVolunteer;
use App\Services\VolunteerCredits;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Tells a volunteer the hours recorded for them at a race, and what they earned. */
class VolunteerRewardEarned extends Mailable
{
    /** @param  bool  $changed  they were told different hours before */
    public function __construct(public RaceVolunteer $volunteer, public bool $changed = false) {}

    public function envelope(): Envelope
    {
        $race = $this->volunteer->race->name;

        return new Envelope(subject: match (true) {
            $this->changed                     => "Your volunteer hours for {$race} were corrected",
            $this->volunteer->reward !== null  => "You earned a reward for volunteering at {$race}",
            default                            => "Your volunteer hours for {$race}",
        });
    }

    public function content(): Content
    {
        $credits = VolunteerCredits::forApplication($this->volunteer->application);
        $hours   = $this->volunteer->hours;

        return new Content(
            view: 'emails.volunteer.reward',
            text: 'emails.volunteer.reward_text',
            with: [
                'hours'   => $hours . ' ' . ($hours == 1 ? 'hour' : 'hours'),
                'reward'  => $this->volunteer->rewardLabel(),
                'useBy'   => $credits->at($this->volunteer)['expires_on'] ?? null,
                'account' => (bool) $this->volunteer->application->user_id,
            ],
        );
    }
}
