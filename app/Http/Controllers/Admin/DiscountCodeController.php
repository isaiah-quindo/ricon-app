<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DiscountCode;
use App\Models\RaceCategory;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class DiscountCodeController extends Controller
{
    public function index(Request $request)
    {
        $status = $request->input('status', 'all');

        $query = DiscountCode::with('raceCategories.race')->withCount('registrations');

        if ($status === 'active') {
            $query->where('is_active', true);
        } elseif ($status === 'inactive') {
            $query->where('is_active', false);
        }

        $codes = $query->orderByDesc('created_at')->get();

        return view('admin.discount_codes.index', compact('codes', 'status'));
    }

    public function create()
    {
        $categories = $this->categoriesByRace();
        return view('admin.discount_codes.create', compact('categories'));
    }

    public function store(Request $request)
    {
        $validated = $this->validateCode($request);
        $categoryIds = $validated['race_category_ids'] ?? [];
        $validated['all_races'] = $validated['race'] === 'all';
        unset($validated['race'], $validated['race_category_ids']);

        $validated['code'] = strtoupper($validated['code']);
        $validated['is_active'] = (bool) ($validated['is_active'] ?? false);
        $validated['one_per_email'] = (bool) ($validated['one_per_email'] ?? false);

        DiscountCode::create($validated)->raceCategories()->sync($categoryIds);

        return redirect()->route('admin.discount-codes.index')
            ->with('success', 'Discount code created.');
    }

    public function edit(DiscountCode $discountCode)
    {
        $categories = $this->categoriesByRace();
        $discountCode->load('raceCategories');

        return view('admin.discount_codes.edit', compact('discountCode', 'categories'));
    }

    public function update(Request $request, DiscountCode $discountCode)
    {
        $validated = $this->validateCode($request, $discountCode->id);
        $categoryIds = $validated['race_category_ids'] ?? [];
        $validated['all_races'] = $validated['race'] === 'all';
        unset($validated['race'], $validated['race_category_ids']);

        $validated['code'] = strtoupper($validated['code']);
        $validated['is_active'] = (bool) ($validated['is_active'] ?? false);
        $validated['one_per_email'] = (bool) ($validated['one_per_email'] ?? false);

        $discountCode->update($validated);
        $discountCode->raceCategories()->sync($categoryIds);

        return redirect()->route('admin.discount-codes.index')
            ->with('success', 'Discount code updated.');
    }

    /** Newest race first, then by name. */
    private function categoriesByRace()
    {
        return RaceCategory::with('race')->orderBy('name')->get()
            ->sortByDesc(fn ($category) => $category->race->starts_on)
            ->values();
    }

    private function validateCode(Request $request, ?string $ignoreId = null): array
    {
        $allRaces = $request->input('race') === 'all';

        return $request->validate([
            'code'                => ['required', 'string', 'max:50', 'alpha_dash', Rule::unique('discount_codes', 'code')->ignore($ignoreId)],
            // Either every race, or any number of categories within one race.
            'race'                => ['required', 'string', $allRaces ? 'in:all' : Rule::exists('races', 'id')],
            'race_category_ids'   => $allRaces ? 'exclude' : 'required|array|min:1',
            'race_category_ids.*' => $allRaces ? 'exclude' : ['string', Rule::exists('race_categories', 'id')->where('race_id', $request->string('race')->value())],
            'discount_percentage' => 'required|numeric|min:0.01|max:100',
            'max_uses'            => 'nullable|integer|min:1',
            'expires_at'          => 'nullable|date|after:now',
            'one_per_email'       => 'nullable|boolean',
            'is_active'           => 'nullable|boolean',
            'description'         => 'nullable|string|max:255',
        ], [
            'race.required'              => 'Choose a race.',
            'race.exists'                => 'Choose a race.',
            'race_category_ids.*.exists' => 'Choose categories from the selected race.',
            'race_category_ids.required' => 'Choose at least one race category.',
            'race_category_ids.min'      => 'Choose at least one race category.',
        ]);
    }
}
