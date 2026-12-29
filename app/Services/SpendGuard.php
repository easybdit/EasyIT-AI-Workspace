<?php

namespace App\Services;

use App\Models\Team;
use App\Models\UsageRecord;
use App\Models\User;

/**
 * Hard monthly spend limits per team and per user. When a limit is reached,
 * chat either switches to the team's fallback model (often a free local
 * Ollama model) or stops with a clear message.
 */
class SpendGuard
{
    public function monthSpend(Team $team, ?User $user = null): float
    {
        $q = UsageRecord::withoutGlobalScopes()->where('team_id', $team->id)
            ->where('created_at', '>=', now()->startOfMonth());
        if ($user) {
            $q->where('user_id', $user->id);
        }

        return (float) $q->sum('cost_usd');
    }

    /** @return array{allowed: bool, reason: ?string} */
    public function check(Team $team, User $user): array
    {
        $teamLimit = $team->setting('limits.team_monthly_usd');
        if ($teamLimit !== null && $teamLimit !== '' && $this->monthSpend($team) >= (float) $teamLimit) {
            return ['allowed' => false, 'reason' => 'team_limit'];
        }
        $userLimit = $user->monthly_limit_usd ?? $team->setting('limits.user_monthly_usd');
        if ($userLimit !== null && $userLimit !== '' && $this->monthSpend($team, $user) >= (float) $userLimit) {
            return ['allowed' => false, 'reason' => 'user_limit'];
        }

        return ['allowed' => true, 'reason' => null];
    }
}
