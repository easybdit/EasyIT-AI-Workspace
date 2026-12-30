<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTeam;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class ApiToken extends Model
{
    use BelongsToTeam;

    protected $fillable = ['team_id', 'user_id', 'name', 'token_hash', 'last_four', 'last_used_at'];

    protected function casts(): array
    {
        return ['last_used_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Creates a token and returns [model, plain text]. The plain text is shown once and never stored. */
    public static function issue(User $user, string $name): array
    {
        $plain = 'easyit_'.Str::random(40);
        $token = static::create([
            'team_id' => $user->current_team_id,
            'user_id' => $user->id,
            'name' => $name,
            'token_hash' => hash('sha256', $plain),
            'last_four' => substr($plain, -4),
        ]);

        return [$token, $plain];
    }
}
