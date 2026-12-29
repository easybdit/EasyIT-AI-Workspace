<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Message extends Model
{
    protected $fillable = ['conversation_id', 'role', 'content', 'model', 'status', 'prompt_tokens', 'completion_tokens', 'cost_usd', 'citations', 'tool_calls', 'feedback', 'feedback_note', 'attachments'];

    protected function casts(): array
    {
        return ['citations' => 'array', 'tool_calls' => 'array', 'cost_usd' => 'float', 'attachments' => 'array', 'feedback' => 'integer'];
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }
}
