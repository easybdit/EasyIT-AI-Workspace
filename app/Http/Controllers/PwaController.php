<?php

namespace App\Http\Controllers;

use App\Support\Brand;

/** Lets people install the app on a phone or desktop from the browser. */
class PwaController extends Controller
{
    public function manifest()
    {
        $brand = Brand::for(auth()->user()?->currentTeam);

        return response()->json([
            'name' => $brand['name'],
            'short_name' => mb_substr($brand['name'], 0, 12),
            'start_url' => '/chat',
            'scope' => '/',
            'display' => 'standalone',
            'background_color' => '#ffffff',
            'theme_color' => $brand['primary_color'],
            'icons' => [
                ['src' => route('pwa.icon'), 'sizes' => 'any', 'type' => 'image/svg+xml', 'purpose' => 'any maskable'],
            ],
        ], 200, ['Content-Type' => 'application/manifest+json']);
    }

    public function icon()
    {
        $brand = Brand::for(auth()->user()?->currentTeam);
        $letter = htmlspecialchars(mb_strtoupper(mb_substr($brand['name'], 0, 1)), ENT_XML1);
        $color = preg_match('/^#[0-9a-fA-F]{6}$/', $brand['primary_color']) ? $brand['primary_color'] : '#4f46e5';
        $svg = <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512"><rect width="512" height="512" rx="96" fill="{$color}"/><text x="256" y="340" font-size="280" font-family="sans-serif" font-weight="700" text-anchor="middle" fill="#fff">{$letter}</text></svg>
SVG;

        return response($svg, 200, ['Content-Type' => 'image/svg+xml', 'Cache-Control' => 'public, max-age=3600']);
    }
}
