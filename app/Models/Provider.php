<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTeam;
use Illuminate\Database\Eloquent\Model;

class Provider extends Model
{
    use BelongsToTeam;

    public const DRIVERS = ['ollama', 'openai', 'anthropic', 'gemini', 'deepseek', 'groq', 'together', 'custom'];

    protected $fillable = ['team_id', 'name', 'driver', 'url', 'api_key', 'default_model', 'models', 'embedding_model', 'options', 'enabled'];

    protected $hidden = ['api_key'];

    protected function casts(): array
    {
        return ['api_key' => 'encrypted', 'models' => 'array', 'options' => 'array', 'enabled' => 'boolean'];
    }

    public function maskedKey(): ?string
    {
        return $this->api_key ? '••••'.substr($this->api_key, -4) : null;
    }

    public function modelList(): array
    {
        $list = $this->models ?: [];
        if ($this->default_model && ! in_array($this->default_model, $list, true)) {
            array_unshift($list, $this->default_model);
        }

        return array_values($list);
    }
}
