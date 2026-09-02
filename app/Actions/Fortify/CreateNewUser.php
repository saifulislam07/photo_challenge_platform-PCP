<?php

namespace App\Actions\Fortify;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Laravel\Fortify\Contracts\CreatesNewUsers;
use Spatie\Permission\Contracts\Role as RoleContract;
use Spatie\Permission\Models\Role;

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

        $user = User::create([
            'name' => $input['name'],
            'email' => $input['email'],
            'password' => $input['password'],
        ]);

        // Every member carries the `user` role from the moment they sign up,
        // so "what is this person" is answered the same way for a photographer,
        // a judge and an admin -- one lookup against roles, no special case for
        // "has no role at all". The role grants nothing; see the seeder.
        $user->assignRole($this->memberRole());

        return $user;
    }

    /**
     * The member role, created on demand.
     *
     * findOrCreate rather than findByName: registration must not 500 on a
     * database that has not been seeded, which is the state every fresh clone
     * and every `migrate:fresh` starts in.
     */
    private function memberRole(): RoleContract
    {
        return Role::findOrCreate(
            (string) config('admin-kit.roles.member_role'),
            (string) config('admin-kit.permission_guard'),
        );
    }
}
