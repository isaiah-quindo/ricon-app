<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Support\Collection;

class RaceCategory extends Model
{
    use HasFactory, HasUuids;

    protected $fillable = [
        'race_id',
        'name',
        'slug',
        'price',
        'early_birds',
        'late_price',
        'late_starts_at',
        'distance_km',
        'elevation_m',
        'description',
        'max_slots',
        'bib_start_number',
        'is_active',
        'free_kit',
        'gun_start_at',
    ];

    protected $casts = [
        'is_active'    => 'boolean',
        // A volunteer's free race kit pays the whole fee here.
        'free_kit'     => 'boolean',
        'price'        => 'decimal:2',
        'gun_start_at' => 'immutable_datetime',
        // [{price, ends_at}], ends_at in UTC. Read through earlyBirds().
        'early_birds'    => 'array',
        'late_price'     => 'decimal:2',
        'late_starts_at' => 'immutable_datetime',
    ];

    public function race()
    {
        return $this->belongsTo(Race::class);
    }

    public function registrations()
    {
        return $this->hasMany(Registration::class);
    }

    /**
     * Registrations that hold a slot. Anything not rejected counts, so a runner awaiting
     * payment review keeps their place and a rejection frees it again.
     */
    public function slotHoldingRegistrations()
    {
        return $this->registrations()->where('status', '!=', 'rejected');
    }

    /** Adds `taken_slots` to the query so the form can render full categories without N+1s. */
    public function scopeWithTakenSlots($query)
    {
        return $query->withCount(['slotHoldingRegistrations as taken_slots']);
    }

    /** @return Collection<int, array{price: float, ends_at: CarbonImmutable}> The one ending first comes first. */
    public function earlyBirds(): Collection
    {
        return collect($this->early_birds)
            ->map(fn ($early) => ['price' => (float) $early['price'], 'ends_at' => CarbonImmutable::parse($early['ends_at'])])
            ->sortBy('ends_at')
            ->values();
    }

    /** @return ?array{price: float, ends_at: CarbonImmutable} The early bird running at a given moment. */
    public function earlyBirdAt(CarbonInterface $time): ?array
    {
        return $this->earlyBirds()->first(fn ($early) => $time->lessThan($early['ends_at']));
    }

    public function isLateAt(CarbonInterface $time): bool
    {
        return $this->late_price !== null
            && $this->late_starts_at !== null
            && $time->greaterThanOrEqualTo($this->late_starts_at);
    }

    /** The entry fee at a given moment. Everything that charges a runner goes through here. */
    public function priceAt(CarbonInterface $time): float
    {
        return (float) ($this->earlyBirdAt($time)['price'] ?? ($this->isLateAt($time) ? $this->late_price : $this->price));
    }

    public function remainingSlots(): int
    {
        $taken = $this->taken_slots ?? $this->slotHoldingRegistrations()->count();

        return max(0, $this->max_slots - $taken);
    }

    public function isFull(): bool
    {
        return $this->remainingSlots() === 0;
    }
}
