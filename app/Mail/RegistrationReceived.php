<?php

namespace App\Mail;

use App\Models\Race;
use App\Models\RegistrationGroup;
use App\Services\RunnerAccountLink;
use App\Services\VolunteerCredits;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Collection;

/** Sent once to each email address in a submission. */
class RegistrationReceived extends Mailable
{
    /**
     * @param  Collection  $entries  the registrations that use this address, none for an organizer who isn't running
     * @param  ?RegistrationGroup  $organized  set only when this address booked the group
     */
    public function __construct(
        public Race $race,
        public string $email,
        public Collection $entries,
        public ?RegistrationGroup $organized = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "We received your registration for {$this->race->name}");
    }

    public function content(): Content
    {
        $names   = $this->entries->pluck('first_name')->unique();
        $details = ['Race' => $this->race->name, 'Date' => $this->race->dateLabel()];

        foreach ($this->entries as $entry) {
            $details["{$entry->first_name} {$entry->last_name}"] = $entry->raceCategory->name;

            if ($entry->credit_amount) {
                $details[$entry->usedFreeKit() ? 'Free race kit' : 'Volunteer credit'] = VolunteerCredits::peso((float) $entry->credit_amount) . ' used';
                $details['You pay'] = VolunteerCredits::peso((float) $entry->price_paid);
            }
        }

        if ($this->organized) {
            $details += [
                'Group reference' => $this->organized->reference_code,
                'Runners'         => $this->organized->participant_count,
                'Total'           => '₱' . number_format((float) $this->organized->total_due, 2),
            ];
        }

        return new Content(
            view: 'emails.registration.received',
            text: 'emails.registration.received_text',
            with: [
                'name'    => $names->isEmpty() ? $this->organized->organizer_name : $names->join(', ', ' and '),
                'details' => $details,
                'checks'  => $this->entries->isNotEmpty() && $this->entries->every(fn ($entry) => $entry->credit_amount && (float) $entry->price_paid === 0.0) ? 'your entry' : 'the payment',
                'account' => RunnerAccountLink::button($this->email),
                'days'    => RunnerAccountLink::DAYS,
            ],
        );
    }
}
