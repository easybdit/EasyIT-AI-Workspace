<?php

namespace App\Actions\Fortify;

use App\Models\Team;
use App\Models\TeamInvite;
use App\Models\User;
use App\Support\SetupCode;
use App\Support\Teams;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules;

    public function create(array $input): User
    {
        // One sign-up at a time, so two people can never both become the first owner.
        return Cache::lock('easyit-sign-up', 20)->block(10, fn () => $this->createLocked($input));
    }

    protected function createLocked(array $input): User
    {
        $firstUser = User::count() === 0;
        $invite = ! empty($input['invite']) ? TeamInvite::withoutGlobalScopes()->where('token', (string) $input['invite'])->first() : null;
        if (! empty($input['invite']) && (! $invite || ! $invite->isUsable())) {
            throw ValidationException::withMessages(['email' => 'This invite link has expired or was used up. Ask for a new one.']);
        }
        abort_unless($firstUser || $invite || config('workspace.allow_registration'), 403, 'Sign-up is closed. Ask an admin for an invite link.');

        // The first account owns the whole install: it needs the setup code the installer showed.
        if ($firstUser && SetupCode::enabled() && ! SetupCode::matches($input['setup_code'] ?? null)) {
            throw ValidationException::withMessages(['setup_code' => 'Enter the setup code that the installer showed. You can see it again with: php artisan easyit:setup-code']);
        }

        Validator::make($input, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique(User::class)],
            'password' => $this->passwordRules(),
            'team_name' => ['nullable', 'string', 'max:120'],
        ])->validate();

        $user = DB::transaction(function () use ($input, $firstUser, $invite) {
            $user = User::create([
                'name' => $input['name'],
                'email' => $input['email'],
                'password' => Hash::make($input['password']),
            ]);

            // SaaS: every sign-up gets its own team (tenant).
            // Self-hosted: the first person owns the organisation, later sign-ups join it as members.
            // An invite link puts the person straight into that team with the invite's role.
            // Without one, self-hosted sign-ups wait for an admin's approval unless the admin turned that off.
            $orgTeam = config('workspace.mode') === 'selfhosted' ? Team::orderBy('id')->first() : null;
            if ($invite) {
                $team = $invite->team;
                $team->users()->attach($user->id, ['role' => $invite->role]);
                $invite->increment('uses');
            } elseif ($orgTeam && ! $firstUser) {
                $orgTeam->users()->attach($user->id, ['role' => $orgTeam->setting('signup.require_approval') ? 'pending' : 'member']);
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

        if ($firstUser) {
            SetupCode::forget();
        }

        return $user;
    }
}
