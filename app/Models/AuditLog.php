<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTeam;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuditLog extends Model
{
    use BelongsToTeam;

    protected $fillable = ['team_id', 'user_id', 'action', 'target', 'meta', 'ip'];

    protected function casts(): array
    {
        return ['meta' => 'array'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function record(string $action, ?string $target = null, array $meta = []): void
    {
        $user = auth()->user();
        if (! $user?->current_team_id) {
            return;
        }
        static::create([
            'team_id' => $user->current_team_id,
            'user_id' => $user->id,
            'action' => $action,
            'target' => $target,
            'meta' => $meta,
            'ip' => request()?->ip(),
        ]);
    }
}
