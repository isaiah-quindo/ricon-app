<?php

namespace App\Http\Controllers;

use App\Models\Race;
use App\Models\Registration;
use App\Services\VolunteerCredits;
use Illuminate\Http\Request;

/** Everyone's own page: races they run, groups they booked and, for volunteers, races they help at. */
class UserDashboardController extends Controller
{
    public function __invoke(Request $request)
    {
        $user = $request->user();

        // Running. Entries are found by verified email.
        [$pastEntries, $running] = $user->raceEntries()->with(['raceCategory.race', 'group', 'creditUses'])->oldest()->get()
            ->partition(fn ($entry) => $entry->raceCategory->race->isOver());

        // Volunteering. People apply once, or again after a decline, so the newest application is the one that counts.
        $application = $user->volunteerApplications()->with('preferredRoles')->latest()->first();
        $person      = $user->volunteerApplications()->approved()->latest()->first();
        $offers      = $person?->raceVolunteers()->active()->with(['race', 'role', 'preferredRoles'])->get()->keyBy('race_id') ?? collect();
        $upcoming    = $person ? Race::needingVolunteers()
            ->where(fn ($q) => $q->where('volunteers_open', true)->orWhereIn('id', $offers->keys()))
            ->orderBy('starts_on')->get() : collect();
        [$helping, $needing] = $upcoming->partition(fn ($race) => $offers->has($race->id));

        return view('dashboard', [
            'user'        => $user,
            // Runs and volunteer roles together, soonest first.
            'comingUp'    => $running->toBase()->concat($helping->map(fn ($race) => $offers[$race->id]))
                ->sortBy(fn ($item) => ($item instanceof Registration ? $item->raceCategory->race : $item->race)->starts_on)->values(),
            'enteredRaceIds' => $running->where('status', '!=', 'rejected')->map(fn ($entry) => $entry->raceCategory->race_id),
            'credits'     => VolunteerCredits::forUser($user),
            'openRaces'   => Race::registrationOpen()->orderBy('starts_on')->get()->reject->isOver(),
            'groups'      => $user->organizedGroups()->with('registrations.raceCategory.race')->latest()->get()
                ->filter(fn ($group) => $group->registrations->isNotEmpty()),
            'application' => $application,
            'isVolunteer' => (bool) $person,
            'isHelping'   => $helping->isNotEmpty(),
            'needing'     => $needing,
            // Races they ran. What they earned by volunteering is on the My credits card.
            'past'        => $pastEntries->toBase()->map(fn (Registration $entry) => [
                'race'   => $entry->raceCategory->race,
                'what'   => "{$entry->first_name} {$entry->last_name}, {$entry->raceCategory->name}",
                'result' => match ($entry->status) {
                    'approved' => $entry->formatted_bib ? "Bib {$entry->formatted_bib}" : 'Confirmed',
                    'rejected' => 'Not approved',
                    default    => 'Not confirmed',
                },
            ])->sortByDesc(fn ($row) => $row['race']->starts_on)->values(),
        ]);
    }
}
