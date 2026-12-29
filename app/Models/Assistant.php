<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTeam;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Assistant extends Model
{
    use BelongsToTeam;

    public const BUILTIN_TOOLS = ['web_search', 'current_time', 'calculator', 'knowledge_search'];

    protected $fillable = ['team_id', 'user_id', 'provider_id', 'name', 'description', 'instructions', 'model', 'knowledge_base_ids', 'tools', 'visibility'];

    protected function casts(): array
    {
        return ['knowledge_base_ids' => 'array', 'tools' => 'array'];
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
