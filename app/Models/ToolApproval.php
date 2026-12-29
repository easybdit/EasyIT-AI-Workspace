<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTeam;
use Illuminate\Database\Eloquent\Model;

class ToolApproval extends Model
{
    use BelongsToTeam;

    protected $fillable = ['team_id', 'conversation_id', 'user_id', 'tool', 'arguments', 'status', 'result'];

    protected function casts(): array
    {
        return ['arguments' => 'array'];
    }
}
