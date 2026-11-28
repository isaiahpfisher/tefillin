<?php

namespace App\Actions\Fortify;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Enums\Strictness;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules, ProfileValidationRules;

    /**
     * Validate and create a newly registered user.
     *
     * @param  array<string, string>  $input
     */
    public function create(array $input): User
    {
        Validator::make($input, [
            ...$this->profileRules(),
            'password' => $this->passwordRules(),
        ])->validate();

        return User::create([
            'name' => $input['name'],
            'email' => $input['email'],
            'timezone' => $this->detectedTimezone($input['timezone'] ?? null),
            'password' => $input['password'],
            'strictness' => Strictness::tryFrom(config()->string('tefillin.default_strictness')) ?? Strictness::Standard,
        ]);
    }

    /**
     * The time zone is detected by the browser and sent in a hidden field,
     * so an unrecognized value falls back to UTC rather than blocking
     * sign-up. The user can correct it in settings.
     */
    private function detectedTimezone(?string $timezone): string
    {
        $valid = $timezone !== null && Validator::make(
            ['timezone' => $timezone],
            ['timezone' => $this->timezoneRules()],
        )->passes();

        return $valid ? $timezone : 'UTC';
    }
}
