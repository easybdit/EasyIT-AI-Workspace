<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTeam;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class KnowledgeBase extends Model
{
    use BelongsToTeam;

    protected $fillable = ['team_id', 'user_id', 'provider_id', 'conversation_id', 'name', 'description', 'embedding_model'];

    public function documents(): HasMany
    {
        return $this->hasMany(Document::class);
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class);
    }
}
