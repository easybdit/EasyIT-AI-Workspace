<?php

namespace App\Support;

use App\Models\Team;
use App\Models\User;

/** Who runs this install: the rules that are about the whole install, not one team. */
class Install
{
    /**
     * On a self-hosted install the organisation is the first team. Other teams
     * can exist (for example in tests), but only the organisation owns the install.
     */
    public static function organisationTeam(): ?Team
    {
        return config('workspace.mode') === 'selfhosted' ? Team::query()->orderBy('id')->first() : null;
    }

    /**
     * Backups hold every team's data, so only the install's own owner may make,
     * download or restore them: the first account (super admin), or an owner of
     * the organisation team on a self-hosted install. Owning some other team is not enough.
     */
    public static function canManageBackups(?User $user): bool
    {
        if (! $user) {
            return false;
        }
        if ($user->is_super_admin) {
            return true;
        }
        $org = self::organisationTeam();

        return $org !== null && $user->roleIn($org) === 'owner';
    }
}
