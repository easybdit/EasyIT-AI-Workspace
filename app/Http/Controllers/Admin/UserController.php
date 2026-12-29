<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\SpendGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class UserController extends Controller
{
    public function index(Request $request, SpendGuard $guard)
    {
        $team = $request->user()->currentTeam;

        return Inertia::render('Admin/Users', [
            'members' => $team->users()->orderBy('name')->get()->map(fn (User $u) => [
                'id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'role' => $u->pivot->role,
                'monthly_limit_usd' => $u->monthly_limit_usd, 'month_spend' => round($guard->monthSpend($team, $u), 4),
            ]),
            'roles' => User::ROLES,
        ]);
    }

    public function store(Request $request)
    {
        $team = $request->user()->currentTeam;
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'role' => ['required', Rule::in(['admin', 'member', 'viewer'])],
        ]);
        $password = null;
        $user = User::where('email', $data['email'])->first();
        if (! $user) {
            $password = Str::password(14);
            $user = User::create(['name' => $data['name'], 'email' => $data['email'], 'password' => Hash::make($password), 'current_team_id' => $team->id]);
        }
        abort_if($team->users()->where('users.id', $user->id)->exists(), 422, 'This person is already in the team.');
        $team->users()->attach($user->id, ['role' => $data['role']]);
        AuditLog::record('member.added', $user->email, ['role' => $data['role']]);

        return back()->with('success', $password
            ? "Account created. Give {$user->email} this one-time password and ask them to change it: {$password}"
            : 'Added to the team.');
    }

    public function update(Request $request, User $user)
    {
        $team = $request->user()->currentTeam;
        abort_unless($team->users()->where('users.id', $user->id)->exists(), 404);
        $data = $request->validate([
            'role' => ['sometimes', Rule::in(User::ROLES)],
            'monthly_limit_usd' => ['sometimes', 'nullable', 'numeric', 'min:0'],
        ]);
        if (isset($data['role'])) {
            abort_if($data['role'] === 'owner' && $request->user()->roleIn() !== 'owner', 403, 'Only an owner can make another owner.');
            abort_if($user->id === $request->user()->id && $data['role'] !== $request->user()->roleIn(), 422, 'You cannot change your own role.');
            $team->users()->updateExistingPivot($user->id, ['role' => $data['role']]);
        }
        if (array_key_exists('monthly_limit_usd', $data)) {
            $user->forceFill(['monthly_limit_usd' => $data['monthly_limit_usd']])->save();
        }
        AuditLog::record('member.updated', $user->email, $data);

        return back()->with('success', 'Saved.');
    }

    public function destroy(Request $request, User $user)
    {
        $team = $request->user()->currentTeam;
        abort_if($user->id === $request->user()->id, 422, 'You cannot remove yourself.');
        abort_if($team->users()->where('users.id', $user->id)->wherePivot('role', 'owner')->exists() && $request->user()->roleIn() !== 'owner', 403);
        $team->users()->detach($user->id);
        AuditLog::record('member.removed', $user->email);

        return back();
    }
}
