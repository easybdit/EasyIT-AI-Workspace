<?php

namespace App\Http\Middleware;

use App\Support\Brand;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function share(Request $request): array
    {
        $user = $request->user();
        $team = $user?->currentTeam;
        $locale = app()->getLocale();

        return array_merge(parent::share($request), [
            'brand' => Brand::for($team),
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'locale' => $user->locale,
                    'role' => $user->roleIn(),
                    'is_admin' => $user->isTeamAdmin(),
                    'two_factor' => (bool) $user->two_factor_confirmed_at,
                ] : null,
                'team' => $team ? ['id' => $team->id, 'name' => $team->name] : null,
                'teams' => $user ? $user->teams->map(fn ($t) => ['id' => $t->id, 'name' => $t->name])->values() : [],
            ],
            'locale' => $locale,
            'locales' => config('easywebui.locales'),
            'translations' => fn () => $this->translations($locale),
            'mode' => config('easywebui.mode'),
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
                'token' => fn () => $request->session()->get('token'),
            ],
        ]);
    }

    protected function translations(string $locale): array
    {
        $path = lang_path("{$locale}.json");

        return is_file($path) ? json_decode(file_get_contents($path), true) : [];
    }
}
