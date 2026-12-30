<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTeam;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Assistant extends Model
{
    use BelongsToTeam;

    public const BUILTIN_TOOLS = ['web_search', 'current_time', 'calculator', 'knowledge_search'];

    protected $fillable = ['team_id', 'user_id', 'provider_id', 'name', 'description', 'instructions', 'model', 'knowledge_base_ids', 'tools', 'visibility', 'group_ids', 'widget_token', 'widget_origins', 'widget_greeting', 'starters', 'icon'];

    protected function casts(): array
    {
        return ['knowledge_base_ids' => 'array', 'tools' => 'array', 'group_ids' => 'array', 'widget_origins' => 'array', 'starters' => 'array'];
    }

    /** Assistants the user may see: team-wide (and in one of their groups, if limited) or their own. */
    public function scopeVisibleTo($query, User $user)
    {
        $groups = $user->groupIds();

        return $query->where(function ($q) use ($user, $groups) {
            $q->where('user_id', $user->id)->orWhere(function ($w) use ($groups) {
                $w->where('visibility', 'team')->where(function ($g) use ($groups) {
                    $g->whereNull('group_ids')->orWhereJsonLength('group_ids', 0);
                    foreach ($groups as $id) {
                        $g->orWhereJsonContains('group_ids', $id);
                    }
                });
            });
        });
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
