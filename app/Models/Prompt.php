<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTeam;
use Illuminate\Database\Eloquent\Model;

class Prompt extends Model
{
    use BelongsToTeam;

    protected $fillable = ['team_id', 'user_id', 'command', 'title', 'content', 'visibility'];
}
