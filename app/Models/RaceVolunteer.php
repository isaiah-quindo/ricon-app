<?php

namespace App\Models;

use App\Enums\RaceVolunteerStatus as Status;
use App\Services\VolunteerCredits;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** One person helping at one race. The person is their approved volunteer application. */
class RaceVolunteer extends Model
{
    use HasUuids;

    protected $fillable = ['volunteer_application_id', 'status', 'availability', 'note', 'volunteer_role_id', 'schedule'];

    protected $attributes = ['status' => 'offered'];

    protected $casts = [
        'status'         => Status::class,
        'availability'   => 'array', // ['2027-11-12' => ['morning', 'evening']]
        'schedule'       => 'array', // the times they'll work, same shape. Build it with Race::volunteerSlots().
        'emailed_status' => Status::class,
        'emailed_schedule' => 'array',
        'emailed_at'     => 'immutable_datetime',
        // Hours worked: null until an admin records them, 0 if they didn't show up.
        'hours'          => 'float',
        'reward_amount'  => 'float',
        'emailed_hours'  => 'float',
        'hours_at'       => 'immutable_datetime',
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

    public function preferredRoles()
    {
        return $this->belongsToMany(VolunteerRole::class, 'race_volunteer_preferences')->orderBy('sort_order');
    }

    public function creditUses()
    {
        return $this->hasMany(VolunteerCreditUse::class);
    }

    /** Entries paid with this reward, leaving out rejected ones. */
    public function heldUses()
    {
        return $this->creditUses()->held();
    }

    /** Hours recorded or corrected since they were last told. Matches needsRewardEmail(). */
    public function scopeToEmailReward($query)
    {
        return $query->whereNotNull('hours')->where(fn ($q) => $q
            ->where(fn ($q) => $q->whereNull('emailed_hours')->where('hours', '>', 0))
            ->orWhereColumn('emailed_hours', '!=', 'hours'));
    }

    public function needsRewardEmail(): bool
    {
        return $this->hours !== null && ($this->emailed_hours === null ? $this->hours > 0 : $this->emailed_hours !== $this->hours);
    }

    /** "₱1,500 credit", "Free race kit" or null */
    public function rewardLabel(): ?string
    {
        return match ($this->reward) {
            'credit' => VolunteerCredits::peso($this->reward_amount) . ' credit',
            'kit'    => 'Free race kit',
            default  => null,
        };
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
                ->orWhereColumn('emailed_role_id', '!=', 'volunteer_role_id')
                ->orWhereRaw("coalesce(emailed_schedule, '') != coalesce(schedule, '')"))));
    }

    public function needsEmail(): bool
    {
        return in_array($this->status, [Status::Assigned, Status::Waitlisted])
            && (! $this->emailed_at || $this->emailed_status !== $this->status
                || ($this->status === Status::Assigned && ($this->emailed_role_id !== $this->volunteer_role_id || $this->emailed_schedule !== $this->schedule)));
    }

    /** Adds them, or brings back someone who withdrew. Forgets the old role and what they were told. */
    public function startOver(array $attributes): void
    {
        abort_if($this->hours !== null, 409, 'Their hours for this race are already recorded.');

        $this->forceFill([
            'status' => Status::Offered, 'volunteer_role_id' => null, 'schedule' => null,
            'emailed_status' => null, 'emailed_role_id' => null, 'emailed_schedule' => null, 'emailed_at' => null,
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
        return $this->lines($this->availability, 'M j');
    }

    /** @return string[] ["Nov 12: Morning"], or with hours ["Friday, Nov 12: Morning (6 AM to 12 PM)"] */
    public function scheduleLines(bool $hours = false): array
    {
        return $this->lines($this->schedule, $hours ? 'l, M j' : 'M j', $hours);
    }

    /** @return string[] ["2027-11-12 morning"], from 'schedule' or 'availability' */
    public function slotKeys(string $field): array
    {
        return collect($this->$field)->flatMap(fn ($times, $day) => array_map(fn ($time) => "{$day} {$time}", $times))->values()->all();
    }

    private function lines(?array $slots, string $format, bool $hours = false): array
    {
        $times = config('volunteer.times');
        $name  = fn ($time) => ($times[$time][0] ?? $time) . ($hours && isset($times[$time]) ? " ({$times[$time][1]})" : '');

        return collect($slots)->sortKeys()->map(fn ($picked, $day) => CarbonImmutable::parse($day)->format($format) . ': '
            . implode(', ', array_map($name, $picked)))->values()->all();
    }
}
