<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreVolunteerApplicationRequest;
use App\Models\VolunteerApplication;
use App\Models\VolunteerRole;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/** The contact details, shirt size and roles a volunteer can keep up to date. */
class VolunteerDetailsController extends Controller
{
    public function edit(Request $request)
    {
        return view('volunteer.details', [
            'user'    => $request->user(),
            'person'  => $this->person($request),
            'roles'   => VolunteerRole::active()->get(),
            'options' => config('volunteer.options'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $person = $this->person($request);
        $data   = $request->validate(StoreVolunteerApplicationRequest::detailRules(), (new StoreVolunteerApplicationRequest)->messages());

        DB::transaction(function () use ($person, $data) {
            $person->update(Arr::except($data, 'preferred_roles'));
            $person->preferredRoles()->sync($data['preferred_roles']);
        });

        return redirect()->route('volunteer.dashboard')->with('success', 'Your details are saved.');
    }

    /** Their application, if it's under review or approved. */
    private function person(Request $request): VolunteerApplication
    {
        return $request->user()->volunteerApplications()->current()->with('preferredRoles')->latest()->firstOrFail();
    }
}
