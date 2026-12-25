<?php

namespace App\Enums;

/** Where someone who applied to help at a race stands. */
enum RaceVolunteerStatus: string
{
    case Offered = 'offered';
    case Assigned = 'assigned';
    case Waitlisted = 'waitlisted';
    case Withdrawn = 'withdrawn';

    /** What admins see. */
    public function label(): string
    {
        return $this === self::Offered ? 'To assign' : $this->name;
    }
}
