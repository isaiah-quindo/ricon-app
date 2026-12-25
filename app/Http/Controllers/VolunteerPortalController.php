<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class VolunteerPortalController extends Controller
{
    public function __invoke(Request $request)
    {
        return view('volunteer.dashboard', [
            'user'         => $request->user(),
            'applications' => $request->user()->volunteerApplications()->with('preferredRoles')->latest()->get(),
        ]);
    }
}
