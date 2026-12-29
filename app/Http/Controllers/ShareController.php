<?php

namespace App\Http\Controllers;

use App\Models\Conversation;
use App\Models\Team;
use App\Support\Brand;
use Inertia\Inertia;

class ShareController extends Controller
{
    public function show(string $token)
    {
        $conversation = Conversation::withoutGlobalScopes()->where('share_token', $token)->firstOrFail();

        return Inertia::render('Share/Show', [
            'shareBrand' => Brand::for(Team::find($conversation->team_id)),
            'title' => $conversation->title,
            'messages' => $conversation->messages()->whereIn('role', ['user', 'assistant'])->get(['role', 'content', 'created_at']),
        ]);
    }
}
