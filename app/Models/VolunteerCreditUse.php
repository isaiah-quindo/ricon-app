<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Part of a race entry paid with one volunteer reward. Create these with VolunteerCredits::spend(). */
class VolunteerCreditUse extends Model
{
    use HasUuids;

    protected $fillable = ['race_volunteer_id', 'registration_id', 'reward', 'amount'];

    protected $casts = ['amount' => 'float'];

    public function raceVolunteer()
    {
        return $this->belongsTo(RaceVolunteer::class);
    }

    public function registration()
    {
        return $this->belongsTo(Registration::class);
    }

    /** Rejecting an entry gives the reward back. */
    public function scopeHeld($query)
    {
        return $query->whereHas('registration', fn ($q) => $q->where('status', '!=', 'rejected'));
    }
}
