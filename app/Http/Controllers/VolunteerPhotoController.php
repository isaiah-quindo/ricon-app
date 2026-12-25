<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** A volunteer's profile photo. Files are private: only they and admins can open one. */
class VolunteerPhotoController extends Controller
{
    public function show(Request $request, User $user)
    {
        abort_unless($user->avatar_path && ($request->user()->is($user) || $request->user()->role === 'admin'), 404);
        $photo = rescue(fn () => $this->disk()->get($user->avatar_path), report: false);
        abort_unless($photo, 404);

        // The address changes with each photo, so browsers can keep it.
        return response($photo, 200, [
            'Content-Type'           => ['png' => 'image/png', 'webp' => 'image/webp'][pathinfo($user->avatar_path, PATHINFO_EXTENSION)] ?? 'image/jpeg',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control'          => 'private, max-age=604800',
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $this->volunteer($request);
        // The page crops and shrinks photos first, so they are normally far smaller than this.
        $request->validate(['photo' => 'required|image|mimes:jpg,jpeg,png,webp|max:2048|dimensions:max_width=6000,max_height=6000'], [
            'photo.*' => 'Choose a JPG, PNG or WebP photo smaller than 2 MB.',
        ]);

        // Storage can refuse without an error, so check that we got a path back.
        $path = rescue(fn () => $request->file('photo')->store('volunteer_photos', config('volunteer.photo_disk')));

        if (! $path) {
            return back()->withErrors(['photo' => "We couldn't save your photo. Try again later."]);
        }

        $this->replace($user, $path);

        return redirect()->route('volunteer.details.edit')->with('success', 'Your photo is saved.');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $this->replace($this->volunteer($request), null);

        return redirect()->route('volunteer.details.edit')->with('success', 'Your photo is removed.');
    }

    private function replace(User $user, ?string $path): void
    {
        $old = $user->avatar_path;
        $user->forceFill(['avatar_path' => $path])->save();

        if ($old) {
            rescue(fn () => $this->disk()->delete($old));
        }
    }

    /** Same people who can edit their details: under review or approved. */
    private function volunteer(Request $request): User
    {
        abort_unless($request->user()->volunteerApplications()->current()->exists(), 404);

        return $request->user();
    }

    private function disk()
    {
        return Storage::disk(config('volunteer.photo_disk'));
    }
}
