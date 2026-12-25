<?php

namespace App\Http\Controllers;

use App\Enums\RaceStatus;
use App\Models\Race;

/** The home page, the list of races, and each race's public page. */
class RaceController extends Controller
{
    public function home()
    {
        return view('home', $this->races());
    }

    public function index()
    {
        return view('races.index', $this->races());
    }

    public function show(Race $race)
    {
        abort_if($race->status === RaceStatus::Draft && auth()->user()?->role !== 'admin', 404);

        if (config("races.static_pages.{$race->slug}")) {
            return redirect($race->publicUrl());
        }

        return view('races.show', [
            'race'       => $race,
            'categories' => $race->raceCategories()->where('is_active', true)->withTakenSlots()->get()
                ->sortByDesc(fn ($category) => (float) $category->distance_km)->values(),
        ]);
    }

    private function races(): array
    {
        $categories = ['raceCategories' => fn ($query) => $query->where('is_active', true)];

        return [
            'upcoming' => Race::upcoming()->with($categories)->get(),
            'past'     => Race::past()->with($categories)->get(),
        ];
    }
}
