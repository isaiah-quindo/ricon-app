<?php

namespace App\Models;

use App\Enums\RaceStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** One event, e.g. "The Great Cordillera 100" of 2026. Its distances are race categories. */
class Race extends Model
{
    use HasFactory, HasUuids;

    // Admins type and read every race date and time in Philippine time. They are stored in UTC.
    public const TIMEZONE = 'Asia/Manila';

    // Runners can edit their own details until this many days before the start, unless an admin sets a date.
    public const RUNNER_EDIT_DAYS = 14;

    protected $fillable = [
        'name',
        'slug',
        'starts_on',
        'ends_on',
        'location',
        'contact_email',
        'logo',
        'status',
        'registration_opens_at',
        'registration_closes_at',
        'payment_bank',
        'payment_account_name',
        'payment_account_number',
        'payment_qr',
        'waiver',
        'rules',
        'volunteers_open',
        'volunteers_from',
        'volunteers_until',
        'runner_edits_until',
        'credit_hours',
        'credit_amount',
        'kit_hours',
    ];

    protected $attributes = ['status' => 'draft', 'credit_hours' => 6, 'credit_amount' => 1500, 'kit_hours' => 9];

    protected $casts = [
        'status'                 => RaceStatus::class,
        'starts_on'              => 'immutable_date',
        'ends_on'                => 'immutable_date',
        'registration_opens_at'  => 'immutable_datetime',
        'registration_closes_at' => 'immutable_datetime',
        'volunteers_open'        => 'boolean',
        'volunteers_from'        => 'immutable_date',
        'volunteers_until'       => 'immutable_date',
        'runner_edits_until'     => 'immutable_date',
        'credit_hours'           => 'float',
        'credit_amount'          => 'float',
        'kit_hours'              => 'float',
    ];

    public function raceCategories()
    {
        return $this->hasMany(RaceCategory::class);
    }

    public function registrations()
    {
        return $this->hasManyThrough(Registration::class, RaceCategory::class);
    }

    public function raceVolunteers()
    {
        return $this->hasMany(RaceVolunteer::class);
    }

    /** The roles this race needs, with how many people as pivot->needed. */
    public function volunteerRoles()
    {
        return $this->belongsToMany(VolunteerRole::class, 'race_volunteer_roles')->withPivot('needed')->orderBy('sort_order');
    }

    /** Races whose last volunteer day isn't over. */
    public function scopeNeedingVolunteers($query)
    {
        return $query->whereDate('volunteers_until', '>=', now(self::TIMEZONE)->toDateString());
    }

    public function scopeVolunteeringOpen($query)
    {
        return $query->needingVolunteers()->where('volunteers_open', true);
    }

    /** Separate from registration, and closes by itself after the last day needed. */
    public function isVolunteeringOpen(): bool
    {
        return $this->volunteers_open && $this->volunteers_until?->toDateString() >= now(self::TIMEZONE)->toDateString();
    }

    /** @return \Illuminate\Support\Collection<int, CarbonImmutable> Every day volunteers are needed. */
    public function volunteerDays()
    {
        return $this->volunteers_from && $this->volunteers_until
            ? collect($this->volunteers_from->daysUntil($this->volunteers_until)->toArray())
            : collect();
    }

    /** Only this race's days and known times, always in the same order, so two schedules can be compared. */
    public function volunteerSlots(array $picked): ?array
    {
        $times = array_keys(config('volunteer.times'));

        return $this->volunteerDays()->map->toDateString()
            ->mapWithKeys(fn ($day) => [$day => array_values(array_intersect($times, $picked[$day] ?? []))])
            ->filter()->all() ?: null;
    }

    /** Races with a public page. Drafts are only for admins. */
    public function scopePublished($query)
    {
        return $query->where('status', '!=', RaceStatus::Draft);
    }

    /** Published races that aren't over, the soonest first. A race counts until the end of its last day. */
    public function scopeUpcoming($query)
    {
        return $query->published()->orderBy('starts_on')
            ->whereRaw('date(coalesce(ends_on, starts_on)) >= ?', [now(self::TIMEZONE)->toDateString()]);
    }

    /** Published races that are over, the latest first. */
    public function scopePast($query)
    {
        return $query->published()->orderByDesc('starts_on')
            ->whereRaw('date(coalesce(ends_on, starts_on)) < ?', [now(self::TIMEZONE)->toDateString()]);
    }

    /** Races the public can register for right now. */
    public function scopeRegistrationOpen($query)
    {
        return $query->where('status', RaceStatus::Open)
            ->where(fn ($q) => $q->whereNull('registration_opens_at')->orWhere('registration_opens_at', '<=', now()))
            ->where(fn ($q) => $q->whereNull('registration_closes_at')->orWhere('registration_closes_at', '>', now()));
    }

    public function isRegistrationOpen(): bool
    {
        return $this->status === RaceStatus::Open
            && ! $this->opensLater()
            && ! $this->registration_closes_at?->lessThanOrEqualTo(now());
    }

