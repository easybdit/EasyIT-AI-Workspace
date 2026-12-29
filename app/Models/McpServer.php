<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTeam;
use Illuminate\Database\Eloquent\Model;

class McpServer extends Model
{
    use BelongsToTeam;

    protected $fillable = ['team_id', 'name', 'url', 'headers', 'tools', 'auto_approve', 'enabled'];

    protected $hidden = ['headers'];

    protected function casts(): array
    {
        return ['headers' => 'encrypted:array', 'tools' => 'array', 'auto_approve' => 'array', 'enabled' => 'boolean'];
    }
}
