<?php

namespace App\Models;

use App\Enums\VolunteerApplicationStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class VolunteerApplication extends Model
{
    use HasUuids;

    protected $fillable = [
        'full_name',
        'email',
        'mobile_number',
        'city_province',
        'shirt_size',
        'preferred_hours',
        'available_dates',
        'running_experience',
        'years_running',
        'longest_trail_run',
        'longest_distance',
        'previous_event_experience',
        'previous_volunteer_roles',
        'previous_roles_other',
        'skills_certifications',
        'physical_readiness',
        'preferred_role',
        'preferred_role_other',
        'consent_shift',
        'consent_benefits',
        'consent_alt_role',
        'motivation',
        'contribution',
        'heard_from',
        'placement_notes',
    ];

    protected $attributes = ['status' => 'received'];

    protected $casts = [
        'status'                     => VolunteerApplicationStatus::class,
        'available_dates'            => 'array',
        'running_experience'         => 'array',
        'previous_event_experience'  => 'array',
        'previous_volunteer_roles'   => 'array',
        'skills_certifications'      => 'array',
        'physical_readiness'         => 'array',
        'consent_shift'              => 'boolean',
        'consent_benefits'           => 'boolean',
        'consent_alt_role'           => 'boolean',
        'reviewed_at'                => 'datetime',
        'decision_emailed_at'        => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function preferredRoles()
    {
        return $this->belongsToMany(VolunteerRole::class, 'volunteer_application_role')->orderBy('sort_order');
    }

    /** The races they offered to help at. */
    public function raceVolunteers()
    {
        return $this->hasMany(RaceVolunteer::class);
    }

    public function reviewer()
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /** RV-0001, or null until they're approved. */
    public function getVolunteerCodeAttribute(): ?string
    {
        return $this->volunteer_number ? sprintf('RV-%04d', $this->volunteer_number) : null;
    }

    /** Gives them the next number, once. Must run inside a transaction. Doesn't save. */
    public function assignVolunteerNumber(): void
    {
        if ($this->volunteer_number) {
            return;
        }

        // Everyone waits on the same row (the first volunteer's), so two approvals can't take the same number.
        static::whereNotNull('volunteer_number')->orderBy('volunteer_number')->lockForUpdate()->first();

        // Someone who was a volunteer before and applied again keeps their old number.
        $before = static::whereNotNull('volunteer_number')->where('status', '!=', VolunteerApplicationStatus::Approved)
            ->where(fn ($q) => $q->whereRaw('lower(email) = ?', [strtolower($this->email)])
                ->when($this->user_id, fn ($q, $id) => $q->orWhere('user_id', $id)))
            ->orderBy('volunteer_number')->first();
        $number = $before?->volunteer_number ?? static::max('volunteer_number') + 1;
        $before?->forceFill(['volunteer_number' => null])->save();

        $this->volunteer_number = $number;
    }

    /** Still waiting on a decision. */
    public function isOpen(): bool
    {
        return $this->status === VolunteerApplicationStatus::Received;
    }

    /** Names of the roles they're interested in. Older applications stored one role as text. */
    public function roleNames(): array
    {
        if ($this->preferredRoles->isNotEmpty()) {
            return $this->preferredRoles->pluck('name')->all();
        }

        return array_filter([$this->preferred_role === 'Other'
            ? ($this->preferred_role_other ?: 'Other')
            : $this->preferred_role]);
    }

    /** Accepted volunteers. */
    public function scopeApproved($query)
    {
        return $query->where('status', VolunteerApplicationStatus::Approved);
    }

    /** Volunteers to email about a race: they have an account, haven't offered and haven't been emailed about it. */
    public function scopeToInvite($query, Race $race)
    {
        return $query->approved()->whereNotNull('user_id')
            ->whereDoesntHave('raceVolunteers', fn ($q) => $q->where('race_id', $race->id))
            ->whereNotIn('id', fn ($q) => $q->select('volunteer_application_id')->from('race_volunteer_invites')->where('race_id', $race->id))
            ->orderBy('full_name')->orderBy('id');
    }

    /** Under review or approved. People apply once, so either one stops a second application. */
    public function scopeCurrent($query)
    {
        return $query->where('status', '!=', VolunteerApplicationStatus::Declined);
    }

    public function scopeSearch($query, string $term)
    {
        return $query->where(function ($q) use ($term) {
            $q->whereLike('full_name', "%{$term}%")
              ->orWhereLike('email', "%{$term}%")
              ->orWhere(fn ($q) => $q->volunteerCode($term));
        });
    }

    /** Matches a typed volunteer ID: RV-0001, rv1. Anything else matches nobody. */
    public function scopeVolunteerCode($query, string $term)
    {
        return preg_match('/^rv-?0*([1-9]\d{0,8})$/i', trim($term), $match)
            ? $query->where('volunteer_number', (int) $match[1])
            : $query->whereRaw('1 = 0');
    }
}
