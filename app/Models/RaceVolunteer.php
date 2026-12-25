<?php

namespace App\Models;

use App\Enums\RaceVolunteerStatus as Status;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** One person helping at one race. The person is their approved volunteer application. */
class RaceVolunteer extends Model
{
    use HasUuids;

    protected $fillable = ['volunteer_application_id', 'status', 'availability', 'note', 'volunteer_role_id'];

    protected $attributes = ['status' => 'offered'];

    protected $casts = [
        'status'         => Status::class,
        'availability'   => 'array', // ['2027-11-12' => ['morning', 'evening']]
        'emailed_status' => Status::class,
        'emailed_at'     => 'immutable_datetime',
    ];

    public function race()
    {
        return $this->belongsTo(Race::class);
    }

    public function application()
    {
        return $this->belongsTo(VolunteerApplication::class, 'volunteer_application_id');
    }

    public function role()
    {
        return $this->belongsTo(VolunteerRole::class, 'volunteer_role_id');
    }

    /** The role their last email gave them. */
    public function emailedRole()
    {
        return $this->belongsTo(VolunteerRole::class, 'emailed_role_id');
    }

    public function preferredRoles()
    {
        return $this->belongsToMany(VolunteerRole::class, 'race_volunteer_preferences')->orderBy('sort_order');
    }

    public function scopeActive($query)
    {
        return $query->where('race_volunteers.status', '!=', Status::Withdrawn);
    }

    /** Still a volunteer. Reopening an application takes that away. */
    public function scopeApproved($query)
    {
        return $query->whereHas('application', fn ($q) => $q->approved());
    }

    /** Waiting for a role, at a race that isn't over. */
    public function scopeToAssign($query)
    {
        return $query->where('race_volunteers.status', Status::Offered)->approved()->whereHas('race', fn ($q) => $q->needingVolunteers());
    }

    /** Assigned or waitlisted, but not told yet or told something else. Matches needsEmail(). */
    public function scopeToEmail($query)
    {
        return $query->whereIn('status', [Status::Assigned, Status::Waitlisted])->approved()->where(fn ($q) => $q
            ->whereNull('emailed_at')
            ->orWhereColumn('emailed_status', '!=', 'status')
            ->orWhere(fn ($q) => $q->where('status', Status::Assigned)->where(fn ($q) => $q
                ->whereNull('emailed_role_id')
                ->orWhereColumn('emailed_role_id', '!=', 'volunteer_role_id'))));
    }

    public function needsEmail(): bool
    {
        return in_array($this->status, [Status::Assigned, Status::Waitlisted])
            && (! $this->emailed_at || $this->emailed_status !== $this->status
                || ($this->status === Status::Assigned && $this->emailed_role_id !== $this->volunteer_role_id));
    }

    /** Adds them, or brings back someone who withdrew. Forgets the old role and what they were told. */
    public function startOver(array $attributes): void
    {
        $this->forceFill([
            'status' => Status::Offered, 'volunteer_role_id' => null,
            'emailed_status' => null, 'emailed_role_id' => null, 'emailed_at' => null,
            ...$attributes,
        ])->save();
    }

    /** Volunteers can change their offer until someone starts placing them. */
    public function canEdit(): bool
    {
        return in_array($this->status, [Status::Offered, Status::Withdrawn]) && $this->race->isVolunteeringOpen();
    }

    /** @return string[] ["Nov 12: Morning, Evening"] */
    public function availabilityLines(): array
    {
        $times = config('volunteer.times');

        return collect($this->availability)->sortKeys()->map(fn ($picked, $day) => CarbonImmutable::parse($day)->format('M j') . ': '
            . implode(', ', array_map(fn ($time) => $times[$time][0] ?? $time, $picked)))->values()->all();
    }
}
