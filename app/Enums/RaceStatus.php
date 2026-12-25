<?php

namespace App\Enums;

/** Set by admins. An open race can also be held back by its registration dates, see Race::isRegistrationOpen(). */
enum RaceStatus: string
{
    case Draft = 'draft';
    case Open = 'open';
    case Closed = 'closed';

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
