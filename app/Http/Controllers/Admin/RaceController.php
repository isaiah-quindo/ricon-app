<?php

namespace App\Http\Controllers\Admin;

use App\Enums\RaceStatus;
use App\Http\Controllers\Controller;
use App\Models\Race;
use App\Models\Registration;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class RaceController extends Controller
{
    private const IMAGE_RULE = 'nullable|image|mimes:jpg,jpeg,png,webp|max:5120';

    public function index()
    {
        return view('admin.races.index', [
            'races' => Race::withCount(['raceCategories', 'registrations'])->orderByDesc('starts_on')->get(),
        ]);
    }

    public function create()
    {
        // Most races are paid to the same account, so start from the last one used.
        $previous = $this->latestRace();

        return view('admin.races.create', [
            'race' => new Race([
                'contact_email'          => $previous?->contact_email,
                'payment_bank'           => $previous?->payment_bank,
                'payment_account_name'   => $previous?->payment_account_name,
                'payment_account_number' => $previous?->payment_account_number,
                'payment_qr'             => $previous?->payment_qr,
                'waiver'                 => File::get(resource_path('markdown/default-waiver.md')),
            ]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge(['slug' => Str::slug($request->input('slug') ?: $request->input('name'))]);
        $slug = $request->validate([
            // tgc100-2026 is the address of that race's hand-made pages.
            'slug' => 'required|string|max:255|not_in:tgc100-2026|unique:races,slug',
        ], array_fill_keys(['slug.unique', 'slug.not_in'], 'Another race already uses this address. Add the year, for example.'));

        $race = new Race([...$this->validated($request), ...$slug]);

        // The form offers the previous race's QR, which is only right for the same account.
        $previous = $this->latestRace();
        if ($previous && $previous->payment_account_number === $race->payment_account_number) {
            $race->payment_qr = $previous->payment_qr;
        }
        if ($previous) {
            $race->fill($previous->only('credit_hours', 'credit_amount', 'kit_hours')); // volunteer rewards
        }

        $this->saveImages($request, $race);
        $race->save();

        return redirect()->route('admin.races.categories.index', $race)->with('success', 'Race created. Add its categories next.');
    }

    public function show(Race $race)
    {
        $count = fn (?string $status = null) => Registration::forRace($race)
            ->when($status, fn ($q) => $q->where('status', $status))
            ->count();

        return view('admin.races.show', [
            'race'       => $race,
            'categories' => $race->raceCategories()->withTakenSlots()
                ->withCount(['registrations as approved_count' => fn ($q) => $q->where('status', 'approved')])
                ->withSum(['registrations as approved_revenue' => fn ($q) => $q->where('status', 'approved')], 'price_paid')
                ->orderByDesc('price')
                ->get(),
            'stats'      => [
                'total'    => $count(),
                'pending'  => $count('payment_submitted'),
                'approved' => $count('approved'),
                'rejected' => $count('rejected'),
                'revenue'  => Registration::forRace($race)->where('status', 'approved')->sum('price_paid'),
            ],
        ]);
    }

    public function edit(Race $race)
    {
        return view('admin.races.edit', compact('race'));
    }

    public function update(Request $request, Race $race): RedirectResponse
    {
        $data = $this->validated($request, $race);

        if ($race->isWaiverLocked()) {
            unset($data['waiver']);
        }

        $race->fill($data);

        // The old QR would still send money to the old account.
        $qrRemoved = $race->isDirty('payment_account_number') && $race->payment_qr && ! $request->hasFile('payment_qr');
        if ($qrRemoved) {
            $race->payment_qr = null;
        }

        $this->saveImages($request, $race);
        $race->save();

        return redirect()->route('admin.races.show', $race)->with(
            'success',
            'Race updated.' . ($qrRemoved ? ' The QR code was removed because the account number changed. Upload the new one.' : ''),
        );
    }

    public function updateStatus(Request $request, Race $race): RedirectResponse
    {
        $status = RaceStatus::from($request->validate(['status' => ['required', Rule::enum(RaceStatus::class)]])['status']);

        if ($status === RaceStatus::Open && $missing = $race->missingToOpen()) {
            return back()->with('error', "Can't open this race yet. Still missing: " . implode(', ', $missing) . '.');
        }

        $race->update(['status' => $status]);

        return back()->with('success', "{$race->name} is now {$status->value}.");
    }

    public function destroy(Race $race): RedirectResponse
    {
        if ($race->raceCategories()->exists()) {
            return back()->with('error', "{$race->name} has categories, so it can't be deleted. Close it instead.");
        }

        if ($race->raceVolunteers()->exists()) {
            return back()->with('error', "{$race->name} has volunteers, so it can't be deleted.");
        }

        $race->delete();

        return redirect()->route('admin.races.index')->with('success', 'Race deleted.');
    }

    private function latestRace(): ?Race
    {
        return Race::whereNotNull('payment_account_number')->latest()->first();
    }

    private function validated(Request $request, ?Race $race = null): array
    {
        // An open race must stay complete, or its form would lose its payment details or rules.
        $needed = $race?->status === RaceStatus::Open ? 'required' : 'nullable';

        $data = $request->validate([
            'name'                   => 'required|string|max:255',
            'starts_on'              => 'required|date',
            'ends_on'                => 'nullable|date|after_or_equal:starts_on',
            'location'               => 'nullable|string|max:255',
            'contact_email'          => 'required|email|max:255',
            'registration_opens_at'  => 'nullable|date',
            'registration_closes_at' => 'nullable|date' . ($request->filled('registration_opens_at') ? '|after:registration_opens_at' : ''),
            'runner_edits_until'     => 'nullable|date',
            'payment_bank'           => "{$needed}|string|max:255",
            'payment_account_name'   => "{$needed}|string|max:255",
            'payment_account_number' => "{$needed}|string|max:255",
            // Not sent once locked.
            'waiver'                 => ($race?->isWaiverLocked() ? 'nullable' : $needed) . '|string|max:50000',
            'rules'                  => "{$needed}|string|max:50000",
            'logo'                   => self::IMAGE_RULE,
            'payment_qr'             => self::IMAGE_RULE,
        ]);

        unset($data['logo'], $data['payment_qr']);

        return [
            ...$data,
            'registration_opens_at'  => Race::parseLocalTime($data['registration_opens_at'] ?? null),
            'registration_closes_at' => Race::parseLocalTime($data['registration_closes_at'] ?? null),
        ];
    }

    private function saveImages(Request $request, Race $race): void
    {
        foreach (['logo', 'payment_qr'] as $field) {
            if ($file = $request->file($field)) {
                $race->$field = $file->store('races', 's3');
            } elseif ($request->boolean("remove_{$field}")) {
                $race->$field = null;
            }
        }
    }
}
