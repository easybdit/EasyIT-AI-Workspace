<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Fortify\TwoFactorAuthenticatable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, TwoFactorAuthenticatable;

    public const ROLES = ['owner', 'admin', 'member', 'viewer'];

    protected $fillable = ['name', 'email', 'password', 'locale', 'current_team_id', 'monthly_limit_usd'];

    protected $hidden = ['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_super_admin' => 'boolean',
            'monthly_limit_usd' => 'decimal:2',
        ];
    }

    public function teams(): BelongsToMany
    {
        return $this->belongsToMany(Team::class)->withPivot('role')->withTimestamps();
    }

    public function groups(): BelongsToMany
    {
        return $this->belongsToMany(Group::class);
    }

    /** Group ids in the current team. */
    public function groupIds(): array
    {
        return Group::where('team_id', $this->current_team_id)
            ->whereHas('users', fn ($q) => $q->where('users.id', $this->id))->pluck('id')->all();
    }

    /**
     * The "providerId:model" keys this user may use, or null for every model.
     * Groups win over roles: if any of the user's groups lists models, the
     * user gets the union of those lists.
     */
    public function allowedModels(): ?array
    {
        $fromGroups = Group::where('team_id', $this->current_team_id)
            ->whereHas('users', fn ($q) => $q->where('users.id', $this->id))
            ->get()->pluck('models')->filter()->flatten()->unique()->values()->all();
        if ($fromGroups) {
            return $fromGroups;
        }
        $byRole = $this->currentTeam?->setting('models_by_role.' . $this->roleIn());

        return is_array($byRole) && $byRole ? $byRole : null;
    }

    public function canUseModel(int $providerId, ?string $model): bool
    {
        $allowed = $this->allowedModels();

        return $allowed === null || in_array("{$providerId}:{$model}", $allowed, true);
    }

    public function currentTeam(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'current_team_id');
    }

    public function roleIn(?Team $team = null): ?string
    {
        $teamId = $team?->id ?? $this->current_team_id;
        $membership = $this->relationLoaded('teams')
            ? $this->teams->firstWhere('id', $teamId)
            : $this->teams()->where('teams.id', $teamId)->first();

        return $membership?->pivot->role;
    }

    public function isTeamAdmin(): bool
    {
        return in_array($this->roleIn(), ['owner', 'admin'], true);
    }

    public function canChat(): bool
    {
        return in_array($this->roleIn(), ['owner', 'admin', 'member'], true);
    }
}
