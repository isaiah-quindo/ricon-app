<?php

namespace App\Http\Controllers;

use App\Models\Registration;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Lets runners update a few details of their own entries, found by their verified email. */
class MyRacesController extends Controller
{
    private const EDITABLE = [
        'mobile_number'            => 'Mobile',
        'shirt_size'               => 'Shirt size',
        'emergency_contact_name'   => 'Emergency contact',
        'emergency_contact_number' => 'Emergency number',
    ];

    public function edit(Request $request, string $registration)
    {
        $entry = $this->entry($request, $registration);

        return $entry->isEditableByRunner()
            ? view('runner.edit', ['entry' => $entry, 'race' => $entry->raceCategory->race, 'options' => ['shirt_size' => Registration::SHIRT_SIZES]])
            : $this->tooLate($entry);
    }

    public function update(Request $request, string $registration): RedirectResponse
    {
        $entry = $this->entry($request, $registration);

        if (! $entry->isEditableByRunner()) {
            return $this->tooLate($entry);
        }

        $data = $request->validate([
            'mobile_number'            => 'required|string|max:20',
            'shirt_size'               => 'required|in:' . implode(',', Registration::SHIRT_SIZES),
            'emergency_contact_name'   => 'required|string|max:255',
            'emergency_contact_number' => 'required|string|max:20',
        ]);

        DB::transaction(function () use ($entry, $data) {
            $entry = Registration::lockForUpdate()->findOrFail($entry->id);
            $lines = [];

            foreach (self::EDITABLE as $field => $label) {
                if ($entry->$field !== $data[$field]) {
                    // On one line, so the text can't pass for another note.
                    $lines[] = "{$label}: " . Str::squish("{$entry->$field} → {$data[$field]}");
                }
            }

            if ($lines) {
                $entry->fill($data);
                $entry->addNote('Runner update', $lines);
                $entry->save();
            }
        });

        return redirect()->route('dashboard')->with('success', 'Your details are saved.');
    }

    /** Someone else's entry looks the same as one that doesn't exist. */
    private function entry(Request $request, string $id): Registration
    {
        return $request->user()->raceEntries()->with('raceCategory.race')->findOrFail($id);
    }

    private function tooLate(Registration $entry): RedirectResponse
    {
        return redirect()->route('dashboard')
            ->with('error', "These details can't be changed here anymore. Email {$entry->raceCategory->race->contact_email} for help.");
    }
}
