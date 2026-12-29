<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTeam;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Chunk extends Model
{
    use BelongsToTeam;

    protected $fillable = ['team_id', 'knowledge_base_id', 'document_id', 'position', 'page', 'content', 'embedding'];

    protected $hidden = ['embedding'];

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    /** Embeddings are stored as base64 of packed 32-bit floats: about a quarter of the size of JSON. */
    public function setVector(array $vector): void
    {
        $this->embedding = base64_encode(pack('g*', ...array_map('floatval', $vector)));
    }

    public function vector(): array
    {
        if (! $this->embedding) {
            return [];
        }

        return array_values(unpack('g*', base64_decode($this->embedding)));
    }
}
