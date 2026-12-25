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
    ];

    protected $attributes = ['status' => 'draft'];

    protected $casts = [
        'status'                 => RaceStatus::class,
        'starts_on'              => 'immutable_date',
        'ends_on'                => 'immutable_date',
        'registration_opens_at'  => 'immutable_datetime',
        'registration_closes_at' => 'immutable_datetime',
        'volunteers_open'        => 'boolean',
        'volunteers_from'        => 'immutable_date',
        'volunteers_until'       => 'immutable_date',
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

    /** Reads a datetime-local value typed in Philippine time. */
    public static function parseLocalTime(?string $value): ?CarbonImmutable
    {
        return filled($value) ? CarbonImmutable::parse($value, self::TIMEZONE)->utc() : null;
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
