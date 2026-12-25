<?php

namespace App\Enums;

/** Whether someone is accepted as a RiCON volunteer. Roles are assigned per race, not here. */
enum VolunteerApplicationStatus: string
{
    case Received = 'received';
    case Approved = 'approved';
    case Declined = 'declined';

    /** What the volunteer sees. */
    public function label(): string
    {
        return match ($this) {
            self::Received => 'Under review',
            self::Approved => 'Approved volunteer',
            self::Declined => 'Not this time',
        };
    }
}
