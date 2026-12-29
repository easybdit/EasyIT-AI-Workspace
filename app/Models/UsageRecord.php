<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTeam;
use Illuminate\Database\Eloquent\Model;

class UsageRecord extends Model
{
    use BelongsToTeam;

    protected $fillable = ['team_id', 'user_id', 'provider', 'model', 'source', 'prompt_tokens', 'completion_tokens', 'cost_usd'];

    protected function casts(): array
    {
        return ['cost_usd' => 'float'];
    }
}
