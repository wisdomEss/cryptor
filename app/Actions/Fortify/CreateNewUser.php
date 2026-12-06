<?php

namespace App\Actions\Fortify;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules, ProfileValidationRules;

    /**
     * Validate and create a newly registered user.
     *
     * @param  array<string, string>  $input
     */

    //     return User::create([
    //         'name' => $input['name'],
    //         'email' => $input['email'],
    //         'password' => $input['password'],
    //     ]);
    // }
    public function create(array $input): User
    {
        Validator::make($input, [
            ...$this->profileRules(),
            'password' => $this->passwordRules(),
            // Acceptation explicite des conditions d'utilisation et de la politique de confidentialité.
            'terms' => ['accepted'],
        ])->validate();

        return User::create([
            'name' => $input['name'],
            'email' => $input['email'],
            'username' => $this->generateUniqueUsername($input['name']),
            'password' => Hash::make($input['password']),
            // Langue dans laquelle le compte a été créé : celle de ses e-mails tant qu'il n'en change pas.
            'language' => app()->getLocale(),
            // Preuve de l'acceptation (date) : les conditions en vigueur sont datées sur leur page.
            'terms_accepted_at' => now(),
        ]);
    }

    protected function generateUniqueUsername(string $name): string
    {
        $baseUsername = Str::slug($name);
        $username = $baseUsername;
        $counter = 1;

        while (User::where('username', $username)->exists()) {
            $username = $baseUsername.'-'.$counter;
            $counter++;
        }

        return $username;
    }
}
