<?php

namespace App\Support;

use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Str;

class Teams
{
    public static function createFor(User $user, ?string $name = null): Team
    {
        $name ??= $user->name . "'s team";
        $team = Team::create(['name' => $name, 'slug' => Str::slug($name) . '-' . Str::lower(Str::random(6))]);
        $team->users()->attach($user->id, ['role' => 'owner']);

        return $team;
    }
}
