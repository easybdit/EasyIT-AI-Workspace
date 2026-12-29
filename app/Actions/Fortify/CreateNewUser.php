<?php

namespace App\Actions\Fortify;

use App\Models\Team;
use App\Models\User;
use App\Support\Teams;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules;

    public function create(array $input): User
    {
        $firstUser = User::count() === 0;
        abort_unless($firstUser || config('easywebui.allow_registration'), 403, 'Sign-up is closed. Ask an admin for an account.');

        Validator::make($input, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique(User::class)],
            'password' => $this->passwordRules(),
            'team_name' => ['nullable', 'string', 'max:120'],
        ])->validate();

        return DB::transaction(function () use ($input, $firstUser) {
            $user = User::create([
                'name' => $input['name'],
                'email' => $input['email'],
                'password' => Hash::make($input['password']),
            ]);

            // SaaS: every sign-up gets its own team (tenant).
            // Self-hosted: the first person owns the organisation, later sign-ups join it as members.
            $orgTeam = config('easywebui.mode') === 'selfhosted' ? Team::orderBy('id')->first() : null;
            if ($orgTeam && ! $firstUser) {
                $orgTeam->users()->attach($user->id, ['role' => 'member']);
                $team = $orgTeam;
            } else {
                $team = Teams::createFor($user, $input['team_name'] ?? null);
            }
            if ($firstUser) {
                $user->forceFill(['is_super_admin' => true]);
            }
            $user->forceFill(['current_team_id' => $team->id])->save();

            return $user;
        });
    }
}
