<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Arr;

class Team extends Model
{
    protected $fillable = ['name', 'slug', 'plan', 'settings'];

    protected function casts(): array
    {
        return ['settings' => 'array'];
    }

    public const DEFAULT_SETTINGS = [
        'brand' => [
            'name' => null,
            'logo_path' => null,
            'primary_color' => '#4f46e5',
            'login_text' => null,
            'footer_text' => null,
        ],
        'limits' => [
            'team_monthly_usd' => null,
            'user_monthly_usd' => null,
            'fallback_provider_id' => null,
            'fallback_model' => null,
        ],
        'privacy' => [
            'store_message_text' => true,
        ],
        'models_by_role' => [],
        'signup' => [
            // Self-hosted sign-ups without an invite wait for an admin (only when open sign-up is on).
            'require_approval' => true,
        ],
    ];

    public function setting(string $key, mixed $default = null): mixed
    {
        $all = array_replace_recursive(self::DEFAULT_SETTINGS, $this->settings ?? []);

        return Arr::get($all, $key, $default);
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot('role')->withTimestamps();
    }

    public function providers(): HasMany
    {
        return $this->hasMany(Provider::class);
    }
}
