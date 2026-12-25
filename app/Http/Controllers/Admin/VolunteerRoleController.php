<?php

namespace App\Http\Controllers\Admin;

use App\Enums\RaceVolunteerStatus;
use App\Http\Controllers\Controller;
use App\Models\Race;
use App\Models\RaceVolunteer;
use App\Models\VolunteerRole;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * The list of volunteer roles, shared by every race, the application form and the public volunteer page.
 * Edited from a race's Roles and Days page, so everything goes back there.
 */
class VolunteerRoleController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        // A removed role still holds its name for past races. Adding the name again brings it back.
        $role = VolunteerRole::whereRaw('lower(name) = ?', [mb_strtolower($data['name'])])->where('is_active', false)->first()
            ?? new VolunteerRole(['sort_order' => VolunteerRole::max('sort_order') + 1]);
        $role->fill([...$data, 'is_active' => true])->save();

        return back()->with('success', "{$role->name} added. Enter how many people this race needs.");
    }

    public function update(Request $request, VolunteerRole $volunteerRole): RedirectResponse
    {
        $volunteerRole->update($this->validated($request, $volunteerRole));

        return back()->with('success', "{$volunteerRole->name} saved.");
    }

    /** Takes the role off every race that isn't over. It's kept for the record if anyone ever chose it or had it. */
    public function destroy(VolunteerRole $volunteerRole): RedirectResponse
    {
        $error = DB::transaction(function () use ($volunteerRole) {
            $roles = VolunteerRole::where('is_active', true)->lockForUpdate()->get();
            $races = Race::needingVolunteers()->whereHas('volunteerRoles', fn ($q) => $q->whereKey($volunteerRole->id))
                ->withCount('volunteerRoles')->orderBy('starts_on')->get();
            Race::whereKey($races->modelKeys())->lockForUpdate()->get();

            $assigned = RaceVolunteer::with('race')->whereIn('race_id', $races->modelKeys())
                ->where('status', RaceVolunteerStatus::Assigned)->where('volunteer_role_id', $volunteerRole->id)->first();

            if ($assigned) {
                return "{$volunteerRole->name} has people assigned at {$assigned->race->name}, so it can't be removed. Move them first.";
            }

            if ($only = $races->firstWhere('volunteer_roles_count', 1)) {
                return "{$volunteerRole->name} is the only role {$only->name} needs. Add another role to that race first.";
            }

            if ($roles->except($volunteerRole->id)->isEmpty()) {
                return 'This is the only role left. Add another one first.';
            }

            DB::table('race_volunteer_roles')->where('volunteer_role_id', $volunteerRole->id)->whereIn('race_id', $races->modelKeys())->delete();
            $this->wasUsed($volunteerRole) ? $volunteerRole->update(['is_active' => false]) : $volunteerRole->delete();

            return null;
        });

        return back()->with($error ? 'error' : 'success', $error ?? "{$volunteerRole->name} removed.");
    }

    private function wasUsed(VolunteerRole $role): bool
    {
        return RaceVolunteer::where('volunteer_role_id', $role->id)->orWhere('emailed_role_id', $role->id)->exists()
            || collect(['race_volunteer_roles', 'race_volunteer_preferences', 'volunteer_application_role'])
                ->contains(fn ($table) => DB::table($table)->where('volunteer_role_id', $role->id)->exists());
    }

    private function validated(Request $request, ?VolunteerRole $role = null): array
    {
        $taken = function ($attribute, $name, $fail) use ($role) {
            $other = VolunteerRole::whereRaw('lower(name) = ?', [mb_strtolower($name)])->when($role, fn ($q) => $q->whereKeyNot($role->id))->first();

            if ($other?->is_active) {
                $fail('There is already a role with this name.');
            } elseif ($other && $role) {
                $fail('A removed role had this name. Add it again as a new role instead.');
            }
        };

        return $request->validateWithBag('role', [
            'name'        => ['required', 'string', 'max:100', $taken],
            'category'    => ['required', Rule::in(array_keys(config('volunteer.role_categories')))],
            'description' => ['required', 'string', 'max:500'],
        ]);
    }
}
