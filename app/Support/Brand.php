<?php

namespace App\Support;

use App\Models\Team;
use Illuminate\Support\Facades\Storage;

/** The white-label settings in one place: name, logo, colour, login text, footer. */
class Brand
{
    public static function for(?Team $team): array
    {
        $team ??= self::defaultTeam();
        $logo = $team?->setting('brand.logo_path');

        return [
            'name' => $team?->setting('brand.name') ?: config('easywebui.name'),
            'logo_url' => $logo ? Storage::disk('public')->url($logo) : null,
            'primary_color' => $team?->setting('brand.primary_color') ?: '#2563eb',
            'login_text' => $team?->setting('brand.login_text'),
            'footer_text' => $team?->setting('brand.footer_text'),
        ];
    }

    /** On a self-hosted install the login page shows the first team's brand. */
    protected static function defaultTeam(): ?Team
    {
        if (config('easywebui.mode') !== 'selfhosted') {
            return null;
        }
        try {
            return Team::query()->orderBy('id')->first();
        } catch (\Throwable) {
            return null;
        }
    }
}
