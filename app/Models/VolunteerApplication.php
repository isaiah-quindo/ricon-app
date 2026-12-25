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

    public function reviewer()
    {
        return $this->belongsTo(User::class, 'reviewed_by');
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

    /** Under review or approved. People apply once, so either one stops a second application. */
    public function scopeCurrent($query)
    {
        return $query->where('status', '!=', VolunteerApplicationStatus::Declined);
    }

    public function scopeSearch($query, string $term)
    {
        return $query->where(function ($q) use ($term) {
            $q->whereLike('full_name', "%{$term}%")
              ->orWhereLike('email', "%{$term}%");
        });
    }
}
