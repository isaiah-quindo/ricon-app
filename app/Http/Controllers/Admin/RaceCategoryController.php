<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Race;
use App\Models\RaceCategory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class RaceCategoryController extends Controller
{
    public function index(Race $race)
    {
        return view('admin.race_categories.index', [
            'race'       => $race,
            'categories' => $race->raceCategories()->withCount('registrations')->withTakenSlots()->orderByDesc('price')->get(),
        ]);
    }

    public function create(Race $race)
    {
        return view('admin.race_categories.create', compact('race'));
    }

    public function store(Request $request, Race $race)
    {
        $data = $this->validated($request);

        $race->raceCategories()->create([...$data, 'slug' => $this->uniqueSlug($race, $data['name'])]);

        return redirect()->route('admin.races.categories.index', $race)->with('success', 'Race category created.');
    }

    public function edit(RaceCategory $raceCategory)
    {
        return view('admin.race_categories.edit', compact('raceCategory'));
    }

    public function update(Request $request, RaceCategory $raceCategory)
    {
        // The slug never changes: live tracking (config/live.php) finds a category by it.
        $raceCategory->update($this->validated($request));

        return redirect()->route('admin.races.categories.index', $raceCategory->race_id)->with('success', 'Race category updated.');
    }

    public function destroy(RaceCategory $raceCategory)
    {
        // Deleting a category deletes its registrations with it, so never allow that here.
        if ($raceCategory->registrations()->exists()) {
            return back()->with('error', "{$raceCategory->name} has registrations, so it can't be deleted. Turn off Active to hide it instead.");
        }

        $raceCategory->delete();

        return redirect()->route('admin.races.categories.index', $raceCategory->race_id)->with('success', 'Race category deleted.');
    }

    private function validated(Request $request): array
    {
        // Rows left blank are ignored, and the rest are put in date order so they can be typed in any.
        $request->merge(['early_birds' => collect($request->input('early_birds'))
            ->filter(fn ($row) => is_array($row) && (filled($row['price'] ?? null) || filled($row['ends_at'] ?? null)))
            ->sortBy(fn ($row) => is_string($row['ends_at'] ?? null) ? $row['ends_at'] : '9999')
            ->values()->all()]);

        $data = Validator::make($request->all(), [
            'name'                  => 'required|string|max:255',
            'price'                 => 'required|numeric|min:0',
            'early_birds'           => 'array|max:10',
            'early_birds.*.price'   => 'required|numeric|min:0|lt:price',
            'early_birds.*.ends_at' => 'required|date|distinct',
            'late_price'            => 'nullable|required_with:late_starts_at|numeric|gt:price',
            'late_starts_at'        => 'nullable|required_with:late_price|date',
            'distance_km'           => 'required|string|max:50',
            'elevation_m'           => 'nullable|string|max:50',
            'description'           => 'nullable|string',
            'max_slots'             => 'required|integer|min:1',
            'bib_start_number'      => 'required|integer|min:1',
            'is_active'             => 'boolean',
            'free_kit'              => 'boolean',
        ], [
            'early_birds.*.price.required'   => 'Enter a fee for each early bird.',
            'early_birds.*.price.lt'         => 'Each early bird fee must be lower than the regular fee.',
            'early_birds.*.ends_at.required' => 'Choose when each early bird ends.',
            'early_birds.*.ends_at.distinct' => 'Two early birds end at the same time.',
            'late_price.gt'                  => 'The late fee must be higher than the regular fee.',
            'late_price.required_with'       => 'Enter the late fee, or clear its start date.',
            'late_starts_at.required_with'   => 'Choose when the late fee starts.',
        ])->after(function ($validator) use ($request) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $earlyBirds = collect($request->input('early_birds'));

            // A later early bird that costs less is almost certainly a typo.
            if ($earlyBirds->sliding(2)->contains(fn ($pair) => (float) $pair->last()['price'] <= (float) $pair->first()['price'])) {
                $validator->errors()->add('early_birds', 'Each early bird must cost more than the one before it.');
            }

            $lateStart = Race::parseLocalTime($request->input('late_starts_at'));
            if ($lateStart && $earlyBirds->isNotEmpty() && $lateStart->lessThan(Race::parseLocalTime($earlyBirds->last()['ends_at']))) {
                $validator->errors()->add('late_starts_at', 'The late fee must start after the last early bird ends.');
            }
        })->validate();

        return [
            ...$data,
            'early_birds'    => array_map(fn ($early) => [
                'price'   => round((float) $early['price'], 2),
                'ends_at' => Race::parseLocalTime($early['ends_at'])->toIso8601String(),
            ], $data['early_birds'] ?? []) ?: null,
            'late_price'     => $data['late_price'] ?? null,
            'late_starts_at' => Race::parseLocalTime($data['late_starts_at'] ?? null),
        ];
    }

    private function uniqueSlug(Race $race, string $name): string
    {
        $base = Str::slug($name) ?: 'category';
        $slug = $base;

        for ($n = 2; $race->raceCategories()->where('slug', $slug)->exists(); $n++) {
            $slug = "{$base}-{$n}";
        }

        return $slug;
    }
}
