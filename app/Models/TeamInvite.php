<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTeam;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class TeamInvite extends Model
{
    use BelongsToTeam;

    protected $fillable = ['team_id', 'created_by', 'token', 'role', 'max_uses', 'uses', 'expires_at'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'max_uses' => 'integer', 'uses' => 'integer'];
    }

    public static function issue(Team $team, User $by, string $role, ?int $days, ?int $maxUses): self
    {
        return self::withoutGlobalScopes()->create([
            'team_id' => $team->id,
            'created_by' => $by->id,
            'token' => Str::random(40),
            'role' => $role,
            'max_uses' => $maxUses,
            'expires_at' => $days ? now()->addDays($days) : null,
        ]);
    }

    public function isUsable(): bool
    {
        return (! $this->expires_at || $this->expires_at->isFuture())
            && ($this->max_uses === null || $this->uses < $this->max_uses);
    }

    public function team()
    {
        return $this->belongsTo(Team::class);
    }
}
