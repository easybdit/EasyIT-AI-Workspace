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

    /** Files dropped into one chat live in a hidden knowledge base that belongs to that chat. */
    public function isChatFiles(): bool
    {
        return $this->conversation_id !== null;
    }

    /** Team knowledge bases are open to the whole team; a chat's files only to that chat's owner. */
    public function canView(User $user): bool
    {
        if (! $this->isChatFiles()) {
            return true;
        }

        return Conversation::whereKey($this->conversation_id)->where('user_id', $user->id)->exists();
    }

    /** Adding, removing and re-indexing files: whoever made it, or a team admin. Chat files: the chat's owner. */
    public function canManage(User $user): bool
    {
        if ($this->isChatFiles()) {
            return $this->canView($user);
        }

        return $user->isTeamAdmin() || ($this->user_id !== null && $this->user_id === $user->id);
    }

    /** Knowledge bases a chat may search: the team's own, plus that chat's dropped files. */
    public function scopeUsableIn($query, ?Conversation $conversation = null)
    {
        return $query->where(function ($q) use ($conversation) {
            $q->whereNull('conversation_id');
            if ($conversation) {
                $q->orWhere('conversation_id', $conversation->id);
            }
        });
    }
}
