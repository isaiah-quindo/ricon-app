<?php

namespace App\Mail;

use App\Models\VolunteerApplication;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class VolunteerApplicationReceived extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public VolunteerApplication $application) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'We received your RiCON Volunteer application',
        );
    }

    public function content(): Content
    {
        $steps = [
            'We review'            => 'We read your application and email you our decision.',
            'Volunteer for a race' => 'Once you are approved, we email you when a race needs volunteers.',
        ];

        // New accounts can't open their application until they verify.
        if ($this->application->user && ! $this->application->user->hasVerifiedEmail()) {
            $steps = ['Verify your email' => 'Click the link in our other email, so you can follow your application.'] + $steps;
        }

        return new Content(
            view: 'emails.volunteer.received',
            text: 'emails.volunteer.received_text',
            with: [
                'details' => array_filter([
                    'Roles you like'  => implode(', ', $this->application->roleNames()),
                    'Shirt size'      => $this->application->shirt_size,
                    'City / Province' => $this->application->city_province,
                ]),
                'steps' => $steps,
            ]
        );
    }
}
