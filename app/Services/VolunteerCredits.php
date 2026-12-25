<?php

namespace App\Services;

use App\Models\Race;
use App\Models\RaceVolunteer;
use App\Models\Registration;
use App\Models\User;
use App\Models\VolunteerApplication;
use App\Models\VolunteerCreditUse;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * What one volunteer has earned, used and has left. Always worked out from the recorded hours
 * and the entries paid with them, so there is no stored balance to go wrong.
 */
class VolunteerCredits
{
    /** @var Collection<int, array{volunteer: RaceVolunteer, reward: ?string, left: float, expires_on: CarbonImmutable, expired: bool}> earliest race first */
    private Collection $worked;

    /** @param  Collection<int, string>  $applicationIds  every application this person ever sent */
    private function __construct(Collection $applicationIds)
    {
        $rows = $applicationIds->isEmpty() ? collect() : RaceVolunteer::whereIn('volunteer_application_id', $applicationIds)
            ->where('hours', '>', 0)->with(['race', 'heldUses.registration.raceCategory.race'])->get()
            ->sortBy(fn ($row) => $row->race->lastDay()->toDateString())->values();

        $today   = now(Race::TIMEZONE)->toDateString();
        $expires = [];

        // Working another race before the use-by date moves it to a year after that race. Latest race first.
        foreach ($rows->reverse() as $i => $row) {
            $own         = $row->race->lastDay()->addYearNoOverflow();
            $next        = $rows[$i + 1] ?? null;
            $expires[$i] = $next && $next->race->lastDay()->lessThanOrEqualTo($own) ? $expires[$i + 1] : $own;
        }

        $this->worked = $rows->toBase()->map(fn ($row, $i) => [
            'volunteer'  => $row,
            'reward'     => $row->reward,
            'left'       => $this->leftOn($row),
            'expires_on' => $expires[$i],
            'expired'    => $expires[$i]->toDateString() < $today,
        ]);
    }

    /** Nothing until the email is verified: entries and rewards both follow the email. */
    public static function forUser(?User $user): self
    {
        return new self($user?->hasVerifiedEmail() ? $user->volunteerApplications()->pluck('id') : collect());
    }

    /** For admins and emails. Includes people without an account. */
    public static function forApplication(VolunteerApplication $person): self
    {
        return new self(VolunteerApplication::when(
            $person->user_id,
            fn ($q, $id) => $q->where('user_id', $id),
            fn ($q) => $q->whereNull('user_id')->whereRaw('lower(email) = ?', [strtolower($person->email)]),
        )->pluck('id'));
    }

    /** Pesos they can spend today. */
    public function balance(): float
    {
        return round($this->usable('credit')->sum('left'), 2);
    }

    /** Free race kits they can use today. */
    public function kits(): int
    {
        return $this->usable('kit')->count();
    }

    public function isEmpty(): bool
    {
        return $this->balance() <= 0 && $this->kits() === 0;
    }

    /** Last day to use what's left. Everything usable shares one date. */
    public function expiresOn(): ?CarbonImmutable
    {
        return $this->usable('credit')->concat($this->usable('kit'))->max('expires_on');
    }

    /** Every race they earned something at, for showing where it came from. */
    public function earned(): Collection
    {
        return $this->worked->whereNotNull('reward')->values();
    }

    /** @return ?array The row for one race. */
    public function at(RaceVolunteer $volunteer): ?array
    {
        return $this->worked->first(fn ($row) => $row['volunteer']->is($volunteer));
    }

    /** "₱1,500 credit and 1 free race kit", or null */
    public function label(): ?string
    {
        return collect([
            $this->balance() > 0 ? self::peso($this->balance()) . ' credit' : null,
            $this->kits() ? $this->kits() . ' free race ' . str('kit')->plural($this->kits()) : null,
        ])->filter()->implode(' and ') ?: null;
    }

    /** ₱1,500 or ₱1,250.50 */
    public static function peso(float $amount): string
    {
        return '₱' . number_format($amount, fmod($amount, 1.0) == 0.0 ? 0 : 2);
    }

    /**
     * Pays for an entry, earliest reward first. Must run inside a transaction, with the user locked
     * before this object was made, so two forms can't spend the same reward.
     */
    public function spend(Registration $entry, string $reward, float $amount): void
    {
        foreach ($this->usable($reward) as $row) {
            if ($amount <= 0) {
                return;
            }

            $part   = $reward === 'kit' ? $amount : min($amount, $row['left']);
            $amount = round($amount - $part, 2);

            VolunteerCreditUse::create([
                'race_volunteer_id' => $row['volunteer']->id,
                'registration_id'   => $entry->id,
                'reward'            => $reward,
                'amount'            => $part,
            ]);
        }

        if ($amount > 0) {
            throw ValidationException::withMessages(['use_reward' => 'You no longer have enough credit for this entry. Nothing was submitted.']);
        }
    }

    /**
     * Whether a rejected entry can take its rewards back. Same transaction and locking as spend().
     */
    public static function canHoldAgain(Registration $entry): bool
    {
        return $entry->creditUses()->with('raceVolunteer.application')->get()->every(function ($use) {
            $row = self::forApplication($use->raceVolunteer->application)->at($use->raceVolunteer);

            return $row && ! $row['expired'] && $row['reward'] === $use->reward
                && ($use->reward === 'kit' ? $row['left'] > 0 : $row['left'] >= $use->amount);
        });
    }

    private function usable(string $reward): Collection
    {
        return $this->worked->filter(fn ($row) => $row['reward'] === $reward && ! $row['expired'] && $row['left'] > 0)->values();
    }

    /** Pesos left of a credit. For a free kit, 1 or 0. */
    private function leftOn(RaceVolunteer $row): float
    {
        return match ($row->reward) {
            'credit' => max(0, round($row->reward_amount - $row->heldUses->sum('amount'), 2)),
            'kit'    => $row->heldUses->isEmpty() ? 1 : 0,
            default  => 0,
        };
    }
}