    /** Set to open, but its registration start is still ahead. */
    public function opensLater(): bool
    {
        return $this->status === RaceStatus::Open && (bool) $this->registration_opens_at?->isFuture();
    }

    /** @return string[] What an admin still has to add before this race can open. */
    public function missingToOpen(): array
    {
        return array_keys(array_filter([
            'At least one active category' => ! $this->raceCategories()->where('is_active', true)->exists(),
            'Payment details'              => blank($this->payment_bank) || blank($this->payment_account_name) || blank($this->payment_account_number),
            'Waiver'                       => blank($this->waiver),
            'Rules'                        => blank($this->rules),
        ]));
    }

    /** Runners agreed to the waiver as it was, so it can't change once anyone has registered. */
    public function isWaiverLocked(): bool
    {
        return $this->registrations()->exists();
    }

    /**
     * The race an admin list is showing: ?race={id}, or the one with the latest date.
     * Null means all races.
     */
    public static function selected(Request $request): ?self
    {
        return match (true) {
            $request->query('race') === 'all' => null,
            $request->filled('race')          => static::find($request->query('race')),
            default                           => static::orderByDesc('starts_on')->first(),
        };
    }

    /** "Nov 13 to 15, 2026" */
    public function dateLabel(): string
    {
        $start = $this->starts_on;
        $end = $this->ends_on;

        return match (true) {
            ! $end || $end->equalTo($start) => $start->format('M j, Y'),
            $end->isSameMonth($start)       => $start->format('M j') . ' to ' . $end->format('j, Y'),
            $end->isSameYear($start)        => $start->format('M j') . ' to ' . $end->format('M j, Y'),
            default                         => $start->format('M j, Y') . ' to ' . $end->format('M j, Y'),
        };
    }

    /** "In 12 days", "Tomorrow", "Happening now". Empty once the race is over. */
    public function countdownLabel(): string
    {
        $today = CarbonImmutable::parse(now(self::TIMEZONE)->toDateString());
        $days  = (int) $today->diffInDays(CarbonImmutable::parse($this->starts_on->toDateString()));

        return match (true) {
            $days > 1   => "In {$days} days",
            $days === 1 => 'Tomorrow',
            default     => ($this->ends_on ?? $this->starts_on)->toDateString() >= $today->toDateString() ? 'Happening now' : '',
        };
    }

    public function lastDay(): CarbonImmutable
    {
        return $this->ends_on ?? $this->starts_on;
    }

    /** Volunteer hours can be recorded from the first day volunteers are needed, or the race's first day if that isn't set. Never later than its last day. */
    public function hoursFrom(): CarbonImmutable
    {
        return ($this->volunteers_from ?? $this->starts_on)->min($this->lastDay());
    }

    public function canRecordHours(): bool
    {
        return $this->hoursFrom()->toDateString() <= now(self::TIMEZONE)->toDateString();
    }

    /** @return array{reward: ?string, reward_amount: ?float} What these volunteer hours earn. Only the highest reward counts. */
    public function rewardFor(?float $hours): array
    {
        return match (true) {
            $hours >= $this->kit_hours                                => ['reward' => 'kit', 'reward_amount' => null],
            $hours >= $this->credit_hours && $this->credit_amount > 0 => ['reward' => 'credit', 'reward_amount' => $this->credit_amount],
            default                                                   => ['reward' => null, 'reward_amount' => null],
        };
    }

    public function isOver(): bool
    {
        return $this->lastDay()->toDateString() < now(self::TIMEZONE)->toDateString();
    }

    /** The last day runners can edit their own details. */
    public function runnerEditsUntil(): CarbonImmutable
    {
        return $this->runner_edits_until ?? $this->starts_on->subDays(self::RUNNER_EDIT_DAYS);
    }

    public function runnerDetailsEditable(): bool
    {
        return $this->runnerEditsUntil()->toDateString() >= now(self::TIMEZONE)->toDateString();
    }

    /** Reads a datetime-local value typed in Philippine time. */
    public static function parseLocalTime(?string $value): ?CarbonImmutable
    {
        return filled($value) ? CarbonImmutable::parse($value, self::TIMEZONE)->utc() : null;
    }

    /** Its public page: hand-made for the races in config/races.php, otherwise built from the admin's details. */
    public function publicUrl(): string
    {
        $static = config("races.static_pages.{$this->slug}");

        return $static ? route($static) : route('races.show', $this);
    }

    public function getLogoUrlAttribute(): ?string
    {
        return Product::imageUrl($this->logo);
    }

    public function getPaymentQrUrlAttribute(): ?string
    {
        return Product::imageUrl($this->payment_qr);
    }

    public function waiverHtml(): string
    {
        return self::markdown($this->waiver);
    }

    public function rulesHtml(): string
    {
        return self::markdown($this->rules);
    }

    // Links open in a new tab, so a runner never loses a half filled form.
    private static function markdown(?string $text): string
    {
        $html = Str::markdown($text ?? '', ['html_input' => 'strip', 'allow_unsafe_links' => false]);

        return str_replace('<a href=', '<a target="_blank" rel="noopener" href=', $html);
    }
}
