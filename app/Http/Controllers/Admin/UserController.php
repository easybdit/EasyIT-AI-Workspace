<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\TeamInvite;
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
            'invites' => TeamInvite::latest()->get()->map(fn (TeamInvite $i) => [
                'id' => $i->id, 'url' => route('join', $i->token), 'role' => $i->role, 'uses' => $i->uses,
                'max_uses' => $i->max_uses, 'expires_at' => $i->expires_at?->toDateString(), 'usable' => $i->isUsable(),
            ]),
            'requireApproval' => (bool) $team->setting('signup.require_approval'),
        ]);
    }

    public function storeInvite(Request $request)
    {
        $data = $request->validate([
            'role' => ['required', Rule::in(['admin', 'member', 'viewer'])],
            'days' => ['nullable', 'integer', 'min:1', 'max:365'],
            'max_uses' => ['nullable', 'integer', 'min:1', 'max:10000'],
        ]);
        abort_if($data['role'] === 'admin' && $request->user()->roleIn() !== 'owner', 403, 'Only an owner can invite admins.');
        $invite = TeamInvite::issue($request->user()->currentTeam, $request->user(), $data['role'], $data['days'] ?? null, $data['max_uses'] ?? null);
        AuditLog::record('invite.created', $data['role']);

        return back()->with('success', 'Invite link ready: '.route('join', $invite->token));
    }

    public function destroyInvite(TeamInvite $invite)
    {
        $invite->delete();
        AuditLog::record('invite.revoked');

        return back()->with('success', 'Invite link turned off.');
    }

    public function approve(Request $request, User $user)
    {
        $team = $request->user()->currentTeam;
        abort_unless($team->users()->where('users.id', $user->id)->wherePivot('role', 'pending')->exists(), 404);
        $team->users()->updateExistingPivot($user->id, ['role' => 'member']);
        AuditLog::record('member.approved', $user->email);

        return back()->with('success', "{$user->name} can use the workspace now.");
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
