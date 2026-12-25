<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreVolunteerApplicationRequest;
use App\Mail\VolunteerApplicationReceived;
use App\Models\User;
use App\Models\VolunteerApplication;
use App\Models\VolunteerRole;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

class VolunteerApplicationController extends Controller
{
    /** The public landing page. */
    public function index(Request $request)
    {
        return view('volunteer.index', [
            'roles'      => VolunteerRole::active()->get(['id', 'name', 'category', 'description']),
            'hasApplied' => (bool) $request->user()?->volunteerApplications()->exists(),
        ]);
    }

    public function create(Request $request)
    {
        $user = $request->user();
        $roles = VolunteerRole::active()->get(['id', 'name']);

        return view('volunteer.apply', [
            'roles'              => $roles,
            // Set when they came from "Apply for this role" on the landing page.
            'pickedRole'         => $roles->firstWhere('id', $request->query('role')),
            'options'            => config('volunteer.options'),
            'current'            => $user?->volunteerApplications()->current()->latest()->first(),
            // Saves returning volunteers from typing their contact details again.
            'last'               => $user?->volunteerApplications()->latest()->first(),
        ]);
    }

    /** Saves the application and, for someone new, the volunteer account it belongs to. */
    public function store(StoreVolunteerApplicationRequest $request)
    {
        $data = $request->validated();
        $isNew = ! $request->user();

        [$user, $application] = DB::transaction(function () use ($request, $data) {
            $user = $request->user() ? $this->returningUser($request->user()) : $this->newVolunteer($data);

            $application = new VolunteerApplication(Arr::except($data, ['full_name', 'email', 'password', 'preferred_roles']));
            $application->fill(['full_name' => $user->name, 'email' => $user->email]);
            $application->user()->associate($user);
            $application->save();
            $application->preferredRoles()->attach($data['preferred_roles']);

            return [$user, $application];
        });

        if ($isNew) {
            Auth::login($user);
            $request->session()->regenerate();
        }

        // A mail outage must never lose an application. They can resend the verification link later.
        if ($isNew) {
            rescue(fn () => event(new Registered($user)));
        }
        rescue(fn () => Mail::to($user->email)->send(new VolunteerApplicationReceived($application)));

        return response()->json(['status' => 'created', 'verify_email' => ! $user->hasVerifiedEmail()]);
    }

    private function newVolunteer(array $data): User
    {
        $user = new User(['name' => $data['full_name'], 'email' => $data['email'], 'password' => $data['password']]);
        $user->role = 'volunteer';
        $user->save();

        return $user;
    }

    private function returningUser(User $user): User
    {
        // Locked so a double click can't create two applications.
        $user = User::lockForUpdate()->findOrFail($user->id);

        if ($current = $user->volunteerApplications()->current()->first()) {
            throw ValidationException::withMessages([
                'application' => $current->isOpen()
                    ? 'You already have an application under review.'
                    : 'You are already a RiCON volunteer.',
            ]);
        }

        // A plain account becomes a volunteer.
        if ($user->role === 'user') {
            $user->role = 'volunteer';
            $user->save();
        }

        return $user;
    }
}
