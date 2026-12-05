<?php

namespace App\Actions\Fortify;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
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

        return DB::transaction(function () use ($input): User {
            $user = new User([
                'name' => $input['name'],
                'email' => $input['email'],
                'password' => $input['password'],
            ]);

            $setupEmail = config('quality.local_setup_email');

            if (app()->environment('local')

                && is_string($setupEmail)
                && strtolower($setupEmail) === strtolower($user->email)
                && User::query()->where('quality_role', 'manager')->doesntExist()) {
                if (! in_array(request()->server('REMOTE_ADDR'), ['127.0.0.1', '::1'], true)
                    || request()->headers->has('Forwarded')
                    || request()->headers->has('X-Forwarded-For')) {
                    throw ValidationException::withMessages(['email' => 'Create the administrator account from the local PulseIQ browser.']);
                }

                $user->quality_role = 'manager';
            }

            $user->save();

            return $user;
        }, 3);
    }
}
