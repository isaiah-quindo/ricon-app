<?php

namespace App\Http\Controllers;

use App\Enums\RaceVolunteerStatus as Status;
use App\Models\Race;
use App\Models\User;
use App\Models\VolunteerApplication;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** An approved volunteer applying to help at one race (an "offer" in the code). Admins decide the role. */
class VolunteerOfferController extends Controller
{
    public function edit(Request $request, Race $race)
    {
        $person = $this->person($request->user());
        $offer  = $person->raceVolunteers()->where('race_id', $race->id)->first();

        if ($offer ? ! $offer->canEdit() : ! $race->isVolunteeringOpen()) {
            return redirect()->route('dashboard')->with('error', $offer && $offer->status !== Status::Withdrawn
                ? "You can't change your application for {$race->name} here any more. If something changed, email us."
                : "We're not looking for volunteers for {$race->name} right now.");
        }

        return view('volunteer.offer', [
            'race'  => $race,
            'offer' => $offer,
            'roles' => $race->volunteerRoles,
            'days'  => $race->volunteerDays(),
            'times' => config('volunteer.times'),
            // Start from the roles they liked when they applied.
            'liked' => ($offer ?? $person)->preferredRoles->pluck('id')->all(),
        ]);
    }

    public function update(Request $request, Race $race): RedirectResponse
    {
        $person = $this->person($request->user());
        $max    = config('volunteer.max_preferred_roles');
        $days   = $race->volunteerDays()->map->toDateString()->all();

        $data = $request->validate([
            'roles'            => "required|array|min:1|max:{$max}",
            'roles.*'          => ['uuid', 'distinct', Rule::exists('race_volunteer_roles', 'volunteer_role_id')->where('race_id', $race->id)],
            'availability'     => ['required', 'array:' . implode(',', $days)],
            'availability.*'   => 'array',
            'availability.*.*' => [Rule::in(array_keys(config('volunteer.times')))],
            'note'             => 'nullable|string|max:500',
        ], [
            'roles.required'        => 'Choose at least one role.',
            'roles.max'             => "Choose up to {$max} roles.",
            'availability.required' => 'Choose at least one time you can help.',
            'availability.array'    => 'The days for this race changed. Choose your times again.',
        ]);

        DB::transaction(function () use ($race, $person, $data) {
            // Locked so a double click can't add someone twice.
            VolunteerApplication::lockForUpdate()->findOrFail($person->id);
            $offer = $race->raceVolunteers()->firstOrNew(['volunteer_application_id' => $person->id]);
            $offer->setRelation('race', $race->fresh());

            if (! $offer->canEdit()) {
                throw ValidationException::withMessages(['roles' => "You can't change this application any more. If something changed, email us."]);
            }

            $details = ['availability' => array_map(fn ($times) => array_values(array_unique($times)), array_filter($data['availability'])), 'note' => $data['note'] ?? null];
            $offer->exists && $offer->status === Status::Offered ? $offer->update($details) : $offer->startOver($details);
            $offer->preferredRoles()->sync($data['roles']);
        });

        return redirect()->route('dashboard')->with('success', "Thank you. We have your application for {$race->name}. We'll email you once we've planned the roles.");
    }

    public function withdraw(Request $request, Race $race): RedirectResponse
    {
        DB::transaction(function () use ($request, $race) {
            $offer = $this->person($request->user())->raceVolunteers()->where('race_id', $race->id)->active()->lockForUpdate()->firstOrFail();
            abort_if($offer->hours !== null, 409, 'Your hours for this race are already recorded.');
            $offer->update(['status' => Status::Withdrawn]);
        });

        return redirect()->route('dashboard')->with('success', "You're no longer volunteering for {$race->name}. Thank you for telling us.");
    }

    private function person(User $user): VolunteerApplication
    {
        return $user->volunteerApplications()->approved()->latest()->first() ?? abort(403, 'Only approved volunteers can apply to help at a race.');
    }
}
