<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Group;
use App\Models\Provider;
use Illuminate\Http\Request;
use Inertia\Inertia;

class GroupController extends Controller
{
    public function index(Request $request)
    {
        return Inertia::render('Admin/Groups', [
            'groups' => Group::with('users:id,name')->orderBy('name')->get(),
            'members' => $request->user()->currentTeam->users()->orderBy('name')->get(['users.id', 'users.name']),
            'models' => Provider::where('enabled', true)->get()->flatMap(fn ($p) => collect($p->modelList())->map(fn ($m) => ['key' => "{$p->id}:{$m}", 'label' => "{$p->name} · {$m}"]))->values(),
        ]);
    }

    public function save(Request $request, ?Group $group = null)
    {
        $team = $request->user()->currentTeam;
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'models' => ['array'],
            'models.*' => ['string', 'max:250'],
            'user_ids' => ['array'],
            'user_ids.*' => ['integer'],
        ]);
        $userIds = $team->users()->whereIn('users.id', $data['user_ids'] ?? [])->pluck('users.id')->all();
        $group = $group?->exists ? tap($group)->update(['name' => $data['name'], 'models' => $data['models'] ?? []])
            : Group::create(['name' => $data['name'], 'models' => $data['models'] ?? []]);
        $group->users()->sync($userIds);
        AuditLog::record('group.saved', $group->name, ['members' => count($userIds)]);

        return back()->with('success', 'Group saved.');
    }

    public function destroy(Group $group)
    {
        AuditLog::record('group.deleted', $group->name);
        $group->delete();

        return back();
    }
}
