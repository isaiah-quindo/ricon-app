<?php

namespace App\Http\Controllers\Admin;

use App\Enums\RaceVolunteerStatus;
use App\Http\Controllers\Controller;
use App\Models\Race;
use App\Models\VolunteerRole;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Which volunteers a race needs, on which days, and whether they can apply. */
class RaceVolunteerSetupController extends Controller
{
    private const MAX_DAYS = 14;

    public function edit(Race $race)
    {
        return view('admin.race_volunteers.setup', [
            'race'   => $race,
            // Retired roles stay on the form while this race still uses them.
            'roles'  => VolunteerRole::where('is_active', true)->orWhereIn('id', $race->volunteerRoles()->pluck('volunteer_roles.id'))
                ->orderBy('sort_order')->get()->groupBy('category'),
            'needed' => $race->volunteerRoles->pluck('pivot.needed', 'id'),
            'from'   => $race->volunteers_from ?? $race->starts_on->subDay(),
            'until'  => $race->volunteers_until ?? $race->ends_on ?? $race->starts_on,
        ]);
    }

    public function update(Request $request, Race $race): RedirectResponse
    {
        $data = $request->validate([
            'volunteers_from'  => 'required|date_format:Y-m-d',
            'volunteers_until' => 'required|date_format:Y-m-d|after_or_equal:volunteers_from',
            'needed'           => 'required|array',
            'needed.*'         => 'nullable|integer|min:0|max:999',
        ], [], ['volunteers_from' => 'first day', 'volunteers_until' => 'last day', 'needed.*' => 'number of people']);

        if (CarbonImmutable::parse($data['volunteers_from'])->diffInDays($data['volunteers_until']) >= self::MAX_DAYS) {
            throw ValidationException::withMessages(['volunteers_until' => 'Choose ' . self::MAX_DAYS . ' days or fewer.']);
        }

        $known  = VolunteerRole::pluck('id')->flip();
        $needed = collect($data['needed'])->filter()->intersectByKeys($known);

        if ($needed->isEmpty()) {
            throw ValidationException::withMessages(['needed' => 'Enter how many people you need for at least one role.']);
        }

        DB::transaction(function () use ($race, $data, $needed) {
            Race::whereKey($race->id)->lockForUpdate()->first();

            $inUse = $race->raceVolunteers()->where('status', RaceVolunteerStatus::Assigned)->whereNotIn('volunteer_role_id', $needed->keys())->with('role')->first();
            if ($inUse) {
                throw ValidationException::withMessages(['needed' => "{$inUse->role->name} has people assigned, so it can't be removed. Move them first."]);
            }

            $lost = $race->raceVolunteers()->where('status', RaceVolunteerStatus::Assigned)->get()->flatMap(fn ($volunteer) => array_keys($volunteer->schedule ?? []))
                ->first(fn ($day) => $day < $data['volunteers_from'] || $day > $data['volunteers_until']);
            if ($lost) {
                throw ValidationException::withMessages(['volunteers_from' => 'People are assigned on ' . CarbonImmutable::parse($lost)->format('M j') . ", so that day can't be removed. Move them first."]);
            }

            $race->update(['volunteers_from' => $data['volunteers_from'], 'volunteers_until' => $data['volunteers_until']]);
            $race->volunteerRoles()->sync($needed->map(fn ($count) => ['needed' => $count])->all());
        });

        return redirect()->route('admin.races.volunteers.index', $race)->with('success', 'Volunteer roles and days saved.');
    }

    public function toggle(Request $request, Race $race): RedirectResponse
    {
        $open = $request->boolean('open');

        if ($open && ! $race->volunteerRoles()->exists()) {
            return back()->with('error', 'Choose the roles this race needs first.');
        }

        if ($open && $race->volunteers_until->toDateString() < now(Race::TIMEZONE)->toDateString()) {
            return back()->with('error', 'The last day volunteers are needed has passed. Change the days first.');
        }

        $race->update(['volunteers_open' => $open]);

        return back()->with('success', $open
            ? "Volunteers can now apply for {$race->name}. No email was sent."
            : "Volunteering for {$race->name} is closed. People who already applied stay on the list.");
    }
}
