<?php

namespace App\Http\Controllers;

use App\Enums\RaceVolunteerStatus;
use App\Models\Race;
use Illuminate\Http\Request;

/** A volunteer's own page: their races, races that need them, and where their application is. */
class VolunteerPortalController extends Controller
{
    public function __invoke(Request $request)
    {
        // People apply once, or again after a decline, so the newest application is the one that counts.
        $application = $request->user()->volunteerApplications()->with('preferredRoles')->latest()->first();
        $person      = $request->user()->volunteerApplications()->approved()->latest()->first();
        $offers      = $person?->raceVolunteers()->active()->with(['race', 'role', 'preferredRoles'])->get()->keyBy('race_id') ?? collect();
        $upcoming    = $person ? Race::needingVolunteers()
            ->where(fn ($q) => $q->where('volunteers_open', true)->orWhereIn('id', $offers->keys()))
            ->orderBy('starts_on')->get() : collect();
        [$mine, $needing] = $upcoming->partition(fn ($race) => $offers->has($race->id));

        return view('volunteer.dashboard', [
            'user'        => $request->user(),
            'application' => $application,
            'isVolunteer' => (bool) $person,
            'offers'      => $offers,
            'mine'        => $mine,
            'needing'     => $needing,
            // Only races where they had a role.
            'past'        => $offers->where('status', RaceVolunteerStatus::Assigned)
                ->filter(fn ($offer) => $offer->race->volunteers_until && ! $upcoming->contains('id', $offer->race_id))
                ->sortByDesc('race.starts_on'),
        ]);
    }
}
