<?php

namespace App\Http\Controllers\Admin;

use App\Enums\RaceStatus;
use App\Enums\VolunteerApplicationStatus;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\PaymentProof;
use App\Models\Race;
use App\Models\Registration;
use App\Models\RegistrationGroup;
use App\Models\VolunteerApplication;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/** What needs attention, and how each race is doing. One race's own numbers are on its Overview tab. */
class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $days = (int) $request->query('range') === 30 ? 30 : 7;

        return view('admin.dashboard', [
            'waiting' => $this->waiting(),
            // [race, how many people still need a role]
            'offers'  => Race::needingVolunteers()->withCount(['raceVolunteers as offers_count' => fn ($q) => $q->toAssign()])
                ->orderBy('starts_on')->get()->where('offers_count', '>', 0),
            'races'   => $this->races(),
            'days'    => $days,
            'revenue' => $this->revenue($days),
        ]);
    }

    /** Counts of what an admin still has to act on. Each one matches the list it links to. */
    private function waiting(): array
    {
        return [
            'registrations' => Registration::where('status', 'payment_submitted')->count(),
            'groups'        => RegistrationGroup::groups()->where('payment_status', 'pending')->count(),
            'orders'        => Order::where('status', 'payment_submitted')->count(),
            'volunteers'    => VolunteerApplication::where('status', VolunteerApplicationStatus::Received)->count(),
        ];
    }

    /** Open races, the soonest first. */
    private function races(): Collection
    {
        return Race::where('status', RaceStatus::Open)
            ->with(['raceCategories' => fn ($q) => $q->withTakenSlots()])
            ->withCount(['registrations as pending_count' => fn ($q) => $q->where('registrations.status', 'payment_submitted')])
            ->withSum(['registrations as approved_revenue' => fn ($q) => $q->where('registrations.status', 'approved')], 'price_paid')
            ->orderBy('starts_on')
            ->get();
    }

    /**
     * Money in per day, by the day its payment was verified in Philippine time.
     *
     * @return Collection<int, array{date: string, entries: float, shop: float}>
     */
    private function revenue(int $days): Collection
    {
        $today = CarbonImmutable::today(Race::TIMEZONE);
        $start = $today->subDays($days - 1);
        $day   = fn ($time) => $time->copy()->timezone(Race::TIMEZONE)->toDateString();

        $entries = PaymentProof::with('registration:id,price_paid')
            ->where('verified_at', '>=', $start->utc())
            ->whereHas('registration', fn ($q) => $q->where('status', 'approved'))
            ->get()
            ->groupBy(fn ($proof) => $day($proof->verified_at))
            ->map(fn ($proofs) => (float) $proofs->sum('registration.price_paid'));

        $shop = Order::whereNotIn('status', Order::RELEASES_STOCK)
            ->where('payment_verified_at', '>=', $start->utc())
            ->get(['id', 'total', 'payment_verified_at'])
            ->groupBy(fn ($order) => $day($order->payment_verified_at))
            ->map(fn ($orders) => (float) $orders->sum('total'));

        return collect(range(0, $days - 1))->map(function ($n) use ($start, $entries, $shop) {
            $date = $start->addDays($n);

            return [
                'date'    => $date->format('M j'),
                'entries' => $entries[$date->toDateString()] ?? 0.0,
                'shop'    => $shop[$date->toDateString()] ?? 0.0,
            ];
        });
    }
}
