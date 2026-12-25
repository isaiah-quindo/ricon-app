<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\VolunteerApplication;
use App\Models\VolunteerRole;
use App\Services\VolunteerCredits;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** The people accepted as volunteers. Deciding who gets in happens in VolunteerApplicationController. */
class VolunteerController extends Controller
{
    public function index(Request $request)
    {
        $volunteers = $this->filtered($request)->paginate(20)->withQueryString();

        return view('admin.volunteers.index', [
            'volunteers' => $volunteers,
            'credits'    => $this->credits($volunteers->getCollection()),
            'total'      => VolunteerApplication::approved()->count(),
            'roles'      => VolunteerRole::orderBy('sort_order')->pluck('name'),
            'sizes'      => config('volunteer.options.shirt_size'),
        ]);
    }

    public function export(Request $request)
    {
        $volunteers = $this->filtered($request)->get();

        return response()->streamDownload(function () use ($volunteers) {
            $handle = fopen('php://output', 'w');

            fputcsv($handle, ['volunteer_id', 'full_name', 'mobile_number', 'email', 'city_province', 'shirt_size', 'interested_in', 'volunteer_since']);

            foreach ($volunteers as $volunteer) {
                fputcsv($handle, [
                    $volunteer->volunteer_code,
                    $volunteer->full_name,
                    $volunteer->mobile_number,
                    $volunteer->email,
                    $volunteer->city_province,
                    $volunteer->shirt_size,
                    implode('; ', $volunteer->roleNames()),
                    $volunteer->reviewed_at?->timezone('Asia/Manila')->toDateString(),
                ]);
            }

            fclose($handle);
        }, 'volunteers-' . now()->format('Y-m-d') . '.csv', ['Content-Type' => 'text/csv']);
    }

    /** @return array<string, ?string> application id => "₱1,500 credit". Only looks up people with recorded hours. */
    private function credits(Collection $volunteers): array
    {
        $worked = VolunteerApplication::whereHas('raceVolunteers', fn ($q) => $q->whereNotNull('reward'))
            ->where(fn ($q) => $q->whereIn('user_id', $volunteers->pluck('user_id')->filter())
                ->orWhereIn(DB::raw('lower(email)'), $volunteers->map(fn ($person) => strtolower($person->email))))
            ->get(['user_id', 'email']);

        return $volunteers->filter(fn ($person) => $worked->contains(fn ($other) => $person->user_id
            ? $other->user_id === $person->user_id
            : strtolower($other->email) === strtolower($person->email)))
            ->mapWithKeys(fn ($person) => [$person->id => VolunteerCredits::forApplication($person)->label()])->all();
    }

    private function filtered(Request $request): Builder
    {
        $filter = fn (string $key) => is_string($request->query($key)) ? $request->query($key) : null;

        return VolunteerApplication::approved()
            ->with(['preferredRoles', 'user'])
            ->when($filter('search'), fn ($q, $term) => $q->where(fn ($q) => $q
                ->whereLike('full_name', "%{$term}%")
                ->orWhereLike('email', "%{$term}%")
                ->orWhereLike('mobile_number', "%{$term}%")
                ->orWhere(fn ($q) => $q->volunteerCode($term))))
            // Older applications stored one role as text.
            ->when($filter('role'), fn ($q, $role) => $q->where(fn ($q) => $q
                ->whereHas('preferredRoles', fn ($q) => $q->where('name', $role))
                ->orWhere('preferred_role', $role)))
            ->when($filter('shirt_size'), fn ($q, $size) => $q->where('shirt_size', $size))
            ->orderBy('full_name')
            ->orderBy('id');
    }
}
