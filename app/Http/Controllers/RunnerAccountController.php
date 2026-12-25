<?php

namespace App\Http\Controllers;

use App\Mail\RunnerAccountInvite;
use App\Models\Registration;
use App\Models\User;
use App\Services\RunnerAccountLink;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rules\Password;

/** Turns the link in a race email into an account. See RunnerAccountLink. */
class RunnerAccountController extends Controller
{
    public function create(Request $request)
    {
        $link = RunnerAccountLink::read($request->query('key'));

        if (! $link) {
            return response()->view('auth.claim', ['state' => 'invalid'], 404);
        }

        $user = RunnerAccountLink::user($link['email']);

        if ($request->user() && ! $request->user()->is($user)) {
            return view('auth.claim', ['state' => 'other-account']);
        }

        if (RunnerAccountLink::hasAccount($user)) {
            return $this->toLogin();
        }

        // Doesn't show the address: an old email may have been forwarded.
        if ($link['expired']) {
            return view('auth.claim', ['state' => 'expired', 'key' => $request->query('key')]);
        }

        return view('auth.claim', [
            'state' => 'create',
            'key'   => $request->query('key'),
            'email' => $link['email'],
            // Names from the unfinished account, or from their latest entry.
            'names' => $user?->first_name ? $user : Registration::forEmail($link['email'])->latest()->first(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $link = RunnerAccountLink::read($request->input('key'));

        // Back to the page above, which explains what's wrong.
        if (! $link || $link['expired']) {
            return redirect()->route('runner.account.create', ['key' => $request->input('key')]);
        }

        $data = $request->validate([
            ...User::NAME_RULES,
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);

        $user = DB::transaction(function () use ($link, $data) {
            // Creates the row first, so two clicks can't make two accounts.
            User::query()->insertOrIgnore(RunnerAccountLink::user($link['email']) ? [] : [[
                'name' => "{$data['first_name']} {$data['last_name']}", 'email' => $link['email'], 'password' => '', 'created_at' => now(), 'updated_at' => now(),
            ]]);
            $user = User::whereRaw('lower(email) = ?', [$link['email']])->lockForUpdate()->firstOrFail();

            if (RunnerAccountLink::hasAccount($user)) {
                return null;
            }

            // Someone else may have signed up with this email and be waiting for it to be verified.
            // The new password and logging out their sessions leaves only the owner of the email.
            $user->forceFill([...$data, 'email_verified_at' => now()])->save();
            $user->logOutEverywhere();

            return $user;
        });

        if (! $user) {
            return $this->toLogin();
        }

        event(new Verified($user));
        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('dashboard')->with('success', 'Your account is ready.');
    }

    /** A new link for an expired one, sent only to the address the old one was for. */
    public function resend(Request $request): RedirectResponse
    {
        if ($link = RunnerAccountLink::read($request->input('key'))) {
            Mail::to($link['email'])->send(new RunnerAccountInvite($link['email']));
        }

        return back()->with('status', 'We sent a new link. Check your email.');
    }

    private function toLogin(): RedirectResponse
    {
        if (Auth::check()) {
            return redirect()->route('dashboard');
        }

        redirect()->setIntendedUrl(route('dashboard'));

        return redirect()->route('login')->with('status', 'You already have an account. Log in to see your races.');
    }
}
