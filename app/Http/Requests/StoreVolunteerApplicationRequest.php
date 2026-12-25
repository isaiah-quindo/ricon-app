<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class StoreVolunteerApplicationRequest extends FormRequest
{
    /** Admins review applications, so they apply from a separate volunteer account. */
    public function authorize(): bool
    {
        return $this->user()?->role !== 'admin';
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->email)) {
            $this->merge(['email' => Str::lower(trim($this->email))]);
        }
    }

    public function rules(): array
    {
        // Someone logged in applies as themselves, so account fields are only asked of new people.
        $account = $this->user() ? [] : [
            ...User::NAME_RULES,
            'email'     => ['required', 'email', 'max:255', Rule::unique(User::class)],
            'password'  => ['required', 'confirmed', Password::defaults()],
        ];

        return $account + self::detailRules() + [
            'shirt_size'                  => ['required', Rule::in(config('volunteer.options.shirt_size'))],
            'running_experience'          => ['required', 'array', 'min:1'],
            'running_experience.*'        => [$this->option('running_experience')],
            'years_running'               => ['required', $this->option('years_running')],
            'longest_trail_run'           => ['nullable', $this->option('longest_trail_run')],
            'longest_distance'            => ['nullable', $this->option('longest_distance')],
            'previous_event_experience'   => ['nullable', 'array'],
            'previous_event_experience.*' => [$this->option('previous_event_experience')],
            'previous_volunteer_roles'    => ['nullable', 'array'],
            'previous_volunteer_roles.*'  => [$this->option('previous_volunteer_roles')],
            'previous_roles_other'        => ['nullable', 'string', 'max:255'],
            'skills_certifications'       => ['nullable', 'array'],
            'skills_certifications.*'     => [$this->option('skills_certifications')],
            'physical_readiness'          => ['nullable', 'array'],
            'physical_readiness.*'        => [$this->option('physical_readiness')],

            'motivation'        => ['required', 'string', 'max:600'],
            'contribution'      => ['nullable', 'string', 'max:400'],
            'heard_from'        => ['required', $this->option('heard_from')],
            'placement_notes'   => ['nullable', 'string', 'max:255'],
        ];
    }

    /** The answers a volunteer can change later on their own page. Not the shirt size, since shirts are ordered early. */
    public static function detailRules(): array
    {
        return [
            'mobile_number'     => ['required', 'string', 'min:7', 'max:50'],
            'city_province'     => ['required', 'string', 'max:255'],
            'preferred_roles'   => ['required', 'array', 'min:1', 'max:' . config('volunteer.max_preferred_roles')],
            'preferred_roles.*' => ['uuid', 'distinct', Rule::exists('volunteer_roles', 'id')->where('is_active', true)],
        ];
    }

    public function messages(): array
    {
        return [
            'email.unique'           => 'This email already has an account. Log in first, then apply.',
            'preferred_roles.required' => 'Choose at least one role that interests you.',
            'preferred_roles.max'    => 'Choose up to 3 roles.',
        ];
    }

    private function option(string $key): \Illuminate\Validation\Rules\In
    {
        return Rule::in(config("volunteer.options.{$key}"));
    }
}
