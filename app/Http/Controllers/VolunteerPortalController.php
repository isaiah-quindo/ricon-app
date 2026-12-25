<?php

namespace App\Http\Controllers;

use App\Enums\RaceVolunteerStatus;
use App\Models\Race;
use Illuminate\Http\Request;

class VolunteerPortalController extends Controller
{
    public function __invoke(Request $request)
    {
        $person = $request->user()->volunteerApplications()->approved()->latest()->first();
        $offers = $person?->raceVolunteers()->with(['race', 'emailedRole', 'preferredRoles'])->get()->keyBy('race_id') ?? collect();

        return view('volunteer.dashboard', [
            'user'         => $request->user(),
            'offers'       => $offers,
            // Races they can offer to help at, and coming ones they're already part of.
            'races'        => $person ? Race::needingVolunteers()
                ->where(fn ($q) => $q->where('volunteers_open', true)->orWhereIn('id', $offers->where('status', '!=', RaceVolunteerStatus::Withdrawn)->keys()))
                ->orderBy('starts_on')->get() : collect(),
            'applications' => $request->user()->volunteerApplications()->with('preferredRoles')->latest()->get(),
        ]);
    }
}
