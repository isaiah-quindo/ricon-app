<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Race;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** What volunteer hours earn at each race, and which entries a free race kit pays for. Hours already recorded keep their reward. */
class VolunteerRewardController extends Controller
{
    public function index()
    {
        return view('admin.volunteer_rewards.index', [
            'races' => Race::with(['raceCategories' => fn ($q) => $q->orderBy('name')])->orderByDesc('starts_on')->get(),
        ]);
    }

    public function update(Request $request, Race $race): RedirectResponse
    {
        $back = route('admin.volunteer-rewards.index') . "#race-{$race->id}";

        try {
            $data = Validator::make($request->all(), [
                'credit_hours'  => 'required|numeric|min:0.25|max:200',
                'credit_amount' => 'required|numeric|min:0|max:100000',
                'kit_hours'     => 'required|numeric|max:200|gt:credit_hours',
                'free_kit'      => 'nullable|array',
                'free_kit.*'    => ['uuid', Rule::exists('race_categories', 'id')->where('race_id', $race->id)],
            ], [
                'kit_hours.gt' => 'A free race kit must need more hours than the credit.',
            ], ['credit_hours' => 'hours for credit', 'credit_amount' => 'credit amount', 'kit_hours' => 'hours for a free race kit', 'free_kit.*' => 'category'])->validate();
        } catch (ValidationException $e) {
            throw $e->redirectTo($back);
        }

        DB::transaction(function () use ($race, $data) {
            $race->update(Arr::except($data, 'free_kit'));
            // Nobody can enter a race that's over, so its categories aren't on the form.
            if (! $race->isOver()) {
                $race->raceCategories()->update(['free_kit' => false]);
                $race->raceCategories()->whereIn('id', $data['free_kit'] ?? [])->update(['free_kit' => true]);
            }
        });

        return redirect()->to($back)->with('success', "Rewards for {$race->name} saved.");
    }
}
