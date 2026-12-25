<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreVolunteerApplicationRequest;
use App\Models\VolunteerRole;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/** Everyone's password and, for volunteers, their photo, contact details, shirt size and roles. */
class AccountDetailsController extends Controller
{
    public function edit(Request $request)
    {
        return view('account', [
            'user'    => $request->user(),
            'person'  => $this->application($request)->first(),
            'roles'   => VolunteerRole::active()->get(),
            'options' => config('volunteer.options'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $person = $this->application($request)->firstOrFail();
        $data   = $request->validate(StoreVolunteerApplicationRequest::detailRules(), (new StoreVolunteerApplicationRequest)->messages());

        DB::transaction(function () use ($person, $data) {
            $person->update(Arr::except($data, 'preferred_roles'));
            $person->preferredRoles()->sync($data['preferred_roles']);
        });

        return redirect()->route('dashboard')->with('success', 'Your details are saved.');
    }

    /** Their application, if it's under review or approved. */
    private function application(Request $request): HasMany
    {
        return $request->user()->volunteerApplications()->current()->with('preferredRoles')->latest();
    }
}
