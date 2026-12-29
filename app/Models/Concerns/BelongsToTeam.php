<?php

namespace App\Models\Concerns;

use App\Models\Team;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Keeps every tenant's rows apart: when a user is signed in, every query on a
 * model with this trait is limited to the user's current team, and new rows
 * get that team id automatically.
 */
trait BelongsToTeam
{
    public static function bootBelongsToTeam(): void
    {
        static::addGlobalScope('team', function (Builder $builder) {
            $teamId = auth()->user()?->current_team_id;
            if ($teamId !== null) {
                $builder->where($builder->getModel()->getTable() . '.team_id', $teamId);
            }
        });

        static::creating(function ($model) {
            if (empty($model->team_id) && auth()->user()?->current_team_id) {
                $model->team_id = auth()->user()->current_team_id;
            }
        });
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }
}
